<?php
/**
 * Amazon-Produkte nach eigenen Klicks ordnen (ADR-0014).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Brücke zum Filter `bid_popularity_order` aus bid-affiliate.
 *
 * Grundlage sind nur eigene Zählungen (gesehen, geklickt) je ASIN, keine Amazon-Daten. Amazon-Inhalte werden
 * nicht verändert, nur die Reihenfolge der Karten. Listen mit Amazon-Rang oder Nummern ordnet Shelf nicht um.
 * Ohne bid-affiliate, ohne genug Daten oder abgeschaltet bleibt alles in der bisherigen Reihenfolge.
 */
final class Popular {

	/**
	 * Schlüssel einer Zeile: „a“ + ASIN oder leer.
	 *
	 * @param array<string, mixed> $row Zeile.
	 */
	public static function key( array $row ): string {
		$asin = strtoupper( (string) ( $row['asin'] ?? '' ) );
		return 1 === preg_match( '/^[A-Z0-9]{10}$/', $asin ) ? 'a' . $asin : '';
	}

	/**
	 * Rangfolge (Schlüssel => Platz) für eine Menge an Zeilen.
	 *
	 * @param list<array<string, mixed>> $rows    Zeilen.
	 * @param string                     $context Stelle.
	 * @return array<string, int>
	 */
	public static function ranks( array $rows, string $context ): array {
		$keys = array();
		foreach ( $rows as $row ) {
			$key = self::key( $row );
			if ( '' !== $key ) {
				$keys[ $key ] = true;
			}
		}
		if ( count( $keys ) < 2 ) {
			return array();
		}
		/**
		 * Schlüssel nach Beliebtheit ordnen (bid-affiliate).
		 *
		 * @param string[] $keys    Schlüssel in bisheriger Reihenfolge.
		 * @param string   $context Stelle.
		 */
		$keys  = array_keys( $keys );
		$order = apply_filters( 'bid_popularity_order', $keys, $context );
		if ( ! is_array( $order ) || array_values( $order ) === $keys ) {
			return array();
		}
		return array_flip( array_values( array_filter( $order, 'is_string' ) ) );
	}

	/**
	 * Zeilen nach einer Rangfolge ordnen (ohne WordPress testbar). Unbekanntes bleibt in alter Reihenfolge hinten.
	 *
	 * @param list<array<string, mixed>> $rows  Zeilen.
	 * @param array<string, int>         $ranks Rangfolge.
	 * @return list<array<string, mixed>>
	 */
	public static function sort( array $rows, array $ranks ): array {
		if ( array() === $ranks ) {
			return array_values( $rows );
		}
		$indexed = array();
		foreach ( array_values( $rows ) as $index => $row ) {
			$indexed[] = array( $ranks[ self::key( $row ) ] ?? PHP_INT_MAX, $index, $row );
		}
		usort( $indexed, static fn( array $a, array $b ): int => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
		return array_map( static fn( array $entry ): array => $entry[2], $indexed );
	}

	/**
	 * Zeilen eines Regals ordnen.
	 *
	 * @param list<array<string, mixed>> $rows    Zeilen.
	 * @param string                     $context Stelle.
	 * @return list<array<string, mixed>>
	 */
	public static function rows( array $rows, string $context ): array {
		return self::sort( $rows, self::ranks( array_values( $rows ), $context ) );
	}

	/**
	 * Mehrere Listen mit einer gemeinsamen Abfrage ordnen; die Listen selbst bleiben, wie sie sind.
	 *
	 * @param list<array{name: string, rows: list<array<string, mixed>>, label: string}> $lists   Listen.
	 * @param string                                                                     $context Stelle.
	 * @return list<array{name: string, rows: list<array<string, mixed>>, label: string}>
	 */
	public static function lists( array $lists, string $context ): array {
		$all = array();
		foreach ( $lists as $list ) {
			foreach ( $list['rows'] as $row ) {
				$all[] = $row;
			}
		}
		$ranks = self::ranks( $all, $context );
		if ( array() === $ranks ) {
			return $lists;
		}
		foreach ( $lists as $index => $list ) {
			$lists[ $index ]['rows'] = self::sort( $list['rows'], $ranks );
		}
		return $lists;
	}
}
