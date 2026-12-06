<?php
/**
 * Besucherstatistik in WordPress: Tabellen, REST-Endpunkt, Skript, Aufräumen, Beliebtheit (ADR-0015).
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Stats;

use BrauchIchDoch\Affiliate\Clicks\Clicks;

use const BrauchIchDoch\Affiliate\PLUGIN_FILE;
use const BrauchIchDoch\Affiliate\VERSION;

/**
 * Zählt Seitenaufrufe, Herkunft, Geräteklassen und Sichtungen/Klicks je Bereich, nur als Tagessummen.
 */
final class Tracker {

	private const CACHE_GROUP = 'bid_stats';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'maybe_install' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'bid_consent_categories', array( self::class, 'consent_category' ), 11 );
		add_filter( 'bid_popularity_order', array( self::class, 'order' ), 10, 2 );
		add_action( Stats::PURGE_HOOK, array( self::class, 'purge' ) );
		if ( ! wp_next_scheduled( Stats::PURGE_HOOK ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', Stats::PURGE_HOOK );
		}
	}

	/**
	 * Einstellungen.
	 *
	 * @return array{enabled: bool, view_cap: int, sort: bool, contexts: list<string>, half_life: int, window: int, prior: int, min_item: int, min_total: int, explore_every: int}
	 */
	public static function settings(): array {
		$stored = get_option( Stats::OPTION, array() );
		return Stats::settings( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Tabellenname.
	 *
	 * @param string $table Name ohne Präfix.
	 */
	public static function table( string $table ): string {
		global $wpdb;
		return $wpdb->prefix . $table;
	}

	/**
	 * Tabellen anlegen oder anpassen.
	 */
	public static function maybe_install(): void {
		if ( get_option( Stats::OPTION_DB ) === Stats::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( Stats::create_statements( $wpdb->prefix, $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}
		update_option( Stats::OPTION_DB, Stats::DB_VERSION, true );
	}

	/**
	 * Stufe „Statistik“ im Banner, solange die Statistik an ist (auch wenn die Klickzählung aus ist).
	 *
	 * @param mixed $categories Bisherige Stufen.
	 * @return array<string, mixed>
	 */
	public static function consent_category( mixed $categories ): array {
		$categories = is_array( $categories ) ? $categories : array();
		if ( self::settings()['enabled'] ) {
			$categories['statistics'] = Clicks::consent_category();
		}
		return $categories;
	}

	/**
	 * REST-Endpunkt. Öffentlich, weil Besucher nicht angemeldet sind; nimmt nur geprüfte Schlüssel an
	 * und antwortet immer mit 204.
	 */
	public static function routes(): void {
		register_rest_route(
			'bid/v1',
			Stats::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'record' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Seitenschlüssel und Seitenart der aktuellen Seite.
	 *
	 * @return array{page: string, type: string}
	 */
	public static function current_page(): array {
		if ( is_front_page() ) {
			return array(
				'page' => 'front',
				'type' => 'front',
			);
		}
		if ( is_search() ) {
			return array(
				'page' => 'search',
				'type' => 'search',
			);
		}
		if ( is_singular() ) {
			$id = (int) get_queried_object_id();
			return array(
				'page' => $id > 0 ? 'p' . $id : 'other',
				'type' => 'bid_world' === get_post_type( $id ) ? 'world' : 'post',
			);
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$id = (int) get_queried_object_id();
			return array(
				'page' => $id > 0 ? 't' . $id : 'other',
				'type' => 'term',
			);
		}
		if ( is_post_type_archive() || is_home() ) {
			$type = is_home() ? 'post' : (string) get_query_var( 'post_type' );
			$key  = substr( (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $type ) ), 0, 20 );
			return array(
				'page' => '' !== $key ? 'a-' . $key : 'other',
				'type' => 'archive',
			);
		}
		return array(
			'page' => 'other',
			'type' => 'other',
		);
	}

	/**
	 * Skript auf allen öffentlichen Seiten, für Besucher ohne Anmeldung.
	 */
	public static function enqueue(): void {
		if ( ! self::settings()['enabled'] || is_user_logged_in() || is_404() || is_feed() ) {
			return;
		}
		$current = self::current_page();
		wp_enqueue_script(
			Stats::SCRIPT,
			plugins_url( 'assets/stats.js', PLUGIN_FILE ),
			array(),
			VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			Stats::SCRIPT,
			'window.bidStats = ' . wp_json_encode(
				array(
					'url'  => rest_url( 'bid/v1' . Stats::ROUTE ),
					'page' => $current['page'],
					'type' => $current['type'],
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Meldung speichern.
	 *
	 * @param \WP_REST_Request $request Anfrage.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public static function record( \WP_REST_Request $request ): \WP_REST_Response {
		$response = new \WP_REST_Response( null, 204 );
		$settings = self::settings();
		$agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$body     = (string) $request->get_body();
		if ( ! $settings['enabled'] || Clicks::is_bot( $agent ) || is_user_logged_in() || '' === $body || strlen( $body ) > Stats::MAX_BODY ) {
			return $response;
		}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return $response;
		}
		$page = Stats::page_key( (string) ( $data['page'] ?? '' ) );
		if ( '' === $page || ( str_starts_with( $page, 'p' ) && 'publish' !== get_post_status( (int) substr( $page, 1 ) ) ) ) {
			return $response;
		}
		$day = gmdate( 'Y-m-d' );
		if ( isset( $data['view'] ) && is_array( $data['view'] ) ) {
			self::record_view( $day, $page, $data['view'], $settings['view_cap'] );
		}
		if ( isset( $data['ev'] ) && is_array( $data['ev'] ) ) {
			self::record_events( $day, $data['ev'], $settings['view_cap'] );
		}
		return $response;
	}

	/**
	 * Seitenaufruf mit Herkunft und Geräteklasse zählen.
	 *
	 * @param string       $day  Tag.
	 * @param string       $page Seitenschlüssel.
	 * @param array<mixed> $view Rohdaten (r = Hostname davor, us/um/uc = utm, w = Fensterbreite, s = Bildschirmbreite).
	 * @param int          $cap  Höchstwert je Zeile und Tag.
	 */
	private static function record_view( string $day, string $page, array $view, int $cap ): void {
		global $wpdb;
		$site   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$origin = Stats::classify(
			(string) ( $view['r'] ?? '' ),
			$site,
			(string) ( $view['us'] ?? '' ),
			(string) ( $view['um'] ?? '' ),
			(string) ( $view['uc'] ?? '' )
		);
		$device = Stats::device( (int) ( $view['w'] ?? 0 ) );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigener Zähler, Zwischenspeicher nicht sinnvoll.
			$wpdb->prepare(
				'INSERT INTO %i (day, page, source, device, views) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE views = LEAST(views + 1, %d)',
				self::table( Stats::TABLE_PAGES ),
				$day,
				$page,
				$origin['source'],
				$device,
				$cap
			)
		);
		$dims   = $origin['dims'];
		$screen = Stats::screen( (int) ( $view['s'] ?? 0 ) );
		if ( '' !== $screen ) {
			$dims['screen'] = $screen;
		}
		foreach ( $dims as $dim => $value ) {
			self::bump_dim( $day, (string) $dim, (string) $value, $cap );
		}
	}

	/**
	 * Merkmal hochzählen. Offene Merkmale (Domains, Kampagnen) haben je Tag höchstens OPEN_VALUES Werte,
	 * darüber landet alles unter „(weitere)“.
	 *
	 * @param string $day   Tag.
	 * @param string $dim   Merkmal.
	 * @param string $value Wert.
	 * @param int    $cap   Höchstwert.
	 */
	private static function bump_dim( string $day, string $dim, string $value, int $cap ): void {
		global $wpdb;
		if ( ! in_array( $dim, Stats::DIMS, true ) || '' === $value ) {
			return;
		}
		$table = self::table( Stats::TABLE_DIMS );
		$value = substr( $value, 0, 100 );
		if ( in_array( $dim, array( 'referrer', 'campaign', 'campaign_source' ), true ) ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE day = %s AND dim = %s AND value = %s', $table, $day, $dim, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigener Zähler.
			if ( null === $exists ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s AND dim = %s', $table, $day, $dim ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigener Zähler.
				if ( $count >= Stats::OPEN_VALUES ) {
					$value = '(weitere)';
				}
			}
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigener Zähler.
			$wpdb->prepare(
				'INSERT INTO %i (day, dim, value, hits) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = LEAST(hits + 1, %d)',
				$table,
				$day,
				$dim,
				$value,
				$cap
			)
		);
	}

	/**
	 * Sichtungen und Klicks je Bereich und Eintrag zählen.
	 *
	 * @param string       $day    Tag.
	 * @param array<mixed> $events Rohdaten.
	 * @param int          $cap    Höchstwert je Zeile und Tag.
	 */
	private static function record_events( string $day, array $events, int $cap ): void {
		global $wpdb;
		$rows = Stats::aggregate( $events );
		if ( array() === $rows ) {
			return;
		}
		// Nur veröffentlichte Inhalte.
		$ids = Stats::post_ids( array_column( $rows, 'item' ) );
		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, false );
			$public = array();
			foreach ( $ids as $id ) {
				$public[ 'p' . $id ] = 'publish' === get_post_status( $id );
			}
			$rows = array_filter( $rows, static fn( array $row ): bool => ! str_starts_with( $row['item'], 'p' ) || ! empty( $public[ $row['item'] ] ) );
		}
		$table = self::table( Stats::TABLE_ITEMS );
		if ( self::rows_today( $table, $day ) >= Stats::ROWS_PER_DAY ) {
			return; // Schutz vor Aufblähen durch erfundene Schlüssel.
		}
		foreach ( $rows as $row ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigener Zähler.
				$wpdb->prepare(
					'INSERT INTO %i (day, box, item, seen, clicks) VALUES (%s, %s, %s, %d, %d) ON DUPLICATE KEY UPDATE seen = LEAST(seen + %d, %d), clicks = LEAST(clicks + %d, %d)',
					$table,
					$day,
					$row['box'],
					$row['item'],
					$row['seen'],
					$row['clicks'],
					$row['seen'],
					$cap,
					$row['clicks'],
					$cap
				)
			);
		}
	}

	/**
	 * Zeilen eines Tages (für 5 Minuten gemerkt).
	 *
	 * @param string $table Tabelle.
	 * @param string $day   Tag.
	 */
	private static function rows_today( string $table, string $day ): int {
		$key   = 'bid_stats_rows_' . $day;
		$count = get_transient( $key );
		if ( false !== $count ) {
			return (int) $count;
		}
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s', $table, $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Ergebnis wird gemerkt.
		set_transient( $key, $count, 5 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Alte Tageswerte löschen.
	 */
	public static function purge(): void {
		global $wpdb;
		$before = gmdate( 'Y-m-d', time() - Stats::RETAIN_DAYS * DAY_IN_SECONDS );
		foreach ( array( Stats::TABLE_PAGES, Stats::TABLE_DIMS, Stats::TABLE_ITEMS ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table( $table ), $before ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Aufräumen der eigenen Tabelle.
		}
	}

	/**
	 * Filter `bid_popularity_order`: Schlüssel (p123, a + ASIN) nach Beliebtheit ordnen.
	 *
	 * @param mixed $keys    Schlüssel in redaktioneller Reihenfolge.
	 * @param mixed $context Stelle, z. B. worlds, discover, products, shelves, hero.
	 * @return mixed
	 */
	public static function order( mixed $keys, mixed $context = '' ): mixed {
		if ( ! is_array( $keys ) || count( $keys ) < 2 ) {
			return $keys;
		}
		$settings = self::settings();
		if ( ! $settings['enabled'] || ! $settings['sort'] || ! in_array( (string) $context, $settings['contexts'], true ) ) {
			return $keys;
		}
		$clean = array();
		foreach ( $keys as $key ) {
			$key = Stats::item_key( (string) $key );
			if ( null !== $key && '' !== $key ) {
				$clean[] = $key;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		if ( count( $clean ) < 2 ) {
			return $keys;
		}
		$order = Popularity::order( $clean, self::decayed( $clean, $settings ), self::mean( $settings ), $settings );
		// Schlüssel, die nicht geprüft werden konnten, bleiben hinten.
		return array_merge( $order, array_values( array_diff( array_map( 'strval', $keys ), $order ) ) );
	}

	/**
	 * Gewichtete Sichtungen und Klicks je Eintrag über alle Bereiche.
	 *
	 * @param string[]                           $keys     Schlüssel.
	 * @param array{half_life: int, window: int} $settings Einstellungen.
	 * @return array<string, array{seen: float, clicks: float}>
	 */
	public static function decayed( array $keys, array $settings ): array {
		$cache = 'decay_' . md5( implode( ',', $keys ) . '|' . $settings['half_life'] . '|' . $settings['window'] . '|' . gmdate( 'Y-m-d' ) );
		$found = wp_cache_get( $cache, self::CACHE_GROUP );
		if ( is_array( $found ) ) {
			return $found;
		}
		$stored = get_transient( 'bid_stats_' . $cache );
		if ( is_array( $stored ) ) {
			wp_cache_set( $cache, $stored, self::CACHE_GROUP, 10 * MINUTE_IN_SECONDS );
			return $stored;
		}
		global $wpdb;
		$today  = gmdate( 'Y-m-d' );
		$since  = gmdate( 'Y-m-d', time() - $settings['window'] * DAY_IN_SECONDS );
		$marks  = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$params = array_merge( array( $today, (float) $settings['half_life'], $today, (float) $settings['half_life'], self::table( Stats::TABLE_ITEMS ), $since ), $keys );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Platzhalter für IN werden oben gezählt erzeugt.
		$sql = $wpdb->prepare(
			"SELECT item, SUM(seen * POW(0.5, DATEDIFF(%s, day) / %f)) AS seen, SUM(clicks * POW(0.5, DATEDIFF(%s, day) / %f)) AS clicks FROM %i WHERE day >= %s AND item IN ($marks) GROUP BY item",
			...$params
		);
		// phpcs:enable
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- oben vorbereitet, Ergebnis wird gemerkt.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['item'] ] = array(
				'seen'   => (float) $row['seen'],
				'clicks' => (float) $row['clicks'],
			);
		}
		set_transient( 'bid_stats_' . $cache, $out, 15 * MINUTE_IN_SECONDS );
		wp_cache_set( $cache, $out, self::CACHE_GROUP, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Durchschnittliche gewichtete Klickrate aller Einträge (für 30 Minuten gemerkt).
	 *
	 * @param array{half_life: int, window: int} $settings Einstellungen.
	 */
	public static function mean( array $settings ): float {
		$key   = 'bid_stats_mean_' . $settings['half_life'] . '_' . $settings['window'];
		$found = get_transient( $key );
		if ( false !== $found ) {
			return (float) $found;
		}
		global $wpdb;
		$today = gmdate( 'Y-m-d' );
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Ergebnis wird gemerkt.
			$wpdb->prepare(
				"SELECT SUM(seen * POW(0.5, DATEDIFF(%s, day) / %f)) AS seen, SUM(clicks * POW(0.5, DATEDIFF(%s, day) / %f)) AS clicks FROM %i WHERE day >= %s AND item <> ''",
				$today,
				(float) $settings['half_life'],
				$today,
				(float) $settings['half_life'],
				self::table( Stats::TABLE_ITEMS ),
				gmdate( 'Y-m-d', time() - $settings['window'] * DAY_IN_SECONDS )
			),
			ARRAY_A
		);
		$seen  = is_array( $row ) ? (float) $row['seen'] : 0.0;
		$mean  = $seen > 0 ? min( 1.0, (float) $row['clicks'] / $seen ) : 0.0;
		set_transient( $key, (string) $mean, 30 * MINUTE_IN_SECONDS );
		return $mean;
	}
}
