<?php
/**
 * Admin-Seite „Statistik“: Auswertung und Einstellungen (ADR-0015).
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Stats;

/**
 * Zeigt Aufrufe, Herkunft, Geräte, Seiten, Bereiche und Einträge; dazu Schalter für Statistik und Sortierung.
 */
final class Board {

	private const SLUG   = 'bid-stats';
	private const ACTION = 'bid_stats_save';
	private const RANGES = array( 7, 30, 90, 365 );

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 21 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	/**
	 * Untermenü.
	 */
	public static function menu(): void {
		add_submenu_page( 'bid', __( 'Statistik', 'bid-affiliate' ), __( 'Statistik', 'bid-affiliate' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Zeitraum aus der Adresse.
	 */
	private static function range(): int {
		$range = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		return in_array( $range, self::RANGES, true ) ? $range : 30;
	}

	/**
	 * Abfrage mit kurzem Zwischenspeicher.
	 *
	 * @param string $sql Vorbereitete Abfrage.
	 * @return list<array<string, mixed>>
	 */
	private static function rows( string $sql ): array {
		global $wpdb;
		$key  = 'board_' . md5( $sql );
		$rows = wp_cache_get( $key, 'bid_stats' );
		if ( is_array( $rows ) ) {
			return $rows;
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- vom Aufrufer vorbereitet, eigene Tabellen.
		$rows = is_array( $rows ) ? array_values( $rows ) : array();
		wp_cache_set( $key, $rows, 'bid_stats', 5 * MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Tabelle mit Balken: Bezeichnung, Anzahl, Anteil.
	 *
	 * @param string                               $title Überschrift.
	 * @param array<int, array{0: string, 1: int}> $rows  Bezeichnung (schon escaped oder Link) und Anzahl.
	 * @param string                               $none  Text ohne Daten.
	 */
	private static function bars( string $title, array $rows, string $none = '' ): string {
		$html  = '<div class="bid-stats__card"><h3>' . esc_html( $title ) . '</h3>';
		$total = array_sum( array_map( static fn( array $row ): int => $row[1], $rows ) );
		if ( 0 === $total ) {
			return $html . '<p class="description">' . esc_html( '' !== $none ? $none : __( 'Noch keine Daten.', 'bid-affiliate' ) ) . '</p></div>';
		}
		$html .= '<table class="widefat striped bid-stats__bars"><tbody>';
		foreach ( $rows as $row ) {
			$share = $row[1] / $total;
			$html .= '<tr><td>' . $row[0] . '</td><td class="num">' . esc_html( number_format_i18n( $row[1] ) ) . '</td><td class="share"><span class="bid-stats__bar" style="width:' . esc_attr( (string) round( $share * 100, 1 ) ) . '%"></span>' . esc_html( number_format_i18n( $share * 100, 1 ) ) . ' %</td></tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * Bezeichnung eines Seitenschlüssels.
	 *
	 * @param string $page Schlüssel.
	 */
	private static function page_label( string $page ): string {
		if ( 'front' === $page ) {
			return esc_html__( 'Startseite', 'bid-affiliate' );
		}
		if ( 'search' === $page ) {
			return esc_html__( 'Suche', 'bid-affiliate' );
		}
		if ( str_starts_with( $page, 'p' ) ) {
			$id = (int) substr( $page, 1 );
			return '<a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
		}
		if ( str_starts_with( $page, 't' ) ) {
			$term = get_term( (int) substr( $page, 1 ) );
			return $term instanceof \WP_Term ? '<a href="' . esc_url( (string) get_term_link( $term ) ) . '">' . esc_html( $term->name ) . '</a>' : esc_html( $page );
		}
		if ( str_starts_with( $page, 'a-' ) ) {
			/* translators: %s: Inhaltstyp. */
			return esc_html( sprintf( __( 'Übersicht: %s', 'bid-affiliate' ), substr( $page, 2 ) ) );
		}
		return esc_html__( 'Sonstige Seiten', 'bid-affiliate' );
	}

	/**
	 * Bezeichnung eines Eintrags.
	 *
	 * @param string $item Schlüssel.
	 */
	private static function item_label( string $item ): string {
		if ( str_starts_with( $item, 'a' ) ) {
			// Nur die ASIN aus der eigenen Zählung, keine Amazon-Daten (ADR-0003).
			/* translators: %s: ASIN. */
			return esc_html( sprintf( __( 'Amazon-Produkt %s', 'bid-affiliate' ), substr( $item, 1 ) ) );
		}
		return self::page_label( $item );
	}

	/**
	 * Auswertung und Einstellungen.
	 */
	public static function render(): void {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Tracker::settings();
		$range    = self::range();
		$since    = gmdate( 'Y-m-d', time() - ( $range - 1 ) * DAY_IN_SECONDS );
		$pages    = Tracker::table( Stats::TABLE_PAGES );
		$dims     = Tracker::table( Stats::TABLE_DIMS );
		$items    = Tracker::table( Stats::TABLE_ITEMS );

		echo '<div class="wrap bid-stats"><h1>' . esc_html__( 'Statistik', 'bid-affiliate' ) . '</h1>';
		echo '<style>.bid-stats__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin:16px 0}.bid-stats__card{background:#fff;border:1px solid #dcdcde;padding:12px 16px}.bid-stats__card h3{margin:.2em 0 .6em}.bid-stats .num{text-align:right;white-space:nowrap}.bid-stats .share{width:38%;white-space:nowrap}.bid-stats__bar{display:inline-block;height:8px;background:#2271b1;margin-right:6px;vertical-align:middle;max-width:70%}.bid-stats__kpi{display:flex;gap:16px;flex-wrap:wrap}.bid-stats__kpi div{background:#fff;border:1px solid #dcdcde;padding:10px 16px;min-width:150px}.bid-stats__kpi strong{display:block;font-size:22px;line-height:1.3}</style>';
		echo '<p>' . esc_html__( 'Nur Besucher mit Einwilligung „Statistik“, nur Tagessummen. Gezählt werden Aufrufe, keine Personen: Es gibt keine Kennung, also auch keine „Besucher“ oder „Sitzungen“. Angemeldete Nutzer und Programme zählen nicht.', 'bid-affiliate' ) . '</p>';

		echo '<p>';
		foreach ( self::RANGES as $option ) {
			/* translators: %d: Tage. */
			$label = sprintf( _n( '%d Tag', '%d Tage', $option, 'bid-affiliate' ), $option );
			echo $option === $range
				? '<strong>' . esc_html( $label ) . '</strong> '
				: '<a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&range=' . $option ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';

		// Kennzahlen.
		$views  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM %i WHERE day >= %s', $pages, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle, nur Admin.
		$box    = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(seen) AS seen, SUM(clicks) AS clicks FROM %i WHERE day >= %s AND item = ''", $items, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle, nur Admin.
		$seen   = is_array( $box ) ? (int) $box['seen'] : 0;
		$clicks = is_array( $box ) ? (int) $box['clicks'] : 0;
		$search = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(views) FROM %i WHERE day >= %s AND source = 'search'", $pages, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle, nur Admin.
		echo '<div class="bid-stats__kpi">';
		echo '<div>' . esc_html__( 'Seitenaufrufe', 'bid-affiliate' ) . '<strong>' . esc_html( number_format_i18n( $views ) ) . '</strong></div>';
		echo '<div>' . esc_html__( 'davon aus Suchmaschinen', 'bid-affiliate' ) . '<strong>' . esc_html( $views > 0 ? number_format_i18n( 100 * $search / $views, 1 ) . ' %' : '–' ) . '</strong></div>';
		echo '<div>' . esc_html__( 'Bereiche gesehen', 'bid-affiliate' ) . '<strong>' . esc_html( number_format_i18n( $seen ) ) . '</strong></div>';
		echo '<div>' . esc_html__( 'Klicks in Bereichen', 'bid-affiliate' ) . '<strong>' . esc_html( number_format_i18n( $clicks ) ) . '</strong></div>';
		echo '<div>' . esc_html__( 'Klickrate der Bereiche', 'bid-affiliate' ) . '<strong>' . esc_html( $seen > 0 ? number_format_i18n( 100 * $clicks / $seen, 1 ) . ' %' : '–' ) . '</strong></div>';
		echo '</div>';

		// Verlauf je Tag.
		$daily = self::rows( $wpdb->prepare( 'SELECT day, SUM(views) AS views FROM %i WHERE day >= %s GROUP BY day ORDER BY day DESC LIMIT 400', $pages, $since ) );
		$rows  = array();
		foreach ( $daily as $row ) {
			$rows[] = array( esc_html( mysql2date( 'D, j. M Y', (string) $row['day'] ) ), (int) $row['views'] );
		}
		echo '<div class="bid-stats__grid">';
		echo self::bars( __( 'Aufrufe je Tag', 'bid-affiliate' ), array_slice( $rows, 0, 31 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in bars() und oben escapt.

		// Herkunft.
		$rows = array();
		foreach ( self::rows( $wpdb->prepare( 'SELECT source, SUM(views) AS views FROM %i WHERE day >= %s GROUP BY source ORDER BY views DESC', $pages, $since ) ) as $row ) {
			$rows[] = array( esc_html( Stats::source_label( (string) $row['source'] ) ), (int) $row['views'] );
		}
		echo self::bars( __( 'Herkunft', 'bid-affiliate' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapt.

		// Geräte.
		$rows = array();
		foreach ( self::rows( $wpdb->prepare( 'SELECT device, SUM(views) AS views FROM %i WHERE day >= %s GROUP BY device ORDER BY views DESC', $pages, $since ) ) as $row ) {
			$rows[] = array( esc_html( Stats::class_label( (string) $row['device'] ) ), (int) $row['views'] );
		}
		echo self::bars( __( 'Geräteklasse (Fensterbreite)', 'bid-affiliate' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapt.

		$titles = array(
			'engine'          => __( 'Suchmaschinen', 'bid-affiliate' ),
			'ai'              => __( 'KI-Assistenten', 'bid-affiliate' ),
			'social'          => __( 'Soziale Netzwerke und Messenger', 'bid-affiliate' ),
			'referrer'        => __( 'Verweisende Websites (nur Domain)', 'bid-affiliate' ),
			'campaign_source' => __( 'Kampagnen: Quelle (utm_source)', 'bid-affiliate' ),
			'campaign'        => __( 'Kampagnen: Name (utm_campaign, Medium)', 'bid-affiliate' ),
			'screen'          => __( 'Bildschirmbreite', 'bid-affiliate' ),
		);
		foreach ( $titles as $dim => $title ) {
			$rows = array();
			foreach ( self::rows( $wpdb->prepare( 'SELECT value, SUM(hits) AS hits FROM %i WHERE day >= %s AND dim = %s GROUP BY value ORDER BY hits DESC LIMIT 25', $dims, $since, $dim ) ) as $row ) {
				$value  = (string) $row['value'];
				$rows[] = array( esc_html( 'screen' === $dim ? Stats::class_label( $value ) : $value ), (int) $row['hits'] );
			}
			echo self::bars( $title, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapt.
		}
		echo '</div>';

		// Seiten.
		echo '<h2>' . esc_html__( 'Seiten', 'bid-affiliate' ) . '</h2><table class="widefat striped" style="max-width:960px"><thead><tr><th>' . esc_html__( 'Seite', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'Aufrufe', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'aus Suchmaschinen', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'Handy', 'bid-affiliate' ) . '</th></tr></thead><tbody>';
		$top = self::rows( $wpdb->prepare( "SELECT page, SUM(views) AS views, SUM(CASE WHEN source = 'search' THEN views ELSE 0 END) AS search, SUM(CASE WHEN device = 'mobile' THEN views ELSE 0 END) AS mobile FROM %i WHERE day >= %s GROUP BY page ORDER BY views DESC LIMIT 40", $pages, $since ) );
		foreach ( $top as $row ) {
			$total = max( 1, (int) $row['views'] );
			echo '<tr><td>' . self::page_label( (string) $row['page'] ) . '</td><td class="num">' . esc_html( number_format_i18n( (int) $row['views'] ) ) . '</td><td class="num">' . esc_html( number_format_i18n( 100 * (int) $row['search'] / $total ) ) . ' %</td><td class="num">' . esc_html( number_format_i18n( 100 * (int) $row['mobile'] / $total ) ) . ' %</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_label escapt.
		}
		echo array() === $top ? '<tr><td colspan="4">' . esc_html__( 'Noch keine Daten.', 'bid-affiliate' ) . '</td></tr>' : '';
		echo '</tbody></table>';

		// Bereiche.
		echo '<h2>' . esc_html__( 'Bereiche (Klickrate je Box)', 'bid-affiliate' ) . '</h2><p class="description">' . esc_html__( 'Gesehen = mindestens zur Hälfte im Bild, einmal je Seitenaufruf. Klicks = Klicks auf Links im Bereich.', 'bid-affiliate' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:960px"><thead><tr><th>' . esc_html__( 'Seitenart / Bereich', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'gesehen', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'Klicks', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'Klickrate', 'bid-affiliate' ) . '</th></tr></thead><tbody>';
		$boxes = self::rows( $wpdb->prepare( "SELECT box, SUM(seen) AS seen, SUM(clicks) AS clicks FROM %i WHERE day >= %s AND item = '' GROUP BY box ORDER BY seen DESC LIMIT 60", $items, $since ) );
		foreach ( $boxes as $row ) {
			$s = (int) $row['seen'];
			$c = (int) $row['clicks'];
			echo '<tr><td><code>' . esc_html( (string) $row['box'] ) . '</code></td><td class="num">' . esc_html( number_format_i18n( $s ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $c ) ) . '</td><td class="num">' . esc_html( $s > 0 ? number_format_i18n( 100 * $c / $s, 1 ) . ' %' : '–' ) . '</td></tr>';
		}
		echo array() === $boxes ? '<tr><td colspan="4">' . esc_html__( 'Noch keine Daten.', 'bid-affiliate' ) . '</td></tr>' : '';
		echo '</tbody></table>';

		// Einträge mit Beliebtheitswert.
		$mean = Tracker::mean( $settings );
		echo '<h2>' . esc_html__( 'Meistgeklickte Einträge', 'bid-affiliate' ) . '</h2><p class="description">';
		/* translators: 1: Halbwertszeit in Tagen, 2: Durchschnitt in Prozent. */
		echo esc_html( sprintf( __( 'Wert für die Sortierung = geglättete Klickrate mit Halbwertszeit %1$d Tage. Durchschnitt aller Einträge: %2$s %%.', 'bid-affiliate' ), $settings['half_life'], number_format_i18n( 100 * $mean, 2 ) ) );
		echo '</p><table class="widefat striped" style="max-width:960px"><thead><tr><th>' . esc_html__( 'Eintrag', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'gesehen', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'Klicks', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'Klickrate', 'bid-affiliate' ) . '</th><th class="num">' . esc_html__( 'Wert', 'bid-affiliate' ) . '</th></tr></thead><tbody>';
		$top     = self::rows( $wpdb->prepare( "SELECT item, SUM(seen) AS seen, SUM(clicks) AS clicks FROM %i WHERE day >= %s AND item <> '' GROUP BY item ORDER BY clicks DESC, seen DESC LIMIT 40", $items, $since ) );
		$keys    = array_map( static fn( array $row ): string => (string) $row['item'], $top );
		$decayed = array() !== $keys ? Tracker::decayed( $keys, $settings ) : array();
		foreach ( $top as $row ) {
			$s     = (int) $row['seen'];
			$c     = (int) $row['clicks'];
			$d     = $decayed[ (string) $row['item'] ] ?? array(
				'seen'   => 0.0,
				'clicks' => 0.0,
			);
			$score = Popularity::score( $d['seen'], $d['clicks'], $mean, $settings['prior'] );
			echo '<tr><td>' . self::item_label( (string) $row['item'] ) . '</td><td class="num">' . esc_html( number_format_i18n( $s ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $c ) ) . '</td><td class="num">' . esc_html( $s > 0 ? number_format_i18n( 100 * $c / $s, 1 ) . ' %' : '–' ) . '</td><td class="num">' . esc_html( number_format_i18n( 100 * $score, 2 ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- item_label escapt.
		}
		echo array() === $top ? '<tr><td colspan="5">' . esc_html__( 'Noch keine Daten.', 'bid-affiliate' ) . '</td></tr>' : '';
		echo '</tbody></table>';

		self::render_settings( $settings );
		echo '</div>';
	}

	/**
	 * Formular für Statistik und Sortierung.
	 *
	 * @param array{enabled: bool, view_cap: int, sort: bool, contexts: list<string>, half_life: int, window: int, prior: int, min_item: int, min_total: int, explore_every: int} $settings Einstellungen.
	 */
	private static function render_settings( array $settings ): void {
		$number = static function ( string $name, int $value, string $label, string $help, int $min = 0 ): void {
			echo '<tr><th scope="row"><label for="bid-stats-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" class="small-text" min="' . esc_attr( (string) $min ) . '" id="bid-stats-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" /><p class="description">' . esc_html( $help ) . '</p></td></tr>';
		};
		echo '<h2 id="einstellungen">' . esc_html__( 'Einstellungen', 'bid-affiliate' ) . '</h2>';
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Gespeichert.', 'bid-affiliate' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><table class="form-table">';
		echo '<tr><th scope="row">' . esc_html__( 'Statistik', 'bid-affiliate' ) . '</th><td><label><input type="checkbox" name="enabled" value="1" ' . checked( $settings['enabled'], true, false ) . ' /> ' . esc_html__( 'Aufrufe, Herkunft, Geräteklassen und Bereiche zählen (nur nach Einwilligung „Statistik“)', 'bid-affiliate' ) . '</label></td></tr>';
		$number( 'view_cap', $settings['view_cap'], __( 'Höchstwert je Zeile und Tag', 'bid-affiliate' ), __( 'Schutz vor künstlich hochgetriebenen Zahlen.', 'bid-affiliate' ), 1 );

		echo '<tr><th scope="row">' . esc_html__( 'Sortierung nach Beliebtheit', 'bid-affiliate' ) . '</th><td><label><input type="checkbox" name="sort" value="1" ' . checked( $settings['sort'], true, false ) . ' /> ' . esc_html__( 'Listen ordnen sich selbst nach Klicks', 'bid-affiliate' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Aus: überall die redaktionelle Reihenfolge (neueste zuerst bzw. wie eingestellt). Es erscheint nie ein Begriff wie „beliebt“ oder „Bestseller“, nur die Reihenfolge ändert sich.', 'bid-affiliate' ) . '</p>';
		foreach ( Stats::contexts() as $key => $label ) {
			echo '<label style="display:block;margin-top:4px"><input type="checkbox" name="contexts[]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $settings['contexts'], true ), true, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		echo '</td></tr>';
		$number( 'half_life', $settings['half_life'], __( 'Halbwertszeit (Tage)', 'bid-affiliate' ), __( 'Nach so vielen Tagen zählt ein Klick nur noch halb. Kleiner = reagiert schneller auf Neues.', 'bid-affiliate' ), 1 );
		$number( 'window', $settings['window'], __( 'Zeitraum (Tage)', 'bid-affiliate' ), __( 'Ältere Tage zählen für die Sortierung gar nicht.', 'bid-affiliate' ), 7 );
		$number( 'min_total', $settings['min_total'], __( 'Mindestdatenmenge je Liste (Sichtungen)', 'bid-affiliate' ), __( 'Darunter bleibt die redaktionelle Reihenfolge.', 'bid-affiliate' ) );
		$number( 'prior', $settings['prior'], __( 'Startvertrauen (Sichtungen)', 'bid-affiliate' ), __( 'So viele Sichtungen lang gilt ein Eintrag als durchschnittlich. Größer = ruhiger, kleiner = schneller.', 'bid-affiliate' ), 1 );
		$number( 'min_item', $settings['min_item'], __( 'Neu bis (Sichtungen)', 'bid-affiliate' ), __( 'Einträge mit weniger Sichtungen gelten als neu und bekommen Plätze für Neues.', 'bid-affiliate' ), 1 );
		$number( 'explore_every', $settings['explore_every'], __( 'Platz für Neues: jeder n-te Platz', 'bid-affiliate' ), __( 'Zum Beispiel 4: Platz 4, 8, 12 … geht an einen neuen Eintrag. 0 = aus.', 'bid-affiliate' ) );
		echo '</table>';
		submit_button( __( 'Speichern', 'bid-affiliate' ) );
		echo '</form>';
	}

	/**
	 * Einstellungen speichern.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-affiliate' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$raw = array(
			'enabled'  => ! empty( $_POST['enabled'] ),
			'sort'     => ! empty( $_POST['sort'] ),
			'contexts' => isset( $_POST['contexts'] ) && is_array( $_POST['contexts'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['contexts'] ) ) : array(),
		);
		foreach ( array( 'view_cap', 'half_life', 'window', 'min_total', 'prior', 'min_item', 'explore_every' ) as $key ) {
			$raw[ $key ] = isset( $_POST[ $key ] ) ? absint( $_POST[ $key ] ) : 0;
		}
		update_option( Stats::OPTION, Stats::settings( $raw ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&updated=1#einstellungen' ) );
		exit;
	}
}
