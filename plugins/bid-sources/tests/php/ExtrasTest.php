<?php
/**
 * Tests für die weiteren Amazon-Regale.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\Extras;
use BrauchIchDoch\Sources\Amazon\Request;
use BrauchIchDoch\Sources\Amazon\Shelf;
use PHPUnit\Framework\TestCase;

/**
 * Arten, Anfragen, Auswahl und Ausgabe ohne Preis.
 */
final class ExtrasTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( '__' )->returnArg();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Ohne Einstellung alle an, sonst nur bekannte Arten.
	 */
	public function test_enabled_from(): void {
		$this->assertSame( array( 'haeufig', 'neu', 'bewertet' ), Extras::enabled_from( null ) );
		$this->assertSame( array( 'neu' ), Extras::enabled_from( array( 'neu', 'angebote' ) ) );
		$this->assertSame( array(), Extras::enabled_from( array() ) );
	}

	/**
	 * Sortierung je Art, Sternefilter nur bei „gut bewertet“, ohne Suchkategorie nur „häufig gekauft“.
	 */
	public function test_query(): void {
		$new = Extras::query( 'neu', 'Chino Herren', 'Fashion' );
		$this->assertNotNull( $new );
		$this->assertSame( 'NewestArrivals', $new['sort'] ?? '' );
		$this->assertArrayNotHasKey( 'min_rating', $new );
		$rated = Extras::query( 'bewertet', 'Chino Herren', 'Fashion' );
		$this->assertNotNull( $rated );
		$this->assertSame( 4, $rated['min_rating'] ?? 0 );
		$this->assertSame( 'AvgCustomerReviews', $rated['sort'] ?? '' );
		$this->assertNull( Extras::query( 'neu', 'Chino', 'All' ) );
		$this->assertNotNull( Extras::query( 'haeufig', 'Chino', 'All' ) );
		$this->assertNull( Extras::query( 'haeufig', ' ', 'Fashion' ) );
		$this->assertNull( Extras::query( 'angebote', 'Chino', 'Fashion' ) );
		$body = Request::search( $rated, 't-21' );
		$this->assertSame( 4, $body['minReviewsRating'] );
		$this->assertArrayNotHasKey( 'minPrice', $body );
	}

	/**
	 * Nie gefüllt oder älter als ein Tag ist fällig.
	 */
	public function test_is_due(): void {
		$now = 1_800_000_000;
		$this->assertTrue( Extras::is_due( '', $now ) );
		$this->assertTrue( Extras::is_due( gmdate( 'c', $now - 90000 ), $now ) );
		$this->assertFalse( Extras::is_due( gmdate( 'c', $now - 3600 ), $now ) );
	}

	/**
	 * „Häufig gekauft“ braucht drei Ränge und ordnet danach, die anderen zwei Produkte; höchstens vier.
	 */
	public function test_pick(): void {
		$rows = array();
		foreach ( array( 30, 0, 10, 20, 5, 40 ) as $i => $rank ) {
			$rows[] = array(
				'asin'       => 'B00000000' . $i,
				'title'      => 'Produkt ' . $i,
				'sales_rank' => $rank,
			);
		}
		$this->assertSame( array( 'B000000004', 'B000000002', 'B000000003', 'B000000000' ), array_column( Extras::pick( 'haeufig', $rows ), 'asin' ) );
		$this->assertSame( array(), Extras::pick( 'haeufig', array_slice( $rows, 0, 3 ) ) );
		$this->assertCount( Extras::SHOWN, Extras::pick( 'neu', $rows ) );
		$this->assertSame( array(), Extras::pick( 'neu', array_slice( $rows, 0, 1 ) ) );
	}

	/**
	 * Eigene Überschrift, eindeutige ID, Hinweis ohne Sterneanzeige.
	 */
	public function test_html(): void {
		$row  = array(
			'asin'       => 'B0ABCDEF12',
			'title'      => 'Chino',
			'detail_url' => 'https://www.amazon.de/dp/B0ABCDEF12',
		);
		$html = Shelf::html(
			array( $row ),
			'Hosen',
			false,
			false,
			array(
				'key'   => 'neu',
				'title' => 'Neu bei Amazon',
				'note'  => Extras::note( 'neu', 'Hosen' ),
			)
		);
		$this->assertStringContainsString( 'id="bid-shelf-title-neu"', $html );
		$this->assertStringContainsString( 'Neu bei Amazon', $html );
		$this->assertStringContainsString( 'Kein Test, keine Empfehlung.', $html );
		$this->assertStringContainsString( 'Anzeige', $html );
		$this->assertStringNotContainsString( 'Passende Produkte', $html );
		$this->assertStringNotContainsString( '€', $html );
		$this->assertStringContainsString( '4 von 5 Sternen', Extras::note( 'bewertet', 'Hosen' ) );
	}
}
