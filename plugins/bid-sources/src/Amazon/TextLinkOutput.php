<?php
/**
 * Amazon-Textlinks in WordPress: Ausgabe im Beitrag, Wortschatz, Kasten im Editor.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use WP_Post;
use WP_Term;

/**
 * Setzt bis zu drei Amazon-Textlinks in den Fließtext von Beiträgen, Durchblick und Kollektionen (ADR-0017).
 *
 * - Ohne API-Aufruf: Ziel ist die Amazon-Suche mit dem Partner-Tag aus wp-config.php (`BID_AMAZON_PARTNER_TAG`).
 * - Global abschaltbar und einstellbar unter BrauchIchDoch → Produkte → „5. Textlinks im Beitrag“
 *   (Option `bid_amazon_textlinks`: an/aus, Höchstzahl, ausgeschlossene Wörter, Formate ohne Links).
 * - Je Beitrag im Kasten „Amazon-Textlinks“: abschalten oder feste Begriffe eintragen; dort steht auch,
 *   welche Wörter gerade automatisch verlinkt werden.
 * - Nur wenn Amazon als Partner für diesen Beitrag eingeschaltet ist (Shelf::enabled).
 */
final class TextLinkOutput {

	public const VOCAB = 'bid_amazon_textlink_vocab';
	public const NONCE = 'bid_amazon_textlinks_nonce';

	/**
	 * Term-Meta mit der Welt einer Kategorie (bid-catalog, WorldFields::CATEGORY_WORLD).
	 */
	public const WORLD_META = 'bid_world';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		// Vor den Produktboxen (20) und der Auflösung interner Links (bid-core, 20), nach der Kennzeichnung (10).
		add_filter( 'the_content', array( self::class, 'filter' ), 15 );
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
		foreach ( array( 'added', 'updated', 'deleted' ) as $what ) {
			add_action( $what . '_post_meta', array( self::class, 'maybe_flush' ), 10, 3 );
			add_action( $what . '_term_meta', array( self::class, 'maybe_flush' ), 10, 3 );
		}
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
	}

	/**
	 * Einstellungen.
	 *
	 * @return array{enabled: bool, max: int, exclude: list<string>, formats: list<string>}
	 */
	public static function settings(): array {
		return TextLinks::settings( get_option( TextLinks::OPTION, null ) );
	}

	/**
	 * Kleine Gestaltung (Sternchen, Unterstreichung), auch mit fremden Themes.
	 */
	public static function enqueue(): void {
		if ( ! is_singular( Shelf::POST_TYPES ) ) {
			return;
		}
		$css = '.bid-textlink{text-decoration-style:dotted;text-underline-offset:.18em}.bid-textlink__mark{font-size:.7em;margin-left:.05em;text-decoration:none}';
		if ( wp_style_is( InPost::STYLE, 'enqueued' ) ) {
			wp_add_inline_style( InPost::STYLE, $css );
			return;
		}
		wp_register_style( 'bid-sources-textlinks', false, array(), \BrauchIchDoch\Sources\VERSION );
		wp_enqueue_style( 'bid-sources-textlinks' );
		wp_add_inline_style( 'bid-sources-textlinks', $css );
	}

	/**
	 * Wortschatz nach Änderung von Suchbegriffen neu aufbauen lassen.
	 *
	 * @param mixed $meta_id   Meta-ID(s).
	 * @param mixed $object_id Objekt.
	 * @param mixed $meta_key  Schlüssel.
	 */
	public static function maybe_flush( mixed $meta_id, mixed $object_id, mixed $meta_key ): void {
		if ( in_array( $meta_key, array( Shelf::POST_KEYWORDS, Shelf::META_KEYWORDS, self::WORLD_META ), true ) ) {
			delete_transient( self::VOCAB );
		}
	}

	/**
	 * Inhalt filtern.
	 *
	 * @param mixed $content Inhalt.
	 */
	public static function filter( mixed $content ): string {
		$content = is_string( $content ) ? $content : '';
		if ( '' === $content || is_admin() || is_feed() || ! is_singular( Shelf::POST_TYPES ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post_id = (int) get_the_ID();
		if ( $post_id <= 0 ) {
			return $content;
		}
		$result = self::process( $post_id, $content );
		if ( array() !== $result['links'] ) {
			// Seitencache: Seite mit Amazon-Etikett versehen, damit „Speichern“ im Admin sie mit leert (bid-core LiteSpeed).
			do_action( 'bid_amazon_rendered' );
		}
		return $result['html'];
	}

	/**
	 * Links für einen Beitrag setzen (Ausgabe und Vorschau im Editor).
	 *
	 * @param int    $post_id Beitrag.
	 * @param string $content HTML.
	 * @return array{html: string, links: list<array{text: string, query: string, rank: int}>, reason: string}
	 */
	public static function process( int $post_id, string $content ): array {
		$none     = static fn( string $reason ): array => array(
			'html'   => $content,
			'links'  => array(),
			'reason' => $reason,
		);
		$settings = self::settings();
		if ( ! $settings['enabled'] ) {
			return $none( __( 'Textlinks sind unter Produkte → „5. Textlinks im Beitrag“ abgeschaltet.', 'bid-sources' ) );
		}
		if ( '1' === (string) get_post_meta( $post_id, TextLinks::META_OFF, true ) ) {
			return $none( __( 'Für diesen Beitrag abgeschaltet.', 'bid-sources' ) );
		}
		$tag = Credentials::get( Credentials::TAG );
		if ( '' === $tag ) {
			return $none( __( 'Der Partner-Tag fehlt in wp-config.php (BID_AMAZON_PARTNER_TAG).', 'bid-sources' ) );
		}
		if ( self::excluded_format( $post_id, $settings['formats'] ) ) {
			return $none( __( 'Das Format dieses Beitrags bekommt keine Textlinks.', 'bid-sources' ) );
		}
		$term = Shelf::post_term( $post_id );
		if ( ! Shelf::enabled( $term, $post_id ) ) {
			return $none( __( 'Amazon ist für diesen Beitrag nicht freigeschaltet (Partner bzw. Welt).', 'bid-sources' ) );
		}
		$manual = TextLinks::parse_manual( (string) get_post_meta( $post_id, TextLinks::META_OWN, true ) );
		$index  = array() === $manual ? self::index_for( $post_id, $term ) : array();
		$result = TextLinks::run( $content, $index, $manual, $tag, $settings['max'], $settings['exclude'] );
		return array(
			'html'   => $result['html'],
			'links'  => $result['links'],
			'reason' => array() === $result['links'] ? __( 'Im Text steht kein passendes Wort.', 'bid-sources' ) : '',
		);
	}

	/**
	 * Hat der Beitrag ein Format ohne Textlinks?
	 *
	 * @param int          $post_id Beitrag.
	 * @param list<string> $formats Format-Slugs.
	 */
	private static function excluded_format( int $post_id, array $formats ): bool {
		if ( array() === $formats || ! taxonomy_exists( 'bid_format' ) ) {
			return false;
		}
		$terms = get_the_terms( $post_id, 'bid_format' );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( in_array( $term->slug, $formats, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Verzeichnis für einen Beitrag: eigene Suchbegriffe (Rang 0), Kategorie und Elternkategorien (1), Wortschatz der Welt (2).
	 *
	 * @param int $post_id Beitrag.
	 * @param int $term_id Erste Kategorie.
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function index_for( int $post_id, int $term_id ): array {
		$sources = array();
		$own     = Shelf::post_keywords( $post_id );
		if ( '' !== $own ) {
			$sources[] = array( $own, 0, true );
		}
		$world = 0;
		$term  = $term_id > 0 ? get_term( $term_id, Shelf::TAXONOMY ) : null;
		for ( $depth = 0; $depth < 6 && $term instanceof WP_Term; $depth++ ) {
			$keywords = Shelf::keywords( $term->term_id );
			if ( '' !== $keywords ) {
				$sources[] = array( $keywords, 1, true );
			}
			$world = $world > 0 ? $world : (int) get_term_meta( $term->term_id, self::WORLD_META, true );
			$term  = $term->parent > 0 ? get_term( $term->parent, Shelf::TAXONOMY ) : null;
		}
		$vocab = self::vocab();
		foreach ( $vocab[ $world ] ?? array() as $keywords ) {
			$sources[] = array( $keywords, 2, false );
		}
		return TextLinks::index( $sources );
	}

	/**
	 * Wortschatz je Welt: Suchbegriffe aller Beiträge und Kategorien, einmal am Tag oder nach Änderung neu.
	 *
	 * @return array<int, list<string>> Welt-ID (0 = ohne Welt) => Suchbegriffe.
	 */
	public static function vocab(): array {
		$cached = get_transient( self::VOCAB );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$terms = get_terms(
			array(
				'taxonomy'   => Shelf::TAXONOMY,
				'hide_empty' => false,
			)
		);
		$terms = is_array( $terms ) ? $terms : array();
		$by_id = array();
		foreach ( $terms as $term ) {
			if ( $term instanceof WP_Term ) {
				$by_id[ $term->term_id ] = $term;
			}
		}
		$world_of = static function ( int $term_id ) use ( $by_id ): int {
			for ( $depth = 0; $depth < 6 && isset( $by_id[ $term_id ] ); $depth++ ) {
				$world = (int) get_term_meta( $term_id, self::WORLD_META, true );
				if ( $world > 0 ) {
					return $world;
				}
				$term_id = $by_id[ $term_id ]->parent;
			}
			return 0;
		};
		$vocab = array();
		foreach ( $by_id as $term_id => $term ) {
			$keywords = Shelf::keywords( $term_id );
			if ( '' !== $keywords ) {
				$vocab[ $world_of( $term_id ) ][] = $keywords;
			}
		}
		// Ein Aufruf für alle Beiträge mit Suchbegriffen samt Kategorie; Ergebnis landet einen Tag im Zwischenspeicher.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- einmal am Tag, Ergebnis im Transient.
			$wpdb->prepare(
				"SELECT pm.meta_value AS keywords, tt.term_id AS term_id FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = pm.post_id
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
				WHERE pm.meta_key = %s",
				Shelf::TAXONOMY,
				Shelf::POST_KEYWORDS
			),
			ARRAY_A
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$keywords = Shelf::clean_keywords( (string) ( $row['keywords'] ?? '' ) );
			if ( '' !== $keywords ) {
				$vocab[ $world_of( (int) ( $row['term_id'] ?? 0 ) ) ][] = $keywords;
			}
		}
		foreach ( $vocab as $world => $list ) {
			$vocab[ $world ] = array_values( array_unique( $list ) );
		}
		set_transient( self::VOCAB, $vocab, DAY_IN_SECONDS );
		return $vocab;
	}

	/**
	 * Kasten im Editor.
	 */
	public static function add_box(): void {
		foreach ( Shelf::POST_TYPES as $type ) {
			add_meta_box( 'bid-amazon-textlinks', __( 'Amazon-Textlinks', 'bid-sources' ), array( self::class, 'render' ), $type, 'side', 'low' );
		}
	}

	/**
	 * Kasten ausgeben: Schalter, feste Begriffe, Vorschau der automatischen Auswahl.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function render( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		$off    = '1' === (string) get_post_meta( $post->ID, TextLinks::META_OFF, true );
		$manual = TextLinks::parse_manual( (string) get_post_meta( $post->ID, TextLinks::META_OWN, true ) );
		printf(
			'<p><label><input type="checkbox" name="bid_textlinks_off" value="1" %1$s /> %2$s</label></p>',
			checked( $off, true, false ),
			esc_html__( 'Keine Amazon-Textlinks in diesem Beitrag', 'bid-sources' )
		);
		echo '<p><label for="bid-textlinks-own">' . esc_html__( 'Feste Begriffe (ersetzen die Automatik)', 'bid-sources' ) . '</label>';
		echo '<textarea class="widefat" rows="3" id="bid-textlinks-own" name="bid_textlinks_own" placeholder="' . esc_attr__( 'Regenjacke | Regenjacke Fahrrad', 'bid-sources' ) . '">' . esc_textarea( TextLinks::manual_text( $manual ) ) . '</textarea></p>';
		echo '<p class="description">' . esc_html__( 'Eine Zeile je Link, höchstens 3: Wort im Text | Suchbegriff bei Amazon oder ASIN. Ohne „|“ wird nach dem Wort selbst gesucht. Nie Preise, keine Produktnamen erfinden.', 'bid-sources' ) . '</p>';
		$preview = self::process( $post->ID, do_blocks( $post->post_content ) );
		echo '<p><strong>' . esc_html__( 'Zurzeit verlinkt:', 'bid-sources' ) . '</strong></p>';
		if ( array() === $preview['links'] ) {
			echo '<p>' . esc_html( $preview['reason'] ) . '</p>';
			return;
		}
		echo '<ul style="margin-top:0">';
		foreach ( $preview['links'] as $link ) {
			/* translators: 1: Wort im Text, 2: Suchbegriff. */
			echo '<li>' . esc_html( sprintf( __( '„%1$s“ → Suche „%2$s“', 'bid-sources' ), $link['text'], $link['query'] ) ) . '</li>';
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Stand der letzten Speicherung. Passt ein Wort nicht, trag feste Begriffe ein oder schließ es unter Produkte → „5. Textlinks im Beitrag“ aus.', 'bid-sources' ) . '</p>';
	}

	/**
	 * Kasten speichern.
	 *
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, Shelf::POST_TYPES, true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['bid_textlinks_off'] ) ) {
			update_post_meta( $post_id, TextLinks::META_OFF, '1' );
		} else {
			delete_post_meta( $post_id, TextLinks::META_OFF );
		}
		$manual = TextLinks::parse_manual( sanitize_textarea_field( wp_unslash( $_POST['bid_textlinks_own'] ?? '' ) ) );
		if ( array() === $manual ) {
			delete_post_meta( $post_id, TextLinks::META_OWN );
		} else {
			update_post_meta( $post_id, TextLinks::META_OWN, TextLinks::manual_text( $manual ) );
		}
	}
}
