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

if ( ! function_exists( 'bid_sources_amazon_front_cards' ) ) {
	/**
	 * Produktkarten für die Startseite: reihum aus den Top-Listen „Bei Amazon häufig gekauft“ der
	 * veröffentlichten Welten mit freigeschaltetem Amazon, ohne Preise, ohne Doppelte. Leer ohne Daten.
	 *
	 * @param int $count Höchstzahl (1–6).
	 * @return list<string> HTML je Karte (li.bid-card.bid-card--product), bereits escaped.
	 */
	function bid_sources_amazon_front_cards( int $count = 3 ): array {
		return \BrauchIchDoch\Sources\Amazon\FrontCards::cards( $count );
	}
}

if ( ! function_exists( 'bid_sources_amazon_disclosure_text' ) ) {
	/**
	 * Amazon-Hinweis „* Als Amazon-Partner verdiene ich …“ mit Link zur Werbeseite, wie unter jedem Regal.
	 *
	 * @return string HTML (p.bid-shelf__disclosure), bereits escaped.
	 */
	function bid_sources_amazon_disclosure_text(): string {
		return \BrauchIchDoch\Sources\Amazon\Shelf::disclosure( \BrauchIchDoch\Sources\Amazon\Shelf::ad_page_url() );
	}
}

if ( ! function_exists( 'bid_sources_amazon_area_cards' ) ) {
	/**
	 * Produktkarten passend zu einem Entdecken-Bereich der Startseite (z. B. `saison`, `neu`, `alltagshelfer`),
	 * gleiches Markup wie bid_sources_amazon_front_cards(), ohne Preise und ohne Doppelte. Leer ohne Daten.
	 *
	 * @param string $slug  Bereich.
	 * @param int    $count Höchstzahl (1–6).
	 * @return list<string> HTML je Karte, bereits escaped.
	 */
	function bid_sources_amazon_area_cards( string $slug, int $count = 3 ): array {
		return \BrauchIchDoch\Sources\Amazon\FrontCards::area_cards( $slug, $count );
	}
}
