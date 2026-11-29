<?php
/**
 * Theme-Funktionen: nur Darstellung, keine Geschäftslogik (ADR-0002).
 *
 * @package BrauchIchDoch\Theme
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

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
		if ( ! is_singular( 'post' ) || ! brauchichdoch_has_partner_links( $html ) ) {
			return $html;
		}
		$note = '<p class="bid-ad-note">' . esc_html__( 'Anzeige: Dieser Beitrag enthält Partnerlinks (*). Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'brauchichdoch' ) . '</p>';
		return $note . $html;
	}
);
