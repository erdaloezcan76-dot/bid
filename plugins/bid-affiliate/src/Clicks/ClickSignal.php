<?php
/**
 * Klicksignal in WordPress: Tabelle, REST-Endpunkt, Skript, Auswertung, Admin.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Clicks;

use BrauchIchDoch\Affiliate\Domain\PartnerStore;

use const BrauchIchDoch\Affiliate\PLUGIN_FILE;
use const BrauchIchDoch\Affiliate\VERSION;

/**
 * Zählt Klicks auf Partnerlinks anonym je Tag, Inhalt und Partner.
 */
final class ClickSignal {

	private const SLUG   = 'bid-clicks';
	private const ACTION = 'bid_clicks_save';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'maybe_install' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'bid_discovery_clicks', array( self::class, 'discovery_ids' ) );
		add_filter( 'bid_consent_categories', array( self::class, 'consent_category' ) );
		add_action( Clicks::PURGE_HOOK, array( self::class, 'purge' ) );
		if ( ! wp_next_scheduled( Clicks::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Clicks::PURGE_HOOK );
		}
		if ( is_admin() ) {
			add_action( 'admin_menu', array( self::class, 'menu' ), 22 );
			add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
		}
	}

	/**
	 * Einstellungen.
	 *
	 * @return array{enabled: bool, daily_cap: int, min_clicks: int}
	 */
	public static function settings(): array {
		$stored = get_option( Clicks::OPTION, array() );
		return Clicks::settings( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Tabellenname.
	 */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . Clicks::TABLE;
	}

	/**
	 * Tabelle anlegen oder anpassen.
	 */
	public static function maybe_install(): void {
		if ( get_option( Clicks::OPTION_DB ) === Clicks::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( Clicks::create_statement( $wpdb->prefix, $wpdb->get_charset_collate() ) );
		update_option( Clicks::OPTION_DB, Clicks::DB_VERSION, true );
	}

	/**
	 * REST-Endpunkt für Zählungen. Öffentlich, weil Besucher nicht angemeldet sind; er nimmt nur
	 * eine veröffentlichte Inhalts-ID und einen bekannten, aktiven Partner an.
	 */
	public static function routes(): void {
		register_rest_route(
			'bid/v1',
			Clicks::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'record' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'post'    => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'partner' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Klick zählen. Antwortet immer mit 204, damit niemand aus der Antwort etwas ablesen kann.
	 *
	 * @param \WP_REST_Request $request Anfrage.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public static function record( \WP_REST_Request $request ): \WP_REST_Response {
		$response = new \WP_REST_Response( null, 204 );
		$settings = self::settings();
		$agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( ! $settings['enabled'] || Clicks::is_bot( $agent ) || is_user_logged_in() ) {
			return $response;
		}
		$post_id = (int) $request->get_param( 'post' );
		$partner = Clicks::partner_key( (string) $request->get_param( 'partner' ) );
		$known   = ( new PartnerStore() )->get( $partner );
		if ( null === $known || ! $known->enabled || 'publish' !== get_post_status( $post_id ) ) {
			return $response;
		}
		global $wpdb;
		$table = self::table();
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigener Zähler, Zwischenspeicher nicht sinnvoll.
			$wpdb->prepare(
				'INSERT INTO %i (day, post_id, partner, clicks) VALUES (%s, %d, %s, 1) ON DUPLICATE KEY UPDATE clicks = LEAST(clicks + 1, %d)',
				$table,
				gmdate( 'Y-m-d' ),
				$post_id,
				$partner,
				$settings['daily_cap']
			)
		);
		return $response;
	}

	/**
	 * Meldet die Einwilligungsstufe „Statistik“ an bid-core, solange die Zählung an ist.
	 * Ohne Einwilligung sendet das Skript nichts (Abmahn-Checkliste, Punkt 3).
	 *
	 * @param mixed $categories Bisherige Stufen.
	 * @return array<string, array{label: string, text: string}>
	 */
	public static function consent_category( mixed $categories ): array {
		$categories = is_array( $categories ) ? $categories : array();
		if ( self::settings()['enabled'] ) {
			$categories['statistics'] = Clicks::consent_category();
		}
		return $categories;
	}

	/**
	 * Skript auf Einzelseiten laden, mit Inhalts-ID und Adresse des Endpunkts.
	 */
	public static function enqueue(): void {
		if ( ! is_singular() || ! self::settings()['enabled'] || is_user_logged_in() ) {
			return;
		}
		wp_enqueue_script(
			Clicks::SCRIPT,
			plugins_url( 'assets/clicks.js', PLUGIN_FILE ),
			array(),
			VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			Clicks::SCRIPT,
			'window.bidClicks = ' . wp_json_encode(
				array(
					'url'  => rest_url( 'bid/v1' . Clicks::ROUTE ),
					'post' => (int) get_queried_object_id(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Summen je Inhalt und Partner in einem Zeitraum.
	 *
	 * @param int    $days  Tage zurück.
	 * @param string $group post_id oder partner.
	 * @return array<int, array<string, int|string>>
	 */
	public static function totals( int $days, string $group ): array {
		global $wpdb;
		$column = 'partner' === $group ? 'partner' : 'post_id';
		$cache  = 'bid_clicks_' . $column . '_' . $days;
		$rows   = wp_cache_get( $cache, 'bid' );
		if ( is_array( $rows ) ) {
			return $rows;
		}
		$since = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$sql   = 'partner' === $column
			? $wpdb->prepare( 'SELECT partner, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY partner ORDER BY clicks DESC LIMIT 200', self::table(), $since )
			: $wpdb->prepare( 'SELECT post_id, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY post_id ORDER BY clicks DESC LIMIT 200', self::table(), $since );
		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- oben vorbereitet, eigener Zähler, Ergebnis wird gecacht.
		$rows  = is_array( $rows ) ? $rows : array();
		wp_cache_set( $cache, $rows, 'bid', 10 * MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Inhalte für „Beliebt“ und „Häufig geklickt“ in Entdecken.
	 *
	 * @param int[] $ids Bisherige IDs.
	 * @return int[]
	 */
	public static function discovery_ids( array $ids ): array {
		if ( array() !== $ids ) {
			return $ids;
		}
		$rows = array();
		foreach ( self::totals( Clicks::WINDOW_DAYS, 'post_id' ) as $row ) {
			$rows[] = array(
				'post_id' => (int) ( $row['post_id'] ?? 0 ),
				'clicks'  => (int) ( $row['clicks'] ?? 0 ),
			);
		}
		return Clicks::rank( $rows, self::settings()['min_clicks'] );
	}

	/**
	 * Alte Tageszähler löschen.
	 */
	public static function purge(): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Aufräumen der eigenen Tabelle.
			$wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), gmdate( 'Y-m-d', time() - Clicks::RETAIN_DAYS * DAY_IN_SECONDS ) )
		);
	}

	/**
	 * Untermenü.
	 */
	public static function menu(): void {
		add_submenu_page( 'bid', __( 'Klicks', 'bid-affiliate' ), __( 'Klicks', 'bid-affiliate' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Auswertung und Einstellungen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		echo '<div class="wrap"><h1>' . esc_html__( 'Klicks auf Partnerlinks', 'bid-affiliate' ) . '</h1>';
		echo '<p>' . esc_html__( 'Gezählt wird nur Tag, Inhalt, Partner und Anzahl. Keine IP-Adressen, keine Cookies, keine Gerätedaten. Angemeldete Nutzer und Programme werden nicht gezählt. Klicks sind keine Einnahmen.', 'bid-affiliate' ) . '</p>';

		echo '<h2>' . esc_html__( 'Letzte 30 Tage je Partner', 'bid-affiliate' ) . '</h2><table class="widefat striped" style="max-width:480px"><tbody>';
		foreach ( self::totals( Clicks::WINDOW_DAYS, 'partner' ) as $row ) {
			echo '<tr><td>' . esc_html( (string) ( $row['partner'] ?? '' ) ) . '</td><td>' . esc_html( number_format_i18n( (int) ( $row['clicks'] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Letzte 30 Tage je Inhalt', 'bid-affiliate' ) . '</h2><table class="widefat striped" style="max-width:720px"><tbody>';
		foreach ( array_slice( self::totals( Clicks::WINDOW_DAYS, 'post_id' ), 0, 25 ) as $row ) {
			$id = (int) ( $row['post_id'] ?? 0 );
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></td><td>' . esc_html( number_format_i18n( (int) ( $row['clicks'] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Einstellungen', 'bid-affiliate' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><table class="form-table">';
		echo '<tr><th scope="row">' . esc_html__( 'Zählung', 'bid-affiliate' ) . '</th><td><label><input type="checkbox" name="enabled" value="1" ' . checked( $settings['enabled'], true, false ) . ' /> ' . esc_html__( 'Klicks zählen', 'bid-affiliate' ) . '</label></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Höchstens je Tag, Inhalt und Partner', 'bid-affiliate' ) . '</th><td><input type="number" min="1" name="daily_cap" value="' . esc_attr( (string) $settings['daily_cap'] ) . '" /></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Mindestklicks für „Beliebt“', 'bid-affiliate' ) . '</th><td><input type="number" min="1" name="min_clicks" value="' . esc_attr( (string) $settings['min_clicks'] ) . '" /><p class="description">' . esc_html__( 'Ein Inhalt erscheint in „Beliebt“ und „Häufig geklickt“ erst ab dieser Zahl in 30 Tagen.', 'bid-affiliate' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( __( 'Speichern', 'bid-affiliate' ) );
		echo '</form></div>';
	}

	/**
	 * Einstellungen speichern.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-affiliate' ), 403 );
		}
		check_admin_referer( self::ACTION );
		update_option(
			Clicks::OPTION,
			Clicks::settings(
				array(
					'enabled'    => ! empty( $_POST['enabled'] ),
					'daily_cap'  => isset( $_POST['daily_cap'] ) ? absint( $_POST['daily_cap'] ) : 0,
					'min_clicks' => isset( $_POST['min_clicks'] ) ? absint( $_POST['min_clicks'] ) : 0,
				)
			),
			false
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&updated=1' ) );
		exit;
	}
}
