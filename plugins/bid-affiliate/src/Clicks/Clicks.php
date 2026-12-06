<?php
/**
 * Klicksignal: anonyme Tageszähler je Inhalt und Partner (ADR-0007).
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Clicks;

/**
 * Reine Logik ohne Datenbank: Einstellungen, Bot-Erkennung, Rangliste.
 *
 * Gespeichert wird nur: Tag, Inhalts-ID, Partner, Anzahl. Keine IP-Adresse, kein Cookie,
 * keine Gerätedaten, keine Kennung des Besuchs.
 */
final class Clicks {

	public const OPTION       = 'bid_click_signal';
	public const TABLE        = 'bid_clicks';
	public const DB_VERSION   = '1';
	public const OPTION_DB    = 'bid_clicks_db_version';
	public const RETAIN_DAYS  = 400;
	public const WINDOW_DAYS  = 30;
	public const ROUTE        = '/click';
	public const SCRIPT       = 'bid-clicks';
	public const PURGE_HOOK   = 'bid_clicks_purge';
	private const BOT_PATTERN = '/bot|crawl|spider|slurp|preview|fetch|monitor|headless|lighthouse|curl|wget|python|java\//i';

	/**
	 * Startwerte.
	 *
	 * @return array{enabled: bool, daily_cap: int, min_clicks: int}
	 */
	public static function defaults(): array {
		return array(
			'enabled'    => true,
			'daily_cap'  => 200,
			'min_clicks' => 5,
		);
	}

	/**
	 * Beschreibung der Einwilligungsstufe „Statistik“ für den Banner.
	 *
	 * @return array{label: string, text: string}
	 */
	public static function consent_category(): array {
		return array(
			'label' => __( 'Statistik', 'bid-affiliate' ),
			'text'  => __( 'Wir zählen Seitenaufrufe und Klicks, nur als Tagessummen: welche Seite, woher (nur Name der Suchmaschine oder Website), welche Geräteklasse (Handy, Tablet, Computer) und welche Bereiche und Produkte angeklickt werden. Ohne Cookie, ohne Kennung, ohne IP-Adresse in der Zählung. So sehen wir, was wirklich hilft, und Listen ordnen sich nach Klicks.', 'bid-affiliate' ),
		);
	}

	/**
	 * Einstellungen bereinigen.
	 *
	 * @param array<mixed> $raw Eingabe.
	 * @return array{enabled: bool, daily_cap: int, min_clicks: int}
	 */
	public static function settings( array $raw ): array {
		$defaults = self::defaults();
		return array(
			'enabled'    => array_key_exists( 'enabled', $raw ) ? ! empty( $raw['enabled'] ) : $defaults['enabled'],
			'daily_cap'  => max( 1, min( 100000, (int) ( $raw['daily_cap'] ?? $defaults['daily_cap'] ) ) ),
			'min_clicks' => max( 1, min( 10000, (int) ( $raw['min_clicks'] ?? $defaults['min_clicks'] ) ) ),
		);
	}

	/**
	 * Sieht die Anfrage nach einem Programm statt einem Menschen aus?
	 *
	 * @param string $user_agent Kennung des Browsers (wird nur geprüft, nie gespeichert).
	 */
	public static function is_bot( string $user_agent ): bool {
		return '' === trim( $user_agent ) || 1 === preg_match( self::BOT_PATTERN, $user_agent );
	}

	/**
	 * Partnerschlüssel bereinigen.
	 *
	 * @param string $value Rohwert.
	 */
	public static function partner_key( string $value ): string {
		return substr( (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ), 0, 64 );
	}

	/**
	 * Inhalte nach Klicks sortieren; nur mit mindestens `$min` Klicks (Datenbeleg).
	 *
	 * @param array<int, array{post_id: int|string, clicks: int|string}> $rows Summen je Inhalt.
	 * @param int                                                        $min  Mindestklicks.
	 * @return int[]
	 */
	public static function rank( array $rows, int $min ): array {
		$totals = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['post_id'];
			if ( $id > 0 ) {
				$totals[ $id ] = ( $totals[ $id ] ?? 0 ) + (int) $row['clicks'];
			}
		}
		$totals = array_filter( $totals, static fn( int $clicks ): bool => $clicks >= $min );
		uksort(
			$totals,
			static fn( int $a, int $b ): int => array( $totals[ $b ], $a ) <=> array( $totals[ $a ], $b )
		);
		return array_keys( $totals );
	}

	/**
	 * CREATE-Anweisung für dbDelta.
	 *
	 * @param string $prefix  Tabellenpräfix.
	 * @param string $collate Zeichensatz.
	 */
	public static function create_statement( string $prefix, string $collate ): string {
		$table = $prefix . self::TABLE;
		return "CREATE TABLE {$table} (
  day date NOT NULL,
  post_id bigint unsigned NOT NULL,
  partner varchar(64) NOT NULL,
  clicks int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day, post_id, partner),
  KEY post_day (post_id, day)
) {$collate};";
	}
}
