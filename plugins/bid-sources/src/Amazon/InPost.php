<?php
/**
 * Amazon-Produkte im Beitragstext: Produkt-Highlight, kleine Box und Box unter dem Text.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use WP_Term;

/**
 * Produkte im Text eines Beitrags (Beitrag, Durchblick, Kollektion), ohne Preise (ADR-0003):
 *
 * - **Highlight** vor der zweiten Zwischenüberschrift: ein Produkt groß, aus dem eigenen Regal des
 *   Beitrags, sonst aus dem Regal der Kategorie. Überschrift „Passend zu diesem Beitrag“, nie eine Wertung.
 * - **Kleine Box** mit drei Produkten vor der vierten Zwischenüberschrift (bei genau drei vor der dritten):
 *   „Bei Amazon gut bewertet“, sonst „Neu bei Amazon“, sonst „Passende Produkte“.
 * - **Box unter dem Text** (Template-Tag `bid_sources_amazon_post_more()`): „Neu bei Amazon“ und
 *   „Bei Amazon gut bewertet“ der Kategorie, vor „Passt auch dazu“.
 *
 * Nichts erscheint doppelt: alles Gezeigte wird gemerkt (Extras::mark), die Seitenleiste und die Box
 * unter dem Text lassen es aus. Abschaltbar über die Option `bid_amazon_inline_box`.
 *
 * Mit „Ein Regal je Beitrag“ (Focus, Standard an) bleibt davon nur das Highlight aus dem eigenen Regal.
 */
final class InPost {

	public const STYLE = 'bid-sources-in-post';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_filter( 'the_content', array( self::class, 'filter' ), 20 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Kleine Grundgestaltung für das Highlight (das Plugin läuft auch mit fremden Themes).
	 */
	public static function enqueue(): void {
		if ( ! is_singular( array_merge( Shelf::POST_TYPES, array( 'page' ) ) ) ) {
			return;
		}
		$file = dirname( \BrauchIchDoch\Sources\PLUGIN_FILE ) . '/assets/in-post.css';
		wp_enqueue_style( self::STYLE, plugins_url( 'assets/in-post.css', \BrauchIchDoch\Sources\PLUGIN_FILE ), array(), \BrauchIchDoch\Sources\VERSION . '.' . (string) ( file_exists( $file ) ? filemtime( $file ) : 0 ) );
	}

	/**
	 * Positionen aller Zwischenüberschriften h2 im Inhalt (ohne WordPress testbar).
	 *
	 * @param string $content Inhalt.
	 * @return list<int>
	 */
	public static function h2_offsets( string $content ): array {
		if ( ! preg_match_all( '/<h2[\s>]/i', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		return array_values( array_map( static fn( array $m ): int => (int) $m[1], $matches[0] ) );
	}

	/**
	 * Wo Highlight und kleine Box stehen (Position im Inhalt oder null), ohne WordPress testbar.
	 *
	 * @param array<int, int> $h2 Positionen der h2.
	 * @return array{pick: ?int, box: ?int}
	 */
	public static function slots( array $h2 ): array {
		$count = count( $h2 );
		return array(
			'pick' => $count >= 2 ? $h2[1] : null,
			'box'  => $count >= 4 ? $h2[3] : ( 3 === $count ? $h2[2] : null ),
		);
	}

	/**
	 * Produkte in den Beitragstext setzen, nur im Hauptinhalt.
	 *
	 * @param mixed $content Inhalt.
	 */
	public static function filter( mixed $content ): string {
		$content = is_string( $content ) ? $content : '';
		if ( ! Extras::inline_enabled() || is_feed() || ! is_singular( Shelf::POST_TYPES ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$slots   = self::slots( self::h2_offsets( $content ) );
		$post_id = (int) get_the_ID();
		if ( ( null === $slots['pick'] && null === $slots['box'] ) || $post_id <= 0 ) {
			return $content;
		}
		$own     = Shelf::post_asins( $post_id );
		$term_id = array() !== $own ? Shelf::post_term( $post_id ) : Shelf::term_for_post( $post_id );
		if ( $term_id <= 0 || ! Shelf::enabled( $term_id, $post_id ) ) {
			return $content;
		}
		if ( Focus::enabled() ) {
			// Ein Regal je Beitrag: im Text nur das Highlight aus dem eigenen Regal, keine Box der Kategorie.
			if ( 'own' !== Focus::source( $post_id ) ) {
				return $content;
			}
			$slots['box'] = null;
		}
		$term   = get_term( $term_id, Shelf::TAXONOMY );
		$name   = $term instanceof WP_Term ? $term->name : '';
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		// Die Top-Liste der Seitenleiste bleibt vollständig, darum nie eines ihrer Produkte im Text.
		Extras::mark( array_column( Extras::top_rows( array( $term_id ) ), 'asin' ) );

		$insert = array();
		if ( null !== $slots['pick'] ) {
			// Das Highlight soll das Thema zeigen (Kugelgrill statt Anzünder): passende Produkte zuerst.
			$rows = Relevance::prefer( Shelf::valid_rows( array() !== $own ? $own : Shelf::asins( $term_id ), Extras::used() ), array() !== $own ? Shelf::post_keywords( $post_id ) : Shelf::keywords( $term_id ) );
			if ( array() !== $rows ) {
				Extras::mark( array( $rows[0]['asin'] ) );
				$insert[ $slots['pick'] ] = self::pick_html( $rows[0], array() !== $own ? '' : $name, $images );
			}
		}
		if ( null !== $slots['box'] ) {
			$box = self::box( $term_id, $name, $images );
			if ( '' !== $box ) {
				$insert[ $slots['box'] ] = $box;
			}
		}
		krsort( $insert );
		foreach ( $insert as $offset => $html ) {
			$content = substr( $content, 0, $offset ) . $html . substr( $content, $offset );
		}
		return $content;
	}

	/**
	 * Kleine Box mit drei Produkten.
	 *
	 * @param int    $term_id Kategorie.
	 * @param string $name    Name der Kategorie.
	 * @param bool   $images  Bilder direkt zeigen.
	 */
	private static function box( int $term_id, string $name, bool $images ): string {
		foreach ( array( 'bewertet', 'neu' ) as $kind ) {
			$rows = Extras::kind_rows( $kind, $term_id );
			if ( count( $rows ) >= Extras::INLINE ) {
				return self::box_html( array_slice( $rows, 0, Extras::INLINE ), $name, $images, Extras::kinds()[ $kind ]['label'], Extras::note( $kind, $name ) );
			}
		}
		$rows = Shelf::valid_rows( Shelf::asins( $term_id ), Extras::used() );
		if ( count( $rows ) < Extras::INLINE ) {
			return '';
		}
		/* translators: %s: Name der Kategorie. */
		$note = '' !== $name ? sprintf( __( 'Passend zu „%s“. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name ) : __( 'Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' );
		return self::box_html( array_slice( $rows, 0, Extras::INLINE ), $name, $images, __( 'Passende Produkte', 'bid-sources' ), $note );
	}

	/**
	 * HTML der kleinen Box; merkt die Produkte.
	 *
	 * @param list<array<string, mixed>> $rows   Zeilen.
	 * @param string                     $name   Name der Kategorie.
	 * @param bool                       $images Bilder direkt zeigen.
	 * @param string                     $title  Überschrift.
	 * @param string                     $note   Hinweis.
	 */
	private static function box_html( array $rows, string $name, bool $images, string $title, string $note ): string {
		Extras::mark( array_column( $rows, 'asin' ) );
		return Shelf::html(
			$rows,
			$name,
			$images,
			false,
			array(
				'key'    => 'mitte',
				'title'  => $title,
				'note'   => $note,
				'layout' => 'compact',
				'hint'   => false,
			)
		);
	}

	/**
	 * Produkt-Highlight: ein Produkt groß, klar als Anzeige gekennzeichnet, ohne Preis und ohne Wertung.
	 *
	 * @param array<string, mixed> $row    Zeile.
	 * @param string               $name   Name der Kategorie (leer = eigenes Regal des Beitrags).
	 * @param bool                 $images Bild direkt zeigen.
	 */
	public static function pick_html( array $row, string $name, bool $images ): string {
		$url   = Parser::https_url( $row['detail_url'] ?? '' );
		$brand = (string) ( $row['brand'] ?? '' );
		$link  = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon"', esc_url( $url ) );
		/* translators: %s: Name der Kategorie. */
		$eyebrow = '' !== $name ? sprintf( __( 'Passend zu „%s“', 'bid-sources' ), $name ) : __( 'Passend zu diesem Beitrag', 'bid-sources' );
		$html    = '<aside class="bid-pick" data-bid-source="amazon" data-bid-box="pick" data-bid-item="' . esc_attr( Popular::key( $row ) ) . '" aria-label="' . esc_attr__( 'Anzeige: Produkt bei Amazon', 'bid-sources' ) . '">';
		$html   .= '<a class="bid-pick__media"' . $link . ' tabindex="-1" aria-hidden="true">' . Shelf::media( $row, $images, 'bid-pick__image' ) . '</a>';
		$html   .= '<div class="bid-pick__body">';
		$html   .= '<p class="bid-pick__top"><span class="bid-shelf__ad">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span> <span class="bid-pick__eyebrow">' . esc_html( $eyebrow ) . '</span></p>';
		$html   .= '' !== $brand ? '<p class="bid-pick__brand">' . esc_html( $brand ) . '</p>' : '';
		$html   .= '<p class="bid-pick__name"><a' . $link . ' title="' . esc_attr( (string) ( $row['title'] ?? '' ) ) . '">' . esc_html( Shelf::short_title( (string) ( $row['title'] ?? '' ), $brand ) ) . '</a></p>';
		$more    = Variants::sentence( Variants::line( $row ) );
		$html   .= '' !== $more ? '<p class="bid-pick__variants">' . esc_html( $more ) . '</p>' : '';
		$html   .= '<p class="bid-pick__note">' . esc_html__( 'Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ) . '</p>';
		$html   .= '<a class="bid-shelf__button bid-pick__button"' . $link . '>' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '<sup class="bid-shelf__mark">*</sup></a>';
		$html   .= '</div>';
		return $html . Shelf::disclosure( Shelf::ad_page_url() ) . '</aside>';
	}

	/**
	 * Box unter dem Text: „Neu bei Amazon“ und „Bei Amazon gut bewertet“ der Kategorie, ohne Doppelte.
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function more( int $post_id ): string {
		if ( $post_id <= 0 || ! Extras::inline_enabled() || Focus::enabled() ) {
			return ''; // Mit „Ein Regal je Beitrag“ (Focus) entfällt die Box unter dem Text.
		}
		$own     = Shelf::post_asins( $post_id );
		$term_id = array() !== $own ? Shelf::post_term( $post_id ) : Shelf::term_for_post( $post_id );
		if ( $term_id <= 0 || ! Shelf::enabled( $term_id, $post_id ) ) {
			return '';
		}
		$term = get_term( $term_id, Shelf::TAXONOMY );
		$name = $term instanceof WP_Term ? $term->name : '';
		$html = Extras::render( array( $term_id ), $name, Extras::used(), (bool) apply_filters( 'bid_external_images_allowed', false ) );
		return '' === $html ? '' : '<div class="bid-post-more">' . $html . '</div>';
	}
}
