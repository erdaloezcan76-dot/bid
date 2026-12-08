<?php
/**
 * Drossel für Amazon-Anfragen: wenige Anfragen je Zeitfenster, Abstand zwischen Anfragen.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Hält alle Amazon-Abrufe klein und gleichmäßig verteilt (Wunsch von E, 06.12.2026), damit Amazon nicht drosselt:
 *
 * - höchstens eine Anfrage je 1,1 Sekunden (die Creators API erlaubt etwa eine je Sekunde),
 * - höchstens `bid_amazon_window_limit` Anfragen je 10 Minuten (Standard 20, also höchstens 120 je Stunde),
 *   egal wie viele Hintergrundaufgaben gerade laufen; ist das Fenster voll, warten alle bis zum nächsten,
 * - Pausen nach Störungen (429, 401/403, Serverfehler) regelt Backoff.
 */
final class Throttle {

	public const OPTION        = 'bid_amazon_window';
	public const LIMIT_OPTION  = 'bid_amazon_window_limit';
	public const WINDOW        = 600;
	public const DEFAULT_LIMIT = 20;
	public const GAP           = 1.1;

	/**
	 * Zeitpunkt der letzten Anfrage in diesem Aufruf.
	 *
	 * @var float
	 */
	private static float $last = 0.0;

	/**
	 * Zustand des aktuellen Fensters (ohne WordPress testbar): neues Fenster, wenn das alte abgelaufen ist.
	 *
	 * @param mixed $stored Gespeicherter Zustand.
	 * @param int   $now    Jetzt (Unix-Zeit).
	 * @return array{start: int, count: int}
	 */
	public static function state( mixed $stored, int $now ): array {
		$start = is_array( $stored ) && is_numeric( $stored['start'] ?? null ) ? (int) $stored['start'] : 0;
		$count = is_array( $stored ) && is_numeric( $stored['count'] ?? null ) ? max( 0, (int) $stored['count'] ) : 0;
		if ( $now - $start >= self::WINDOW || $start > $now ) {
			return array(
				'start' => $now,
				'count' => 0,
			);
		}
		return array(
			'start' => $start,
			'count' => $count,
		);
	}

	/**
	 * Anfragen je Fenster aus den Einstellungen (1–60).
	 */
	public static function limit(): int {
		$limit = get_option( self::LIMIT_OPTION, self::DEFAULT_LIMIT );
		$limit = is_numeric( $limit ) ? max( 1, min( 60, (int) $limit ) ) : self::DEFAULT_LIMIT;
		// Nach einer Drosselung durch Amazon bis Tagesende nur halb so viele (Pace).
		return Pace::halve( $limit, Pace::slow() );
	}

	/**
	 * Ist das aktuelle Fenster voll?
	 */
	public static function full(): bool {
		return self::state( get_option( self::OPTION ), time() )['count'] >= self::limit();
	}

	/**
	 * Eine Anfrage anmelden: wartet den Mindestabstand ab und zählt sie im Fenster. False, wenn das Fenster voll ist.
	 */
	public static function take(): bool {
		$state = self::state( get_option( self::OPTION ), time() );
		if ( $state['count'] >= self::limit() ) {
			return false;
		}
		++$state['count'];
		update_option( self::OPTION, $state, false );
		$min = Pace::slow() ? self::GAP * 2 : self::GAP;
		$gap = microtime( true ) - self::$last;
		if ( $gap < $min ) {
			usleep( (int) ( ( $min - $gap ) * 1000000 ) );
		}
		self::$last = microtime( true );
		return true;
	}
}
