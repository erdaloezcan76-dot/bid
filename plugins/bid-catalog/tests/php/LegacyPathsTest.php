<?php
/**
 * Tests für Weiterleitungen von alten Pfaden.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use BrauchIchDoch\Catalog\Seo\LegacyPaths;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die Pfadzuordnung ohne WordPress.
 */
final class LegacyPathsTest extends TestCase {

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
	 * Alte Kaufberatungs-Adressen führen zum Durchblick.
	 */
	public function test_old_guide_paths_point_to_new_area(): void {
		$map = LegacyPaths::map();
		$this->assertSame( array( 'kaufberatung' => 'durchblick' ), $map );
		$this->assertSame( '/durchblick/', LegacyPaths::target( '/kaufberatung/', $map ) );
		$this->assertSame( '/durchblick/', LegacyPaths::target( '/kaufberatung', $map ) );
		$this->assertSame( '/durchblick/wanderschuhe-kaufen/', LegacyPaths::target( '/kaufberatung/wanderschuhe-kaufen/', $map ) );
		$this->assertSame( '/durchblick/page/2/', LegacyPaths::target( '/kaufberatung/page/2/?x=1', $map ) );
	}

	/**
	 * Andere Pfade bleiben unberührt.
	 */
	public function test_other_paths_are_ignored(): void {
		$map = LegacyPaths::map();
		$this->assertNull( LegacyPaths::target( '/', $map ) );
		$this->assertNull( LegacyPaths::target( '/durchblick/', $map ) );
		$this->assertNull( LegacyPaths::target( '/kaufberatungen/', $map ) );
		$this->assertNull( LegacyPaths::target( '/welt/mode/kaufberatung/', $map ) );
	}
}
