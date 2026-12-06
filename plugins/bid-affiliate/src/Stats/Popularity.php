<?php
/**
 * Sortierung nach Beliebtheit (ADR-0015): reine Logik ohne Datenbank.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Stats;

/**
 * Ordnet Einträge nach ihrer geglätteten Klickrate mit Zeitverfall.
 *
 * - Zeitverfall: Ein Tag zählt umso weniger, je älter er ist (Halbwertszeit in Tagen). So verdrängt nichts
 *   dauerhaft, was einmal gut lief.
 * - Geglättete Klickrate: (Klicks + Startvertrauen × Durchschnitt) / (gesehen + Startvertrauen). Neues ohne Daten
 *   steht damit beim Durchschnitt, nicht ganz hinten; ein einzelner Zufallsklick hebt nichts nach vorn.
 * - Mindestdatenmenge: Hat die ganze Liste zu wenig Sichtungen, bleibt die redaktionelle Reihenfolge.
 * - Plätze für Neues: Jeder n-te Platz geht an einen Eintrag mit noch wenig Daten (in redaktioneller Reihenfolge).
 */
final class Popularity {

	/**
	 * Gewicht eines Tages nach Alter.
	 *
	 * @param int $age       Alter in Tagen (0 = heute).
	 * @param int $half_life Halbwertszeit in Tagen.
	 */
	public static function weight( int $age, int $half_life ): float {
		return 0.5 ** ( max( 0, $age ) / max( 1, $half_life ) );
	}

	/**
	 * Geglättete Klickrate.
	 *
	 * @param float $seen   Gesehen (gewichtet).
	 * @param float $clicks Geklickt (gewichtet).
	 * @param float $mean   Durchschnittliche Klickrate aller Einträge.
	 * @param int   $prior  Startvertrauen in Sichtungen.
	 */
	public static function score( float $seen, float $clicks, float $mean, int $prior ): float {
		$prior = max( 1, $prior );
		return ( max( 0.0, $clicks ) + $prior * max( 0.0, $mean ) ) / ( max( 0.0, $seen ) + $prior );
	}

	/**
	 * Reihenfolge berechnen.
	 *
	 * @param string[]                                                             $keys     Einträge in redaktioneller Reihenfolge.
	 * @param array<string, array{seen: float, clicks: float}>                     $stats    Gewichtete Summen je Eintrag.
	 * @param float                                                                $mean     Durchschnittliche Klickrate.
	 * @param array{prior: int, min_item: int, min_total: int, explore_every: int} $settings Einstellungen.
	 * @return string[]
	 */
	public static function order( array $keys, array $stats, float $mean, array $settings ): array {
		$keys = array_values( array_unique( array_map( 'strval', $keys ) ) );
		if ( count( $keys ) < 2 ) {
			return $keys;
		}
		$total = 0.0;
		foreach ( $keys as $key ) {
			$total += (float) ( $stats[ $key ]['seen'] ?? 0.0 );
		}
		if ( $total < (float) $settings['min_total'] || $total <= 0.0 ) {
			return $keys; // Zu wenig Daten: redaktionelle Reihenfolge.
		}

		$scores = array();
		$fresh  = array();
		foreach ( $keys as $index => $key ) {
			$seen           = (float) ( $stats[ $key ]['seen'] ?? 0.0 );
			$scores[ $key ] = array( self::score( $seen, (float) ( $stats[ $key ]['clicks'] ?? 0.0 ), $mean, (int) $settings['prior'] ), -$index );
			if ( $seen < (float) $settings['min_item'] ) {
				$fresh[] = $key;
			}
		}
		$ranked = $keys;
		usort( $ranked, static fn( string $a, string $b ): int => $scores[ $b ] <=> $scores[ $a ] );

		$every = (int) $settings['explore_every'];
		if ( $every < 2 || array() === $fresh || count( $fresh ) === count( $keys ) ) {
			return $ranked;
		}
		$result = array();
		$placed = array();
		$count  = count( $keys );
		$filled = 0;
		for ( $slot = 1; $filled < $count; $slot++ ) {
			$pool = 0 === $slot % $every ? $fresh : $ranked;
			$next = null;
			foreach ( $pool as $key ) {
				if ( ! isset( $placed[ $key ] ) ) {
					$next = $key;
					break;
				}
			}
			if ( null === $next ) {
				foreach ( $ranked as $key ) {
					if ( ! isset( $placed[ $key ] ) ) {
						$next = $key;
						break;
					}
				}
			}
			if ( null === $next ) {
				break;
			}
			$placed[ $next ] = true;
			$result[]        = $next;
			++$filled;
		}
		return $result;
	}

	/**
	 * Einträge (z. B. Zeilen) nach einer berechneten Schlüssel-Reihenfolge umstellen; Unbekanntes bleibt hinten.
	 *
	 * @template T
	 * @param array<int, T> $rows  Einträge.
	 * @param string[]      $keys  Schlüssel je Eintrag (gleiche Reihenfolge wie $rows).
	 * @param string[]      $order Neue Reihenfolge der Schlüssel.
	 * @return list<T>
	 */
	public static function apply( array $rows, array $keys, array $order ): array {
		$rows   = array_values( $rows );
		$keys   = array_values( $keys );
		$by_key = array();
		$rest   = array();
		foreach ( $rows as $index => $row ) {
			$key = (string) ( $keys[ $index ] ?? '' );
			if ( '' === $key || isset( $by_key[ $key ] ) ) {
				$rest[] = $row;
				continue;
			}
			$by_key[ $key ] = $row;
		}
		$result = array();
		foreach ( $order as $key ) {
			if ( isset( $by_key[ $key ] ) ) {
				$result[] = $by_key[ $key ];
				unset( $by_key[ $key ] );
			}
		}
		return array_merge( $result, array_values( $by_key ), $rest );
	}
}
