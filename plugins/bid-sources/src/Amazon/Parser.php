<?php
/**
 * Auswertung der Antworten der Amazon Creators API (ohne WordPress testbar).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Wandelt die JSON-Antwort in Zeilen für die Tabelle `bid_amazon_items` um.
 *
 * Preise werden nie übernommen, selbst wenn Amazon sie mitschickt. Die Produktadresse
 * `detailPageURL` bleibt unverändert, wie es Amazon verlangt. Texte werden nicht umgeschrieben.
 */
final class Parser {

	public const MAX_FEATURES = 5;

	/**
	 * Verfügbarkeiten, die als „verfügbar“ gelten.
	 */
	public const AVAILABLE = array( 'IN_STOCK', 'IN_STOCK_SCARCE', 'AVAILABLE_DATE', 'PREORDERABLE', 'LEADTIME' );

	/**
	 * Artikel je ASIN, Reihenfolge wie in der Antwort.
	 *
	 * @param array<mixed> $json Dekodierte Antwort.
	 * @return array<string, array{asin: string, title: string, brand: string, features: list<string>, image_url: string, detail_url: string, sales_rank: int, available: bool|null, has_variants: bool, parent_asin: string, specs: array<string, string>}>
	 */
	public static function items( array $json ): array {
		$result = $json['itemsResult'] ?? $json['itemResults'] ?? $json['searchResult'] ?? array();
		$items  = is_array( $result ) ? ( $result['items'] ?? array() ) : array();
		$rows   = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$asin = self::asin( $item['asin'] ?? null );
			$url  = self::https_url( $item['detailPageURL'] ?? null );
			if ( '' === $asin || '' === $url ) {
				continue;
			}
			$parent        = self::asin( $item['parentASIN'] ?? null );
			$rank          = $item['browseNodeInfo']['websiteSalesRank']['salesRank'] ?? null;
			$rows[ $asin ] = array(
				'asin'         => $asin,
				'title'        => self::text( $item, array( 'itemInfo', 'title', 'displayValue' ) ),
				'brand'        => self::brand( $item ),
				'features'     => self::features( $item ),
				'image_url'    => self::https_url( self::text( $item, array( 'images', 'primary', 'medium', 'url' ) ) ),
				'detail_url'   => $url,
				'sales_rank'   => is_numeric( $rank ) ? max( 0, (int) $rank ) : 0,
				'available'    => self::available( $item ),
				'has_variants' => '' !== $parent && $parent !== $asin,
				'parent_asin'  => $parent !== $asin ? $parent : '',
				'specs'        => self::specs( $item ),
			);
		}
		return $rows;
	}

	/**
	 * ASINs, die Amazon als Fehler meldet (z. B. nicht mehr verfügbar).
	 *
	 * @param array<mixed> $json Dekodierte Antwort.
	 * @return list<string>
	 */
	public static function failed( array $json ): array {
		$asins  = array();
		$errors = $json['errors'] ?? array();
		foreach ( is_array( $errors ) ? $errors : array() as $error ) {
			$message = is_array( $error ) && is_string( $error['message'] ?? null ) ? $error['message'] : '';
			preg_match_all( '/\b([A-Z0-9]{10})\b/', $message, $matches );
			foreach ( $matches[1] as $candidate ) {
				if ( 1 === preg_match( '/\d/', $candidate ) ) {
					$asins[ $candidate ] = $candidate;
				}
			}
		}
		return array_values( $asins );
	}

	/**
	 * Gültige ASIN oder leer. Bücher haben oft eine ASIN nur aus Ziffern (ISBN-10); als Array-Schlüssel macht
	 * PHP daraus eine Zahl, die hier wieder zur Zeichenkette wird.
	 *
	 * @param mixed $value Wert.
	 */
	public static function asin( mixed $value ): string {
		$value = is_int( $value ) ? (string) $value : $value;
		$asin  = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
		return 1 === preg_match( '/^[A-Z0-9]{10}$/', $asin ) ? $asin : '';
	}

	/**
	 * HTTPS-Adresse oder leer.
	 *
	 * @param mixed $value Wert.
	 */
	public static function https_url( mixed $value ): string {
		$url = is_string( $value ) ? trim( $value ) : '';
		if ( ! str_starts_with( $url, 'https://' ) || 1 === preg_match( '/[\s"<>]/', $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Marke oder Hersteller.
	 *
	 * @param array<mixed> $item Artikel.
	 */
	private static function brand( array $item ): string {
		$brand = self::text( $item, array( 'itemInfo', 'byLineInfo', 'brand', 'displayValue' ) );
		return '' !== $brand ? $brand : self::text( $item, array( 'itemInfo', 'byLineInfo', 'manufacturer', 'displayValue' ) );
	}

	/**
	 * Bis zu fünf Merkmale, unverändert.
	 *
	 * @param array<mixed> $item Artikel.
	 * @return list<string>
	 */
	private static function features( array $item ): array {
		$values = $item['itemInfo']['features']['displayValues'] ?? array();
		$list   = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			$text = is_scalar( $value ) ? self::clean( (string) $value ) : '';
			if ( '' !== $text ) {
				$list[] = $text;
			}
			if ( count( $list ) >= self::MAX_FEATURES ) {
				break;
			}
		}
		return $list;
	}

	/**
	 * Verfügbarkeit des ersten Angebots, null wenn unbekannt. Preise werden ignoriert.
	 *
	 * @param array<mixed> $item Artikel.
	 */
	private static function available( array $item ): ?bool {
		$listings = $item['offersV2']['listings'] ?? array();
		$listing  = is_array( $listings ) && isset( $listings[0] ) && is_array( $listings[0] ) ? $listings[0] : array();
		$type     = self::text( $listing, array( 'availability', 'type' ) );
		return '' === $type ? null : in_array( $type, self::AVAILABLE, true );
	}

	/**
	 * Feste Einheiten-Kürzel (Amazon liefert die Einheit mal englisch, mal deutsch).
	 */
	private const UNITS = array(
		'centimeters' => 'cm',
		'zentimeter'  => 'cm',
		'centimetres' => 'cm',
		'millimeters' => 'mm',
		'millimeter'  => 'mm',
		'meters'      => 'm',
		'meter'       => 'm',
		'inches'      => 'Zoll',
		'zoll'        => 'Zoll',
		'kilograms'   => 'kg',
		'kilogramm'   => 'kg',
		'grams'       => 'g',
		'gramm'       => 'g',
		'pounds'      => 'lb',
		'ounces'      => 'oz',
	);

	/**
	 * Steckbrief eines Artikels, nur Felder mit Inhalt, unverändert von Amazon (Schlüssel: model, color,
	 * size, dimensions, weight, unit_count, energy_class, warranty). Nichts wird ergänzt oder geschätzt.
	 *
	 * @param array<mixed> $item Artikel.
	 * @return array<string, string>
	 */
	public static function specs( array $item ): array {
		$dims  = $item['itemInfo']['productInfo']['itemDimensions'] ?? array();
		$dims  = is_array( $dims ) ? $dims : array();
		$count = self::text( $item, array( 'itemInfo', 'productInfo', 'unitCount', 'displayValue' ) );
		$specs = array(
			'model'        => self::text( $item, array( 'itemInfo', 'manufactureInfo', 'model', 'displayValue' ) ),
			'color'        => self::text( $item, array( 'itemInfo', 'productInfo', 'color', 'displayValue' ) ),
			'size'         => self::text( $item, array( 'itemInfo', 'productInfo', 'size', 'displayValue' ) ),
			'dimensions'   => self::dimensions( $dims ),
			'weight'       => self::measure( $dims['weight'] ?? null ),
			'unit_count'   => is_numeric( $count ) && (float) $count > 1 ? self::number( (float) $count ) : '',
			'energy_class' => self::text( $item, array( 'itemInfo', 'technicalInfo', 'energyEfficiencyClass', 'displayValue' ) ),
			'warranty'     => self::text( $item, array( 'itemInfo', 'manufactureInfo', 'warranty', 'displayValue' ) ),
		);
		return array_filter( array_map( static fn( string $value ): string => mb_substr( $value, 0, 160 ), $specs ), static fn( string $value ): bool => '' !== $value );
	}

	/**
	 * Länge × Breite × Höhe, nur wenn alle drei Werte da sind.
	 *
	 * @param array<mixed> $dims Maße.
	 */
	private static function dimensions( array $dims ): string {
		$parts = array();
		$units = array();
		foreach ( array( 'length', 'width', 'height' ) as $key ) {
			$value = is_array( $dims[ $key ] ?? null ) ? $dims[ $key ] : array();
			if ( ! is_numeric( $value['displayValue'] ?? null ) || (float) $value['displayValue'] <= 0 ) {
				return '';
			}
			$parts[] = self::number( (float) $value['displayValue'] );
			$units[] = self::unit( $value['unit'] ?? '' );
		}
		$distinct = array_values( array_unique( $units ) );
		if ( 1 === count( $distinct ) ) {
			return trim( implode( ' × ', $parts ) . ' ' . $distinct[0] );
		}
		$list = array();
		foreach ( $parts as $i => $part ) {
			$list[] = trim( $part . ' ' . $units[ $i ] );
		}
		return implode( ' × ', $list );
	}

	/**
	 * Ein Messwert mit Einheit.
	 *
	 * @param mixed $value Wert {displayValue, unit}.
	 */
	private static function measure( mixed $value ): string {
		if ( ! is_array( $value ) || ! is_numeric( $value['displayValue'] ?? null ) || (float) $value['displayValue'] <= 0 ) {
			return '';
		}
		return trim( self::number( (float) $value['displayValue'] ) . ' ' . self::unit( $value['unit'] ?? '' ) );
	}

	/**
	 * Einheit als Kürzel, unbekannte bleiben, wie Amazon sie liefert.
	 *
	 * @param mixed $unit Einheit.
	 */
	private static function unit( mixed $unit ): string {
		$unit = is_string( $unit ) ? self::clean( $unit ) : '';
		return self::UNITS[ mb_strtolower( $unit ) ] ?? $unit;
	}

	/**
	 * Zahl mit deutschem Komma, höchstens zwei Nachkommastellen.
	 *
	 * @param float $value Zahl.
	 */
	private static function number( float $value ): string {
		return rtrim( rtrim( number_format( $value, 2, ',', '.' ), '0' ), ',' );
	}

	/**
	 * Varianten aus getVariations: Anzahl und Dimensionen (z. B. Farbe, Größe) mit ihren Werten.
	 * Nutzt die Zusammenfassung, sonst die Merkmale der einzelnen Varianten. [ANNAHME] Feldnamen wie PA-API 5.
	 *
	 * @param array<mixed> $json Dekodierte Antwort.
	 * @return array{count: int, dimensions: list<array{name: string, label: string, values: list<string>}>}
	 */
	public static function variations( array $json ): array {
		$result  = $json['variationsResult'] ?? array();
		$result  = is_array( $result ) ? $result : array();
		$summary = is_array( $result['variationSummary'] ?? null ) ? $result['variationSummary'] : array();
		$items   = is_array( $result['items'] ?? null ) ? $result['items'] : array();
		$dims    = array();
		foreach ( is_array( $summary['variationDimensions'] ?? null ) ? $summary['variationDimensions'] : array() as $dim ) {
			if ( ! is_array( $dim ) ) {
				continue;
			}
			$name = is_string( $dim['name'] ?? null ) ? self::key( $dim['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$dims[ $name ] = array(
				'name'   => $name,
				'label'  => is_string( $dim['displayName'] ?? null ) ? self::clean( $dim['displayName'] ) : '',
				'values' => self::values( $dim['values'] ?? array() ),
			);
		}
		if ( array() === $dims ) {
			foreach ( $items as $variant ) {
				foreach ( is_array( $variant ) && is_array( $variant['variationAttributes'] ?? null ) ? $variant['variationAttributes'] : array() as $attr ) {
					$name  = is_array( $attr ) && is_string( $attr['name'] ?? null ) ? self::key( $attr['name'] ) : '';
					$value = is_array( $attr ) && is_scalar( $attr['value'] ?? null ) ? self::clean( (string) $attr['value'] ) : '';
					if ( '' === $name || '' === $value ) {
						continue;
					}
					$dims[ $name ] ??= array(
						'name'   => $name,
						'label'  => '',
						'values' => array(),
					);
					if ( ! in_array( $value, $dims[ $name ]['values'], true ) ) {
						$dims[ $name ]['values'][] = $value;
					}
				}
			}
		}
		$count = $summary['variationCount'] ?? null;
		return array(
			'count'      => is_numeric( $count ) ? max( 0, (int) $count ) : count( $items ),
			'dimensions' => array_values( $dims ),
		);
	}

	/**
	 * Schlüssel einer Dimension (z. B. color_name), nur Kleinbuchstaben, Ziffern und Unterstrich.
	 *
	 * @param string $name Name.
	 */
	private static function key( string $name ): string {
		return (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $name ) );
	}

	/**
	 * Liste von Texten ohne Doppelte.
	 *
	 * @param mixed $values Werte.
	 * @return list<string>
	 */
	private static function values( mixed $values ): array {
		$list = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			$text = is_scalar( $value ) ? self::clean( (string) $value ) : '';
			if ( '' !== $text && ! in_array( $text, $list, true ) ) {
				$list[] = $text;
			}
		}
		return $list;
	}

	/**
	 * Text an einem Pfad.
	 *
	 * @param array<mixed> $data Daten.
	 * @param string[]     $path Schlüssel.
	 */
	private static function text( array $data, array $path ): string {
		$value = $data;
		foreach ( $path as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return '';
			}
			$value = $value[ $key ];
		}
		return is_scalar( $value ) ? self::clean( (string) $value ) : '';
	}

	/**
	 * HTML entfernen, Leerraum glätten.
	 *
	 * @param string $text Text.
	 */
	private static function clean( string $text ): string {
		$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, ohne WordPress testbar.
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
