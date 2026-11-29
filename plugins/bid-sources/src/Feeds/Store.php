<?php
/**
 * Speicher der Partner-Artikel.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Feeds;

use BrauchIchDoch\Sources\Schema;

/**
 * Schreibt, liest und räumt Artikel in `{prefix}bid_feed_items`. Nie Amazon-Daten (ADR-0003).
 */
final class Store {

	public const CACHE_GROUP = 'bid_feed';

	/**
	 * Tabellenname.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . Schema::FEED;
	}

	/**
	 * Ablaufzeit eines Imports: doppelter Importabstand, damit ein ausgefallener Lauf nichts leert.
	 *
	 * @param int $now            Zeitpunkt (Unix).
	 * @param int $interval_hours Importabstand.
	 */
	public static function expires_at( int $now, int $interval_hours ): int {
		return $now + 2 * max( 1, $interval_hours ) * 3600;
	}

	/**
	 * Schreibt Artikel (neu oder aktualisiert über Partner und Artikelnummer).
	 *
	 * @param string                     $partner  Partnerschlüssel.
	 * @param string                     $run      Kennung des Importlaufs.
	 * @param list<array<string, mixed>> $articles Geprüfte Artikel aus Mapping::article().
	 * @param int                        $expires  Ablaufzeit (Unix).
	 * @return int Anzahl geschriebener Artikel.
	 */
	public static function upsert( string $partner, string $run, array $articles, int $expires ): int {
		global $wpdb;
		$count   = 0;
		$now     = gmdate( 'Y-m-d H:i:s' );
		$expires = gmdate( 'Y-m-d H:i:s', $expires );
		foreach ( $articles as $article ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Massendaten in eigener Tabelle.
			$done   = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (partner, product_id, ean, title, brand, category, world, image_url, tracking_url, price_cents, shipping_cents, currency, in_stock, run_id, imported_at, expires_at)
					VALUES (%s, %s, NULLIF(%s, \'\'), %s, NULLIF(%s, \'\'), NULLIF(%s, \'\'), NULLIF(%s, \'\'), NULLIF(%s, \'\'), %s, NULLIF(%s, \'\'), NULLIF(%s, \'\'), %s, %d, %s, %s, %s)
					ON DUPLICATE KEY UPDATE ean = VALUES(ean), title = VALUES(title), brand = VALUES(brand), category = VALUES(category), world = VALUES(world), image_url = VALUES(image_url), tracking_url = VALUES(tracking_url), price_cents = VALUES(price_cents), shipping_cents = VALUES(shipping_cents), currency = VALUES(currency), in_stock = VALUES(in_stock), run_id = VALUES(run_id), imported_at = VALUES(imported_at), expires_at = VALUES(expires_at)',
					self::table(),
					$partner,
					(string) $article['product_id'],
					(string) $article['ean'],
					(string) $article['title'],
					(string) $article['brand'],
					(string) $article['category'],
					(string) ( $article['world'] ?? '' ),
					(string) $article['image_url'],
					(string) $article['tracking_url'],
					null === $article['price_cents'] ? '' : (string) $article['price_cents'],
					null === $article['shipping_cents'] ? '' : (string) $article['shipping_cents'],
					(string) $article['currency'],
					empty( $article['in_stock'] ) ? 0 : 1,
					$run,
					$now,
					$expires
				)
			);
			$count += false === $done ? 0 : 1;
			wp_cache_delete( $partner . ':' . $article['product_id'], self::CACHE_GROUP );
		}
		return $count;
	}

	/**
	 * Entfernt Artikel eines Partners, die im aktuellen Lauf nicht mehr im Feed standen.
	 *
	 * @param string $partner Partnerschlüssel.
	 * @param string $run     Kennung des Importlaufs.
	 * @return int Anzahl entfernter Artikel.
	 */
	public static function remove_stale( string $partner, string $run ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$removed = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE partner = %s AND ( run_id IS NULL OR run_id <> %s )', self::table(), $partner, $run ) );
		return is_int( $removed ) ? $removed : 0;
	}

	/**
	 * Ein gültiger Artikel (nicht abgelaufen), sonst null.
	 *
	 * @param string $partner    Partnerschlüssel.
	 * @param string $product_id Artikelnummer im Feed.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $partner, string $product_id ): ?array {
		global $wpdb;
		$key = $partner . ':' . $product_id;
		$row = wp_cache_get( $key, self::CACHE_GROUP );
		if ( ! is_array( $row ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- eigene Tabelle, Objekt-Cache darüber.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE partner = %s AND product_id = %s', self::table(), $partner, $product_id ), ARRAY_A );
			if ( ! is_array( $row ) ) {
				return null;
			}
			wp_cache_set( $key, $row, self::CACHE_GROUP, 600 );
		}
		return self::valid( $row, time() ) ? $row : null;
	}

	/**
	 * Ist die Zeile noch gültig?
	 *
	 * @param array<string, mixed> $row Zeile.
	 * @param int                  $now Zeitpunkt (Unix).
	 */
	public static function valid( array $row, int $now ): bool {
		$value = (string) ( $row['expires_at'] ?? '' );
		if ( '' === $value ) {
			return false;
		}
		$expires = strtotime( $value . ' UTC' );
		return false !== $expires && $expires > $now;
	}

	/**
	 * Anzahl der Artikel je Partner.
	 *
	 * @param string $partner Partnerschlüssel.
	 */
	public static function count( string $partner ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, nur im Admin.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE partner = %s', self::table(), $partner ) );
	}

	/**
	 * Entfernt abgelaufene Artikel aller Partner.
	 *
	 * @return int Anzahl entfernter Artikel.
	 */
	public static function purge_expired(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$removed = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at IS NOT NULL AND expires_at < %s', self::table(), gmdate( 'Y-m-d H:i:s' ) ) );
		return is_int( $removed ) ? $removed : 0;
	}

	/**
	 * Anzahl der Artikel je Welt (für den Admin und die Startbedingungen).
	 *
	 * @return array<string, int> Welt-Schlüssel => Anzahl; '' = ohne Welt.
	 */
	public static function count_by_world(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, nur im Admin.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT COALESCE(world, \'\') AS world, COUNT(*) AS items FROM %i GROUP BY world', self::table() ), ARRAY_A );
		$counts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['world'] ] = (int) $row['items'];
		}
		return $counts;
	}
}
