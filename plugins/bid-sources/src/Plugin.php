<?php
/**
 * Startet bid-sources.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources;

/**
 * Legt die getrennten Tabellen an und meldet den Zustand der Amazon-Anbindung.
 */
final class Plugin {

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		add_filter( 'bid_status_items', array( self::class, 'status' ) );
		Amazon\Refresher::register();
		Amazon\Box::register();
	}

	/**
	 * Deaktivierung: geplante Läufe entfernen.
	 */
	public static function deactivate(): void {
		Amazon\Refresher::unschedule();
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
		$missing = Amazon\Credentials::missing();
		$usage   = Amazon\Client::usage();
		$items[] = array(
			'label' => __( 'Amazon-Zugang', 'bid-sources' ),
			'value' => array() === $missing
				? __( 'in wp-config.php hinterlegt', 'bid-sources' )
				/* translators: %s: Namen der fehlenden Konstanten. */
				: sprintf( __( 'fehlt: %s', 'bid-sources' ), implode( ', ', $missing ) ),
			'state' => array() === $missing ? 'ok' : 'warn',
			'hint'  => __( 'Zugangsdaten nur in wp-config.php oder als Umgebungsvariable, nie im Admin oder Repository.', 'bid-sources' ),
		);
		$items[] = array(
			'label' => __( 'Amazon-Anfragen heute', 'bid-sources' ),
			/* translators: 1: Anfragen heute, 2: Tageskontingent. */
			'value' => sprintf( __( '%1$d von %2$d', 'bid-sources' ), $usage->count, Amazon\Client::daily_limit() ),
			'state' => Amazon\Client::paused() ? 'warn' : 'ok',
			'hint'  => __( 'Bei Drosselung pausiert die Anbindung fünf Minuten.', 'bid-sources' ),
		);
		return $items;
	}
}
