<?php
/**
 * Anfrage-Budget für die Amazon Creators API.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources;

/**
 * Höchstens ein Anteil des Tageskontingents für die regelmäßige Aktualisierung, der Rest ist Reserve
 * für Suchen, Fehler und Wiederholungen (ADR-0003). Beide Werte sind Einstellungen.
 */
final class Budget {

	public const ITEMS_PER_REQUEST = 10;

	/**
	 * Konstruktor.
	 *
	 * @param int   $daily_limit   Tageskontingent des Kontos (zu Beginn 8.640).
	 * @param float $refresh_share Anteil für die Aktualisierung (Standard 0,6).
	 * @param int   $sites         Websites, die sich das Konto teilen.
	 */
	public function __construct(
		private readonly int $daily_limit = 8640,
		private readonly float $refresh_share = 0.6,
		private readonly int $sites = 1,
	) {}

	/**
	 * Anfragen pro Tag für die Aktualisierung dieser Website.
	 */
	public function refresh_requests_per_day(): int {
		$share = max( 0.0, min( 0.9, $this->refresh_share ) );
		return (int) floor( max( 0, $this->daily_limit ) * $share / max( 1, $this->sites ) );
	}

	/**
	 * Wie viele Produkte bei einem Aktualisierungsabstand gepflegt werden können.
	 *
	 * @param int $interval_hours Abstand in Stunden (1 für Verfügbarkeit).
	 */
	public function max_products( int $interval_hours ): int {
		$runs_per_day = 24 / max( 1, $interval_hours );
		return (int) floor( $this->refresh_requests_per_day() / $runs_per_day ) * self::ITEMS_PER_REQUEST;
	}
}
