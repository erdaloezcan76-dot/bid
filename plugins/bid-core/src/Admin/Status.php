<?php
/**
 * Einträge des Systemstatus.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Admin;

/**
 * Sammelt Statuszeilen; andere Plugins ergänzen über den Filter bid_status_items.
 */
final class Status {

	public const OK    = 'ok';
	public const WARN  = 'warn';
	public const ERROR = 'error';

	/**
	 * Statuszeilen.
	 *
	 * @param string $environment Umgebungstyp.
	 * @return list<array{label: string, value: string, state: string, hint: string}>
	 */
	public static function items( string $environment ): array {
		$production = 'production' === $environment;
		$items      = array(
			array(
				'label' => __( 'Umgebung', 'bid-core' ),
				'value' => $environment,
				'state' => $production ? self::OK : self::WARN,
				'hint'  => $production
					? __( 'Öffentliche Seite: Suchmaschinen dürfen indexieren.', 'bid-core' )
					: __( 'Geschützt: noindex auf allen Seiten, robots.txt sperrt alles. Passwortschutz beim Hosting prüfen.', 'bid-core' ),
			),
			array(
				'label' => __( 'PHP', 'bid-core' ),
				'value' => PHP_VERSION,
				'state' => self::OK, // Das Plugin-Kopffeld „Requires PHP: 8.3“ verhindert ältere Versionen.
				'hint'  => __( 'Mindestens 8.3.', 'bid-core' ),
			),
		);

		foreach ( self::components() as $label => $function ) {
			$active  = function_exists( $function );
			$items[] = array(
				'label' => $label,
				'value' => $active ? __( 'aktiv', 'bid-core' ) : __( 'nicht aktiv', 'bid-core' ),
				'state' => $active ? self::OK : self::WARN,
				'hint'  => '',
			);
		}

		/**
		 * Weitere Statuszeilen ergänzen.
		 *
		 * @param list<array{label: string, value: string, state: string, hint: string}> $items Zeilen.
		 */
		$filtered = apply_filters( 'bid_status_items', $items );

		return is_array( $filtered ) ? array_values( $filtered ) : $items;
	}

	/**
	 * Erwartete Komponenten und ihre Erkennungsfunktion.
	 *
	 * @return array<string, string>
	 */
	public static function components(): array {
		return array(
			'bid-catalog'   => 'bid_catalog_worlds',
			'bid-sources'   => 'bid_sources_loaded',
			'bid-affiliate' => 'bid_affiliate_partners',
			'bid-advisor'   => 'bid_advisor_loaded',
		);
	}
}
