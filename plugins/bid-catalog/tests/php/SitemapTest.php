<?php
/**
 * Tests für Sitemaps und noindex.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Catalog\Seo\Visibility;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die Filter ohne Datenbank.
 */
final class SitemapTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Nur erlaubte Typen und Taxonomien, keine Autorenseiten.
	 */
	public function test_filters(): void {
		$types = Visibility::filter_post_types( array_fill_keys( array( 'post', 'page', 'attachment', 'bid_world', 'bid_guide', 'bid_collection', 'wp_block' ), true ) );
		$this->assertSame( array( 'post', 'page', 'bid_world', 'bid_guide', 'bid_collection' ), array_keys( $types ) );
		$taxonomies = Visibility::filter_taxonomies( array_fill_keys( array( 'category', 'post_tag', 'bid_category', 'bid_format' ), true ) );
		$this->assertSame( array( 'bid_category', 'bid_format' ), array_keys( $taxonomies ) );
		$this->assertFalse( Visibility::filter_provider( 'x', 'users' ) );
		$this->assertSame( 'x', Visibility::filter_provider( 'x', 'posts' ) );
	}

	/**
	 * Abfragen schließen noindex, dünne Seiten und abgeschaltete Formate aus.
	 */
	public function test_queries(): void {
		$args = Visibility::filter_posts_query( array( 'post_type' => 'post' ) );
		$this->assertSame( 'AND', $args['meta_query']['relation'] );
		$this->assertSame( 'bid_noindex', $args['meta_query'][0][0]['key'] );
		$this->assertSame( 'bid_thin', $args['meta_query'][1][1]['key'] );
		$terms = Visibility::filter_terms_query( array(), 'bid_format' );
		$this->assertSame( 'AND', $terms['meta_query']['relation'] );
		$this->assertSame( 'bid_noindex', $terms['meta_query'][0][0]['key'] );
		$this->assertSame( '0', $terms['meta_query'][1][1]['value'] );
		$category = Visibility::filter_terms_query( array(), 'bid_category' );
		$this->assertCount( 2, $category['meta_query'] );
		$this->assertSame( 'bid_noindex', $category['meta_query'][0][1]['key'] );
	}

	/**
	 * Dünn nach Mindestlänge je Typ; noindex von Hand oder dünn.
	 */
	public function test_thin(): void {
		$this->assertTrue( Visibility::is_thin( 'bid_guide', '<p>kurz</p>', array( 'bid_guide' => 10 ) ) );
		$this->assertFalse( Visibility::is_thin( 'bid_guide', str_repeat( 'Wort ', 10 ), array( 'bid_guide' => 10 ) ) );
		$this->assertFalse( Visibility::is_thin( 'post', 'kurz', array( 'post' => 0 ) ) );
		$this->assertTrue( Visibility::is_noindex( false, true ) );
		$this->assertFalse( Visibility::is_noindex( false, false ) );
	}
}
