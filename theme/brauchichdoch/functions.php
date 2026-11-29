<?php
/**
 * Theme-Funktionen: nur Darstellung, keine Geschäftslogik (ADR-0002).
 *
 * @package BrauchIchDoch\Theme
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Das Theme zeigt den Werbehinweis selbst im Fuß (Muster brauchichdoch/disclosure); bid-affiliate setzt dann keinen zweiten.
 */
add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'bid-disclosure' );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'brauchichdoch', get_stylesheet_uri(), array(), wp_get_theme()->get( 'Version' ) );
	}
);

/**
 * Favicon und App-Icons aus dem Theme, solange im Customizer kein Website-Icon gesetzt ist.
 */
add_action(
	'wp_head',
	static function (): void {
		if ( has_site_icon() ) {
			return;
		}
		$base = get_theme_file_uri( 'assets/brand/' );
		printf( '<link rel="icon" href="%s" sizes="32x32" />' . "\n", esc_url( $base . 'favicon.ico' ) );
		printf( '<link rel="icon" href="%s" type="image/svg+xml" />' . "\n", esc_url( $base . 'icon.svg' ) );
		printf( '<link rel="apple-touch-icon" href="%s" />' . "\n", esc_url( $base . 'apple-touch-icon.png' ) );
		printf( '<meta name="theme-color" content="%s" />' . "\n", esc_attr( '#FFD400' ) );
	},
	5
);

/**
 * Hinweis über Beiträgen mit Partnerlinks (Kennzeichnung als Werbung), nur Darstellung.
 *
 * Erkannt werden die Boxen aus bid-sources und Links mit rel="sponsored".
 *
 * @param string $content Inhalt.
 */
function brauchichdoch_has_partner_links( string $content ): bool {
	return str_contains( $content, 'data-bid-partner=' ) || 1 === preg_match( '/rel="[^"]*\bsponsored\b/', $content );
}

add_filter(
	'render_block_core/post-content',
	static function ( string $html ): string {
		if ( ! is_singular() || ! brauchichdoch_has_partner_links( $html ) ) {
			return $html;
		}
		$note = '<p class="bid-ad-note">' . esc_html__( 'Anzeige: Dieser Beitrag enthält Partnerlinks. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'brauchichdoch' ) . '</p>';
		return $note . $html;
	}
);

/**
 * Geschätzte Lesezeit in Minuten (rund 200 Wörter je Minute).
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_reading_minutes( WP_Post $post ): int {
	$words = str_word_count( wp_strip_all_tags( $post->post_content ), 0, 'ÄÖÜäöüß' );
	return max( 1, (int) ceil( $words / 200 ) );
}

/**
 * Erste Kategorie eines Inhalts (Taxonomie aus bid-catalog), sonst null.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_category( WP_Post $post ): ?WP_Term {
	$terms = taxonomy_exists( 'bid_category' ) ? get_the_terms( $post, 'bid_category' ) : false;
	return is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ? $terms[0] : null;
}

/**
 * Erstes Format eines Inhalts (Taxonomie aus bid-catalog), sonst leer.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_format( WP_Post $post ): string {
	$terms = taxonomy_exists( 'bid_format' ) ? get_the_terms( $post, 'bid_format' ) : false;
	return is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ? $terms[0]->name : '';
}

/**
 * Bildfläche einer Karte: Beitragsbild oder ruhige Fläche.
 *
 * @param WP_Post $post Inhalt.
 * @param string  $size Bildgröße.
 */
function brauchichdoch_media( WP_Post $post, string $size = 'medium_large' ): string {
	$image = has_post_thumbnail( $post ) ? (string) get_the_post_thumbnail( $post, $size, array( 'loading' => 'lazy' ) ) : '';
	if ( '' === $image ) {
		return '<span class="bid-card__media bid-card__media--empty" aria-hidden="true"></span>';
	}
	return '<span class="bid-card__media">' . wp_kses_post( $image ) . '</span>';
}

/**
 * Eine Beitragskarte mit Bild, Format, Titel, Anriss und Meta-Zeile. Ausgabe ist escaped.
 *
 * @param WP_Post $post  Inhalt.
 * @param string  $extra Zusätzliche Klasse.
 */
function brauchichdoch_card( WP_Post $post, string $extra = '' ): string {
	$format   = brauchichdoch_format( $post );
	$category = brauchichdoch_category( $post );
	$meta     = array();
	if ( null !== $category ) {
		$meta[] = $category->name;
	}
	/* translators: %d: Minuten. */
	$meta[] = sprintf( __( '%d Min.', 'brauchichdoch' ), brauchichdoch_reading_minutes( $post ) );
	return '<li class="' . esc_attr( trim( 'bid-card ' . $extra ) ) . '"><a href="' . esc_url( (string) get_permalink( $post ) ) . '">'
		. brauchichdoch_media( $post )
		. ( '' !== $format ? '<span class="bid-card__format">' . esc_html( $format ) . '</span>' : '' )
		. '<strong class="bid-card__title">' . esc_html( get_the_title( $post ) ) . '</strong>'
		. '<span class="bid-card__excerpt">' . esc_html( wp_trim_words( get_the_excerpt( $post ), 20 ) ) . '</span>'
		. '<span class="bid-card__meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>'
		. '</a></li>';
}

/**
 * Inhaltstypen für Listen (aus bid-catalog, sonst nur Beiträge).
 *
 * @return string[]
 */
function brauchichdoch_content_types(): array {
	return function_exists( 'bid_catalog_content_types' ) ? bid_catalog_content_types() : array( 'post' );
}

/**
 * Ob ein Inhalt öffentlich gezeigt werden darf: ohne Welt oder in einer veröffentlichten Welt.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_is_listable( WP_Post $post ): bool {
	if ( ! function_exists( 'bid_catalog_world_of_post' ) || ! function_exists( 'bid_catalog_world_partners' ) ) {
		return true;
	}
	// Ohne Welt (null) frei; mit Welt nur, wenn sie veröffentlicht ist.
	return null === bid_catalog_world_partners( $post->ID ) || null !== bid_catalog_world_of_post( $post->ID );
}
