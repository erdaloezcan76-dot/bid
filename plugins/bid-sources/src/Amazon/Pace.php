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
	public const BURST_OPTION        = 'bid_amazon_burst_until';
	public const BURST_SECONDS       = 7200;

	/**
	 * Tagesbudget dieser Seite (0 = keine eigene Grenze, sonst 1 bis 8.640 Anfragen).
	 */
	public static function site_budget(): int {
		return self::clean_budget( get_option( self::SITE_BUDGET_OPTION, self::DEFAULT_SITE_BUDGET ) );
	}

	/**
	 * Eingabe für das Tagesbudget bereinigen (ohne WordPress testbar). 0 heißt: keine eigene Grenze, es gilt nur das
	 * Tageskontingent des Zugangs.
	 *
	 * @param mixed $value Wert.
	 */
	public static function clean_budget( mixed $value ): int {
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT_SITE_BUDGET;
		}
		return (int) $value <= 0 ? 0 : min( self::MAX_SITE_BUDGET, (int) $value );
	}

	/**
	 * Wirksames Tageslimit aus Kontingent des Zugangs und Budget der Seite (ohne WordPress testbar).
	 *
	 * @param int $account Tageskontingent des Zugangs.
	 * @param int $site    Budget der Seite (0 = keine eigene Grenze).
	 */
	public static function effective_limit( int $account, int $site ): int {
		return $site <= 0 ? max( 0, $account ) : min( max( 0, $account ), $site );
	}

	/**
	 * Fragt die Seite heute langsamer (ohne WordPress testbar)?
	 *
	 * @param mixed  $stored Gespeicherter Tag der letzten Drosselung.
	 * @param string $today  Heute (Y-m-d, UTC).
	 */
	public static function slow_on( mixed $stored, string $today ): bool {
		return self::slow_state( $stored, $today )['count'] > 0;
	}

	/**
	 * Drosselungen heute (ohne WordPress testbar). Älterer Speicherstand war nur das Datum.
	 *
	 * @param mixed  $stored Gespeicherter Stand.
	 * @param string $today  Heute (Y-m-d, UTC).
	 * @return array{day: string, count: int}
	 */
	public static function slow_state( mixed $stored, string $today ): array {
		if ( is_string( $stored ) && $stored === $today ) {
			return array(
				'day'   => $today,
				'count' => 1,
			);
		}
		if ( is_array( $stored ) && ( $stored['day'] ?? '' ) === $today && is_numeric( $stored['count'] ?? null ) ) {
			return array(
				'day'   => $today,
				'count' => max( 0, (int) $stored['count'] ),
			);
		}
		return array(
			'day'   => $today,
			'count' => 0,
		);
	}

	/**
	 * Wie oft Amazon heute gedrosselt hat.
	 */
	public static function throttles_today(): int {
		return self::slow_state( get_option( self::SLOW_OPTION ), gmdate( 'Y-m-d' ) )['count'];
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
		$state = self::slow_state( get_option( self::SLOW_OPTION ), gmdate( 'Y-m-d' ) );
		++$state['count'];
		update_option( self::SLOW_OPTION, $state, false );
	}

	/**
	 * Läuft zügiges Laden (ohne WordPress testbar)?
	 *
	 * @param mixed $stored Ende als Unix-Zeit.
	 * @param int   $now    Jetzt.
	 */
	public static function burst_on( mixed $stored, int $now ): bool {
		return is_numeric( $stored ) && (int) $stored > $now && (int) $stored - $now <= self::BURST_SECONDS;
	}

	/**
	 * Zügiges Laden aktiv (Knopf „Offene Boxen jetzt laden“, höchstens 2 Stunden)?
	 */
	public static function burst(): bool {
		return self::burst_on( get_option( self::BURST_OPTION ), time() );
	}

	/**
	 * Ende des zügigen Ladens (0 = aus).
	 */
	public static function burst_until(): int {
		$until = get_option( self::BURST_OPTION );
		return self::burst_on( $until, time() ) ? (int) $until : 0;
	}

	/**
	 * Zügiges Laden starten.
	 */
	public static function start_burst(): void {
		update_option( self::BURST_OPTION, time() + self::BURST_SECONDS, false );
	}

	/**
	 * Zügiges Laden beenden (nichts mehr offen).
	 */
	public static function stop_burst(): void {
		delete_option( self::BURST_OPTION );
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
