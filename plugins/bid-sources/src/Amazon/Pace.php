<?php
/**
 * Tempo der Amazon-Abfragen: Tagesbudget je Seite, langsamer nach Drosselung, Erneuerung über den Tag verteilt.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Nachtrag von E vom 08.12.2026:
 *
 * - Mehrere Seiten teilen sich denselben Amazon-Partnerzugang und damit dessen Anfragen-Grenze. Jede Seite hat
 *   darum ein eigenes, einstellbares Tagesbudget (`bid_amazon_site_budget`, Standard 1.500).
 * - Meldet Amazon eine Drosselung („RequestThrottled“, HTTP 429), pausiert die Seite (Backoff) und fragt danach
 *   für den Rest des Tages (UTC) nur halb so schnell: halbes Fenster in Throttle, doppelter Abstand,
 *   halbes Laufbudget in RunGuard.
 * - Die tägliche Erneuerung läuft gleichmäßig über den Tag statt in Schüben: je Stunde höchstens ein
 *   Zweiundzwanzigstel der Regale (Beiträge: ein 168stel, sie werden wöchentlich erneuert). Leere Boxen und
 *   Boxen, auf die gerade jemand wartet, gehen immer vor und zählen nicht mit.
 */
final class Pace {

	public const SITE_BUDGET_OPTION  = 'bid_amazon_site_budget';
	public const DEFAULT_SITE_BUDGET = 1500;
	public const MAX_SITE_BUDGET     = 8640;
	public const SLOW_OPTION         = 'bid_amazon_slow_day';
	public const SPREAD_OPTION       = 'bid_amazon_spread';
	public const TERM_HOURS          = 22;
	public const POST_HOURS          = 168;

	/**
	 * Tagesbudget dieser Seite (1 bis 8.640 Anfragen).
	 */
	public static function site_budget(): int {
		return self::clean_budget( get_option( self::SITE_BUDGET_OPTION, self::DEFAULT_SITE_BUDGET ) );
	}

	/**
	 * Eingabe für das Tagesbudget bereinigen (ohne WordPress testbar).
	 *
	 * @param mixed $value Wert.
	 */
	public static function clean_budget( mixed $value ): int {
		return is_numeric( $value ) ? max( 1, min( self::MAX_SITE_BUDGET, (int) $value ) ) : self::DEFAULT_SITE_BUDGET;
	}

	/**
	 * Fragt die Seite heute langsamer (ohne WordPress testbar)?
	 *
	 * @param mixed  $stored Gespeicherter Tag der letzten Drosselung.
	 * @param string $today  Heute (Y-m-d, UTC).
	 */
	public static function slow_on( mixed $stored, string $today ): bool {
		return is_string( $stored ) && $stored === $today;
	}

	/**
	 * Heute langsamer, weil Amazon gedrosselt hat?
	 */
	public static function slow(): bool {
		return self::slow_on( get_option( self::SLOW_OPTION ), gmdate( 'Y-m-d' ) );
	}

	/**
	 * Drosselung gemeldet: für den Rest des Tages langsamer.
	 */
	public static function mark_slow(): void {
		update_option( self::SLOW_OPTION, gmdate( 'Y-m-d' ), false );
	}

	/**
	 * Wert halbieren, wenn heute langsamer gefragt wird (ohne WordPress testbar).
	 *
	 * @param int  $value Normaler Wert.
	 * @param bool $slow  Langsamer.
	 */
	public static function halve( int $value, bool $slow ): int {
		return $slow ? max( 1, intdiv( $value, 2 ) ) : $value;
	}

	/**
	 * Erneuerungen je Stunde, damit alles in der Frist einmal drankommt (ohne WordPress testbar).
	 *
	 * @param int $total Anzahl der Boxen.
	 * @param int $hours Frist in Stunden.
	 */
	public static function quota( int $total, int $hours ): int {
		return $total <= 0 ? 0 : (int) ceil( $total / max( 1, $hours ) );
	}

	/**
	 * Fällige Boxen trennen: dringend (nie gefüllt oder jemand wartet) und reine Erneuerung (ohne WordPress testbar).
	 * Die Reihenfolge bleibt.
	 *
	 * @param int[]                                          $due    Fällige IDs in Reihenfolge.
	 * @param array<string, array{seen: int, pending: bool}> $boxes  Gesehene Boxen.
	 * @param string                                         $prefix term oder post.
	 * @param array<int, bool>                               $unfilled Nie gefüllt je ID.
	 * @return array{urgent: list<int>, renew: list<int>}
	 */
	public static function split( array $due, array $boxes, string $prefix, array $unfilled ): array {
		$urgent = array();
		$renew  = array();
		foreach ( $due as $id ) {
			$id = (int) $id;
			if ( ! empty( $unfilled[ $id ] ) || ! empty( $boxes[ $prefix . ':' . $id ]['pending'] ) ) {
				$urgent[] = $id;
			} else {
				$renew[] = $id;
			}
		}
		return array(
			'urgent' => $urgent,
			'renew'  => $renew,
		);
	}

	/**
	 * Zähler der laufenden Stunde (ohne WordPress testbar).
	 *
	 * @param mixed  $stored Gespeicherter Zustand.
	 * @param string $hour   Laufende Stunde (Y-m-d H, UTC).
	 * @return array{hour: string, used: array<string, int>}
	 */
	public static function spread_state( mixed $stored, string $hour ): array {
		if ( ! is_array( $stored ) || ( $stored['hour'] ?? '' ) !== $hour || ! is_array( $stored['used'] ?? null ) ) {
			return array(
				'hour' => $hour,
				'used' => array(),
			);
		}
		$used = array();
		foreach ( $stored['used'] as $key => $count ) {
			if ( is_numeric( $count ) ) {
				$used[ (string) $key ] = max( 0, (int) $count );
			}
		}
		return array(
			'hour' => $hour,
			'used' => $used,
		);
	}

	/**
	 * Wie viele Erneuerungen dieser Art in der laufenden Stunde noch erlaubt sind.
	 *
	 * @param string $kind  Art (z. B. terms, posts, extras).
	 * @param int    $total Anzahl der Boxen dieser Art.
	 * @param int    $hours Frist in Stunden.
	 */
	public static function renew_left( string $kind, int $total, int $hours ): int {
		$state = self::spread_state( get_option( self::SPREAD_OPTION ), gmdate( 'Y-m-d H' ) );
		return max( 0, self::quota( $total, $hours ) - ( $state['used'][ $kind ] ?? 0 ) );
	}

	/**
	 * Erneuerungen dieser Art in der laufenden Stunde zählen.
	 *
	 * @param string $kind  Art.
	 * @param int    $count Anzahl.
	 */
	public static function renewed( string $kind, int $count ): void {
		if ( $count <= 0 ) {
			return;
		}
		$state                  = self::spread_state( get_option( self::SPREAD_OPTION ), gmdate( 'Y-m-d H' ) );
		$state['used'][ $kind ] = ( $state['used'][ $kind ] ?? 0 ) + $count;
		update_option( self::SPREAD_OPTION, $state, false );
	}

	/**
	 * Diese Runde: alle dringenden, dann Erneuerungen im Rahmen der Stundenquote, höchstens $max zusammen
	 * (ohne WordPress testbar).
	 *
	 * @param array{urgent: list<int>, renew: list<int>} $split Getrennte Liste.
	 * @param int                                        $left  Erlaubte Erneuerungen in dieser Stunde.
	 * @param int                                        $max   Höchstzahl je Lauf.
	 * @return array{ids: list<int>, renew: int, more: bool}
	 */
	public static function pick( array $split, int $left, int $max ): array {
		$urgent = array_slice( $split['urgent'], 0, max( 0, $max ) );
		$room   = max( 0, min( $left, $max - count( $urgent ) ) );
		$renew  = array_slice( $split['renew'], 0, $room );
		return array(
			'ids'   => array_merge( $urgent, $renew ),
			'renew' => count( $renew ),
			// Ein baldiger Folgelauf nur für dringende Boxen; Erneuerungen warten auf die nächste Stunde.
			'more'  => count( $split['urgent'] ) > count( $urgent ),
		);
	}
}
