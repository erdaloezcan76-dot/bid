<?php
/**
 * Ablaufzeiten der Amazon-Daten (ohne WordPress testbar).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Texte gelten höchstens 23 Stunden, die Verfügbarkeit eine Stunde (Lizenz 2(c)(viii), ADR-0003).
 */
final class Freshness {

	public const CONTENT_SECONDS = 23 * 3600;
	public const OFFER_SECONDS   = 3600;

	/**
	 * Zeile für die Tabelle `bid_amazon_items` aus einem geparsten Artikel.
	 *
	 * @param array<string, mixed> $item Artikel aus dem Parser.
	 * @param int                  $now  Zeitpunkt (Unix).
	 * @return array<string, string|int|null>
	 */
	public static function row( array $item, int $now ): array {
		$features = is_array( $item['features'] ?? null ) ? array_values( array_filter( $item['features'], 'is_string' ) ) : array();
		return array(
			'asin'               => (string) ( $item['asin'] ?? '' ),
			'title'              => (string) ( $item['title'] ?? '' ),
			'brand'              => (string) ( $item['brand'] ?? '' ),
			'features'           => (string) json_encode( $features, JSON_UNESCAPED_UNICODE ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- reine Funktion, ohne WordPress testbar.
			'image_url'          => (string) ( $item['image_url'] ?? '' ),
			'detail_url'         => (string) ( $item['detail_url'] ?? '' ),
			'sales_rank'         => (int) ( $item['sales_rank'] ?? 0 ),
			'available'          => true === ( $item['available'] ?? null ) ? 1 : 0,
			'parent_asin'        => (string) ( $item['parent_asin'] ?? '' ),
			'specs'              => (string) json_encode( is_array( $item['specs'] ?? null ) ? $item['specs'] : array(), JSON_UNESCAPED_UNICODE ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- reine Funktion, ohne WordPress testbar.
			'fetched_at'         => gmdate( 'Y-m-d H:i:s', $now ),
			'content_expires_at' => gmdate( 'Y-m-d H:i:s', $now + self::CONTENT_SECONDS ),
			'offer_expires_at'   => gmdate( 'Y-m-d H:i:s', $now + self::OFFER_SECONDS ),
		);
	}

	/**
	 * Dürfen die Inhalte einer gespeicherten Zeile noch angezeigt werden?
	 *
	 * @param array<string, mixed> $row Zeile.
	 * @param int                  $now Zeitpunkt (Unix).
	 */
	public static function content_valid( array $row, int $now ): bool {
		$expires = strtotime( (string) ( $row['content_expires_at'] ?? '' ) . ' UTC' );
		return false !== $expires && $expires > $now && '' !== (string) ( $row['detail_url'] ?? '' );
	}

	/**
	 * Ist die Verfügbarkeit noch aktuell?
	 *
	 * @param array<string, mixed> $row Zeile.
	 * @param int                  $now Zeitpunkt (Unix).
	 */
	public static function offer_valid( array $row, int $now ): bool {
		$expires = strtotime( (string) ( $row['offer_expires_at'] ?? '' ) . ' UTC' );
		return false !== $expires && $expires > $now;
	}

	/**
	 * Welche ASINs zuerst aktualisiert werden: fehlende oder bald ablaufende zuerst.
	 *
	 * @param array<string, string|null> $expiries ASIN => content_expires_at (oder null, wenn noch nie geladen).
	 * @param int                        $now      Zeitpunkt (Unix).
	 * @param int                        $limit    Höchstzahl.
	 * @param int                        $margin   Vorlauf in Sekunden vor dem Ablauf.
	 * @return list<string>
	 */
	public static function due( array $expiries, int $now, int $limit, int $margin = 7200 ): array {
		$due = array();
		foreach ( $expiries as $asin => $expires_at ) {
			$time = null === $expires_at ? 0 : strtotime( $expires_at . ' UTC' );
			$time = false === $time ? 0 : $time;
			if ( $time - $margin <= $now ) {
				$due[ (string) $asin ] = $time;
			}
		}
		asort( $due );
		// Schlüssel aus Ziffern (ISBN-ASINs) sind hier Zahlen: zurück in Zeichenketten.
		return array_slice( array_map( 'strval', array_keys( $due ) ), 0, max( 0, $limit ) );
	}
}
