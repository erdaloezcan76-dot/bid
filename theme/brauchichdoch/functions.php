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
