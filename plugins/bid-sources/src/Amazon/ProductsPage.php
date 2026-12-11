<?php
/**
 * BrauchIchDoch → Produkte: Amazon durchsuchen, Produkte in Beiträge und Regale übernehmen.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use WP_Term;

/**
 * Verwaltung der Amazon-Produkte. Zeigt nie Preise (ADR-0003).
 *
 * Suche: bis zu zehn Treffer je Anfrage, Treffer landen im Zwischenspeicher (höchstens 24 Stunden).
 * Regale: je Kategorie feste Produkte und Suchbegriffe für die tägliche automatische Suche.
 */
final class ProductsPage {

	public const SLUG = 'bid-produkte';
	public const CAP  = 'manage_categories';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 30 );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		foreach ( array( 'search', 'pin', 'remove', 'keywords', 'fill', 'test', 'extras', 'formats', 'claims', 'textlinks', 'budget' ) as $action ) {
			add_action( 'admin_post_bid_products_' . $action, array( self::class, 'handle_' . $action ) );
		}
	}

	/**
	 * Zustand für den Hinweis oben im Admin (ohne WordPress testbar): rot bei gesperrtem Zugang, gelb bei Drosselung.
	 *
	 * @param array{kind: string, streak: int, until: int, creds: string} $backoff Störungszustand.
	 * @param bool                                                        $active  Pause läuft gerade.
	 * @param bool                                                        $slow    Heute langsamer nach Drosselung.
	 * @return string error, warning oder leer.
	 */
	public static function notice_level( array $backoff, bool $active, bool $slow ): string {
		if ( $active && Backoff::AUTH === $backoff['kind'] ) {
			return 'error';
		}
		if ( ( $active && Backoff::THROTTLE === $backoff['kind'] ) || $slow ) {
			return 'warning';
		}
		return '';
	}

	/**
	 * Roter Hinweis bei gesperrtem Zugang, gelber bei Drosselung, auf allen Admin-Seiten für die Redaktion.
	 */
	public static function notices(): void {
		if ( ! current_user_can( self::CAP ) || ! Credentials::configured() ) {
			return;
		}
		$backoff = Backoff::current();
		$active  = Backoff::paused();
		$level   = self::notice_level( $backoff, $active, Pace::slow() );
		if ( '' === $level ) {
			return;
		}
		/* translators: %s: Datum und Uhrzeit. */
		$until = $active ? ' ' . sprintf( __( 'Nächster Versuch: %s.', 'bid-sources' ), wp_date( 'd.m.Y H:i', $backoff['until'] ) ) : '';
		if ( 'error' === $level ) {
			$text = __( 'Amazon lehnt den Zugang gerade ab. Die Seite fragt vorerst nicht weiter und versucht es später von selbst. Bitte Zugangsdaten und Freischaltung im PartnerNet prüfen.', 'bid-sources' );
		} elseif ( $active ) {
			$text = __( 'Amazon bremst gerade (Drosselung). Die Seite macht eine Pause und fragt danach bis Tagesende nur halb so schnell.', 'bid-sources' );
		} else {
			$text = __( 'Amazon hat heute gebremst. Die Seite fragt bis Mitternacht (UTC) nur halb so schnell.', 'bid-sources' );
		}
		printf(
			'<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s%4$s <a href="%5$s">%6$s</a></p></div>',
			esc_attr( $level ),
			esc_html__( 'Amazon:', 'bid-sources' ),
			esc_html( $text ),
			esc_html( (string) $until ),
			esc_url( self::url() ),
			esc_html__( 'Abruf-Übersicht', 'bid-sources' )
		);
	}

	/**
	 * Tagesbudget dieser Seite speichern.
	 */
	public static function handle_budget(): void {
		self::guard( 'budget' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$budget = Pace::clean_budget( isset( $_POST['bid_site_budget'] ) ? absint( wp_unslash( $_POST['bid_site_budget'] ) ) : Pace::DEFAULT_SITE_BUDGET );
		update_option( Pace::SITE_BUDGET_OPTION, $budget, false );
		self::back(
			0 === $budget
				? __( 'Gespeichert: keine eigene Grenze, es gilt nur das Tageskontingent des Amazon-Zugangs.', 'bid-sources' )
				/* translators: %d: Anfragen je Tag. */
				: sprintf( __( 'Gespeichert: höchstens %d Amazon-Anfragen am Tag für diese Seite.', 'bid-sources' ), $budget ),
			true,
			array()
		);
	}

	/**
	 * Menüeintrag.
	 */
	public static function menu(): void {
		add_submenu_page( 'bid', __( 'Produkte', 'bid-sources' ), __( 'Produkte', 'bid-sources' ), self::CAP, self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param array<string, string|int> $args Parameter.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Schlüssel für Zwischenwerte des angemeldeten Nutzers.
	 *
	 * @param string $name Name.
	 */
	private static function user_key( string $name ): string {
		return 'bid_products_' . $name . '_' . get_current_user_id();
	}

	/**
	 * Rechte und Nonce prüfen.
	 *
	 * @param string $action Aktion.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-sources' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bid_products_' . $action );
	}

	/**
	 * Meldung merken und zurück zur Seite.
	 *
	 * @param string                    $message Meldung.
	 * @param bool                      $ok      Erfolg.
	 * @param array<string, string|int> $args    Parameter.
	 */
	private static function back( string $message, bool $ok, array $args = array() ): void {
		set_transient(
			self::user_key( 'notice' ),
			array(
				'ok'      => $ok,
				'message' => $message,
			),
			120
		);
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Kategorie aus der Anfrage.
	 *
	 * @param int $value Eingabe.
	 */
	private static function term_from( int $value ): int {
		$term = $value > 0 ? get_term( $value, Shelf::TAXONOMY ) : null;
		return $term instanceof WP_Term ? $term->term_id : 0;
	}

	/**
	 * Suche ausführen.
	 */
	public static function handle_search(): void {
		self::guard( 'search' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$keywords = Shelf::clean_keywords( sanitize_text_field( wp_unslash( $_POST['bid_keywords'] ?? '' ) ) );
		$term_id  = self::term_from( absint( wp_unslash( $_POST['bid_term'] ?? 0 ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$args = array( 'term' => $term_id );
		if ( '' === $keywords ) {
			self::back( __( 'Bitte einen Suchbegriff eingeben.', 'bid-sources' ), false, $args );
		}
		$result = Client::search_items(
			array(
				'keywords' => $keywords,
				'count'    => Request::MAX_ITEMS,
			)
		);
		if ( ! $result['ok'] ) {
			self::back( $result['message'], false, $args );
		}
		$asins = array();
		foreach ( $result['items'] as $item ) {
			Store::save( $item );
			$asins[] = (string) $item['asin'];
		}
		set_transient(
			self::user_key( 'results' ),
			array(
				'keywords' => $keywords,
				'asins'    => $asins,
			),
			HOUR_IN_SECONDS
		);
		/* translators: %d: Anzahl Treffer. */
		self::back( sprintf( _n( '%d Treffer.', '%d Treffer.', count( $asins ), 'bid-sources' ), count( $asins ) ), true, $args );
	}

	/**
	 * Produkt fest ins Regal legen.
	 */
	public static function handle_pin(): void {
		self::guard( 'pin' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$term_id = self::term_from( absint( wp_unslash( $_POST['bid_term'] ?? 0 ) ) );
		$asin    = Parser::asin( sanitize_text_field( wp_unslash( $_POST['bid_asin'] ?? '' ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $term_id <= 0 || ! Shelf::pin( $term_id, $asin ) ) {
			self::back( __( 'Bitte eine Kategorie wählen.', 'bid-sources' ), false, array( 'term' => $term_id ) );
		}
		self::back( __( 'Produkt liegt jetzt im Regal.', 'bid-sources' ), true, array( 'term' => $term_id ) );
	}

	/**
	 * Produkt aus dem Regal nehmen.
	 */
	public static function handle_remove(): void {
		self::guard( 'remove' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$term_id = self::term_from( absint( wp_unslash( $_POST['bid_term'] ?? 0 ) ) );
		$asin    = Parser::asin( sanitize_text_field( wp_unslash( $_POST['bid_asin'] ?? '' ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $term_id > 0 && '' !== $asin ) {
			Shelf::remove( $term_id, $asin );
		}
		self::back( __( 'Produkt aus dem Regal genommen.', 'bid-sources' ), true, array( 'term' => $term_id ) );
	}

	/**
	 * Suchbegriffe speichern und das Regal gleich füllen.
	 */
	public static function handle_keywords(): void {
		self::guard( 'keywords' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$term_id  = self::term_from( absint( wp_unslash( $_POST['bid_term'] ?? 0 ) ) );
		$keywords = Shelf::clean_keywords( sanitize_text_field( wp_unslash( $_POST['bid_keywords'] ?? '' ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $term_id <= 0 ) {
			self::back( __( 'Bitte eine Kategorie wählen.', 'bid-sources' ), false );
		}
		$args = array( 'term' => $term_id );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		update_term_meta( $term_id, Shelf::META_INDEX, Shelf::clean_index( sanitize_text_field( wp_unslash( $_POST['bid_index'] ?? 'All' ) ) ) );
		$order = sanitize_key( wp_unslash( $_POST['bid_order'] ?? '' ) );
		update_term_meta( $term_id, Shelf::META_ORDER, in_array( $order, array( Shelf::ORDER_MATCH ), true ) ? Shelf::ORDER_MATCH : Shelf::ORDER_RANK );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $keywords ) {
			delete_term_meta( $term_id, Shelf::META_KEYWORDS );
			delete_term_meta( $term_id, Shelf::META_AUTO );
			self::back( __( 'Automatische Suche ausgeschaltet. Feste Produkte bleiben.', 'bid-sources' ), true, $args );
		}
		update_term_meta( $term_id, Shelf::META_KEYWORDS, $keywords );
		$result = Shelf::fill( $term_id );
		if ( ! $result['ok'] ) {
			/* translators: %s: Fehlermeldung. */
			self::back( sprintf( __( 'Suchbegriffe gespeichert, aber die Suche hat nicht geklappt: %s', 'bid-sources' ), $result['message'] ), false, $args );
		}
		/* translators: %d: Anzahl Produkte. */
		self::back( sprintf( __( 'Suchbegriffe gespeichert, %d Produkte gefunden. Die Suche läuft ab jetzt täglich.', 'bid-sources' ), $result['count'] ), true, $args );
	}

	/**
	 * Kategorien, gruppiert nach Produktwelt.
	 *
	 * @return list<array{world: string, terms: list<WP_Term>}>
	 */
	private static function grouped_terms(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => Shelf::TAXONOMY,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$by_id = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term instanceof WP_Term ) {
				$by_id[ $term->term_id ] = $term;
			}
		}
		$groups = array();
		if ( function_exists( 'bid_catalog_worlds' ) && function_exists( 'bid_catalog_categories' ) ) {
			foreach ( bid_catalog_worlds( false ) as $world ) {
				$list = array();
				foreach ( bid_catalog_categories( (int) $world['id'] ) as $category ) {
					if ( isset( $by_id[ (int) $category['id'] ] ) ) {
						$list[] = $by_id[ (int) $category['id'] ];
						unset( $by_id[ (int) $category['id'] ] );
					}
				}
				if ( array() !== $list ) {
					$groups[] = array(
						'world' => (string) $world['title'],
						'terms' => $list,
					);
				}
			}
		}
		if ( array() !== $by_id ) {
			$groups[] = array(
				'world' => __( 'Ohne Produktwelt', 'bid-sources' ),
				'terms' => array_values( $by_id ),
			);
		}
		return $groups;
	}

	/**
	 * Auswahlliste der Kategorien.
	 *
	 * @param list<array{world: string, terms: list<WP_Term>}> $groups   Gruppen.
	 * @param int                                              $selected Gewählt.
	 * @param string                                           $name     Feldname.
	 */
	private static function select( array $groups, int $selected, string $name = 'bid_term' ): string {
		$html = '<select name="' . esc_attr( $name ) . '"><option value="0">' . esc_html__( 'Kategorie wählen', 'bid-sources' ) . '</option>';
		foreach ( $groups as $group ) {
			$html .= '<optgroup label="' . esc_attr( $group['world'] ) . '">';
			foreach ( $group['terms'] as $term ) {
				$html .= '<option value="' . esc_attr( (string) $term->term_id ) . '"' . selected( $selected, $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
			}
			$html .= '</optgroup>';
		}
		return $html . '</select>';
	}

	/**
	 * Formularanfang für admin-post.php.
	 *
	 * @param string $action Aktion.
	 */
	private static function form( string $action ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bid-products__form">'
			. '<input type="hidden" name="action" value="' . esc_attr( 'bid_products_' . $action ) . '" />'
			. wp_nonce_field( 'bid_products_' . $action, '_wpnonce', true, false );
	}

	/**
	 * Bild, Titel, Marke und ASIN eines Produkts (Admin, ohne Preis).
	 *
	 * @param array<string, mixed> $row Zeile.
	 */
	private static function product_cell( array $row ): string {
		$image = Parser::https_url( $row['image_url'] ?? '' );
		$url   = Parser::https_url( $row['detail_url'] ?? '' );
		$html  = '<div class="bid-products__item">';
		$html .= '' !== $image ? '<img src="' . esc_url( $image ) . '" alt="" width="72" height="72" loading="lazy" />' : '<span class="bid-products__noimg"></span>';
		$html .= '<div><strong>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</strong><br />';
		$html .= '<span class="description">' . esc_html( trim( (string) ( $row['brand'] ?? '' ) . ' · ' . (string) ( $row['asin'] ?? '' ), ' ·' ) ) . '</span>';
		$html .= '' !== $url ? ' · <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'bei Amazon ansehen', 'bid-sources' ) . '</a>' : '';
		return $html . '</div></div>';
	}

	/**
	 * Seite ausgeben.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		$term_id = self::term_from( absint( wp_unslash( $_GET['term'] ?? 0 ) ) );
		$groups  = self::grouped_terms();
		$notice  = get_transient( self::user_key( 'notice' ) );
		delete_transient( self::user_key( 'notice' ) );
		$results = get_transient( self::user_key( 'results' ) );
		$results = is_array( $results ) ? $results : array(
			'keywords' => '',
			'asins'    => array(),
		);

		echo '<div class="wrap bid-products"><h1>' . esc_html__( 'Produkte', 'bid-sources' ) . '</h1>';
		self::styles();
		if ( is_array( $notice ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', ! empty( $notice['ok'] ) ? 'success' : 'error', esc_html( (string) $notice['message'] ) );
		}
		self::render_status();

		echo '<h2>' . esc_html__( '1. Produkt suchen', 'bid-sources' ) . '</h2>';
		echo '<p>' . esc_html__( 'Suche bei Amazon nach Begriffen, wie du sie auch bei Amazon eingeben würdest. Jede Suche kostet eine Anfrage aus dem Tageskontingent. Preise zeigen wir nie.', 'bid-sources' ) . '</p>';
		echo self::form( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		echo '<input type="hidden" name="bid_term" value="' . esc_attr( (string) $term_id ) . '" />';
		echo '<input type="search" name="bid_keywords" class="regular-text" value="' . esc_attr( (string) $results['keywords'] ) . '" placeholder="' . esc_attr__( 'z. B. Merinosocken Damen', 'bid-sources' ) . '" /> ';
		submit_button( __( 'Bei Amazon suchen', 'bid-sources' ), 'primary', 'submit', false );
		echo '</form>';
		self::render_results( Shelf::asin_list( $results['asins'] ?? array() ), $groups, $term_id );

		echo '<h2 id="regale">' . esc_html__( '2. Regale je Kategorie', 'bid-sources' ) . '</h2>';
		echo '<p>' . esc_html__( 'Jede Kategorie kann ein Regal haben. Es erscheint auf der Kategorieseite und unter jedem Beitrag der Kategorie, der keine eigenen Suchbegriffe hat (Kasten „Amazon-Produkte zu diesem Beitrag“ im Editor). Feste Produkte stehen vorn, danach die Treffer der automatischen Suche, die täglich neu läuft.', 'bid-sources' ) . '</p>';
		self::render_fill();
		if ( $term_id > 0 ) {
			self::render_shelf( $term_id );
		}
		self::render_overview( $groups, $term_id );
		self::render_extras();
		self::render_formats();
		self::render_claims();
		self::render_textlinks();
		echo '</div>';
	}

	/**
	 * Weitere Regale an- und abschalten.
	 */
	private static function render_extras(): void {
		$on = Extras::enabled();
		echo '<h2 id="weitere-regale">' . esc_html__( '3. Weitere Regale unter dem Hauptregal', 'bid-sources' ) . '</h2>';
		echo '<p>' . esc_html__( '„Bei Amazon häufig gekauft“ ist eine Top-10-Liste nach Amazon-Verkaufsrang: auf Kategorie- und Weltseiten ganz oben, in Beiträgen nach dem eigenen Regal. „Neu bei Amazon“ und „Bei Amazon gut bewertet“ zeigen je 4 Produkte unter „Passende Produkte“. In Beiträgen steht vor der dritten Zwischenüberschrift eine kleine Box mit 3 Produkten. Ein Regal erscheint nur, wenn Amazon genug Produkte liefert, und nie doppelt. Gesucht wird im Hintergrund für bis zu 12 Kategorien je Lauf; sind noch Kategorien offen, folgt der nächste Lauf nach 2 Minuten. Speichern startet einen neuen Lauf. „Neu“ und „gut bewertet“ brauchen eine Amazon-Suchkategorie. Angebote, Preisgruppen und eine offizielle Bestsellerliste liefert die Schnittstelle nicht, darum heißt die Liste nie „Bestseller“, und Amazon-Preise zeigen wir nie.', 'bid-sources' ) . '</p>';
		echo self::form( 'extras' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		foreach ( Extras::kinds() as $kind => $conf ) {
			printf(
				'<p><label><input type="checkbox" name="bid_extras[]" value="%1$s" %2$s /> %3$s</label></p>',
				esc_attr( $kind ),
				checked( in_array( $kind, $on, true ), true, false ),
				esc_html( 'haeufig' === $kind ? Extras::top_title( Extras::TOP ) : $conf['label'] )
			);
		}
		printf(
			'<p><label><input type="checkbox" name="bid_inline" value="1" %1$s /> %2$s</label></p>',
			checked( Extras::inline_enabled(), true, false ),
			esc_html__( 'Kleine Box mit 3 Produkten mitten im Beitrag', 'bid-sources' )
		);
		printf(
			'<p><label><input type="checkbox" name="bid_focus" value="1" %1$s /> %2$s</label></p>',
			checked( Focus::enabled(), true, false ),
			esc_html__( 'Ein Regal je Beitrag: nur die genaueste Quelle (erst „Dies oder das?“, dann das eigene Regal, sonst „Passende Produkte“ der Kategorie). Ohne Haken zusätzlich kleine Box, Box unter dem Text und Top-Liste der Kategorie.', 'bid-sources' )
		);
		submit_button( __( 'Speichern und jetzt füllen', 'bid-sources' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Vergleichsformate an- und abschalten.
	 */
	private static function render_formats(): void {
		echo '<h2 id="vergleiche">' . esc_html__( '4. Vergleiche', 'bid-sources' ) . '</h2>';
		echo '<p>' . esc_html__( 'Die Schnittstelle hat keine fertige Vergleichsfunktion. Diese Formate bauen darauf auf, zeigen nur Angaben, die Amazon wirklich liefert, und lassen leere Felder weg. Nie Preise, nie Sterne, nie ein Sieger. Den Steckbrief-Vergleich setzt du mit [bid_amazon_vergleich asins="ASIN1,ASIN2,ASIN3"] in einen Beitrag (ASINs per „Kopieren“ aus der Suche oben). „Dies oder das?“ pflegst du im Editor im Kasten „Regale je Seite“.', 'bid-sources' ) . '</p>';
		echo self::form( 'formats' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		$on = Formats::from( get_option( Formats::OPTION, null ) );
		foreach ( Formats::all() as $key => $label ) {
			printf(
				'<p><label><input type="checkbox" name="bid_formats[]" value="%1$s" %2$s /> %3$s</label></p>',
				esc_attr( $key ),
				checked( in_array( $key, $on, true ), true, false ),
				esc_html( $label )
			);
		}
		submit_button( __( 'Speichern', 'bid-sources' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Begriffe für Werbeversprechen pflegen.
	 */
	private static function render_claims(): void {
		echo '<h2 id="werbeversprechen">' . esc_html__( '5. Werbeversprechen ausblenden', 'bid-sources' ) . '</h2>';
		echo '<p>' . esc_html__( 'Amazon-Produkte, deren Titel oder Merkmale einen dieser Begriffe enthalten, erscheinen nirgends auf der Seite. So entsteht kein Eindruck eines Tests oder einer Rangliste, die es bei uns nicht gab. Ein Begriff je Zeile, Groß- und Kleinschreibung egal. „Nr. 1“ findet auch „Nr.1“, aber nicht „Nr. 10“. Leeres Feld speichern stellt die Standardliste wieder her.', 'bid-sources' ) . '</p>';
		echo self::form( 'claims' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		printf( '<p><textarea name="bid_claim_terms" rows="10" cols="40" class="large-text code">%s</textarea></p>', esc_textarea( implode( "\n", Claims::terms() ) ) );
		submit_button( __( 'Speichern', 'bid-sources' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Textlinks im Beitrag einstellen (ADR-0017).
	 */
	private static function render_textlinks(): void {
		$conf = TextLinkOutput::settings();
		echo '<h2 id="textlinks">' . esc_html__( '6. Textlinks im Beitrag', 'bid-sources' ) . '</h2>';
		echo '<p>' . esc_html__( 'Bis zu 3 Wörter im Fließtext eines Beitrags werden zu einem Link auf die Amazon-Suche, mit deinem Partner-Tag und einem Sternchen (*) als Werbekennzeichnung. Das braucht keine Amazon-Anfrage und funktioniert darum auch, wenn die Schnittstelle drosselt oder ausfällt. Die Wörter kommen aus den Suchbegriffen des Beitrags, seiner Kategorie und der anderen Beiträge derselben Welt. Verlinkt werden nur Hauptwörter in Absätzen und Listen, nie in Überschriften, Fragen, Tabellen oder Boxen, höchstens ein Link je Absatz. Je Beitrag abschaltbar oder mit festen Begriffen im Kasten „Amazon-Textlinks“ im Editor.', 'bid-sources' ) . '</p>';
		if ( '' === Credentials::get( Credentials::TAG ) ) {
			echo '<p><strong>' . esc_html__( 'Es fehlt BID_AMAZON_PARTNER_TAG in wp-config.php. Ohne Partner-Tag erscheinen keine Textlinks.', 'bid-sources' ) . '</strong></p>';
		}
		echo self::form( 'textlinks' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		printf(
			'<p><label><input type="checkbox" name="bid_tl_enabled" value="1" %1$s /> %2$s</label></p>',
			checked( $conf['enabled'], true, false ),
			esc_html__( 'Textlinks einschalten', 'bid-sources' )
		);
		echo '<p><label>' . esc_html__( 'Höchstens je Beitrag', 'bid-sources' ) . ' <select name="bid_tl_max">';
		for ( $i = 1; $i <= TextLinks::MAX_LINKS; $i++ ) {
			printf( '<option value="%1$d" %2$s>%1$d</option>', (int) $i, selected( $conf['max'], $i, false ) );
		}
		echo '</select></label></p>';
		echo '<p><label for="bid-tl-exclude">' . esc_html__( 'Nie verlinken (Wörter, mit Komma getrennt)', 'bid-sources' ) . '</label><br />';
		echo '<textarea id="bid-tl-exclude" name="bid_tl_exclude" rows="2" class="large-text">' . esc_textarea( implode( ', ', $conf['exclude'] ) ) . '</textarea></p>';
		$formats = taxonomy_exists( 'bid_format' ) ? get_terms(
			array(
				'taxonomy'   => 'bid_format',
				'hide_empty' => false,
			)
		) : array();
		if ( is_array( $formats ) && array() !== $formats ) {
			echo '<p>' . esc_html__( 'Formate ohne Textlinks:', 'bid-sources' ) . '</p>';
			foreach ( $formats as $format ) {
				if ( $format instanceof WP_Term ) {
					printf(
						'<label style="margin-right:1em"><input type="checkbox" name="bid_tl_formats[]" value="%1$s" %2$s /> %3$s</label>',
						esc_attr( $format->slug ),
						checked( in_array( $format->slug, $conf['formats'], true ), true, false ),
						esc_html( $format->name )
					);
				}
			}
		}
		submit_button( __( 'Speichern', 'bid-sources' ), 'secondary', 'submit', true );
		echo '</form>';
	}

	/**
	 * Begriffe für Werbeversprechen speichern.
	 */
	public static function handle_claims(): void {
		self::guard( 'claims' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$raw   = sanitize_textarea_field( wp_unslash( (string) ( $_POST['bid_claim_terms'] ?? '' ) ) );
		$terms = Claims::from( $raw );
		if ( array() === $terms ) {
			delete_option( Claims::OPTION );
		} else {
			update_option( Claims::OPTION, $terms, false );
		}
		Shelf::changed();
		self::back( __( 'Gespeichert. Betroffene Produkte verschwinden sofort von allen Seiten.', 'bid-sources' ), true, array() );
	}

	/**
	 * Textlinks speichern.
	 */
	public static function handle_textlinks(): void {
		self::guard( 'textlinks' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$conf = array(
			'enabled' => isset( $_POST['bid_tl_enabled'] ),
			'max'     => absint( wp_unslash( $_POST['bid_tl_max'] ?? TextLinks::MAX_LINKS ) ),
			'exclude' => TextLinks::parse_exclude( sanitize_textarea_field( wp_unslash( $_POST['bid_tl_exclude'] ?? '' ) ) ),
			'formats' => isset( $_POST['bid_tl_formats'] ) ? array_values( array_map( 'sanitize_key', (array) wp_unslash( $_POST['bid_tl_formats'] ) ) ) : array(),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		update_option( TextLinks::OPTION, TextLinks::settings( $conf ), false );
		Shelf::changed();
		self::back( __( 'Gespeichert.', 'bid-sources' ), true, array() );
	}

	/**
	 * Vergleichsformate speichern.
	 */
	public static function handle_formats(): void {
		self::guard( 'formats' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$raw = isset( $_POST['bid_formats'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['bid_formats'] ) ) : array();
		update_option( Formats::OPTION, Formats::from( $raw ), false );
		Shelf::changed();
		self::back( __( 'Gespeichert.', 'bid-sources' ), true, array() );
	}

	/**
	 * Weitere Regale speichern.
	 */
	public static function handle_extras(): void {
		self::guard( 'extras' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$raw    = isset( $_POST['bid_extras'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['bid_extras'] ) ) : array();
		$inline = isset( $_POST['bid_inline'] ) ? '1' : '0';
		$focus  = isset( $_POST['bid_focus'] ) ? '1' : '0';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		update_option( Extras::OPTION, Extras::enabled_from( $raw ), false );
		update_option( Extras::OPTION_INL, $inline, false );
		update_option( Focus::OPTION, $focus, false );
		// Alle Regale gleich neu füllen (Läufe im Abstand von zwei Minuten, bis alle Kategorien durch sind).
		delete_metadata( 'term', 0, Extras::META_FILLED, '', true );
		Extras::soon( 5 );
		self::back( __( 'Gespeichert. Die Regale werden jetzt im Hintergrund gefüllt, nach etwa 10 bis 20 Minuten sind alle Kategorien durch.', 'bid-sources' ), true, array() );
	}

	/**
	 * Nächster geplanter Amazon-Lauf (0 = keiner).
	 */
	private static function next_run(): int {
		$next = 0;
		foreach ( array( Demand::QUEUE_HOOK, Shelf::HOOK, Extras::HOOK, Extras::HOOK_SOON, Refresher::HOOK, DefaultKeywords::HOOK_FIRST ) as $hook ) {
			$time = (int) wp_next_scheduled( $hook );
			if ( $time > 0 && ( 0 === $next || $time < $next ) ) {
				$next = $time;
			}
		}
		return $next;
	}

	/**
	 * Zeile „Tempo“: normal, langsam nach Drosselung oder zügiges Laden.
	 *
	 * @param int $burst Ende des zügigen Ladens (0 = aus).
	 */
	private static function tempo_text( int $burst ): string {
		$text = Pace::slow()
			/* translators: %d: Drosselungen heute. */
			? sprintf( __( 'langsam bis Mitternacht (UTC): 4 s Abstand, %d Drosselungen heute', 'bid-sources' ), Pace::throttles_today() )
			: __( 'normal: 1,1 s Abstand', 'bid-sources' );
		if ( $burst > 0 ) {
			/* translators: %s: Uhrzeit. */
			$text .= ' · ' . sprintf( __( 'zügiges Laden bis %s', 'bid-sources' ), wp_date( 'H:i', $burst ) );
		}
		return $text;
	}

	/**
	 * Zeile „Letzter Hintergrundlauf“.
	 *
	 * @param array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string, warning: string} $run    Lauf.
	 * @param string                                                                                                                                              $status Zustand.
	 */
	private static function run_text( array $run, string $status ): string {
		if ( $run['started'] <= 0 ) {
			return __( 'noch keiner protokolliert', 'bid-sources' );
		}
		if ( 'running' === $status ) {
			/* translators: 1: Startzeit, 2: Name des Laufs, 3: Anfragen. */
			return sprintf( __( 'läuft seit %1$s (%2$s), bisher %3$d Anfragen', 'bid-sources' ), wp_date( 'H:i:s', $run['started'] ), $run['hook'], $run['requests'] );
		}
		if ( 'killed' === $status ) {
			/* translators: 1: Startzeit, 2: Name des Laufs, 3: Anfragen. */
			return sprintf( __( 'Start %1$s (%2$s), vom Server abgebrochen nach %3$d Anfragen', 'bid-sources' ), wp_date( 'd.m.Y H:i:s', $run['started'] ), $run['hook'], $run['requests'] );
		}
		/* translators: 1: Startzeit, 2: Endzeit, 3: Dauer in Sekunden, 4: Name des Laufs, 5: Anfragen, 6: Ergebnis. */
		return sprintf( __( 'Start %1$s, Ende %2$s (%3$d s, %4$s), %5$d Anfragen, %6$s', 'bid-sources' ), wp_date( 'd.m.Y H:i:s', $run['started'] ), wp_date( 'H:i:s', max( $run['started'], $run['finished'] ) ), max( 0, $run['finished'] - $run['started'] ), $run['hook'], $run['requests'], $run['aborted'] ? __( 'ABGEBROCHEN', 'bid-sources' ) : __( 'ohne Abbruch', 'bid-sources' ) )
			. ( $run['finished'] - $run['started'] > RunLog::LIMIT ? ' ' . __( '(länger als 1 Minute)', 'bid-sources' ) : '' );
	}

	/**
	 * Abruf-Übersicht und Knopf „Offene Boxen jetzt laden“ (merkt nur vor, fragt nicht selbst ab).
	 */
	private static function render_fill(): void {
		$empty   = count( DefaultKeywords::empty_jobs() );
		$boxes   = Demand::summary();
		$usage   = Client::usage();
		$backoff = Backoff::current();
		$next    = $backoff['until'] > time() ? $backoff['until'] : self::next_run();
		$run     = RunLog::current();
		$status  = RunLog::status( $run, time() );
		$burst   = Pace::burst_until();
		echo '<h2>' . esc_html__( 'Abruf-Übersicht', 'bid-sources' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:1000px"><tbody>';
		$rows = array(
			/* translators: 1: gefüllte Boxen, 2: wartende Boxen. */
			__( 'Boxen (in den letzten 7 Tagen angesehen)', 'bid-sources' ) => sprintf( __( '%1$d gefüllt, %2$d warten auf Daten', 'bid-sources' ), max( 0, $boxes['seen'] - $boxes['pending'] ), $boxes['pending'] ),
			/* translators: 1: Anfragen heute, 2: davon Fehler, 3: Tagesbudget. */
			__( 'Anfragen heute', 'bid-sources' )          => sprintf( __( '%1$d (davon %2$d Fehler) von höchstens %3$d', 'bid-sources' ), $usage->count, $usage->errors, Client::daily_limit() ) . ( Pace::slow() ? ' ' . __( '(heute halbes Tempo nach Drosselung)', 'bid-sources' ) : '' ),
			__( 'Fehler in Folge', 'bid-sources' )         => (string) $backoff['streak'],
			__( 'Nächster Lauf', 'bid-sources' )           => $next > 0
				? wp_date( 'd.m.Y H:i', $next ) . ( $backoff['until'] > time() ? ' ' . __( '(Pause nach Störung, danach geht es von selbst weiter)', 'bid-sources' ) : '' )
				: __( 'nicht eingeplant', 'bid-sources' ),
			__( 'Leere Regale mit Suchbegriffen', 'bid-sources' ) => (string) $empty,
			__( 'Tempo', 'bid-sources' )                   => self::tempo_text( $burst ),
			__( 'Letzter Hintergrundlauf', 'bid-sources' ) => self::run_text( $run, $status ),
			__( 'Letzte Fehlermeldung im Hintergrund', 'bid-sources' ) => '' !== $run['error']
				? wp_date( 'd.m.Y H:i:s', $run['error_time'] ) . ' (' . $run['error_hook'] . '): ' . $run['error']
				: __( 'keine', 'bid-sources' ),
		);
		if ( '' !== $run['warning'] ) {
			$rows[ __( 'Erste Warnung im letzten Lauf', 'bid-sources' ) ] = $run['warning'];
		}
		foreach ( $rows as $label => $value ) {
			echo '<tr><td style="width:320px"><strong>' . esc_html( $label ) . '</strong></td><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Seiten fragen Amazon nie selbst ab. Fehlende Daten werden vorgemerkt und im Hintergrund geladen, höchstens 15 Anfragen und 20 Sekunden je Lauf (beim zügigen Laden 100 Anfragen und 40 Sekunden), zuletzt angesehene Boxen zuerst. Bis dahin zeigen die Boxen Ersatzkacheln.', 'bid-sources' ) . '</p>';
		echo '<p>' . self::form( 'budget' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		echo '<label for="bid-site-budget"><strong>' . esc_html__( 'Tagesbudget dieser Seite', 'bid-sources' ) . '</strong></label> ';
		echo '<input type="number" min="0" max="' . esc_attr( (string) Pace::MAX_SITE_BUDGET ) . '" id="bid-site-budget" name="bid_site_budget" class="small-text" value="' . esc_attr( (string) Pace::site_budget() ) . '" /> ';
		submit_button( __( 'Speichern', 'bid-sources' ), 'secondary', 'submit', false );
		echo ' <span class="description">' . esc_html__( 'Anfragen je Tag, 0 = keine eigene Grenze. Alle Seiten mit demselben Amazon-Partnerzugang teilen sich dessen Grenze: Die Budgets aller Seiten zusammen sollten darunter bleiben.', 'bid-sources' ) . '</span></form></p>';
		if ( Credentials::configured() ) {
			echo '<p>' . self::form( 'fill' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
			submit_button( __( 'Offene Boxen jetzt laden', 'bid-sources' ), 'secondary', 'submit', false );
			echo ' <span class="description">' . esc_html__( 'Merkt leere und wartende Boxen vor und lädt zügig: Läufe direkt hintereinander mit bis zu 100 Anfragen, höchstens 2 Stunden oder bis alles da ist. Danach wieder sparsam.', 'bid-sources' ) . '</span></form></p>';
		}
	}

	/**
	 * Knopf „Offene Boxen jetzt laden“ verarbeiten: nur vormerken und einen Hintergrundlauf einplanen.
	 */
	public static function handle_fill(): void {
		self::guard( 'fill' );
		$keys = array();
		foreach ( DefaultKeywords::empty_jobs() as $job ) {
			$keys[] = $job[0] . ':' . $job[1];
		}
		foreach ( Demand::current()['boxes'] as $key => $box ) {
			if ( $box['pending'] ) {
				$keys[] = (string) $key;
			}
		}
		Pace::start_burst();
		Demand::left_open( true );
		$count = Demand::enqueue( array_values( array_unique( $keys ) ) );
		/* translators: %d: Anzahl vorgemerkter Boxen. */
		self::back( sprintf( __( '%d Boxen vorgemerkt. Zügiges Laden läuft bis zu 2 Stunden im Hintergrund.', 'bid-sources' ), $count ), true, array() );
	}

	/**
	 * Diagnose: Was fehlt, damit Regale erscheinen? Mit Knopf „Verbindung jetzt testen“.
	 */
	private static function render_status(): void {
		$rows = array();

		$missing = Credentials::missing();
		$rows[]  = array(
			array() === $missing,
			__( 'Amazon-Zugang in wp-config.php', 'bid-sources' ),
			array() === $missing
				? __( 'erkannt (Werte werden nie angezeigt)', 'bid-sources' )
				/* translators: %s: Namen der fehlenden Konstanten. */
				: sprintf( __( 'fehlt: %s. Genaue Schreibweise prüfen, Zeilen über „That’s all, stop editing!“ einfügen.', 'bid-sources' ), implode( ', ', $missing ) ),
		);

		$partner = array();
		foreach ( function_exists( 'bid_affiliate_partners' ) ? bid_affiliate_partners() : array() as $row ) {
			if ( 'amazon' === ( $row['network'] ?? '' ) ) {
				$partner = $row;
				break;
			}
		}
		$on     = array() !== $partner && ! empty( $partner['enabled'] );
		$rows[] = array( $on, __( 'Amazon unter BrauchIchDoch → Partner eingeschaltet', 'bid-sources' ), $on ? __( 'ja', 'bid-sources' ) : __( 'nein: dort auf „Einschalten“ klicken', 'bid-sources' ) );

		$worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
		$slug   = (string) ( $partner['slug'] ?? 'amazon' );
		$with   = count( array_filter( $worlds, static fn( array $w ): bool => in_array( $slug, array_map( 'strval', (array) get_post_meta( (int) $w['id'], 'bid_partners', true ) ), true ) ) );
		$rows[] = array(
			count( $worlds ) > 0 && count( $worlds ) === $with,
			__( 'Amazon in den Produktwelten freigeschaltet', 'bid-sources' ),
			/* translators: 1: Welten mit Amazon, 2: veröffentlichte Welten. */
			sprintf( __( 'in %1$d von %2$d veröffentlichten Welten (unter Partner: „Amazon in allen Welten freischalten“)', 'bid-sources' ), $with, count( $worlds ) ),
		);

		$keywords = DefaultKeywords::with_keywords();
		$empty    = count( array_filter( $keywords, static fn( int $id ): bool => array() === Shelf::asins( $id, 1 ) ) );
		$rows[]   = array(
			count( $keywords ) > 0 && 0 === $empty,
			__( 'Regale mit Produkten', 'bid-sources' ),
			/* translators: 1: gefüllte Regale, 2: Regale mit Suchbegriffen. */
			sprintf( __( '%1$d von %2$d Regalen gefüllt', 'bid-sources' ), count( $keywords ) - $empty, count( $keywords ) ),
		);

		$next   = wp_next_scheduled( Shelf::HOOK );
		$cron   = defined( 'DISABLE_WP_CRON' ) && constant( 'DISABLE_WP_CRON' );
		$rows[] = array(
			false !== $next,
			__( 'Automatische Suche im Hintergrund', 'bid-sources' ),
			( false !== $next
				/* translators: %s: Datum und Uhrzeit. */
				? sprintf( __( 'nächster Tageslauf: %s', 'bid-sources' ), wp_date( 'd.m.Y H:i', (int) $next ) )
				: __( 'nicht eingeplant', 'bid-sources' ) )
				. ( $cron ? ' ' . __( '(WP-Cron ist abgeschaltet, läuft nur über einen Server-Cronjob)', 'bid-sources' ) : '' ),
		);

		$ok     = (string) get_option( Client::LAST_OK, '' );
		$error  = get_option( Client::LAST_ERROR );
		$error  = is_array( $error ) ? $error : array();
		$failed = array() !== $error && ( '' === $ok || strtotime( (string) ( $error['time'] ?? '' ) ) > strtotime( $ok ) );
		$text   = '' !== $ok
			/* translators: %s: Datum und Uhrzeit. */
			? sprintf( __( 'letzte erfolgreiche Antwort: %s', 'bid-sources' ), wp_date( 'd.m.Y H:i', (int) strtotime( $ok ) ) )
			: __( 'noch keine erfolgreiche Antwort', 'bid-sources' );
		if ( $failed ) {
			/* translators: 1: Datum, 2: Schritt, 3: HTTP-Status, 4: Meldung. */
			$text .= ' · ' . sprintf( __( 'letzter Fehler %1$s bei „%2$s“, Status %3$d: %4$s', 'bid-sources' ), wp_date( 'd.m.Y H:i', (int) strtotime( (string) ( $error['time'] ?? '' ) ) ), 'token' === ( $error['step'] ?? '' ) ? __( 'Anmeldung', 'bid-sources' ) : __( 'Abfrage', 'bid-sources' ), (int) ( $error['code'] ?? 0 ), (string) ( $error['message'] ?? '' ) );
		}
		$rows[] = array( '' !== $ok && ! $failed, __( 'Antwort von Amazon', 'bid-sources' ), $text );

		echo '<h2>' . esc_html__( 'Stand der Amazon-Anbindung', 'bid-sources' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:1000px"><tbody>';
		foreach ( $rows as list( $good, $label, $detail ) ) {
			echo '<tr><td style="width:28px;font-size:18px">' . ( $good ? '✅' : '❌' ) . '</td><td><strong>' . esc_html( $label ) . '</strong><br />' . esc_html( $detail ) . '</td></tr>';
		}
		echo '</tbody></table><p>';
		echo self::form( 'test' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		submit_button( __( 'Verbindung jetzt testen', 'bid-sources' ), 'primary', 'submit', false );
		echo ' <span class="description">' . esc_html__( 'Meldet sich bei Amazon an und sucht ein Produkt (eine Anfrage). Zeigt die Antwort von Amazon im Klartext.', 'bid-sources' ) . '</span></form></p>';
	}

	/**
	 * Knopf „Verbindung jetzt testen“ verarbeiten.
	 */
	public static function handle_test(): void {
		self::guard( 'test' );
		$result = Client::test();
		self::back( $result['message'], $result['ok'], array() );
	}

	/**
	 * Suchtreffer.
	 *
	 * @param string[]                                         $asins   ASINs.
	 * @param list<array{world: string, terms: list<WP_Term>}> $groups  Kategorien.
	 * @param int                                              $term_id Vorauswahl.
	 */
	private static function render_results( array $asins, array $groups, int $term_id ): void {
		$rows = array();
		foreach ( $asins as $asin ) {
			$row = Store::get( $asin );
			if ( null !== $row ) {
				$rows[] = $row;
			}
		}
		if ( array() === $rows ) {
			return;
		}
		echo '<table class="widefat striped bid-products__table"><thead><tr><th>' . esc_html__( 'Produkt', 'bid-sources' ) . '</th><th>' . esc_html__( 'In einen Beitrag', 'bid-sources' ) . '</th><th>' . esc_html__( 'Ins Regal', 'bid-sources' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$asin = (string) $row['asin'];
			$code = '[bid_amazon asin="' . $asin . '"]';
			echo '<tr><td>' . self::product_cell( $row ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in product_cell() escaped.
			echo '<td><input type="text" readonly class="bid-products__code" value="' . esc_attr( $code ) . '" onclick="this.select()" />';
			echo '<button type="button" class="button" onclick="navigator.clipboard.writeText(this.previousElementSibling.value);this.textContent=\'' . esc_js( __( 'Kopiert', 'bid-sources' ) ) . '\'">' . esc_html__( 'Kopieren', 'bid-sources' ) . '</button>';
			echo '<p class="description">' . esc_html__( 'Im Beitrag einen Block „Shortcode“ einfügen und den Text hineinkopieren.', 'bid-sources' ) . '</p></td>';
			echo '<td>' . self::form( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
			echo '<input type="hidden" name="bid_asin" value="' . esc_attr( $asin ) . '" />';
			echo self::select( $groups, $term_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in select() escaped.
			echo ' <button type="submit" class="button">' . esc_html__( 'Ins Regal', 'bid-sources' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Ein Regal bearbeiten.
	 *
	 * @param int $term_id Kategorie.
	 */
	private static function render_shelf( int $term_id ): void {
		$term = get_term( $term_id, Shelf::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			return;
		}
		$pinned = Shelf::get_list( $term_id, Shelf::META_PINNED );
		$filled = (string) get_term_meta( $term_id, Shelf::META_FILLED, true );
		echo '<div class="bid-products__shelf"><h3>';
		/* translators: %s: Name der Kategorie. */
		echo esc_html( sprintf( __( 'Regal „%s“', 'bid-sources' ), $term->name ) );
		echo '</h3>';
		echo self::form( 'keywords' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
		echo '<input type="hidden" name="bid_term" value="' . esc_attr( (string) $term_id ) . '" />';
		echo '<label for="bid-shelf-keywords"><strong>' . esc_html__( 'Suchbegriffe für die automatische Suche', 'bid-sources' ) . '</strong></label><br />';
		echo '<input type="text" id="bid-shelf-keywords" name="bid_keywords" class="regular-text" value="' . esc_attr( Shelf::keywords( $term_id ) ) . '" placeholder="' . esc_attr__( 'z. B. Merinosocken', 'bid-sources' ) . '" /> ';
		echo '<p><label for="bid-shelf-index"><strong>' . esc_html__( 'Amazon-Kategorie der Suche', 'bid-sources' ) . '</strong></label><br /><select id="bid-shelf-index" name="bid_index">';
		foreach ( Shelf::INDEXES as $index ) {
			echo '<option value="' . esc_attr( $index ) . '"' . selected( Shelf::search_index( $term_id ), $index, false ) . '>' . esc_html( 'All' === $index ? __( 'Alle (ohne Sortierung)', 'bid-sources' ) : $index ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="bid-shelf-order"><strong>' . esc_html__( 'Reihenfolge und Überschrift', 'bid-sources' ) . '</strong></label><br /><select id="bid-shelf-order" name="bid_order">';
		echo '<option value="' . esc_attr( Shelf::ORDER_RANK ) . '"' . selected( Shelf::order( $term_id ), Shelf::ORDER_RANK, false ) . '>' . esc_html__( 'Nach Amazon-Verkaufsrang: „Bei Amazon häufig gekauft“', 'bid-sources' ) . '</option>';
		echo '<option value="' . esc_attr( Shelf::ORDER_MATCH ) . '"' . selected( Shelf::order( $term_id ), Shelf::ORDER_MATCH, false ) . '>' . esc_html__( 'Wie die Suche: „Passende Produkte“', 'bid-sources' ) . '</option>';
		echo '</select></p>';
		submit_button( __( 'Speichern und jetzt suchen', 'bid-sources' ), 'secondary', 'submit', false );
		echo '<p class="description">' . esc_html__( 'Leer lassen schaltet die automatische Suche aus. „Bei Amazon häufig gekauft“ erscheint nur ohne feste Produkte und wenn Amazon für mindestens drei Produkte einen Verkaufsrang liefert, sonst „Passende Produkte“. Mit einer Amazon-Kategorie sortiert die Suche nach „Featured“; scheitert sie, sucht das Regal in allen Kategorien.', 'bid-sources' );
		if ( '' !== $filled ) {
			/* translators: %s: Datum und Uhrzeit. */
			echo ' ' . esc_html( sprintf( __( 'Zuletzt gesucht: %s.', 'bid-sources' ), wp_date( 'd.m.Y H:i', (int) strtotime( $filled ) ) ) );
		}
		echo '</p></form>';

		$asins = Shelf::asins( $term_id );
		if ( array() === $asins ) {
			echo '<p>' . esc_html__( 'Das Regal ist noch leer. Suchbegriffe eintragen oder oben ein Produkt suchen und „Ins Regal“ wählen.', 'bid-sources' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped bid-products__table"><tbody>';
		foreach ( $asins as $index => $asin ) {
			$row = Store::get( $asin );
			echo '<tr><td>';
			if ( null === $row ) {
				echo esc_html( $asin ) . ' <span class="description">' . esc_html__( '(Daten werden bei der nächsten Aktualisierung geladen)', 'bid-sources' ) . '</span>';
			} else {
				echo self::product_cell( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in product_cell() escaped.
			}
			echo '</td><td>' . esc_html( in_array( $asin, $pinned, true ) ? __( 'fest', 'bid-sources' ) : __( 'automatisch', 'bid-sources' ) );
			echo $index >= Shelf::MAX_SHOWN ? '<br /><span class="description">' . esc_html__( 'Reserve, wird gerade nicht gezeigt', 'bid-sources' ) . '</span>' : '';
			echo '</td><td>' . self::form( 'remove' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in form() escaped.
			echo '<input type="hidden" name="bid_term" value="' . esc_attr( (string) $term_id ) . '" /><input type="hidden" name="bid_asin" value="' . esc_attr( $asin ) . '" />';
			echo '<button type="submit" class="button-link button-link-delete">' . esc_html__( 'Entfernen', 'bid-sources' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Übersicht aller Regale.
	 *
	 * @param list<array{world: string, terms: list<WP_Term>}> $groups  Kategorien.
	 * @param int                                              $current Gewählte Kategorie.
	 */
	private static function render_overview( array $groups, int $current ): void {
		echo '<table class="widefat striped bid-products__overview"><thead><tr><th>' . esc_html__( 'Kategorie', 'bid-sources' ) . '</th><th>' . esc_html__( 'Suchbegriffe', 'bid-sources' ) . '</th><th>' . esc_html__( 'Produkte', 'bid-sources' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $groups as $group ) {
			echo '<tr class="bid-products__world"><th colspan="4">' . esc_html( $group['world'] ) . '</th></tr>';
			foreach ( $group['terms'] as $term ) {
				$count    = count( Shelf::asins( $term->term_id, Shelf::MAX_SHOWN ) );
				$keywords = Shelf::keywords( $term->term_id );
				echo '<tr' . ( $current === $term->term_id ? ' class="bid-products__current"' : '' ) . '><td>' . esc_html( $term->name ) . '</td>';
				echo '<td>' . ( '' !== $keywords ? esc_html( $keywords ) : '<span class="description">' . esc_html__( 'keine', 'bid-sources' ) . '</span>' ) . '</td>';
				echo '<td>' . esc_html( (string) $count ) . '</td>';
				echo '<td><a href="' . esc_url( self::url( array( 'term' => $term->term_id ) ) . '#regale' ) . '">' . esc_html__( 'Regal bearbeiten', 'bid-sources' ) . '</a></td></tr>';
			}
		}
		echo '</tbody></table>';
	}

	/**
	 * Kleine Gestaltung für die Seite.
	 */
	private static function styles(): void {
		echo '<style>.bid-products__form{margin:8px 0 16px}.bid-products__item{display:flex;gap:12px;align-items:flex-start}.bid-products__item img,.bid-products__noimg{width:72px;height:72px;object-fit:contain;background:#fff;border:1px solid #dcdcde;border-radius:6px;flex:none}.bid-products__code{width:100%;max-width:260px;font-family:monospace}.bid-products__shelf{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:4px 16px 16px;margin:12px 0 20px}.bid-products__world th{background:#f6f7f7;font-weight:600}.bid-products__current td{background:#fff8d6}.bid-products__table td{vertical-align:top}</style>';
	}
}
