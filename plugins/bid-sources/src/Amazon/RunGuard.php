<?php
/**
 * Wann und wie viel darf Amazon abgefragt werden?
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Regeln für jeden Abruf (Auftrag „Amazon-Boxen sparsam“, 08.12.2026):
 *
 * - Nie beim Seitenaufruf: Besucherseiten lesen nur aus dem Speicher. Abgefragt wird nur im Hintergrund
 *   (WP-Cron), im Admin (Knöpfe der Redaktion) oder per WP-CLI.
 * - Im Hintergrund verhindert eine Sperre (Transient, 2 Minuten), dass zwei Läufe gleichzeitig abfragen.
 * - Jeder Hintergrundlauf hat ein festes Budget: höchstens `bid_amazon_run_budget` Anfragen (Standard 15)
 *   und 20 Sekunden. Der Rest wartet auf den nächsten Lauf.
 * - Zügiges Laden (Knopf „Offene Boxen jetzt laden“, höchstens 2 Stunden, Pace::burst): bis zu 100 Anfragen und
 *   40 Sekunden je Lauf. Kein Lauf dauert länger, weil WP-Cron seine Sperre nach 60 Sekunden weitergibt.
 */
final class RunGuard {

	public const LOCK           = 'bid_amazon_run_lock';
	public const LOCK_SECONDS   = 120;
	public const BUDGET_OPTION  = 'bid_amazon_run_budget';
	public const DEFAULT_BUDGET = 15;
	public const SECONDS        = 20;
	public const BURST_BUDGET   = 100;
	public const BURST_SECONDS  = 40;

	/**
	 * Kennung dieses Laufs (für die Sperre).
	 *
	 * @var string
	 */
	private static string $token = '';

	/**
	 * Anfragen in diesem Lauf.
	 *
	 * @var int
	 */
	private static int $used = 0;

	/**
	 * Beginn des Laufs (erste Anfrage).
	 *
	 * @var float
	 */
	private static float $start = 0.0;

	/**
	 * Darf in diesem Zusammenhang überhaupt abgefragt werden (ohne WordPress testbar)?
	 *
	 * @param bool $cron  WP-Cron läuft.
	 * @param bool $admin Admin-Bereich (Redaktion).
	 * @param bool $cli   WP-CLI.
	 */
	public static function context_allows( bool $cron, bool $admin, bool $cli ): bool {
		return $cron || $admin || $cli;
	}

	/**
	 * Ist im Budget noch Platz (ohne WordPress testbar)?
	 *
	 * @param int   $used    Bisherige Anfragen.
	 * @param int   $budget  Höchstzahl.
	 * @param float $elapsed Sekunden seit der ersten Anfrage.
	 * @param int   $seconds Höchstdauer in Sekunden.
	 */
	public static function within( int $used, int $budget, float $elapsed, int $seconds = self::SECONDS ): bool {
		return $used < max( 1, $budget ) && $elapsed < $seconds;
	}

	/**
	 * Budget und Höchstdauer eines Laufs (ohne WordPress testbar).
	 *
	 * @param int  $normal Normales Budget.
	 * @param bool $burst  Zügiges Laden.
	 * @param bool $slow   Langsamer Tag nach Drosselung.
	 * @return array{budget: int, seconds: int}
	 */
	public static function limits( int $normal, bool $burst, bool $slow ): array {
		return array(
			'budget'  => Pace::halve( $burst ? self::BURST_BUDGET : $normal, $slow ),
			'seconds' => $burst ? self::BURST_SECONDS : self::SECONDS,
		);
	}

	/**
	 * Budget je Lauf (1–40, beim zügigen Laden 100) und Höchstdauer in Sekunden.
	 *
	 * @return array{budget: int, seconds: int}
	 */
	public static function current_limits(): array {
		$budget = get_option( self::BUDGET_OPTION, self::DEFAULT_BUDGET );
		$budget = is_numeric( $budget ) ? max( 1, min( 40, (int) $budget ) ) : self::DEFAULT_BUDGET;
		return self::limits( $budget, Pace::burst(), Pace::slow() );
	}

	/**
	 * Budget je Lauf.
	 */
	public static function budget(): int {
		return self::current_limits()['budget'];
	}

	/**
	 * Läuft gerade ein Hintergrundlauf (WP-Cron)?
	 */
	public static function in_cron(): bool {
		return function_exists( 'wp_doing_cron' ) && wp_doing_cron();
	}

	/**
	 * Darf diese Anfrage jetzt gesendet werden? Im Hintergrund wird dabei die Sperre geholt.
	 */
	public static function allows(): bool {
		$cli = defined( 'WP_CLI' ) && constant( 'WP_CLI' );
		if ( ! self::context_allows( self::in_cron(), is_admin() && ! wp_doing_ajax(), (bool) $cli ) ) {
			return false;
		}
		if ( ! self::in_cron() ) {
			return true;
		}
		return self::lock() && ! self::exhausted();
	}

	/**
	 * Ist das Budget dieses Hintergrundlaufs aufgebraucht oder läuft ein anderer Lauf? Außerhalb von WP-Cron nie.
	 *
	 * @phpstan-impure
	 */
	public static function exhausted(): bool {
		if ( ! self::in_cron() ) {
			return false;
		}
		$holder = get_transient( self::LOCK );
		if ( is_string( $holder ) && '' !== $holder && $holder !== self::$token ) {
			return true;
		}
		$elapsed = self::$start > 0 ? microtime( true ) - self::$start : 0.0;
		$limits  = self::current_limits();
		return ! self::within( self::$used, $limits['budget'], $elapsed, $limits['seconds'] );
	}

	/**
	 * Eine Anfrage zählen.
	 */
	public static function count(): void {
		if ( 0.0 === self::$start ) {
			self::$start = microtime( true );
		}
		++self::$used;
	}

	/**
	 * Anfragen in diesem Aufruf bisher (für das Laufprotokoll).
	 */
	public static function used(): int {
		return self::$used;
	}

	/**
	 * Sperre holen oder verlängern. False, wenn ein anderer Lauf sie hält.
	 */
	private static function lock(): bool {
		if ( '' === self::$token ) {
			self::$token = wp_generate_password( 12, false );
		}
		$holder = get_transient( self::LOCK );
		if ( is_string( $holder ) && '' !== $holder && $holder !== self::$token ) {
			return false;
		}
		set_transient( self::LOCK, self::$token, self::LOCK_SECONDS );
		if ( ! has_action( 'shutdown', array( self::class, 'release' ) ) ) {
			add_action( 'shutdown', array( self::class, 'release' ) );
		}
		return true;
	}

	/**
	 * Sperre am Ende des Laufs freigeben (nur die eigene).
	 */
	public static function release(): void {
		if ( '' !== self::$token && get_transient( self::LOCK ) === self::$token ) {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Zustand für Tests zurücksetzen.
	 */
	public static function reset(): void {
		self::$token = '';
		self::$used  = 0;
		self::$start = 0.0;
	}
}
