<?php
/**
 * Störungsschutz für Amazon-Anfragen: wachsende Pause je Fehlerart, automatisch zurück.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Pause nach Fehlern, gültig für alle Abfragen (Auftrag „Amazon-Boxen sparsam“, 08.12.2026):
 *
 * - `throttle` (HTTP 429): 5 Minuten, dann jeweils doppelt so lang, höchstens 60 Minuten. `Retry-After` geht vor (mindestens 60 Sekunden).
 * - `auth` (401/403, Token-Fehler, z. B. „AssociateNotEligible“): 30 Minuten, wachsend bis höchstens 6 Stunden.
 * - `server` (5xx, Zeitüberschreitung, Netz): erst ab dem dritten Fehler in Folge, 5 bis 60 Minuten.
 *
 * Bis zu 20 Prozent Zufallsanteil verteilt den Neustart. Die erste erfolgreiche Antwort setzt alles zurück,
 * neue Zugangsdaten heben die Pause auf. Limits werden nie umgangen (keine wechselnden Zugangsdaten, kein Scraping).
 */
final class Backoff {

	public const OPTION   = 'bid_amazon_backoff_state';
	public const THROTTLE = 'throttle';
	public const AUTH     = 'auth';
	public const SERVER   = 'server';
	public const JITTER   = 0.2;

	/**
	 * Grundpause in Minuten je Fehlerart und Fehler in Folge (ohne WordPress testbar). 0 = keine Pause.
	 *
	 * @param string $kind   Fehlerart.
	 * @param int    $streak Fehler in Folge (ab 1).
	 */
	public static function minutes( string $kind, int $streak ): int {
		$streak = max( 1, $streak );
		if ( self::THROTTLE === $kind ) {
			return (int) min( 60, 5 * ( 2 ** min( 10, $streak - 1 ) ) );
		}
		if ( self::AUTH === $kind ) {
			return (int) min( 360, 30 * ( 2 ** min( 10, $streak - 1 ) ) );
		}
		if ( $streak < 3 ) {
			return 0;
		}
		return (int) min( 60, 5 * ( 2 ** min( 10, $streak - 3 ) ) );
	}

	/**
	 * Pause in Sekunden mit Zufallsanteil (ohne WordPress testbar).
	 *
	 * @param string $kind        Fehlerart.
	 * @param int    $streak      Fehler in Folge (ab 1).
	 * @param int    $retry_after Sekunden aus `Retry-After` (0 = keine Angabe), nur bei 429.
	 * @param float  $random      Zufallszahl 0 bis 1 (Anteil des höchstens 20-prozentigen Aufschlags).
	 */
	public static function seconds( string $kind, int $streak, int $retry_after = 0, float $random = 0.0 ): int {
		if ( self::THROTTLE === $kind && $retry_after > 0 ) {
			$base = max( 60, $retry_after );
		} else {
			$base = self::minutes( $kind, $streak ) * 60;
		}
		if ( $base <= 0 ) {
			return 0;
		}
		return (int) round( $base * ( 1 + self::JITTER * max( 0.0, min( 1.0, $random ) ) ) );
	}

	/**
	 * Fehlerart aus HTTP-Status und Meldung (ohne WordPress testbar). Leer = kein Pausengrund (z. B. 400, 404).
	 *
	 * @param int    $code    HTTP-Status, 0 ohne Antwort (Netz, Zeitüberschreitung).
	 * @param string $message Meldung von Amazon.
	 */
	public static function kind( int $code, string $message = '' ): string {
		if ( 429 === $code || 1 === preg_match( '/RequestThrottled|TooManyRequests|Throttl/i', $message ) ) {
			return self::THROTTLE;
		}
		if ( 401 === $code || 403 === $code || 1 === preg_match( '/AssociateNotEligible|InvalidAssociate|Unauthorized|invalid_client|invalid_grant|AccessDenied/i', $message ) ) {
			return self::AUTH;
		}
		if ( 0 === $code || $code >= 500 ) {
			return self::SERVER;
		}
		return '';
	}

	/**
	 * Zustand bereinigen (ohne WordPress testbar).
	 *
	 * @param mixed $stored Gespeicherter Wert.
	 * @return array{kind: string, streak: int, until: int, creds: string}
	 */
	public static function state( mixed $stored ): array {
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'kind'   => is_string( $stored['kind'] ?? null ) ? $stored['kind'] : '',
			'streak' => is_numeric( $stored['streak'] ?? null ) ? max( 0, (int) $stored['streak'] ) : 0,
			'until'  => is_numeric( $stored['until'] ?? null ) ? max( 0, (int) $stored['until'] ) : 0,
			'creds'  => is_string( $stored['creds'] ?? null ) ? $stored['creds'] : '',
		);
	}

	/**
	 * Neuer Zustand nach einem Fehler (ohne WordPress testbar). Eine andere Fehlerart beginnt die Zählung neu.
	 *
	 * @param array{kind: string, streak: int, until: int, creds: string} $state       Bisher.
	 * @param string                                                      $kind        Fehlerart.
	 * @param int                                                         $now         Jetzt.
	 * @param int                                                         $retry_after Sekunden aus `Retry-After`.
	 * @param float                                                       $random      Zufallszahl 0 bis 1.
	 * @return array{kind: string, streak: int, until: int, creds: string}
	 */
	public static function after_error( array $state, string $kind, int $now, int $retry_after = 0, float $random = 0.0 ): array {
		$streak = $state['kind'] === $kind ? $state['streak'] + 1 : 1;
		$pause  = self::seconds( $kind, $streak, $retry_after, $random );
		return array(
			'kind'   => $kind,
			'streak' => $streak,
			'until'  => $pause > 0 ? $now + $pause : $state['until'],
			'creds'  => $state['creds'],
		);
	}

	/**
	 * Ist die Pause aktiv (ohne WordPress testbar)? Neue Zugangsdaten heben sie auf.
	 *
	 * @param array{kind: string, streak: int, until: int, creds: string} $state Zustand.
	 * @param int                                                         $now   Jetzt.
	 * @param string                                                      $creds Fingerabdruck der aktuellen Zugangsdaten.
	 */
	public static function active( array $state, int $now, string $creds ): bool {
		if ( '' !== $state['creds'] && $state['creds'] !== $creds ) {
			return false;
		}
		return $state['until'] > $now;
	}

	/**
	 * Fingerabdruck der Zugangsdaten (nur ID und Tag, nie das Geheimnis; nicht umkehrbar).
	 */
	public static function fingerprint(): string {
		return substr( hash( 'sha256', Credentials::get( Credentials::ID ) . '|' . Credentials::get( Credentials::TAG ) ), 0, 16 );
	}

	/**
	 * Gespeicherter Zustand.
	 *
	 * @return array{kind: string, streak: int, until: int, creds: string}
	 */
	public static function current(): array {
		return self::state( get_option( self::OPTION ) );
	}

	/**
	 * Pausiert gerade?
	 *
	 * @phpstan-impure
	 */
	public static function paused(): bool {
		return self::active( self::current(), time(), self::fingerprint() );
	}

	/**
	 * Fehler melden. Gibt die Pause in Sekunden zurück (0 = keine Pause).
	 *
	 * @param string $kind        Fehlerart.
	 * @param int    $retry_after Sekunden aus `Retry-After`.
	 */
	public static function fail( string $kind, int $retry_after = 0 ): int {
		if ( '' === $kind ) {
			return 0;
		}
		$state = self::current();
		if ( '' !== $state['creds'] && self::fingerprint() !== $state['creds'] ) {
			$state = self::state( array() );
		}
		$now           = time();
		$next          = self::after_error( $state, $kind, $now, $retry_after, wp_rand( 0, 1000 ) / 1000 );
		$next['creds'] = self::fingerprint();
		update_option( self::OPTION, $next, false );
		if ( self::THROTTLE === $kind ) {
			// Nach der Pause für den Rest des Tages langsamer fragen.
			Pace::mark_slow();
		}
		return max( 0, $next['until'] - $now );
	}

	/**
	 * Erfolgreiche Antwort: Fehlerzähler und Pause sofort zurücksetzen.
	 */
	public static function success(): void {
		if ( false !== get_option( self::OPTION, false ) ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Sekunden aus einem `Retry-After`-Kopf (Sekunden oder HTTP-Datum), 0 ohne Angabe (ohne WordPress testbar).
	 *
	 * @param mixed $header Wert des Kopfes.
	 * @param int   $now    Jetzt.
	 */
	public static function retry_after( mixed $header, int $now ): int {
		if ( is_array( $header ) ) {
			$header = reset( $header );
		}
		$header = is_string( $header ) || is_int( $header ) ? trim( (string) $header ) : '';
		if ( '' === $header ) {
			return 0;
		}
		if ( ctype_digit( $header ) ) {
			return min( 86400, (int) $header );
		}
		$time = strtotime( $header );
		return false === $time ? 0 : max( 0, min( 86400, $time - $now ) );
	}
}
