<?php
/**
 * Einnahmen: bestätigt, offen und abgelehnt strikt getrennt (Vorgabe des Inhabers).
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Earnings;

/**
 * Reine Logik ohne Datenbank: Zeilen bereinigen, Awin-Buchungen umwandeln, Summen bilden.
 *
 * Eine Zeile ist eine Buchung des Netzwerks oder ein von Hand erfasster Monatswert.
 * Amazon-Einnahmen werden höchstens einer Welt zugeordnet, nie einem einzelnen Artikel.
 */
final class Earnings {

	public const TABLE      = 'bid_earnings';
	public const DB_VERSION = '1';
	public const OPTION_DB  = 'bid_earnings_db_version';
	public const STATUSES   = array( 'confirmed', 'pending', 'declined' );

	/**
	 * Bezeichnungen der Status.
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			'confirmed' => __( 'Bestätigt', 'bid-affiliate' ),
			'pending'   => __( 'Offen', 'bid-affiliate' ),
			'declined'  => __( 'Abgelehnt', 'bid-affiliate' ),
		);
	}

	/**
	 * Betrag aus Text („12,34“, „12.34“, „1.234,50“) in Cent; null bei ungültiger Eingabe.
	 *
	 * @param string $text Eingabe.
	 */
	public static function cents( string $text ): ?int {
		$text = str_replace( array( ' ', '€' ), '', trim( $text ) );
		if ( 1 === preg_match( '/^-?\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $text ) ) {
			$text = str_replace( array( '.', ',' ), array( '', '.' ), $text );
		} else {
			$text = str_replace( ',', '.', $text );
		}
		if ( 1 !== preg_match( '/^-?\d+(\.\d{1,2})?$/', $text ) ) {
			return null;
		}
		return (int) round( (float) $text * 100 );
	}

	/**
	 * Zeile bereinigen; null, wenn Pflichtangaben fehlen.
	 *
	 * @param array<mixed> $raw Eingabe.
	 * @return array{partner: string, source_ref: string, day: string, status: string, commission_cents: int, currency: string, world: string, post_id: int}|null
	 */
	public static function row( array $raw ): ?array {
		$partner = self::key( (string) ( $raw['partner'] ?? '' ) );
		$day     = (string) ( $raw['day'] ?? '' );
		$status  = (string) ( $raw['status'] ?? '' );
		$cents   = $raw['commission_cents'] ?? null;
		if ( '' === $partner || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || ! in_array( $status, self::STATUSES, true ) || ! is_int( $cents ) ) {
			return null;
		}
		$currency = strtoupper( (string) ( $raw['currency'] ?? 'EUR' ) );
		return array(
			'partner'          => $partner,
			'source_ref'       => substr( (string) preg_replace( '/[^A-Za-z0-9_\-:.]/', '', (string) ( $raw['source_ref'] ?? '' ) ), 0, 64 ),
			'day'              => $day,
			'status'           => $status,
			'commission_cents' => $cents,
			'currency'         => 1 === preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'EUR',
			'world'            => self::key( (string) ( $raw['world'] ?? '' ) ),
			// Amazon nie je Artikel (Vorgabe des Inhabers).
			'post_id'          => 'amazon' === $partner ? 0 : max( 0, (int) ( $raw['post_id'] ?? 0 ) ),
		);
	}

	/**
	 * Eine Awin-Buchung (Transactions API) in eine Zeile umwandeln.
	 *
	 * @param array<mixed> $transaction Buchung.
	 * @param string       $partner     Partnerschlüssel.
	 * @return array{partner: string, source_ref: string, day: string, status: string, commission_cents: int, currency: string, world: string, post_id: int}|null
	 */
	public static function from_awin( array $transaction, string $partner ): ?array {
		$status = match ( strtolower( (string) ( $transaction['commissionStatus'] ?? '' ) ) ) {
			'approved' => 'confirmed',
			'pending'  => 'pending',
			'declined', 'deleted' => 'declined',
			default    => '',
		};
		$amount = is_array( $transaction['commissionAmount'] ?? null ) ? $transaction['commissionAmount'] : array();
		$date   = substr( (string) ( $transaction['transactionDate'] ?? '' ), 0, 10 );
		return self::row(
			array(
				'partner'          => $partner,
				'source_ref'       => 'awin:' . (string) ( $transaction['id'] ?? '' ),
				'day'              => $date,
				'status'           => $status,
				'commission_cents' => is_numeric( $amount['amount'] ?? null ) ? (int) round( (float) $amount['amount'] * 100 ) : null,
				'currency'         => (string) ( $amount['currency'] ?? 'EUR' ),
			)
		);
	}

	/**
	 * Summen je Gruppe und Status, getrennt nach Währung.
	 *
	 * @param array<int, array<string, mixed>> $rows  Zeilen.
	 * @param string                           $group partner, world oder month.
	 * @return array<string, array<string, int>> Gruppe|Währung => Status => Cent.
	 */
	public static function summarize( array $rows, string $group ): array {
		$sums = array();
		foreach ( $rows as $row ) {
			$status = (string) ( $row['status'] ?? '' );
			if ( ! in_array( $status, self::STATUSES, true ) ) {
				continue;
			}
			$key = match ( $group ) {
				'world'  => '' !== (string) ( $row['world'] ?? '' ) ? (string) $row['world'] : '-',
				'month'  => substr( (string) ( $row['day'] ?? '' ), 0, 7 ),
				default  => (string) ( $row['partner'] ?? '' ),
			};
			$key .= '|' . (string) ( $row['currency'] ?? 'EUR' );
			if ( ! isset( $sums[ $key ] ) ) {
				$sums[ $key ] = array_fill_keys( self::STATUSES, 0 );
			}
			$sums[ $key ][ $status ] += (int) ( $row['commission_cents'] ?? 0 );
		}
		ksort( $sums );
		return $sums;
	}

	/**
	 * Betrag für die Anzeige.
	 *
	 * @param int    $cents    Cent.
	 * @param string $currency Währung.
	 */
	public static function money( int $cents, string $currency ): string {
		$amount = number_format( $cents / 100, 2, ',', '.' );
		return 'EUR' === $currency ? $amount . ' €' : $amount . ' ' . $currency;
	}

	/**
	 * Schlüssel bereinigen.
	 *
	 * @param string $value Rohwert.
	 */
	private static function key( string $value ): string {
		return substr( (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ), 0, 64 );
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
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  partner varchar(64) NOT NULL,
  source_ref varchar(64) NOT NULL DEFAULT '',
  day date NOT NULL,
  status varchar(16) NOT NULL,
  commission_cents int NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT 'EUR',
  world varchar(64) NOT NULL DEFAULT '',
  post_id bigint unsigned NOT NULL DEFAULT 0,
  imported_at datetime NULL,
  PRIMARY KEY  (id),
  KEY partner_ref (partner, source_ref),
  KEY day (day)
) {$collate};";
	}
}
