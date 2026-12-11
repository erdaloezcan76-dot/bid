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
 *
 * Nachtrag 11.12.2026: Jeder Lauf speichert schon beim Start einen Eintrag und nach jeder Anfrage den Zähler. Bricht
 * der Server den Prozess ab (z. B. LiteSpeed ohne `noabort`), fehlt das Ende; nach 2 Minuten zeigt die Übersicht
 * „vom Server abgebrochen nach n Anfragen“. Die erste PHP-Warnung und ein schwerer Fehler des Laufs werden ohne
 * Serverpfade mitgespeichert (Error-Handler und Shutdown-Funktion), weil es auf Shared Hosting oft kein
 * lesbares Fehlerprotokoll gibt.
 */
final class RunLog {

	public const OPTION = 'bid_amazon_run_log';
	public const MAX    = 300;
	public const LIMIT  = 60;
	public const KILLED = 120;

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
	 * Zähler „Anfragen“ beim Start des äußeren Laufs.
	 *
	 * @var int
	 */
	private static int $before = 0;

	/**
	 * Erste PHP-Warnung im laufenden Lauf.
	 *
	 * @var string
	 */
	private static string $warning = '';

	/**
	 * Shutdown-Funktion schon angemeldet?
	 *
	 * @var bool
	 */
	private static bool $shutdown = false;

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
		$outer   = 0 === self::$depth;
		if ( $outer ) {
			self::begin( $hook, $started );
		}
		++self::$depth;
		try {
			call_user_func_array( $callback, $args );
		} catch ( \Throwable $e ) {
			$error = self::describe( $e );
		} finally {
			--self::$depth;
			if ( $outer ) {
				restore_error_handler();
			}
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
	 * Start eines äußeren Laufs: Eintrag ohne Ende speichern, Warnungen und schwere Fehler mitschreiben.
	 *
	 * @param string $hook    Hook.
	 * @param int    $started Startzeit.
	 */
	private static function begin( string $hook, int $started ): void {
		self::$before  = RunGuard::used();
		self::$warning = '';
		$state         = self::state( get_option( self::OPTION ) );
		update_option( self::OPTION, self::started( $state, $hook, $started ), false );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- nur mitlesen, Weitergabe an PHP bleibt.
		set_error_handler( array( self::class, 'warning' ) );
		if ( ! self::$shutdown ) {
			self::$shutdown = true;
			register_shutdown_function( array( self::class, 'shutdown' ) );
		}
	}

	/**
	 * Eintrag für einen gerade gestarteten Lauf (ohne WordPress testbar). Ende 0 heißt: läuft noch.
	 *
	 * @param array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string, warning: string} $state   Bisheriger Stand.
	 * @param string                                                                                                                                              $hook    Hook.
	 * @param int                                                                                                                                                 $started Start.
	 * @return array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string, warning: string}
	 */
	public static function started( array $state, string $hook, int $started ): array {
		$state['hook']     = $hook;
		$state['started']  = $started;
		$state['finished'] = 0;
		$state['requests'] = 0;
		$state['aborted']  = false;
		$state['warning']  = '';
		return $state;
	}

	/**
	 * Nach jeder Anfrage den Zähler des laufenden Laufs speichern.
	 */
	public static function progress(): void {
		if ( self::$depth <= 0 ) {
			return;
		}
		$state             = self::state( get_option( self::OPTION ) );
		$state['requests'] = max( 0, RunGuard::used() - self::$before );
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Error-Handler: die erste Warnung des Laufs merken. Gibt false zurück, damit PHP sie wie gewohnt behandelt.
	 *
	 * @param int    $errno   Art.
	 * @param string $errstr  Meldung.
	 * @param string $errfile Datei.
	 * @param int    $errline Zeile.
	 */
	public static function warning( int $errno, string $errstr, string $errfile = '', int $errline = 0 ): bool {
		if ( '' === self::$warning && 0 !== ( $errno & ( E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE ) ) ) {
			self::$warning = self::clean( sprintf( 'PHP-Warnung: %s (%s:%d)', $errstr, basename( $errfile ), $errline ) );
		}
		return false;
	}

	/**
	 * Shutdown: Endet der Prozess mitten im Lauf (schwerer Fehler, Zeitlimit), das festhalten.
	 */
	public static function shutdown(): void {
		if ( self::$depth <= 0 ) {
			return;
		}
		$last  = error_get_last();
		$fatal = is_array( $last ) && 0 !== ( $last['type'] & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ) );
		$error = $fatal ? self::clean( sprintf( 'Schwerer PHP-Fehler: %s (%s:%d)', $last['message'], basename( $last['file'] ), $last['line'] ) ) : 'Lauf endete vorzeitig (Zeitlimit oder Abbruch durch den Server).';
		$state = self::state( get_option( self::OPTION ) );
		self::save( $state['hook'], $state['started'], time(), RunGuard::used() - self::$before, $error );
	}

	/**
	 * Meldung kürzen und Serverpfade entfernen (ohne WordPress testbar).
	 *
	 * @param string $text Meldung.
	 */
	public static function clean( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		$text = (string) preg_replace( '#(?:/[^\s/:]+)+/([^\s/:]+\.php)#', '$1', $text );
		return mb_substr( $text, 0, self::MAX );
	}

	/**
	 * Zustand des letzten Laufs für die Anzeige (ohne WordPress testbar): running, killed (ohne Ende länger als
	 * 2 Minuten), error oder ok.
	 *
	 * @param array{finished: int, started: int, aborted: bool} $state Stand.
	 * @param int                                               $now   Jetzt.
	 */
	public static function status( array $state, int $now ): string {
		if ( $state['started'] > 0 && 0 === $state['finished'] ) {
			return $now - $state['started'] > self::KILLED ? 'killed' : 'running';
		}
		return $state['aborted'] ? 'error' : 'ok';
	}

	/**
	 * Zustand für Tests zurücksetzen.
	 */
	public static function reset(): void {
		self::$depth   = 0;
		self::$inner   = '';
		self::$before  = 0;
		self::$warning = '';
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
	 * @param string $warning  Erste PHP-Warnung des Laufs.
	 * @return array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string, warning: string}
	 */
	public static function next( mixed $stored, string $hook, int $started, int $finished, int $requests, string $error, string $warning = '' ): array {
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
			'warning'    => '' !== $warning ? $warning : ( $old['started'] === $started ? $old['warning'] : '' ),
		);
	}

	/**
	 * Gespeicherten Stand bereinigen (ohne WordPress testbar).
	 *
	 * @param mixed $stored Gespeicherter Wert.
	 * @return array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string, warning: string}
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
			'warning'    => is_string( $stored['warning'] ?? null ) ? $stored['warning'] : '',
		);
	}

	/**
	 * Aktueller Stand.
	 *
	 * @return array{hook: string, started: int, finished: int, requests: int, aborted: bool, error: string, error_time: int, error_hook: string, warning: string}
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
		update_option( self::OPTION, self::next( get_option( self::OPTION ), $hook, $started, $finished, $requests, $error, self::$warning ), false );
	}
}
