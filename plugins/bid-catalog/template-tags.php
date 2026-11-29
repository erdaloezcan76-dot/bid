<?php
/**
 * Template-Tags für Theme und andere Plugins.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

use BrauchIchDoch\Catalog\Domain\WorldRepository;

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
