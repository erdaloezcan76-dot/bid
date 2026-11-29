<?php
/**
 * Tests für den Indexierungsschutz.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Filters;
use BrauchIchDoch\Core\Environment\Indexing;
use PHPUnit\Framework\TestCase;

/**
 * Prüft noindex und robots.txt je Umgebung.
 */
final class IndexingTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Alles außer production ist geschützt.
	 */
	public function test_only_production_is_unprotected(): void {
		$this->assertFalse( ( new Indexing( 'production' ) )->is_protected() );
		$this->assertTrue( ( new Indexing( 'staging' ) )->is_protected() );
		$this->assertTrue( ( new Indexing( 'development' ) )->is_protected() );
		$this->assertTrue( ( new Indexing( 'local' ) )->is_protected() );
		$this->assertFalse( ( new Indexing( 'staging' ) )->filter_sitemaps_enabled( true ) );
		$this->assertTrue( ( new Indexing( 'production' ) )->filter_sitemaps_enabled( true ) );
		$this->assertFalse( ( new Indexing( 'production' ) )->filter_sitemaps_enabled( false ) );
	}

	/**
	 * Testumgebung bekommt noindex und nofollow, auch wenn index gesetzt war.
	 */
	public function test_staging_forces_noindex(): void {
		$robots = ( new Indexing( 'staging' ) )->filter_robots( array( 'index' => true, 'follow' => true, 'max-image-preview' => 'large' ) );
		$this->assertSame( array( 'noindex' => true, 'nofollow' => true ), $robots );
	}

	/**
	 * In der Produktion bleiben die Direktiven unverändert.
	 */
	public function test_production_keeps_robots(): void {
		$in = array( 'max-image-preview' => 'large' );
		$this->assertSame( $in, ( new Indexing( 'production' ) )->filter_robots( $in ) );
	}

	/**
	 * Testumgebung sperrt in robots.txt alles.
	 */
	public function test_staging_robots_txt_blocks_all(): void {
		$this->assertSame( "User-agent: *\nDisallow: /\n", ( new Indexing( 'staging' ) )->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n" ) );
	}

	/**
	 * Produktion sperrt nur Filter und Suche, nicht die Seiten selbst.
	 */
	public function test_production_robots_txt_blocks_only_filters_and_search(): void {
		$txt = ( new Indexing( 'production' ) )->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n" );
		$this->assertStringContainsString( 'Disallow: /*?*bidf_', $txt );
		$this->assertStringContainsString( 'Disallow: /*?s=', $txt );
		$this->assertStringNotContainsString( "Disallow: /\n", $txt );
	}

	/**
	 * Zusätzliche Muster per Filter, ohne Duplikate.
	 */
	public function test_patterns_are_filterable(): void {
		Filters\expectApplied( 'bid_robots_disallow' )->once()->andReturnUsing(
			static fn( array $p ): array => array_merge( $p, array( '/*?*sort=', '/*?s=' ) )
		);
		$patterns = ( new Indexing( 'production' ) )->crawl_blocked_patterns();
		$this->assertContains( '/*?*sort=', $patterns );
		$this->assertSame( count( $patterns ), count( array_unique( $patterns ) ) );
	}

	/**
	 * Wenn Suchmaschinen in WordPress ausgeschaltet sind, bleibt die Ausgabe von WordPress.
	 */
	public function test_production_non_public_keeps_core_output(): void {
		$this->assertSame( "User-agent: *\nDisallow: /\n", ( new Indexing( 'production' ) )->filter_robots_txt( "User-agent: *\nDisallow: /\n", false ) );
	}
}
