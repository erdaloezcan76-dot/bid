<?php
/**
 * Plugin Name: BrauchIchDoch Testumgebung – Ersteinrichtung
 * Description: Aktiviert einmalig Plugins und Theme und setzt Grundeinstellungen (wp-cli des Hosters läuft mit älterem PHP). Danach entfernen.
 *
 * @package BrauchIchDoch\Deploy
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || version_compare( PHP_VERSION, '8.3', '<' ) || get_option( 'bid_setup_done' ) ) {
			return;
		}
		update_option( 'bid_setup_done', gmdate( 'c' ), false );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$log = array();
		foreach ( array( 'bid-core', 'bid-catalog', 'bid-sources', 'bid-affiliate', 'bid-advisor' ) as $slug ) {
			$result = activate_plugin( $slug . '/' . $slug . '.php' );
			$log[]  = $slug . ': ' . ( is_wp_error( $result ) ? $result->get_error_message() : 'ok' );
		}
		if ( wp_get_theme( 'brauchichdoch' )->exists() ) {
			switch_theme( 'brauchichdoch' );
			$log[] = 'theme: ok';
		}
		update_option( 'blogname', 'Brauch ich doch!' );
		update_option( 'blogdescription', '' );
		update_option( 'blog_public', '0' );
		update_option( 'timezone_string', 'Europe/Berlin' );
		update_option( 'permalink_structure', '/%postname%/' );
		flush_rewrite_rules( true );
		update_option( 'bid_setup_log', implode( "\n", $log ), false );
	},
	1
);
