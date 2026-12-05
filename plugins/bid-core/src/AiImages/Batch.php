<?php
/**
 * KI-Bilder im Stapel erzeugen.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

/**
 * Warteschlange „Nächste 10 / 20 / alle offenen“: ein Bild nach dem anderen im Hintergrund.
 *
 * Läuft über WP-Cron und, solange die Seite KI-Bilder offen ist, zusätzlich über die Seite selbst
 * (falls der Server keine Hintergrundaufgaben ausführt). Eine Sperre verhindert doppelte Läufe.
 * Hält an, sobald das Monatsbudget erreicht ist. Wunsch des Inhabers vom 30.11.2026.
 */
final class Batch {

	public const OPTION = 'bid_ki_batch';
	public const HOOK   = 'bid_ki_batch_tick';
	public const LOCK   = 'bid_ki_batch_lock';
	public const AJAX   = 'bid_ki_batch_step';
	public const SCOPES = array( 'all', 'worlds', 'terms' );

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( self::class, 'ajax_step' ) );
	}

	/**
	 * Zustand des Stapels.
	 *
	 * @return array{queue: list<string>, quality: string, auto: bool, total: int, done: int, failed: int, last: string, stopped: string, retried: list<string>}
	 */
	public static function state(): array {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'queue'   => array_values( array_filter( array_map( 'strval', (array) ( $raw['queue'] ?? array() ) ), static fn( string $k ): bool => null !== Target::parse_key( $k ) ) ),
			'quality' => Generator::sanitize_quality( $raw['quality'] ?? 'medium' ),
			'auto'    => ! empty( $raw['auto'] ),
			'total'   => max( 0, (int) ( $raw['total'] ?? 0 ) ),
			'done'    => max( 0, (int) ( $raw['done'] ?? 0 ) ),
			'failed'  => max( 0, (int) ( $raw['failed'] ?? 0 ) ),
			'last'    => (string) ( $raw['last'] ?? '' ),
			'stopped' => (string) ( $raw['stopped'] ?? '' ),
			'retried' => array_values( array_map( 'strval', (array) ( $raw['retried'] ?? array() ) ) ),
		);
	}

	/**
	 * Sperre setzen. `add_option()` legt nur an, wenn es die Option noch nicht gibt, und ist damit atomar:
	 * Cron und offene Seite können nie gleichzeitig ein Bild anfragen (das löste Ratenbegrenzungen der API aus).
	 * Eine Sperre älter als fünf Minuten gilt als verwaist und wird ersetzt.
	 */
	private static function lock(): bool {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( self::LOCK, 0 ) > 5 * MINUTE_IN_SECONDS ) {
			delete_option( self::LOCK );
			return add_option( self::LOCK, time(), '', false );
		}
		return false;
	}

	/**
	 * Sperre lösen.
	 */
	private static function unlock(): void {
		delete_option( self::LOCK );
	}

	/**
	 * Zustand speichern.
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Ob gerade ein Stapel läuft.
	 */
	public static function running(): bool {
		return array() !== self::state()['queue'];
	}

	/**
	 * Wählt die nächsten Bildplätze aus: offen (ohne Bild, ohne wartenden Entwurf, mit Motiv) und im gewählten Bereich.
	 *
	 * @param list<array{key: string, type: string, open: bool}> $rows  Bildplätze in Anzeigereihenfolge.
	 * @param string                                             $scope `all`, `worlds` oder `terms`.
	 * @param int                                                $limit Höchstzahl, 0 für alle.
	 * @return list<string> Schlüssel.
	 */
	public static function select( array $rows, string $scope, int $limit ): array {
		$scope = in_array( $scope, self::SCOPES, true ) ? $scope : 'all';
		$keys  = array();
		foreach ( $rows as $row ) {
			if ( ! $row['open'] ) {
				continue;
			}
			if ( ( 'worlds' === $scope && 'post' !== $row['type'] ) || ( 'terms' === $scope && 'term' !== $row['type'] ) ) {
				continue;
			}
			$keys[] = $row['key'];
		}
		return $limit > 0 ? array_slice( $keys, 0, $limit ) : $keys;
	}

	/**
	 * Alle Bildplätze mit Status für die Auswahl.
	 *
	 * @return list<array{key: string, type: string, open: bool}>
	 */
	public static function rows(): array {
		$rows = array();
		foreach ( Images::targets() as $target ) {
			$rows[] = array(
				'key'  => $target->key(),
				'type' => $target->type,
				'open' => $target->image_id() <= 0 && array() === Images::drafts( $target ) && '' !== Images::motif( $target ),
			);
		}
		return $rows;
	}

	/**
	 * Stapel starten (ersetzt einen laufenden).
	 *
	 * @param string[] $keys    Bildplätze.
	 * @param string   $quality Qualität.
	 * @param bool     $auto    Entwürfe ohne Prüfung freigeben.
	 */
	public static function start( array $keys, string $quality, bool $auto ): void {
		self::save(
			array(
				'queue'   => $keys,
				'quality' => Generator::sanitize_quality( $quality ),
				'auto'    => $auto,
				'total'   => count( $keys ),
				'done'    => 0,
				'failed'  => 0,
				'last'    => '',
				'stopped' => '',
				'retried' => array(),
			)
		);
		self::schedule( 0 );
	}

	/**
	 * Stapel anhalten. Fertige Bilder bleiben.
	 *
	 * @param string $reason Grund für die Anzeige.
	 */
	public static function stop( string $reason = '' ): void {
		$state            = self::state();
		$state['queue']   = array();
		$state['stopped'] = $reason;
		self::save( $state );
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Nächsten Schritt im Hintergrund einplanen.
	 *
	 * @param int $delay Sekunden.
	 */
	private static function schedule( int $delay ): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK );
		}
	}

	/**
	 * Cron-Schritt.
	 */
	public static function run(): void {
		self::tick();
	}

	/**
	 * Ein Bild des Stapels erzeugen. Gibt zurück, ob danach noch etwas in der Warteschlange liegt.
	 */
	public static function tick(): bool {
		$state = self::state();
		if ( array() === $state['queue'] ) {
			return false;
		}
		// Sperre: nie zwei Bilder gleichzeitig (Cron und offene Seite).
		if ( ! self::lock() ) {
			return true;
		}
		if ( ! Generator::within_budget( 1, $state['quality'] ) ) {
			self::unlock();
			self::stop( 'budget' );
			return false;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Bild-API braucht bis zu einer Minute.
		}
		$key    = (string) array_shift( $state['queue'] );
		$target = Target::from_key( $key );
		$result = null !== $target ? Generator::generate( $target, $state['quality'] ) : null;
		if ( null !== $target && is_array( $result ) && array() !== $result ) {
			++$state['done'];
			$state['last'] = $target->title;
			if ( $state['auto'] ) {
				Images::approve( $target, $result[0], $target->title );
			}
		} elseif ( is_wp_error( $result ) && Generator::is_temporary( $result ) && ! in_array( $key, $state['retried'], true ) ) {
			// Vorübergehender Fehler: einmal hinten anstellen statt gleich als fehlgeschlagen zu zählen.
			$state['queue'][]   = $key;
			$state['retried'][] = $key;
		} else {
			++$state['failed'];
			$state['last'] = null !== $target ? $target->title : $key;
		}
		self::save( $state );
		self::unlock();
		if ( is_wp_error( $result ) && 'bid_ki_budget' === $result->get_error_code() ) {
			self::stop( 'budget' );
			return false;
		}
		if ( is_wp_error( $result ) && 'bid_ki_key' === $result->get_error_code() ) {
			self::stop( 'key' );
			return false;
		}
		if ( array() === $state['queue'] ) {
			return false;
		}
		self::schedule( in_array( $key, $state['queue'], true ) ? 30 : 5 );
		return true;
	}

	/**
	 * Schritt über die offene Admin-Seite (Fallback, falls WP-Cron nicht läuft).
	 */
	public static function ajax_step(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( self::AJAX );
		$more  = self::tick();
		$state = self::state();
		wp_send_json_success(
			array(
				'more'  => $more,
				'text'  => self::status_text( $state ),
				'state' => array(
					'done'   => $state['done'],
					'failed' => $state['failed'],
					'total'  => $state['total'],
				),
			)
		);
	}

	/**
	 * Statuszeile des Stapels.
	 *
	 * @param array{queue: list<string>, quality: string, auto: bool, total: int, done: int, failed: int, last: string, stopped: string, retried?: list<string>} $state Zustand.
	 */
	public static function status_text( array $state ): string {
		if ( 0 === $state['total'] ) {
			return '';
		}
		/* translators: 1: fertig, 2: gesamt. */
		$text = sprintf( __( '%1$d von %2$d Bildern fertig.', 'bid-core' ), $state['done'], $state['total'] );
		if ( $state['failed'] > 0 ) {
			/* translators: %d: Anzahl. */
			$text .= ' ' . sprintf( __( '%d fehlgeschlagen, Grund steht in der Liste.', 'bid-core' ), $state['failed'] );
		}
		if ( array() !== $state['queue'] ) {
			return __( 'Stapel läuft:', 'bid-core' ) . ' ' . $text;
		}
		if ( 'budget' === $state['stopped'] ) {
			return __( 'Stapel angehalten, das Monatsbudget ist erreicht.', 'bid-core' ) . ' ' . $text;
		}
		if ( 'key' === $state['stopped'] ) {
			return __( 'Stapel angehalten, der OpenAI-Schlüssel fehlt.', 'bid-core' ) . ' ' . $text;
		}
		if ( 'user' === $state['stopped'] ) {
			return __( 'Stapel angehalten.', 'bid-core' ) . ' ' . $text;
		}
		return __( 'Stapel fertig.', 'bid-core' ) . ' ' . $text;
	}
}
