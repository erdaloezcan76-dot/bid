<?php
/**
 * Plugin Name: BrauchIchDoch Testumgebung – Zugangsschutz
 * Description: Nur angemeldete Nutzer sehen die Seite, Suchmaschinen werden ausgesperrt (ADR-0004). Nur bis zur Freigabe des Starts verwenden.
 *
 * @package BrauchIchDoch\Deploy
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'send_headers',
	static function (): void {
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}
);

add_filter(
	'wp_robots',
	static function ( array $robots ): array {
		unset( $robots['index'], $robots['follow'], $robots['max-image-preview'] );
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		return $robots;
	},
	99
);

add_action(
	'template_redirect',
	static function (): void {
		// robots.txt bleibt erreichbar, damit Suchmaschinen das „Disallow: /“ lesen; das Favicon für den Browser-Tab.
		if ( is_robots() || is_favicon() || is_user_logged_in() ) {
			return;
		}
		// Datenschutz-Scan aus bid-core: Einmal-Schlüssel, 10 Minuten gültig, Aufruf wird nicht zwischengespeichert.
		if ( apply_filters( 'bid_staging_gate_pass', false ) ) {
			return;
		}
		nocache_headers();
		// LiteSpeed Cache: die Weiterleitung zur Anmeldung nie zwischenspeichern (ADR-0009).
		do_action( 'litespeed_control_set_nocache', 'bid staging gate' );
		wp_safe_redirect( wp_login_url( home_url( add_query_arg( array() ) ) ) );
		exit;
	},
	0
);

add_filter(
	'rest_authentication_errors',
	static function ( $result ) {
		if ( ! empty( $result ) || is_user_logged_in() ) {
			return $result;
		}
		return new WP_Error( 'bid_staging', 'Testumgebung: Anmeldung erforderlich.', array( 'status' => 401 ) );
	}
);

add_filter( 'robots_txt', static fn(): string => "User-agent: *\nDisallow: /\n", 99 );
