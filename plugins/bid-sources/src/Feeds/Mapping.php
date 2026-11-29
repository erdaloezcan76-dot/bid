<?php
/**
 * Zuordnung der Feed-Spalten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Feeds;

/**
 * Erkennt übliche Spaltennamen (Awin, ADCELL, Google-Shopping-Format) und prüft jeden Artikel.
 *
 * Übernommen und angepasst aus Tierstartklar (nur Code, keine Konfiguration). Unterschied: Der Preis
 * ist hier kein Pflichtfeld, weil Partnerpreise standardmäßig ausgeschaltet sind (ADR-0003).
 */
final class Mapping {

	public const REQUIRED = array( 'product_id', 'title', 'link' );

	/**
	 * Mögliche Spaltennamen je Feld (klein geschrieben), wichtigste zuerst.
	 *
	 * Bei Awin ist `aw_deep_link` der Tracking-Link. `merchant_deep_link` (direkter Shop-Link ohne
	 * Tracking) wird bewusst nicht erkannt.
	 *
	 * @return array<string, list<string>>
	 */
	public static function aliases(): array {
		return array(
			'product_id' => array( 'aw_product_id', 'merchant_product_id', 'product_id', 'productid', 'id', 'sku', 'artikelnummer', 'g:id' ),
			'title'      => array( 'product_name', 'title', 'name', 'produktname', 'titel', 'g:title' ),
			'link'       => array( 'aw_deep_link', 'deeplink', 'deep_link', 'tracking_url', 'link', 'url', 'product_url', 'g:link' ),
			'price'      => array( 'search_price', 'price', 'preis', 'store_price', 'display_price', 'g:price', 'g:sale_price' ),
			'shipping'   => array( 'delivery_cost', 'shipping', 'shipping_cost', 'versandkosten', 'g:shipping' ),
			'currency'   => array( 'currency', 'waehrung', 'währung' ),
			'image'      => array( 'merchant_image_url', 'aw_image_url', 'large_image', 'image_url', 'image', 'bild', 'imageurl', 'g:image_link' ),
			'category'   => array( 'merchant_category', 'category_name', 'category', 'kategorie', 'product_type', 'g:product_type' ),
			'brand'      => array( 'brand_name', 'brand', 'marke', 'manufacturer', 'hersteller', 'g:brand' ),
			'ean'        => array( 'ean', 'product_gtin', 'gtin', 'ean13', 'g:gtin' ),
			'in_stock'   => array( 'in_stock', 'stock_status', 'availability', 'verfuegbarkeit', 'g:availability' ),
		);
	}

	/**
	 * Ordnet Spaltennamen den Feldern zu.
	 *
	 * @param array<int|string, mixed> $header Spaltennamen aus dem Feed.
	 * @return array<string, int> Feld => Spaltennummer.
	 */
	public static function columns( array $header ): array {
		$normalized = array();
		foreach ( array_values( $header ) as $index => $name ) {
			$key = strtolower( trim( (string) $name, " \t\n\r\0\x0B\"\u{FEFF}" ) );
			if ( ! isset( $normalized[ $key ] ) ) {
				$normalized[ $key ] = $index;
			}
		}
		$columns = array();
		foreach ( self::aliases() as $field => $names ) {
			foreach ( $names as $name ) {
				if ( isset( $normalized[ $name ] ) ) {
					$columns[ $field ] = $normalized[ $name ];
					break;
				}
			}
		}
		return $columns;
	}

	/**
	 * Fehlende Pflichtfelder.
	 *
	 * @param array<string, int> $columns Zuordnung.
	 * @return list<string>
	 */
	public static function missing( array $columns ): array {
		return array_values( array_diff( self::REQUIRED, array_keys( $columns ) ) );
	}

	/**
	 * Erkennt das Trennzeichen aus der Kopfzeile.
	 *
	 * @param string $line Erste Zeile.
	 */
	public static function delimiter( string $line ): string {
		$best  = ',';
		$count = 0;
		foreach ( array( ';', ',', "\t", '|' ) as $candidate ) {
			$found = substr_count( $line, $candidate );
			if ( $found > $count ) {
				$best  = $candidate;
				$count = $found;
			}
		}
		return $best;
	}

	/**
	 * Betrag in Cent (z. B. „12,99 EUR“, „1.299,00“, „12.99“), sonst null.
	 *
	 * @param string $value Rohwert.
	 */
	public static function cents( string $value ): ?int {
		$value = (string) preg_replace( '/[^0-9.,]/', '', $value );
		if ( '' === $value ) {
			return null;
		}
		$comma = strrpos( $value, ',' );
		$dot   = strrpos( $value, '.' );
		if ( false !== $comma && ( false === $dot || $comma > $dot ) ) {
			$value = str_replace( array( '.', ',' ), array( '', '.' ), $value );
		} else {
			$value = str_replace( ',', '', $value );
		}
		return is_numeric( $value ) ? (int) round( (float) $value * 100 ) : null;
	}

	/**
	 * Verfügbarkeit aus üblichen Angaben („1“, „yes“, „in stock“, „auf Lager“). Leer = verfügbar.
	 *
	 * @param string $value Rohwert.
	 */
	public static function in_stock( string $value ): bool {
		$value = strtolower( trim( $value ) );
		if ( '' === $value ) {
			return true;
		}
		return in_array( $value, array( '1', 'yes', 'ja', 'true', 'y', 'in stock', 'in_stock', 'instock', 'auf lager', 'lieferbar', 'available' ), true );
	}

	/**
	 * Produktwelt eines Artikels nach den Regeln aus bid-catalog, leer ohne Treffer oder ohne bid-catalog.
	 *
	 * @param string        $category Kategorie aus dem Feed.
	 * @param string        $title    Produkttitel.
	 * @param callable|null $assign   Zuordnung (Kategorie, Titel) => Welt-Schlüssel oder null.
	 */
	public static function world( string $category, string $title, ?callable $assign ): string {
		if ( null === $assign ) {
			return '';
		}
		$world = $assign( $category, $title );
		return is_string( $world ) ? (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $world ) ) : '';
	}

	/**
	 * Baut einen geprüften Artikel aus Werten je Feld, sonst null.
	 *
	 * Der Link muss HTTPS sein und zu einer erlaubten Domain gehören. Er wird nicht verändert.
	 *
	 * @param array<string, string> $values Werte je Feld.
	 * @param string[]              $hosts  Erlaubte Link-Domains.
	 * @return array{product_id: string, ean: string, title: string, brand: string, category: string, image_url: string, tracking_url: string, price_cents: int|null, shipping_cents: int|null, currency: string, in_stock: bool}|null
	 */
	public static function article( array $values, array $hosts ): ?array {
		$text = static fn( string $key, int $max ): string => mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( html_entity_decode( $values[ $key ] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) ), 0, $max ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, ohne WordPress testbar.
		$id   = $text( 'product_id', 191 );
		$name = $text( 'title', 255 );
		$link = trim( $values['link'] ?? '' );
		if ( '' === $id || '' === $name || strlen( $link ) > 2000 || ! Source::url_matches_hosts( $link, $hosts ) ) {
			return null;
		}
		$image    = trim( $values['image'] ?? '' );
		$currency = strtoupper( $text( 'currency', 3 ) );
		$ean      = (string) preg_replace( '/\D/', '', $values['ean'] ?? '' );
		return array(
			'product_id'     => $id,
			'ean'            => strlen( $ean ) >= 8 && strlen( $ean ) <= 14 ? $ean : '',
			'title'          => $name,
			'brand'          => $text( 'brand', 191 ),
			'category'       => $text( 'category', 191 ),
			'image_url'      => strlen( $image ) <= 500 && Source::is_https( $image ) ? $image : '',
			'tracking_url'   => $link,
			'price_cents'    => isset( $values['price'] ) ? self::cents( $values['price'] ) : null,
			'shipping_cents' => isset( $values['shipping'] ) ? self::cents( $values['shipping'] ) : null,
			'currency'       => 1 === preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'EUR',
			'in_stock'       => self::in_stock( $values['in_stock'] ?? '' ),
		);
	}
}
