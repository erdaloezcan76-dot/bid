<?php
/**
 * Drossel für Amazon-Anfragen: wenige Anfragen je Zeitfenster, Abstand zwischen Anfragen, Pause nach 429.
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
 * - nach einer Drosselung (HTTP 429) eine Pause, die bei wiederholter Drosselung wächst: 5, 15, 60, 180 Minuten.
 */
final class Throttle {

	public const OPTION        = 'bid_amazon_window';
	public const LIMIT_OPTION  = 'bid_amazon_window_limit';
	public const STREAK_OPTION = 'bid_amazon_throttle_streak';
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
	 * Pause nach der n-ten Drosselung in Folge, in Minuten (ohne WordPress testbar).
	 *
	 * @param int $streak Drosselungen in Folge (ab 1).
	 */
	public static function backoff_minutes( int $streak ): int {
		$steps = array( 5, 15, 60, 180 );
		return $steps[ max( 0, min( count( $steps ), $streak ) - 1 ) ];
	}

	/**
	 * Anfragen je Fenster aus den Einstellungen (1–60).
	 */
	public static function limit(): int {
		$limit = get_option( self::LIMIT_OPTION, self::DEFAULT_LIMIT );
		return is_numeric( $limit ) ? max( 1, min( 60, (int) $limit ) ) : self::DEFAULT_LIMIT;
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
		$gap = microtime( true ) - self::$last;
		if ( $gap < self::GAP ) {
			usleep( (int) ( ( self::GAP - $gap ) * 1000000 ) );
		}
		self::$last = microtime( true );
		return true;
	}

	/**
	 * Amazon hat gedrosselt: Pause setzen, die bei Wiederholung wächst. Gibt die Minuten zurück.
	 */
	public static function throttled(): int {
		$streak = (int) get_option( self::STREAK_OPTION, 0 ) + 1;
		update_option( self::STREAK_OPTION, $streak, false );
		$minutes = self::backoff_minutes( $streak );
		set_transient( Client::PAUSE_TRANSIENT, 1, $minutes * 60 );
		return $minutes;
	}

	/**
	 * Erfolgreiche Anfrage: Drosselungs-Serie zurücksetzen.
	 */
	public static function success(): void {
		if ( false !== get_option( self::STREAK_OPTION, false ) ) {
			delete_option( self::STREAK_OPTION );
		}
	}
}
