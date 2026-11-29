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
	 * @return array<string, array{asin: string, title: string, brand: string, features: list<string>, image_url: string, detail_url: string, sales_rank: int, available: bool|null, has_variants: bool}>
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
	 * Gültige ASIN oder leer.
	 *
	 * @param mixed $value Wert.
	 */
	public static function asin( mixed $value ): string {
		$asin = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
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
