<?php
/**
 * Template-Tags.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

if ( ! function_exists( 'bid_sources_loaded' ) ) {
	/**
	 * Erkennungsfunktion für den Systemstatus.
	 */
	function bid_sources_loaded(): bool {
		return true;
	}
}

if ( ! function_exists( 'bid_sources_amazon_shelf' ) ) {
	/**
	 * Regal „Passende Produkte“ (nur Amazon, ohne Preis). Leer, wenn Amazon nicht freigegeben ist oder keine gültigen Daten da sind.
	 *
	 * @param int $term_id Kategorie (0 = Kategorie des Inhalts).
	 * @param int $post_id Inhalt (0 auf Kategorieseiten).
	 * @return string HTML, bereits escaped.
	 */
	function bid_sources_amazon_shelf( int $term_id = 0, int $post_id = 0 ): string {
		return \BrauchIchDoch\Sources\Amazon\Shelf::render( $term_id, $post_id );
	}
}

if ( ! function_exists( 'bid_sources_amazon_world_shelf' ) ) {
	/**
	 * Regal „Passende Produkte“ einer Produktwelt, gemischt aus den Regalen ihrer Kategorien. Leer ohne Freigabe oder Daten.
	 *
	 * @param int $world_id Produktwelt.
	 * @return string HTML, bereits escaped.
	 */
	function bid_sources_amazon_world_shelf( int $world_id ): string {
		return \BrauchIchDoch\Sources\Amazon\Shelf::render_world( $world_id );
	}
}

if ( ! function_exists( 'bid_sources_amazon_post_more' ) ) {
	/**
	 * Box unter dem Beitragstext: „Neu bei Amazon“ und „Bei Amazon gut bewertet“ der Kategorie, ohne Produkte,
	 * die im Text oder in der Seitenleiste schon stehen. Leer ohne Freigabe oder Daten.
	 *
	 * @param int $post_id Beitrag.
	 * @return string HTML, bereits escaped.
	 */
	function bid_sources_amazon_post_more( int $post_id ): string {
		return \BrauchIchDoch\Sources\Amazon\InPost::more( $post_id );
	}
}
