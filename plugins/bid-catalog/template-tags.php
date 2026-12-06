<?php
/**
 * Template-Tags für Theme und andere Plugins.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

use BrauchIchDoch\Catalog\Domain\WorldRepository;
use BrauchIchDoch\Catalog\Domain\WorldRules;
use BrauchIchDoch\Catalog\Registry;

if ( ! function_exists( 'bid_catalog_worlds' ) ) {
	/**
	 * Produktwelten in Menüreihenfolge.
	 *
	 * @param bool $public_only Nur veröffentlichte Welten (Standard). Unfertige Welten erscheinen nie öffentlich.
	 * @return list<array{id: int, slug: string, title: string, tagline: string, url: string, status: string}>
	 */
	function bid_catalog_worlds( bool $public_only = true ): array {
		return ( new WorldRepository() )->all( $public_only );
	}
}

if ( ! function_exists( 'bid_catalog_categories' ) ) {
	/**
	 * Kategorien einer Produktwelt.
	 *
	 * @param int $world_id Welt.
	 * @return list<array{id: int, slug: string, name: string, parent: int, url: string}>
	 */
	function bid_catalog_categories( int $world_id ): array {
		return ( new WorldRepository() )->categories( $world_id );
	}
}

if ( ! function_exists( 'bid_catalog_world_rules' ) ) {
	/**
	 * Zuordnungsregeln, Amazon-Suchbegriffe und Browse Nodes aller Welten (intern, auch Entwürfe).
	 *
	 * @return list<array{id: int, slug: string, status: string, feed_rules: list<string>, exclude: list<string>, amazon_keywords: list<string>, browse_nodes: list<string>}>
	 */
	function bid_catalog_world_rules(): array {
		return ( new WorldRepository() )->rules();
	}
}

if ( ! function_exists( 'bid_catalog_world_for_item' ) ) {
	/**
	 * Welt eines Partnerartikels nach den Feed-Regeln, sonst null.
	 *
	 * @param string $category Kategorie aus dem Feed.
	 * @param string $title    Produkttitel.
	 */
	function bid_catalog_world_for_item( string $category, string $title ): ?string {
		return WorldRules::assign( ( new WorldRepository() )->rules(), $category, $title );
	}
}

if ( ! function_exists( 'bid_catalog_content_types' ) ) {
	/**
	 * Redaktionelle Inhaltstypen (Beitrag, Durchblick, Kollektion).
	 *
	 * @return string[]
	 */
	function bid_catalog_content_types(): array {
		return Registry::CONTENT_TYPES;
	}
}

if ( ! function_exists( 'bid_catalog_world_partners' ) ) {
	/**
	 * In der Welt eines Inhalts freigegebene Partner; null ohne Welt.
	 *
	 * @param int $post_id Inhalt.
	 * @return string[]|null
	 */
	function bid_catalog_world_partners( int $post_id ): ?array {
		return ( new WorldRepository() )->partners_for_post( $post_id );
	}
}

if ( ! function_exists( 'bid_catalog_world_of_post' ) ) {
	/**
	 * Veröffentlichte Produktwelt eines Inhalts; null ohne Welt oder bei unveröffentlichter Welt.
	 *
	 * @param int $post_id Inhalt.
	 * @return array{id: int, slug: string, title: string, tagline: string, url: string, status: string}|null
	 */
	function bid_catalog_world_of_post( int $post_id ): ?array {
		$repository = new WorldRepository();
		$world_id   = $repository->world_id_of_post( $post_id );
		foreach ( $repository->all( true ) as $world ) {
			if ( $world['id'] === $world_id ) {
				return $world;
			}
		}
		return null;
	}
}

if ( ! function_exists( 'bid_catalog_world_partners_for_term' ) ) {
	/**
	 * In der Welt einer Kategorie freigegebene Partner; null ohne Welt.
	 *
	 * @param int $term_id Kategorie.
	 * @return string[]|null
	 */
	function bid_catalog_world_partners_for_term( int $term_id ): ?array {
		return ( new WorldRepository() )->partners_for_term( $term_id );
	}
}

if ( ! function_exists( 'bid_catalog_term_text' ) ) {
	/**
	 * Text unten auf einer Kategorieseite (im Admin gepflegt), als HTML mit Absätzen. Leer, wenn keiner da ist.
	 *
	 * @param int $term_id Kategorie.
	 * @return string HTML, bereinigt.
	 */
	function bid_catalog_term_text( int $term_id ): string {
		$text = trim( (string) get_term_meta( $term_id, \BrauchIchDoch\Catalog\WorldFields::CATEGORY_TEXT, true ) );
		/**
		 * Text unten nach dem Bereinigen, z. B. für Links zwischen Beiträgen (bid-core).
		 *
		 * @param string $html    HTML.
		 * @param int    $term_id Kategorie.
		 */
		return '' === $text ? '' : (string) apply_filters( 'bid_catalog_term_text', wp_kses_post( wpautop( $text ) ), $term_id );
	}
}

if ( ! function_exists( 'bid_catalog_breadcrumbs' ) ) {
	/**
	 * Brotkrumen der aktuellen Seite (dieselben wie im Schema.org-BreadcrumbList), letzter Eintrag = aktuelle Seite.
	 *
	 * @return list<array{name: string, url: string}>
	 */
	function bid_catalog_breadcrumbs(): array {
		$crumbs = \BrauchIchDoch\Catalog\Seo\Context::current()['crumbs'] ?? array();
		return is_array( $crumbs ) ? array_values( $crumbs ) : array();
	}
}

if ( ! function_exists( 'bid_catalog_front_text' ) ) {
	/**
	 * Text unten auf der Startseite: gepflegt unter BrauchIchDoch → SEO, sonst der eingebaute Starttext.
	 *
	 * @return string HTML, bereinigt.
	 */
	function bid_catalog_front_text(): string {
		$text = \BrauchIchDoch\Catalog\Seo\Settings::get()['home_text'];
		if ( '' === $text ) {
			$file = dirname( \BrauchIchDoch\Catalog\PLUGIN_FILE ) . '/data/front-text.html';
			$text = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei im Plugin.
			$page = get_page_by_path( 'so-arbeiten-wir' );
			$text = str_replace( '{so-arbeiten-wir}', esc_url( $page instanceof WP_Post ? (string) get_permalink( $page ) : home_url( '/so-arbeiten-wir/' ) ), $text );
		}
		return wp_kses_post( $text );
	}
}
