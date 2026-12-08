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
		add_action( 'admin_init', array( self::class, 'maybe_upgrade' ) );
		Amazon\Claims::register();
		Amazon\Refresher::register();
		Amazon\Demand::register();
		Amazon\Box::register();
		Amazon\Shelf::register();
		Amazon\Extras::register();
		Amazon\InPost::register();
		Amazon\TextLinkOutput::register();
		Amazon\DefaultKeywords::register();
		Amazon\PostShelf::register();
		Amazon\Duel::register();
		Amazon\Compare::register();
		Amazon\Variants::register();
		if ( is_admin() ) {
			Amazon\ProductsPage::register();
		}
		Feeds\Importer::register();
		Feeds\Box::register();
		Feeds\AdminPage::register();
	}

	/**
	 * Tabellen nachziehen, wenn sich das Schema geändert hat (z. B. nach einem Datei-Upload ohne Aktivierung).
	 */
	public static function maybe_upgrade(): void {
		if ( Schema::VERSION !== get_option( 'bid_sources_schema' ) ) {
			self::activate();
		}
	}

	/**
	 * Deaktivierung: geplante Läufe entfernen.
	 */
	public static function deactivate(): void {
		Amazon\Refresher::unschedule();
		wp_clear_scheduled_hook( Amazon\Demand::QUEUE_HOOK );
		Amazon\Shelf::unschedule();
		Amazon\Extras::unschedule();
		Amazon\DefaultKeywords::unschedule();
		Amazon\Duel::unschedule();
		Amazon\Variants::unschedule();
		Feeds\Importer::unschedule();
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
			'state' => Amazon\Backoff::paused() ? 'warn' : 'ok',
			'hint'  => __( 'Nach Störungen pausiert die Anbindung mit wachsender Pause und läuft danach von selbst weiter. Bis dahin zeigen die Boxen Ersatzkacheln.', 'bid-sources' ),
		);
		foreach ( Feeds\Source::partners() as $partner ) {
			$status  = Feeds\Importer::status( $partner['slug'] );
			$state   = (string) ( $status['state'] ?? '' );
			$items[] = array(
				/* translators: %s: Name des Partners. */
				'label' => sprintf( __( 'Feed %s', 'bid-sources' ), $partner['name'] ),
				'value' => Feeds\AdminPage::state_label( $state ),
				'state' => Feeds\Importer::FAILED === $state || '' === Feeds\Source::url( $partner['slug'] ) ? 'warn' : 'ok',
				'hint'  => '' === Feeds\Source::url( $partner['slug'] )
					/* translators: %s: Name der Konstante. */
					? sprintf( __( 'Feed-Adresse fehlt: %s in wp-config.php.', 'bid-sources' ), Feeds\Source::constant_name( $partner['slug'] ) )
					: (string) ( $status['message'] ?? '' ),
			);
		}
		return $items;
	}
}
