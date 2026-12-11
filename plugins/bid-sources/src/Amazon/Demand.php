<?php
/**
 * Welche Boxen werden angesehen, welche warten auf Daten?
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Merkt beim Seitenaufruf (ohne Amazon zu fragen), welche Boxen gezeigt wurden und welche ASINs dabei keine
 * gültigen Daten hatten. Der Hintergrundlauf lädt dann zuletzt aufgerufene Boxen zuerst und erneuert Boxen,
 * die 7 Tage niemand gesehen hat, nicht mehr. Gespeichert werden nur Schlüssel, Zeitpunkte und ASINs
 * (Option `bid_amazon_demand_state`, nicht automatisch geladen), höchstens 600 Boxen und 1.000 ASINs.
 * Geschrieben wird höchstens einmal je Aufruf und nur, wenn sich etwas geändert hat.
 */
final class Demand {

	public const OPTION        = 'bid_amazon_demand_state';
	public const MAX_BOXES     = 600;
	public const MAX_ASINS     = 1000;
	public const MAX_AGE       = 604800;
	public const TOUCH         = 900;
	public const SEED          = 'bid_amazon_demand_seeded';
	public const QUEUE_HOOK    = 'bid_amazon_queue';
	public const STEP_DEADLINE = 35;
	public const OPEN_OPTION   = 'bid_amazon_open';
	public const LAST_OPTION   = 'bid_amazon_queue_last';
	public const HEAL_GAP      = 300;
	public const BURST_GAP     = 15;

	/**
	 * In diesem Aufruf gesehene Boxen (Schlüssel => wartet auf Daten).
	 *
	 * @var array<string, bool>
	 */
	private static array $boxes = array();

	/**
	 * In diesem Aufruf fehlende ASINs.
	 *
	 * @var array<string, true>
	 */
	private static array $asins = array();

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'shutdown', array( self::class, 'save' ) );
		add_action( self::QUEUE_HOOK, RunLog::wrap( self::QUEUE_HOOK, array( self::class, 'run_queue' ) ) );
		add_action( 'admin_init', array( self::class, 'maybe_seed' ) );
		add_action( 'init', array( self::class, 'heal' ), 99 );
	}

	/**
	 * Wann der nächste Lauf eingeplant werden soll, 0 = nicht nötig (ohne WordPress testbar).
	 *
	 * Selbstheilung: Bricht ein Lauf ab (Server, Pause, volles Fenster), plante früher niemand den nächsten ein, und
	 * offene Boxen warteten bis zum nächsten stündlichen Lauf. Jetzt prüft jeder Cron-Aufruf, ob etwas offen ist.
	 *
	 * @param array{configured: bool, scheduled: bool, locked: bool, open: bool, budget: bool, paused_until: int, last: int, burst: bool} $s Lage.
	 * @param int                                                                                                                         $now Jetzt.
	 */
	public static function heal_at( array $s, int $now ): int {
		if ( ! $s['configured'] || $s['scheduled'] || $s['locked'] || ! $s['open'] || ! $s['budget'] ) {
			return 0;
		}
		if ( $s['paused_until'] > $now ) {
			return $s['paused_until'] + 5;
		}
		$gap = $s['burst'] ? self::BURST_GAP : self::HEAL_GAP;
		return $now - $s['last'] >= $gap ? $now : 0;
	}

	/**
	 * Abstand bis zum Folgelauf, wenn noch etwas offen ist: 5 Minuten, beim zügigen Laden 15 Sekunden.
	 */
	public static function follow_up(): int {
		return Pace::burst() ? self::BURST_GAP : self::HEAL_GAP;
	}

	/**
	 * Ist noch etwas zu laden (wartende Boxen, fehlende ASINs oder Rest aus dem letzten Lauf)?
	 */
	public static function open(): bool {
		if ( ! empty( get_option( self::OPEN_OPTION ) ) ) {
			return true;
		}
		$state = self::current();
		$now   = time();
		foreach ( $state['boxes'] as $box ) {
			if ( $box['pending'] && $now - $box['seen'] < self::MAX_AGE ) {
				return true;
			}
		}
		return array() !== self::pending_asins( $now );
	}

	/**
	 * Merken, ob nach diesem Lauf noch etwas offen ist (dringende Regale, die nicht mehr drankamen).
	 *
	 * @param bool $open Offen.
	 */
	public static function left_open( bool $open ): void {
		if ( $open ) {
			update_option( self::OPEN_OPTION, time(), false );
		} else {
			delete_option( self::OPEN_OPTION );
		}
	}

	/**
	 * Bei jedem Cron-Aufruf: Ist etwas offen und weder ein Lauf geplant noch einer aktiv, den nächsten einplanen.
	 */
	public static function heal(): void {
		if ( ! RunGuard::in_cron() ) {
			return;
		}
		$configured = Credentials::configured();
		$at         = self::heal_at(
			array(
				'configured'   => $configured,
				'scheduled'    => false !== wp_next_scheduled( self::QUEUE_HOOK ),
				'locked'       => false !== get_transient( RunGuard::LOCK ),
				'open'         => $configured && self::open(),
				'budget'       => Client::usage()->allows( Client::daily_limit() ),
				'paused_until' => Backoff::current()['until'],
				'last'         => (int) get_option( self::LAST_OPTION, 0 ),
				'burst'        => Pace::burst(),
			),
			time()
		);
		if ( $at > 0 ) {
			wp_schedule_single_event( max( time() - 1, $at ), self::QUEUE_HOOK );
		}
	}

	/**
	 * Nur echte Besucherseiten zählen (kein Admin, kein Cron, keine REST- oder AJAX-Anfrage).
	 */
	public static function frontend(): bool {
		if ( ! function_exists( 'is_admin' ) || is_admin() || RunGuard::in_cron() || wp_doing_ajax() ) {
			return false;
		}
		return ! ( defined( 'REST_REQUEST' ) && constant( 'REST_REQUEST' ) );
	}

	/**
	 * Box als gesehen merken.
	 *
	 * @param string $key     Schlüssel, z. B. `term:12` oder `post:34`.
	 * @param bool   $pending Es fehlen Daten (Box wird vorgemerkt).
	 */
	public static function seen( string $key, bool $pending ): void {
		if ( ! self::frontend() || '' === $key ) {
			return;
		}
		self::$boxes[ $key ] = ( self::$boxes[ $key ] ?? false ) || $pending;
	}

	/**
	 * ASIN ohne gültige Daten merken.
	 *
	 * @param string|int $asin ASIN (rein numerische ASINs können als Zahl ankommen).
	 */
	public static function missing( string|int $asin ): void {
		$asin = (string) $asin;
		if ( '' !== $asin && self::frontend() ) {
			self::$asins[ $asin ] = true;
		}
	}

	/**
	 * Zustand bereinigen (ohne WordPress testbar).
	 *
	 * @param mixed $stored Gespeicherter Wert.
	 * @return array{boxes: array<string, array{seen: int, pending: bool}>, asins: array<string, int>}
	 */
	public static function state( mixed $stored ): array {
		$stored = is_array( $stored ) ? $stored : array();
		$boxes  = array();
		foreach ( is_array( $stored['boxes'] ?? null ) ? $stored['boxes'] : array() as $key => $box ) {
			if ( is_array( $box ) && is_numeric( $box['seen'] ?? null ) ) {
				$boxes[ (string) $key ] = array(
					'seen'    => (int) $box['seen'],
					'pending' => ! empty( $box['pending'] ),
				);
			}
		}
		$asins = array();
		foreach ( is_array( $stored['asins'] ?? null ) ? $stored['asins'] : array() as $asin => $seen ) {
			if ( is_numeric( $seen ) ) {
				$asins[ (string) $asin ] = (int) $seen;
			}
		}
		return array(
			'boxes' => $boxes,
			'asins' => $asins,
		);
	}

	/**
	 * Neue Beobachtungen einarbeiten (ohne WordPress testbar). Gibt null zurück, wenn sich nichts Wesentliches
	 * geändert hat (dann wird nicht geschrieben).
	 *
	 * @param array{boxes: array<string, array{seen: int, pending: bool}>, asins: array<string, int>} $state Bisher.
	 * @param array<string, bool>                                                                     $boxes Gesehene Boxen.
	 * @param string[]                                                                                $asins Fehlende ASINs.
	 * @param int                                                                                     $now   Jetzt.
	 * @return array{boxes: array<string, array{seen: int, pending: bool}>, asins: array<string, int>}|null
	 */
	public static function merge( array $state, array $boxes, array $asins, int $now ): ?array {
		$changed = false;
		foreach ( $boxes as $key => $pending ) {
			$old = $state['boxes'][ $key ] ?? null;
			if ( null === $old || $now - $old['seen'] >= self::TOUCH || $old['pending'] !== $pending ) {
				$state['boxes'][ $key ] = array(
					'seen'    => $now,
					'pending' => $pending,
				);
				$changed                = true;
			}
		}
		foreach ( $asins as $asin ) {
			$asin = (string) $asin;
			if ( ! isset( $state['asins'][ $asin ] ) || $now - $state['asins'][ $asin ] >= self::TOUCH ) {
				$state['asins'][ $asin ] = $now;
				$changed                 = true;
			}
		}
		return $changed ? self::prune( $state, $now ) : null;
	}

	/**
	 * Alte Einträge entfernen und auf die Höchstzahl kürzen, zuletzt gesehene bleiben (ohne WordPress testbar).
	 *
	 * @param array{boxes: array<string, array{seen: int, pending: bool}>, asins: array<string, int>} $state Zustand.
	 * @param int                                                                                     $now   Jetzt.
	 * @return array{boxes: array<string, array{seen: int, pending: bool}>, asins: array<string, int>}
	 */
	public static function prune( array $state, int $now ): array {
		$boxes = array_filter( $state['boxes'], static fn( array $box ): bool => $now - $box['seen'] < self::MAX_AGE );
		uasort( $boxes, static fn( array $a, array $b ): int => $b['seen'] <=> $a['seen'] );
		$asins = array_filter( $state['asins'], static fn( int $seen ): bool => $now - $seen < self::MAX_AGE );
		arsort( $asins );
		return array(
			'boxes' => array_slice( $boxes, 0, self::MAX_BOXES, true ),
			'asins' => array_slice( $asins, 0, self::MAX_ASINS, true ),
		);
	}

	/**
	 * Fällige IDs ordnen: wartende Boxen zuerst, dann zuletzt gesehene, dann die älteste Füllung. Boxen, die
	 * 7 Tage niemand gesehen hat, fallen weg, außer sie wurden noch nie gefüllt (ohne WordPress testbar).
	 *
	 * @param int[]                                          $due    Fällige IDs (älteste Füllung zuerst).
	 * @param array<string, array{seen: int, pending: bool}> $boxes  Gesehene Boxen.
	 * @param string                                         $prefix Schlüssel-Präfix, z. B. `term`.
	 * @param array<int, bool>                               $unfilled  IDs, die noch nie gefüllt wurden.
	 * @param int                                            $now    Jetzt.
	 * @param int                                            $max    Höchstzahl.
	 * @return list<int>
	 */
	public static function order( array $due, array $boxes, string $prefix, array $unfilled, int $now, int $max ): array {
		$list = array();
		foreach ( array_values( $due ) as $position => $id ) {
			$box = $boxes[ $prefix . ':' . $id ] ?? null;
			if ( null === $box || $now - $box['seen'] >= self::MAX_AGE ) {
				if ( empty( $unfilled[ $id ] ) ) {
					continue;
				}
				$box = array(
					'seen'    => 0,
					'pending' => true,
				);
			}
			$list[] = array( $box['pending'] ? 0 : 1, -$box['seen'], $position, $id );
		}
		sort( $list );
		return array_slice( array_map( static fn( array $row ): int => (int) $row[3], $list ), 0, max( 0, $max ) );
	}

	/**
	 * Gespeicherter Zustand.
	 *
	 * @return array{boxes: array<string, array{seen: int, pending: bool}>, asins: array<string, int>}
	 */
	public static function current(): array {
		return self::state( get_option( self::OPTION ) );
	}

	/**
	 * Am Ende des Aufrufs speichern. Neue wartende Boxen planen einen baldigen Hintergrundlauf ein.
	 */
	public static function save(): void {
		if ( array() === self::$boxes && array() === self::$asins ) {
			return;
		}
		$state       = self::merge( self::current(), self::$boxes, array_map( 'strval', array_keys( self::$asins ) ), time() );
		$wait        = in_array( true, self::$boxes, true ) || array() !== self::$asins;
		self::$boxes = array();
		self::$asins = array();
		if ( null === $state ) {
			return;
		}
		update_option( self::OPTION, $state, false );
		if ( $wait ) {
			self::soon();
		}
	}

	/**
	 * Hintergrundlauf bald einplanen (einmal, in einer Minute).
	 *
	 * @param int $delay Sekunden.
	 */
	public static function soon( int $delay = 60 ): void {
		if ( Credentials::configured() && ! wp_next_scheduled( self::QUEUE_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::QUEUE_HOOK );
		}
	}

	/**
	 * Warteschlange abarbeiten: erst Suchen fälliger Boxen, dann einzelne fehlende ASINs, alles im Budget des Laufs.
	 * Bricht ein Schritt mit einem Fehler ab, laufen die anderen trotzdem (der Fehler steht im Laufprotokoll).
	 */
	public static function run_queue(): void {
		$start = time();
		update_option( self::LAST_OPTION, $start, false );
		$steps = array(
			'regale'         => array( Shelf::class, 'refresh_all' ),
			'weitere-regale' => array( Extras::class, 'run' ),
			'einzelprodukte' => array( Refresher::class, 'run' ),
		);
		foreach ( $steps as $name => $step ) {
			if ( time() - $start >= self::STEP_DEADLINE ) {
				// Läufe bleiben unter einer Minute; der Rest kommt im nächsten Lauf.
				self::soon();
				return;
			}
			RunLog::run( $name, $step );
		}
		self::after_run();
	}

	/**
	 * Nach dem Lauf: Beim zügigen Laden gleich weiter, solange etwas offen ist; sonst zügiges Laden beenden.
	 */
	private static function after_run(): void {
		if ( ! Pace::burst() ) {
			return;
		}
		if ( self::open() ) {
			self::soon( self::BURST_GAP );
		} else {
			Pace::stop_burst();
		}
	}

	/**
	 * Fehlende ASINs, zuletzt gesehene zuerst, nur aus den letzten 7 Tagen.
	 *
	 * @param int $now Jetzt.
	 * @return list<string>
	 */
	public static function pending_asins( int $now ): array {
		$asins = array_filter( self::current()['asins'], static fn( int $seen ): bool => $now - $seen < self::MAX_AGE );
		arsort( $asins );
		return array_map( 'strval', array_keys( $asins ) );
	}

	/**
	 * Geladene oder von Amazon nicht mehr gelieferte ASINs aus der Warteliste nehmen.
	 *
	 * @param string[] $asins ASINs.
	 */
	public static function resolved( array $asins ): void {
		if ( array() === $asins ) {
			return;
		}
		$state = self::current();
		$count = count( $state['asins'] );
		foreach ( $asins as $asin ) {
			unset( $state['asins'][ (string) $asin ] );
		}
		if ( count( $state['asins'] ) !== $count ) {
			update_option( self::OPTION, $state, false );
		}
	}

	/**
	 * Box gefüllt: wartet nicht mehr.
	 *
	 * @param string $key Schlüssel.
	 */
	public static function filled( string $key ): void {
		$state = self::current();
		if ( ! empty( $state['boxes'][ $key ]['pending'] ) ) {
			$state['boxes'][ $key ]['pending'] = false;
			update_option( self::OPTION, $state, false );
		}
	}

	/**
	 * Knopf „Offene Boxen jetzt laden“: alle Boxen mit Suchbegriffen als gesehen und wartend vormerken
	 * und einen Hintergrundlauf einplanen. Fragt selbst nichts ab.
	 *
	 * @param string[] $keys Schlüssel.
	 * @return int Zahl der vorgemerkten Boxen.
	 */
	public static function enqueue( array $keys ): int {
		$state = self::current();
		$now   = time();
		foreach ( $keys as $key ) {
			$state['boxes'][ $key ] = array(
				'seen'    => $now,
				'pending' => true,
			);
		}
		update_option( self::OPTION, self::prune( $state, $now ), false );
		self::soon( 5 );
		return count( $keys );
	}

	/**
	 * Nach dem Update einmal alle Boxen mit Suchbegriffen als gesehen eintragen, damit in der ersten Woche
	 * nichts anders läuft als bisher. Danach zählen nur echte Aufrufe.
	 */
	public static function maybe_seed(): void {
		if ( false !== get_option( self::SEED, false ) ) {
			return;
		}
		update_option( self::SEED, gmdate( 'c' ), false );
		$state = self::current();
		$now   = time();
		$keys  = array();
		foreach ( DefaultKeywords::with_keywords() as $id ) {
			$keys[] = 'term:' . $id;
		}
		foreach ( Shelf::posts_with_keywords() as $id ) {
			$keys[] = 'post:' . $id;
		}
		foreach ( $keys as $key ) {
			if ( ! isset( $state['boxes'][ $key ] ) ) {
				$state['boxes'][ $key ] = array(
					'seen'    => $now,
					'pending' => false,
				);
			}
		}
		update_option( self::OPTION, self::prune( $state, $now ), false );
	}

	/**
	 * Übersicht für den Admin: gesehene und wartende Boxen der letzten 7 Tage.
	 *
	 * @return array{seen: int, pending: int}
	 */
	public static function summary(): array {
		$now   = time();
		$boxes = array_filter( self::current()['boxes'], static fn( array $box ): bool => $now - $box['seen'] < self::MAX_AGE );
		return array(
			'seen'    => count( $boxes ),
			'pending' => count( array_filter( $boxes, static fn( array $box ): bool => $box['pending'] ) ),
		);
	}

	/**
	 * Zustand für Tests zurücksetzen.
	 */
	public static function reset(): void {
		self::$boxes = array();
		self::$asins = array();
	}
}
