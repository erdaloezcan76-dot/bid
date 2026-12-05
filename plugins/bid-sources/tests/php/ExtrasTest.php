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
use BrauchIchDoch\Sources\Amazon\InPost;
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
	 * „Häufig gekauft“ braucht drei Ränge und ordnet danach (bis zu zehn), die anderen zwei Produkte.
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
		$this->assertSame( array( 'B000000004', 'B000000002', 'B000000003', 'B000000000', 'B000000005' ), array_column( Extras::pick( 'haeufig', $rows ), 'asin' ) );
		$this->assertSame( array(), Extras::pick( 'haeufig', array_slice( $rows, 0, 3 ) ) );
		$this->assertCount( 6, Extras::pick( 'neu', $rows ) );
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

	/**
	 * Top-Listen mehrerer Kategorien abwechselnd, ohne Dubletten, höchstens zehn.
	 */
	public function test_merge_top(): void {
		$found = array();
		foreach ( array( 'A', 'B', 'C', 'D' ) as $letter ) {
			$found[ 'B00000000' . $letter ] = array(
				'asin'  => 'B00000000' . $letter,
				'title' => 'Produkt ' . $letter,
			);
		}
		$rows = Extras::merge_top( array( array( 'B00000000A', 'B00000000B' ), array( 'B00000000C', 'B00000000A', 'B00000000D' ) ), $found );
		$this->assertSame( array( 'B00000000A', 'B00000000C', 'B00000000B', 'B00000000D' ), array_column( $rows, 'asin' ) );
		$this->assertSame( 'Bei Amazon häufig gekauft: Top 4', Extras::top_title( count( $rows ) ) );
	}

	/**
	 * Highlight vor der zweiten h2, kleine Box vor der vierten (bei genau drei vor der dritten).
	 */
	public function test_in_post_slots(): void {
		$content = '<p>a</p><h2>1</h2><p>b</p><h2 class="x">2</h2><p>c</p><h2 id="y">3</h2><p>d</p><h2>4</h2>';
		$h2      = InPost::h2_offsets( $content );
		$this->assertCount( 4, $h2 );
		$this->assertSame( strpos( $content, '<h2 class="x">' ), $h2[1] );
		$this->assertSame( array( 'pick' => $h2[1], 'box' => $h2[3] ), InPost::slots( $h2 ) );
		$three = InPost::h2_offsets( '<h2>1</h2><h2>2</h2><h2>3</h2><header>x</header>' );
		$this->assertSame( $three[2], InPost::slots( $three )['box'] );
		$this->assertSame( array( 'pick' => null, 'box' => null ), InPost::slots( array( 5 ) ) );
	}

	/**
	 * Highlight: Anzeige, Sternchen, Hinweis, kein Preis, keine Wertung.
	 */
	public function test_pick_html(): void {
		Functions\when( 'esc_attr__' )->returnArg();
		Functions\when( 'get_page_by_path' )->justReturn( null );
		$html = InPost::pick_html(
			array(
				'asin'       => 'B0ABCDEF12',
				'title'      => 'Silikondeckel 6er Set',
				'brand'      => 'Marke',
				'detail_url' => 'https://www.amazon.de/dp/B0ABCDEF12',
			),
			'Kleine Helfer',
			false
		);
		$this->assertStringContainsString( 'class="bid-pick"', $html );
		$this->assertStringContainsString( 'Anzeige', $html );
		$this->assertStringContainsString( 'Passend zu „Kleine Helfer“', $html );
		$this->assertStringContainsString( 'rel="sponsored nofollow noopener"', $html );
		$this->assertStringContainsString( '<sup class="bid-shelf__mark">*</sup>', $html );
		$this->assertStringNotContainsString( '€', $html );
		$this->assertStringNotContainsString( 'Bestseller', $html );
		$this->assertStringNotContainsString( 'empfehlen', $html );
	}

	/**
	 * Top-Liste: nummerierte Liste mit Plätzen, nie „Bestseller“, ohne Preis.
	 */
	public function test_top_html(): void {
		$rows = array();
		foreach ( array( 1, 2, 3 ) as $i ) {
			$rows[] = array(
				'asin'       => 'B0ABCDEF1' . $i,
				'title'      => 'Chino ' . $i,
				'detail_url' => 'https://www.amazon.de/dp/B0ABCDEF1' . $i,
			);
		}
		$html = Extras::top_html( $rows, 'Hosen', false, true, false );
		$this->assertStringContainsString( '<ol class="bid-shelf__list bid-shelf__list--top">', $html );
		$this->assertStringContainsString( 'Bei Amazon häufig gekauft: Top 3', $html );
		$this->assertStringContainsString( '<span class="bid-shelf__rank" aria-hidden="true">3</span>', $html );
		$this->assertStringContainsString( 'Amazon-Verkaufsrang', $html );
		$this->assertStringNotContainsString( 'Bestseller', $html );
		$this->assertStringNotContainsString( '€', $html );
		$plain = Extras::top_html( $rows, 'Mode', false, false, false );
		$this->assertStringContainsString( '<ol class="bid-shelf__list bid-shelf__list--top">', $plain );
		$this->assertStringContainsString( '<span class="bid-shelf__rank" aria-hidden="true">1</span>', $plain );
		$this->assertStringContainsString( 'je Kategorie nach dem Amazon-Verkaufsrang', $plain );
		$this->assertSame( '', Extras::top_html( array(), 'Mode', false, true, true ) );
	}
}
