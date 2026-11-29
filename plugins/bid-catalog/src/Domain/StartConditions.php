<?php
/**
 * Startbedingungen einer Produktwelt (im Admin je Welt einstellbar).
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Domain;

/**
 * Prüft, ob eine Welt genug eigenen Inhalt und aktive Partner hat.
 *
 * Die Prüfung ist ein Hinweis für die Redaktion, keine automatische Veröffentlichung.
 */
final class StartConditions {

	/**
	 * Bekannte Bedingungen und ihre Bezeichnung.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'min_pages'       => __( 'Kaufberatungen oder Situationsseiten', 'bid-catalog' ),
			'min_collections' => __( 'Kollektionen', 'bid-catalog' ),
			'min_knowledge'   => __( 'Wissensartikel', 'bid-catalog' ),
			'min_partners'    => __( 'aktive Partner', 'bid-catalog' ),
		);
	}

	/**
	 * Bedingungen bereinigen: nur bekannte Schlüssel, ganze Zahlen ab 0.
	 *
	 * @param array<mixed>       $raw      Eingabe.
	 * @param array<string, int> $fallback Werte für fehlende Schlüssel.
	 * @return array<string, int>
	 */
	public static function sanitize( array $raw, array $fallback = array() ): array {
		$clean = array();
		foreach ( array_keys( self::labels() ) as $key ) {
			$value         = $raw[ $key ] ?? ( $fallback[ $key ] ?? 0 );
			$clean[ $key ] = max( 0, min( 999, (int) $value ) );
		}
		return $clean;
	}

	/**
	 * Bedingungen gegen tatsächliche Zahlen prüfen.
	 *
	 * @param array<string, int> $conditions Mindestwerte.
	 * @param array<string, int> $counts     Tatsächliche Werte.
	 * @return array{met: bool, missing: array<string, int>}
	 */
	public static function evaluate( array $conditions, array $counts ): array {
		$missing = array();
		foreach ( self::sanitize( $conditions ) as $key => $minimum ) {
			$have = max( 0, (int) ( $counts[ $key ] ?? 0 ) );
			if ( $have < $minimum ) {
				$missing[ $key ] = $minimum - $have;
			}
		}
		return array(
			'met'     => array() === $missing,
			'missing' => $missing,
		);
	}
}
