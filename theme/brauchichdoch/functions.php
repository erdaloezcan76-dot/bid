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
