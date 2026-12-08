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
		Functions\when( 'sanitize_title' )->alias( static fn( string $s ): string => strtolower( trim( $s ) ) );
		Functions\when( 'get_page_by_path' )->alias(
			static function ( string $slug ) {
				$ids = array(
					'impressum'   => 11,
					'datenschutz' => 12,
					'cookies'     => 13,
				);
				if ( ! isset( $ids[ $slug ] ) ) {
					return null;
				}
				$post     = new \WP_Post();
				$post->ID = $ids[ $slug ];
				return $post;
			}
		);
		Functions\when( 'get_option' )->justReturn( 12 );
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
	 * Standard-Slugs, Filter wird beachtet.
	 */
	public function test_slugs(): void {
		$this->assertSame( LegalPages::DEFAULT_SLUGS, LegalPages::slugs() );
		Monkey\Filters\expectApplied( 'bid_seo_legal_page_slugs' )->andReturn( array( 'Impressum', '', 'impressum', 'agb' ) );
		$this->assertSame( array( 'impressum', 'agb' ), LegalPages::slugs() );
	}

	/**
	 * Vorhandene Seiten werden genau einmal markiert, Datenschutzseite nicht doppelt.
	 */
	public function test_apply_once(): void {
		$this->assertSame( array( 11, 12, 13 ), LegalPages::page_ids() );
		$this->assertSame( 3, LegalPages::apply() );
		$this->assertSame( '1', $this->meta[11]['bid_noindex'] );
		$this->assertSame( '1', $this->meta[13]['bid_legal_noindex_set'] );

		// E nimmt den Haken heraus: er wird nicht erneut gesetzt.
		unset( $this->meta[11]['bid_noindex'] );
		$this->assertSame( 0, LegalPages::apply() );
		$this->assertArrayNotHasKey( 'bid_noindex', $this->meta[11] );
	}
}
