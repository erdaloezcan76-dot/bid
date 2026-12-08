<?php
/**
 * Ein passendes Regal je Beitrag.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Beiträge zeigen nur noch eine Produktquelle, die genaueste, die Daten hat:
 *
 * 1. **duel**: „Dies oder das?“ mit zwei Regalen (Team A / Team B) im Text.
 * 2. **own**: das eigene Regal des Beitrags (Suchbegriffe im Editor) in der Seitenleiste, dazu das Highlight im Text.
 * 3. **category**: nur „Passende Produkte“ der Kategorie in der Seitenleiste.
 *
 * Wegfallen in Beiträgen: die kleine Box mitten im Text, die Box unter dem Text und die Top-Liste der Kategorie.
 * Sie passten oft nicht zum Thema (Wasserkocher und Fleischwolf unter der Heißluftfritteuse). Kategorie- und
 * Weltseiten bleiben unverändert. Abschaltbar unter BrauchIchDoch → Produkte (Option `bid_amazon_post_focus`).
 */
final class Focus {

	public const OPTION = 'bid_amazon_post_focus';

	/**
	 * Ist die Regel an (Standard: ja)?
	 */
	public static function enabled(): bool {
		return '0' !== (string) get_option( self::OPTION, '1' );
	}

	/**
	 * Quelle aus dem, was da ist (ohne WordPress testbar).
	 *
	 * @param bool $duel Zwei Regale „Dies oder das?“ mit Daten.
	 * @param bool $own  Eigenes Regal mit Daten.
	 */
	public static function decide( bool $duel, bool $own ): string {
		if ( $duel ) {
			return 'duel';
		}
		return $own ? 'own' : 'category';
	}

	/**
	 * Quelle eines Beitrags (gemerkt je Aufruf).
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function source( int $post_id ): string {
		static $cache = array();
		if ( ! isset( $cache[ $post_id ] ) ) {
			$cache[ $post_id ] = self::decide( self::has_duel( $post_id ), array() !== Shelf::valid_rows( Shelf::post_asins( $post_id ) ) );
		}
		return $cache[ $post_id ];
	}

	/**
	 * Hat der Beitrag „Dies oder das?“-Regale mit gültigen Produkten?
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function has_duel( int $post_id ): bool {
		if ( ! Formats::on( 'duel' ) || null === Duel::config( $post_id ) ) {
			return false;
		}
		foreach ( array( Duel::META_A, Duel::META_B ) as $key ) {
			if ( array() !== Shelf::valid_rows( Shelf::asin_list( get_post_meta( $post_id, $key, true ) ) ) ) {
				return true;
			}
		}
		return false;
	}
}
