<?php
/**
 * Speicher für Amazon-Artikel.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use BrauchIchDoch\Sources\Schema;

/**
 * Liest und schreibt `bid_amazon_items`. Abgelaufene Inhalte werden geleert, nur die ASIN bleibt.
 */
final class Store {

	/**
	 * Tabellenname.
	 */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . Schema::AMAZON;
	}

	/**
	 * Artikel speichern oder ersetzen.
	 *
	 * @param array<string, mixed> $item Artikel aus dem Parser.
	 */
	public static function save( array $item ): void {
		global $wpdb;
		$wpdb->replace( self::table(), Freshness::row( $item, time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle, Cache folgt über get().
		wp_cache_delete( 'amazon_' . (string) ( $item['asin'] ?? '' ), 'bid_sources' );
		Shelf::changed();
	}

	/**
	 * ASIN zur Pflege vormerken (ohne Inhalte).
	 *
	 * @param string $asin ASIN.
	 */
	public static function track( string $asin ): void {
		global $wpdb;
		$asin = Parser::asin( $asin );
		if ( '' === $asin ) {
			return;
		}
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (asin) VALUES (%s)", $asin ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tabellenname aus Präfix und Konstante.
	}

	/**
	 * Gespeicherte Zeile, nur wenn die Inhalte noch gültig sind und nicht mit Werbeversprechen werben.
	 *
	 * @param string $asin ASIN.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $asin ): ?array {
		global $wpdb;
		$asin = Parser::asin( $asin );
		if ( '' === $asin ) {
			return null;
		}
		$row = wp_cache_get( 'amazon_' . $asin, 'bid_sources' );
		if ( ! is_array( $row ) ) {
			$table = self::table();
			$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE asin = %s", $asin ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tabellenname aus Präfix und Konstante.
			$row   = is_array( $row ) ? $row : array();
			wp_cache_set( 'amazon_' . $asin, $row, 'bid_sources', 300 );
		}
		if ( ! Freshness::content_valid( $row, time() ) ) {
			return null;
		}
		// Titel mit Testsieg, Rangplatz oder Garantie erscheinen nie (Claims, TEXTREGELN.md).
		return Claims::blocked( $row ) ? null : $row;
	}

	/**
	 * Alle vorgemerkten ASINs mit Ablaufzeit.
	 *
	 * @return array<string, string|null>
	 */
	public static function expiries(): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT asin, content_expires_at FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- keine Eingaben, Tabellenname aus Präfix und Konstante.
		$list  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$list[ (string) $row['asin'] ] = null === $row['content_expires_at'] ? null : (string) $row['content_expires_at'];
		}
		return $list;
	}

	/**
	 * Abgelaufene Inhalte leeren (höchstens 24 Stunden speichern, Bilder nie als Datei).
	 */
	public static function purge_expired(): int {
		global $wpdb;
		$table = self::table();
		$sql   = "UPDATE {$table} SET title = NULL, brand = NULL, features = NULL, image_url = NULL, detail_url = NULL, sales_rank = NULL, specs = NULL, parent_asin = NULL, available = 0 WHERE content_expires_at IS NOT NULL AND content_expires_at <= %s";
		$count = (int) $wpdb->query( $wpdb->prepare( $sql, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Tabellenname aus Präfix und Konstante.
		if ( $count > 0 ) {
			Shelf::changed();
		}
		return $count;
	}

	/**
	 * Von Amazon nicht mehr gelieferte ASINs: Inhalte sofort leeren.
	 *
	 * @param string[] $asins ASINs.
	 */
	public static function invalidate( array $asins ): void {
		global $wpdb;
		$table = self::table();
		foreach ( $asins as $asin ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET title = NULL, detail_url = NULL, image_url = NULL, specs = NULL, content_expires_at = %s WHERE asin = %s", gmdate( 'Y-m-d H:i:s' ), $asin ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tabellenname aus Präfix und Konstante.
			wp_cache_delete( 'amazon_' . $asin, 'bid_sources' );
		}
		if ( array() !== $asins ) {
			Shelf::changed();
		}
	}
}
