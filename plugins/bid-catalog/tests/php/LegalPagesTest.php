<?php
/**
 * Tests für die Rechtsseiten ohne Index.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Catalog\Seo\LegalPages;
use PHPUnit\Framework\TestCase;

/**
 * Prüft das einmalige Setzen des noindex-Hakens.
 */
final class LegalPagesTest extends TestCase {

	/**
	 * Gespeicherte Meta-Werte je Seite.
	 *
	 * @var array<int, array<string, string>>
	 */
	private array $meta = array();

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->meta = array();
		Functions\when( 'get_post_meta' )->alias( fn( int $id, string $key ): string => $this->meta[ $id ][ $key ] ?? '' );
		Functions\when( 'update_post_meta' )->alias(
			function ( int $id, string $key, string $value ): bool {
				$this->meta[ $id ][ $key ] = $value;
				return true;
			}
		);
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Standard-Slugs, Filter wird beachtet und bereinigt.
	 */
	public function test_slugs(): void {
		$this->assertSame( LegalPages::DEFAULT_SLUGS, LegalPages::slugs() );
		Monkey\Filters\expectApplied( 'bid_seo_legal_page_slugs' )->andReturn( array( ' Impressum', '', 'impressum', 'agb/x' ) );
		$this->assertSame( array( 'impressum', 'agbx' ), LegalPages::slugs() );
	}

	/**
	 * Seiten werden genau einmal markiert; ein entfernter Haken bleibt entfernt.
	 */
	public function test_mark_once(): void {
		$this->assertSame( 3, LegalPages::mark( array( 11, 12, 13 ) ) );
		$this->assertSame( '1', $this->meta[11]['bid_noindex'] );
		$this->assertSame( '1', $this->meta[13]['bid_legal_noindex_set'] );

		unset( $this->meta[11]['bid_noindex'] );
		$this->assertSame( 1, LegalPages::mark( array( 11, 12, 13, 14 ) ) );
		$this->assertArrayNotHasKey( 'bid_noindex', $this->meta[11] );
		$this->assertSame( '1', $this->meta[14]['bid_noindex'] );
	}
}
