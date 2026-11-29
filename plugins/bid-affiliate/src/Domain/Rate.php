<?php
/**
 * Vergütungssatz mit Quelle und Prüfdatum.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Domain;

/**
 * Sätze stehen nie im Code, sondern im Admin (Konzept Abschnitt 14).
 */
final class Rate {

	public const STALE_DAYS = 90;

	/**
	 * Bereinigen.
	 *
	 * @param array<mixed> $raw Eingabe.
	 * @return array{partner: string, scope: string, rate_new: float, rate_existing: float, cookie_days: int, notes: string, source: string, checked_at: string}|null
	 */
	public static function sanitize( array $raw ): ?array {
		$partner = sanitize_key( (string) ( $raw['partner'] ?? '' ) );
		if ( '' === $partner ) {
			return null;
		}
		$checked = (string) ( $raw['checked_at'] ?? '' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $checked ) ) {
			$checked = '';
		}
		$source = esc_url_raw( (string) ( $raw['source'] ?? '' ) );
		return array(
			'partner'       => $partner,
			'scope'         => sanitize_text_field( (string) ( $raw['scope'] ?? '' ) ),
			'rate_new'      => self::percent( $raw['rate_new'] ?? 0 ),
			'rate_existing' => self::percent( $raw['rate_existing'] ?? ( $raw['rate_new'] ?? 0 ) ),
			'cookie_days'   => max( 0, min( 365, (int) ( $raw['cookie_days'] ?? 0 ) ) ),
			'notes'         => sanitize_text_field( (string) ( $raw['notes'] ?? '' ) ),
			'source'        => '' === $source ? sanitize_text_field( (string) ( $raw['source'] ?? '' ) ) : $source,
			'checked_at'    => $checked,
		);
	}

	/**
	 * Muss der Satz neu geprüft werden?
	 *
	 * @param string $checked_at Datum Y-m-d.
	 * @param int    $now        Zeitstempel.
	 */
	public static function is_stale( string $checked_at, int $now ): bool {
		$time = strtotime( $checked_at . ' 00:00:00 UTC' );
		if ( false === $time || '' === $checked_at ) {
			return true;
		}
		return ( $now - $time ) > self::STALE_DAYS * 86400;
	}

	/**
	 * Prozentwert zwischen 0 und 100, Komma oder Punkt.
	 *
	 * @param mixed $value Eingabe.
	 */
	private static function percent( mixed $value ): float {
		$value = (float) str_replace( ',', '.', (string) $value );
		return round( max( 0.0, min( 100.0, $value ) ), 2 );
	}
}
