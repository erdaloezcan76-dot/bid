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
}
