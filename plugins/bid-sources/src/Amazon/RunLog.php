<?php
/**
 * Protokoll der Amazon-Hintergrundläufe.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Fängt Fehler in Hintergrundläufen (WP-Cron) ab und merkt sich den letzten Lauf für die Abruf-Übersicht.
 *
 * Anlass (08.12.2026, Fund aus „Kauf bei Jack“): Eine ASIN nur aus Ziffern (ISBN eines Buchs) wurde als
 * Array-Schlüssel zur Zahl, eine Funktion mit `string $asin` warf einen TypeError, und der ganze WP-Cron-Lauf
 * brach ab, ohne dass es im Admin zu sehen war. Jetzt bricht höchstens der betroffene Schritt ab; der Fehler,
 * die Startzeit, die Zahl der Anfragen und ob abgebrochen wurde, stehen unter BrauchIchDoch → Produkte.
 */
final class RunLog {

	public const OPTION = 'bid_amazon_run_log';
	public const MAX    = 300;
	public const LIMIT  = 60;

	/**
	 * Verschachtelungstiefe (Schritte innerhalb eines Laufs speichern nicht selbst).
	 *
	 * @var int
	 */
	private static int $depth = 0;

	/**
	 * Fehler eines inneren Schritts im laufenden Lauf.
	 *
	 * @var string
	 */
	private static string $inner = '';

	/**
	 * Callback für add_action, der den eigentlichen Lauf geschützt ausführt.
	 *
	 * @param string   $hook     Name des Hooks (für das Protokoll).
	 * @param callable $callback Eigentlicher Lauf.
	 */
	public static function wrap( string $hook, callable $callback ): \Closure {
		return static function ( mixed ...$args ) use ( $hook, $callback ): void {
			self::run( $hook, $callback, $args );
		};
	}

	/**
	 * Lauf ausführen, Fehler abfangen und protokollieren. Gibt false zurück, wenn der Lauf abbrach.
	 *
	 * @param string       $hook     Name des Hooks oder Schritts.
	 * @param callable     $callback Lauf.
	 * @param array<mixed> $args     Argumente.
	 */
	public static function run( string $hook, callable $callback, array $args = array() ): bool {
		$started = time();
		$before  = RunGuard::used();
		$error   = '';
		++self::$depth;
		try {
			call_user_func_array( $callback, $args );
		} catch ( \Throwable $e ) {
			$error = self::describe( $e );
		} finally {
			--self::$depth;
		}
		if ( self::$depth > 0 ) {
			// Innerer Schritt: der äußere Lauf geht weiter und meldet den Fehler am Ende.
			if ( '' !== $error ) {
				self::$inner = $hook . ': ' . $error;
			}
			return '' === $error;
		}
		$error       = '' !== $error ? $error : self::$inner;
		self::$inner = '';
		self::save( $hook, $started, time(), RunGuard::used() - $before, $error );
		return '' === $error;
	}

	/**
	 * Zustand für Tests zurücksetzen.
	 */
	public static function reset(): void {
		self::$depth = 0;
		self::$inner = '';
	}

	/**
	 * Lesbare, kurze Fehlermeldung (ohne Pfade bis auf den Dateinamen, ohne WordPress testbar).
	 *
	 * @param \Throwable $e Fehler.
	 */
	public static function describe( \Throwable $e ): string {
		$class   = substr( (string) strrchr( '\\' . get_class( $e ), '\\' ), 1 );
		$message = trim( (string) preg_replace( '/\s+/', ' ', $e->getMessage() ) );
		$message = (string) preg_replace( '#(?:/[^\s/:]+)+/([^\s/:]+\.php)#', '$1', $message );
		$text    = sprintf( '%s: %s (%s:%d)', $class, $message, basename( $e->getFile() ), $e->getLine() );
		return mb_substr( $text, 0, self::MAX );
	}

	/**
	 * Neuen Stand berechnen (ohne WordPress testbar). Die letzte Fehlermeldung bleibt stehen, bis ein neuer
	 * Fehler sie ersetzt, damit sie auch nach späteren erfolgreichen Läufen sichtbar ist.
	 *
	 * @param mixed  $stored   Bisheriger Stand.
	 * @param string $hook     Hook.
	 * @param int    $started  Startzeit (Unix).
	 * @param int    $finished Endzeit (Unix).
	 * @param int    $requests Anfragen in diesem Lauf.
	 * @param string $error    Fehlermeldung, leer bei Erfolg.
	 * @return array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string}
	 */
	public static function next( mixed $stored, string $hook, int $started, int $finished, int $requests, string $error ): array {
		$old = self::state( $stored );
		return array(
			'hook'       => $hook,
			'started'    => $started,
			'finished'   => max( $started, $finished ),
			'requests'   => max( 0, $requests ),
			'aborted'    => '' !== $error,
			'error'      => '' !== $error ? $error : $old['error'],
			'error_time' => '' !== $error ? $started : $old['error_time'],
			'error_hook' => '' !== $error ? $hook : $old['error_hook'],
		);
	}

	/**
	 * Gespeicherten Stand bereinigen (ohne WordPress testbar).
	 *
	 * @param mixed $stored Gespeicherter Wert.
	 * @return array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string}
	 */
	public static function state( mixed $stored ): array {
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'hook'       => is_string( $stored['hook'] ?? null ) ? $stored['hook'] : '',
			'started'    => is_numeric( $stored['started'] ?? null ) ? (int) $stored['started'] : 0,
			'finished'   => is_numeric( $stored['finished'] ?? null ) ? (int) $stored['finished'] : 0,
			'requests'   => is_numeric( $stored['requests'] ?? null ) ? max( 0, (int) $stored['requests'] ) : 0,
			'aborted'    => ! empty( $stored['aborted'] ),
			'error'      => is_string( $stored['error'] ?? null ) ? $stored['error'] : '',
			'error_time' => is_numeric( $stored['error_time'] ?? null ) ? (int) $stored['error_time'] : 0,
			'error_hook' => is_string( $stored['error_hook'] ?? null ) ? $stored['error_hook'] : '',
		);
	}

	/**
	 * Aktueller Stand.
	 *
	 * @return array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string}
	 */
	public static function current(): array {
		return self::state( get_option( self::OPTION ) );
	}

	/**
	 * Stand speichern.
	 *
	 * @param string $hook     Hook.
	 * @param int    $started  Startzeit.
	 * @param int    $finished Endzeit.
	 * @param int    $requests Anfragen.
	 * @param string $error    Fehler.
	 */
	private static function save( string $hook, int $started, int $finished, int $requests, string $error ): void {
		update_option( self::OPTION, self::next( get_option( self::OPTION ), $hook, $started, $finished, $requests, $error ), false );
	}
}
