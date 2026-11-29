<?php
/**
 * Feed-Import in Hintergrund-Schritten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Feeds;

/**
 * Lädt den Feed eines Partners und liest ihn in Abschnitten ein.
 *
 * Ablauf: Eine stündliche Aufgabe startet jeden eingeschalteten Partner mit Feed-Adresse, dessen
 * letzter Import länger als der Importabstand (Einstellung) zurückliegt. Jeder Abschnitt läuft als
 * eigene Hintergrundaufgabe. Alte Artikel werden erst entfernt, wenn ein Lauf vollständig war und
 * brauchbare Artikel geliefert hat (Schutz vor leeren oder kaputten Feeds).
 */
final class Importer {

	public const HOOK_TICK   = 'bid_feed_import_tick';
	public const HOOK_BATCH  = 'bid_feed_import_batch';
	public const OPTION      = 'bid_feed_status';
	public const BATCH       = 2000;
	public const STALE_AFTER = 6 * 3600;

	public const RUNNING = 'running';
	public const DONE    = 'done';
	public const FAILED  = 'failed';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK_TICK, array( self::class, 'tick' ) );
		add_action( self::HOOK_BATCH, array( self::class, 'run_batch' ), 10, 1 );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Stündliche Prüfung einplanen.
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK_TICK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK_TICK );
		}
	}

	/**
	 * Geplante Aufgaben entfernen (Deaktivierung).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK_TICK );
		wp_clear_scheduled_hook( self::HOOK_BATCH );
	}

	/**
	 * Stündlich: Abgelaufenes entfernen und fällige Partner starten.
	 */
	public static function tick(): void {
		Store::purge_expired();
		$now = time();
		foreach ( Source::partners() as $partner ) {
			if ( '' !== Source::url( $partner['slug'] ) && self::due( self::status( $partner['slug'] ), $now, Source::interval_hours() ) ) {
				self::start( $partner['slug'] );
			}
		}
	}

	/**
	 * Ist ein neuer Import fällig?
	 *
	 * @param array<string, mixed> $status         Letzter Status.
	 * @param int                  $now            Zeitpunkt (Unix).
	 * @param int                  $interval_hours Importabstand.
	 */
	public static function due( array $status, int $now, int $interval_hours ): bool {
		$started = (int) ( $status['started'] ?? 0 );
		if ( self::RUNNING === ( $status['state'] ?? '' ) ) {
			return $now - $started >= self::STALE_AFTER;
		}
		if ( self::FAILED === ( $status['state'] ?? '' ) ) {
			// Nach einem Fehler höchstens alle sechs Stunden neu versuchen.
			return $now - $started >= min( self::STALE_AFTER, $interval_hours * 3600 );
		}
		return $now - $started >= $interval_hours * 3600 - 300;
	}

	/**
	 * Status aller Partner.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all_status(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Status eines Partners.
	 *
	 * @param string $slug Partnerschlüssel.
	 * @return array<string, mixed>
	 */
	public static function status( string $slug ): array {
		$all = self::all_status();
		return isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? $all[ $slug ] : array();
	}

	/**
	 * Status speichern.
	 *
	 * @param string               $slug   Partnerschlüssel.
	 * @param array<string, mixed> $status Status.
	 */
	private static function save_status( string $slug, array $status ): void {
		$all          = self::all_status();
		$all[ $slug ] = $status;
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Lädt den Feed und plant den ersten Abschnitt ein.
	 *
	 * @param string $slug Partnerschlüssel.
	 * @return string Leer bei Erfolg, sonst eine Meldung ohne Feed-Adresse.
	 */
	public static function start( string $slug ): string {
		$partner = Source::partner( $slug );
		if ( null === $partner ) {
			return __( 'Partner nicht gefunden oder ohne Feed.', 'bid-sources' );
		}
		$current = self::status( $slug );
		if ( self::RUNNING === ( $current['state'] ?? '' ) && time() - (int) ( $current['started'] ?? 0 ) < self::STALE_AFTER ) {
			return __( 'Der Import läuft bereits.', 'bid-sources' );
		}
		$url = Source::url( $slug );
		if ( '' === $url ) {
			/* translators: %s: Name der Konstante. */
			$message = sprintf( __( 'Keine Feed-Adresse. Bitte in wp-config.php die Konstante %s mit einer HTTPS-Adresse eintragen.', 'bid-sources' ), Source::constant_name( $slug ) );
			self::fail( $slug, $message );
			return $message;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = download_url( $url, 300 );
		if ( is_wp_error( $file ) ) {
			// Die Fehlermeldung von WordPress kann die Adresse samt Schlüssel enthalten, deshalb eigener Text.
			$message = __( 'Der Feed konnte nicht geladen werden. Bitte Feed-Adresse und Partnerkonto prüfen.', 'bid-sources' );
			self::fail( $slug, $message );
			return $message;
		}

		self::save_status(
			$slug,
			array(
				'state'    => self::RUNNING,
				'run'      => wp_generate_password( 20, false ),
				'file'     => $file,
				'offset'   => 0,
				'read'     => 0,
				'saved'    => 0,
				'rejected' => 0,
				'removed'  => 0,
				'started'  => time(),
				'finished' => 0,
				'message'  => '',
			)
		);
		self::enqueue( $slug );
		return '';
	}

	/**
	 * Verarbeitet einen Abschnitt. Läuft als Hintergrundaufgabe.
	 *
	 * @param mixed $slug Partnerschlüssel.
	 */
	public static function run_batch( mixed $slug ): void {
		$slug    = sanitize_key( (string) $slug );
		$status  = self::status( $slug );
		$file    = is_string( $status['file'] ?? null ) ? $status['file'] : '';
		$partner = Source::partner( $slug );
		if ( self::RUNNING !== ( $status['state'] ?? '' ) || '' === $file || ! is_readable( $file ) ) {
			return;
		}
		if ( null === $partner || ! $partner['enabled'] ) {
			self::cleanup( $file );
			self::fail( $slug, __( 'Partner wurde ausgeschaltet, Import abgebrochen.', 'bid-sources' ) );
			return;
		}

		$result = Reader::read( $file, (int) ( $status['offset'] ?? 0 ), self::BATCH );
		if ( array() !== $result['missing'] ) {
			self::cleanup( $file );
			/* translators: %s: fehlende Felder. */
			self::fail( $slug, sprintf( __( 'Im Feed fehlen Pflichtspalten: %s.', 'bid-sources' ), implode( ', ', $result['missing'] ) ) );
			return;
		}

		$hosts    = Source::hosts( $slug, $partner['network'] );
		$assign   = function_exists( 'bid_catalog_world_for_item' ) ? 'bid_catalog_world_for_item' : null;
		$articles = array();
		foreach ( $result['rows'] as $row ) {
			$article = Mapping::article( $row, $hosts );
			if ( null !== $article ) {
				$article['world'] = Mapping::world( $article['category'], $article['title'], $assign );
				$articles[]       = $article;
			}
		}
		$run                = (string) ( $status['run'] ?? '' );
		$saved              = Store::upsert( $slug, $run, $articles, Store::expires_at( time(), Source::interval_hours() ) );
		$status['offset']   = $result['offset'];
		$status['read']     = (int) ( $status['read'] ?? 0 ) + count( $result['rows'] );
		$status['saved']    = (int) ( $status['saved'] ?? 0 ) + $saved;
		$status['rejected'] = (int) ( $status['rejected'] ?? 0 ) + count( $result['rows'] ) - count( $articles );

		if ( ! $result['done'] ) {
			self::save_status( $slug, $status );
			self::enqueue( $slug );
			return;
		}

		if ( $status['saved'] > 0 ) {
			$status['removed'] = Store::remove_stale( $slug, $run );
		}
		self::cleanup( $file );
		$status['state']    = self::DONE;
		$status['file']     = '';
		$status['finished'] = time();
		$status['message']  = 0 === $status['saved'] ? __( 'Der Feed enthielt keine brauchbaren Artikel. Bestehende Artikel bleiben bis zum Ablauf erhalten.', 'bid-sources' ) : '';
		self::save_status( $slug, $status );

		/**
		 * Ein Import ist fertig.
		 *
		 * @param string               $slug   Partnerschlüssel.
		 * @param array<string, mixed> $status Zahlen des Laufs.
		 */
		do_action( 'bid_feed_imported', $slug, $status );
	}

	/**
	 * Nächsten Abschnitt einplanen (Action Scheduler, wenn vorhanden, sonst WP-Cron).
	 *
	 * @param string $slug Partnerschlüssel.
	 */
	private static function enqueue( string $slug ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK_BATCH, array( $slug ), 'bid' );
			return;
		}
		wp_schedule_single_event( time(), self::HOOK_BATCH, array( $slug ) );
	}

	/**
	 * Fehler vermerken.
	 *
	 * @param string $slug    Partnerschlüssel.
	 * @param string $message Meldung ohne Zugangsdaten.
	 */
	private static function fail( string $slug, string $message ): void {
		$status             = self::status( $slug );
		$status['state']    = self::FAILED;
		$status['file']     = '';
		$status['started']  = time(); // Grundlage für den Abstand bis zum nächsten Versuch.
		$status['finished'] = time();
		$status['message']  = $message;
		self::save_status( $slug, $status );
	}

	/**
	 * Heruntergeladene Datei löschen.
	 *
	 * @param string $file Pfad.
	 */
	private static function cleanup( string $file ): void {
		if ( '' !== $file && is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
}
