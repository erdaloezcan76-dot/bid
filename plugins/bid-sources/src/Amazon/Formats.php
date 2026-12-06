<?php
/**
 * Schalter für die Vergleichsformate mit Amazon-Daten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Jedes Vergleichsformat ist einzeln abschaltbar (BrauchIchDoch → Produkte → „4. Vergleiche“):
 *
 * - `duel`: Regale je Seite unter „Dies oder das?“-Beiträgen (Klasse Duel).
 * - `compare`: Steckbrief-Vergleich `[bid_amazon_vergleich]` (Klasse Compare).
 * - `variants`: „Gibt's auch in …“ aus den Amazon-Varianten (Klasse Variants).
 */
final class Formats {

	public const OPTION = 'bid_amazon_formats';

	/**
	 * Formate mit Bezeichnung für den Admin.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'duel'     => __( '„Dies oder das?“: kleines Amazon-Regal je Seite unter dem Beitrag', 'bid-sources' ),
			'compare'  => __( 'Steckbrief-Vergleich von 2 bis 3 Produkten (Kurzcode [bid_amazon_vergleich])', 'bid-sources' ),
			'variants' => __( '„Gibt’s auch in …“: Anzahl der Farben und Größen am Produkt-Highlight und im Vergleich', 'bid-sources' ),
		);
	}

	/**
	 * Eingeschaltete Formate aus einem gespeicherten Wert (ohne WordPress testbar). Ohne Wert: alle an.
	 *
	 * @param mixed $stored Gespeicherter Wert.
	 * @return list<string>
	 */
	public static function from( mixed $stored ): array {
		$keys = array( 'duel', 'compare', 'variants' );
		if ( ! is_array( $stored ) ) {
			return $keys;
		}
		return array_values( array_intersect( $keys, array_map( 'strval', $stored ) ) );
	}

	/**
	 * Ist das Format eingeschaltet?
	 *
	 * @param string $key Format.
	 */
	public static function on( string $key ): bool {
		return in_array( $key, self::from( get_option( self::OPTION, null ) ), true );
	}
}
