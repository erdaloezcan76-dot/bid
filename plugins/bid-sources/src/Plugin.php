<?php
/**
 * Startet bid-sources.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources;

/**
 * Legt die getrennten Tabellen an. Die Amazon-Anbindung folgt in Phase 1, Schritt 3.
 */
final class Plugin {

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		add_filter( 'bid_status_items', array( self::class, 'status' ) );
	}

	/**
	 * Aktivierung: Tabellen anlegen.
	 */
	public static function activate(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( Schema::create_statements( $wpdb->prefix, $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}
		update_option( 'bid_sources_schema', Schema::VERSION, false );
	}

	/**
	 * Statuszeile.
	 *
	 * @param list<array<string, string>> $items Zeilen.
	 * @return list<array<string, string>>
	 */
	public static function status( array $items ): array {
		$ok      = defined( 'BID_AMAZON_CREDENTIAL_ID' ) && defined( 'BID_AMAZON_CREDENTIAL_SECRET' );
		$items[] = array(
			'label' => __( 'Amazon-Zugang', 'bid-sources' ),
			'value' => $ok ? __( 'in wp-config.php hinterlegt', 'bid-sources' ) : __( 'fehlt', 'bid-sources' ),
			'state' => $ok ? 'ok' : 'warn',
			'hint'  => __( 'Zugangsdaten nur in wp-config.php, nie im Admin oder Repository.', 'bid-sources' ),
		);
		return $items;
	}
}
