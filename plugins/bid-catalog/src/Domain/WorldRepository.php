<?php
/**
 * Lesezugriff auf Produktwelten.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Domain;

use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Liefert Welten als einfache Arrays für Theme und Plugins.
 */
final class WorldRepository {

	/**
	 * Alle Welten.
	 *
	 * @param bool $public_only Nur veröffentlichte.
	 * @return list<array{id: int, slug: string, title: string, tagline: string, url: string, status: string}>
	 */
	public function all( bool $public_only = true ): array {
		$cache_key = 'bid_worlds_' . ( $public_only ? 'public' : 'all' );
		$cached    = wp_cache_get( $cache_key, 'bid' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$posts = get_posts(
			array(
				'post_type'        => Registry::WORLD,
				'post_status'      => $public_only ? array( 'publish' ) : array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'      => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Welten sind wenige Dutzend, Ergebnis wird gecacht.
				'orderby'          => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'suppress_filters' => false,
			)
		);

		$worlds = array();
		foreach ( $posts as $post ) {
			if ( $public_only && ! Visibility::is_public( $post->post_status ) ) {
				continue;
			}
			$worlds[] = array(
				'id'      => (int) $post->ID,
				'slug'    => (string) $post->post_name,
				'title'   => get_the_title( $post ),
				'tagline' => (string) get_post_meta( $post->ID, WorldFields::TAGLINE, true ),
				'url'     => (string) get_permalink( $post ),
				'status'  => (string) $post->post_status,
			);
		}

		wp_cache_set( $cache_key, $worlds, 'bid', HOUR_IN_SECONDS );
		return $worlds;
	}

	/**
	 * Zuordnungsregeln aller Welten in Menüreihenfolge, auch Entwürfe (für den Import).
	 * Ob eine Welt öffentlich erscheint, entscheidet weiterhin allein ihr Status.
	 *
	 * @return list<array{id: int, slug: string, status: string, feed_rules: list<string>, exclude: list<string>, amazon_keywords: list<string>, browse_nodes: list<string>}>
	 */
	public function rules(): array {
		$cached = wp_cache_get( 'bid_world_rules', 'bid' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$rules = array();
		foreach ( $this->all( false ) as $world ) {
			$rules[] = array(
				'id'              => $world['id'],
				'slug'            => $world['slug'],
				'status'          => $world['status'],
				'feed_rules'      => WorldRules::lines( (array) get_post_meta( $world['id'], WorldFields::FEED_RULES, true ) ),
				'exclude'         => WorldRules::lines( (array) get_post_meta( $world['id'], WorldFields::EXCLUDE, true ) ),
				'amazon_keywords' => WorldRules::lines( (array) get_post_meta( $world['id'], WorldFields::AMAZON_KEYWORDS, true ) ),
				'browse_nodes'    => WorldRules::nodes( (array) get_post_meta( $world['id'], WorldFields::BROWSE_NODES, true ) ),
			);
		}
		wp_cache_set( 'bid_world_rules', $rules, 'bid', HOUR_IN_SECONDS );
		return $rules;
	}

	/**
	 * Kategorien einer Welt (direkt zugeordnet oder über die übergeordnete Kategorie).
	 *
	 * @param int $world_id Welt.
	 * @return list<array{id: int, slug: string, name: string, parent: int, url: string}>
	 */
	public function categories( int $world_id ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => Registry::CATEGORY,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$by_id = array();
		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$by_id[ $term->term_id ] = $term;
			}
		}
		$result = array();
		foreach ( $by_id as $term ) {
			if ( self::world_of( $term, $by_id ) !== $world_id ) {
				continue;
			}
			$link     = get_term_link( $term );
			$result[] = array(
				'id'     => $term->term_id,
				'slug'   => $term->slug,
				'name'   => $term->name,
				'parent' => $term->parent,
				'url'    => is_string( $link ) ? $link : '',
			);
		}
		return $result;
	}

	/**
	 * Welt einer Kategorie, geerbt von oben, wenn nicht gesetzt.
	 *
	 * @param \WP_Term             $term  Kategorie.
	 * @param array<int, \WP_Term> $by_id Alle Kategorien.
	 */
	private static function world_of( \WP_Term $term, array $by_id ): int {
		$seen = array();
		while ( ! isset( $seen[ $term->term_id ] ) ) {
			$seen[ $term->term_id ] = true;
			$world                  = (int) get_term_meta( $term->term_id, WorldFields::CATEGORY_WORLD, true );
			if ( $world > 0 || 0 === $term->parent || ! isset( $by_id[ $term->parent ] ) ) {
				return $world;
			}
			$term = $by_id[ $term->parent ];
		}
		return 0;
	}

	/**
	 * In der Welt eines Inhalts freigegebene Partner; null, wenn der Inhalt zu keiner Welt gehört.
	 *
	 * Weltseiten nutzen ihre eigene Freigabe, andere Inhalte die Welt ihrer Kategorie (Unterkategorien erben).
	 *
	 * @param int $post_id Inhalt.
	 * @return string[]|null
	 */
	public function partners_for_post( int $post_id ): ?array {
		$world_id = Registry::WORLD === get_post_type( $post_id ) ? $post_id : $this->world_id_of_post( $post_id );
		if ( $world_id <= 0 ) {
			return null;
		}
		$partners = get_post_meta( $world_id, WorldFields::PARTNERS, true );
		return array_values( array_map( 'strval', is_array( $partners ) ? $partners : array() ) );
	}

	/**
	 * In der Welt einer Kategorie freigegebene Partner; null, wenn die Kategorie zu keiner Welt gehört.
	 *
	 * @param int $term_id Kategorie.
	 * @return string[]|null
	 */
	public function partners_for_term( int $term_id ): ?array {
		$world_id = $this->world_id_of_terms( array( get_term( $term_id, Registry::CATEGORY ) ) );
		if ( $world_id <= 0 ) {
			return null;
		}
		$partners = get_post_meta( $world_id, WorldFields::PARTNERS, true );
		return array_values( array_map( 'strval', is_array( $partners ) ? $partners : array() ) );
	}

	/**
	 * Welt eines Inhalts über seine Kategorien, 0 ohne Welt.
	 *
	 * @param int $post_id Inhalt.
	 */
	public function world_id_of_post( int $post_id ): int {
		$terms = get_the_terms( $post_id, Registry::CATEGORY );
		return $this->world_id_of_terms( is_array( $terms ) ? $terms : array() );
	}

	/**
	 * Erste Welt einer Liste von Kategorien (Unterkategorien erben), 0 ohne Welt.
	 *
	 * @param array<mixed> $terms Kategorien.
	 */
	private function world_id_of_terms( array $terms ): int {
		foreach ( $terms as $term ) {
			$current = $term;
			for ( $depth = 0; $depth < 6 && $current instanceof \WP_Term; $depth++ ) {
				$world_id = (int) get_term_meta( $current->term_id, WorldFields::CATEGORY_WORLD, true );
				if ( $world_id > 0 ) {
					return $world_id;
				}
				$current = $current->parent > 0 ? get_term( $current->parent, Registry::CATEGORY ) : null;
			}
		}
		return 0;
	}
}
