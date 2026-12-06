<?php
/**
 * Tests für die Produktkarten der Startseite.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\FrontCards;
use PHPUnit\Framework\TestCase;

/**
 * Auswahl reihum und Karten-HTML ohne Preis.
 */
final class FrontCardsTest extends TestCase {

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
	 * Zeile mit ASIN.
	 *
	 * @param string $asin ASIN.
	 * @return array<string, mixed>
	 */
	private function row( string $asin ): array {
		return array(
			'asin'       => $asin,
			'title'      => 'Produkt ' . $asin,
			'detail_url' => 'https://www.amazon.de/dp/' . $asin,
		);
	}

	/**
	 * Reihum je Welt, Start versetzt, schon gezeigte und doppelte ASINs übersprungen.
	 */
	public function test_pick(): void {
		$lists  = array(
			array(
				'name' => 'Mode',
				'rows' => array( $this->row( 'B00000000A' ), $this->row( 'B00000000B' ) ),
			),
			array(
				'name' => 'Beauty',
				'rows' => array( $this->row( 'B00000000A' ), $this->row( 'B00000000C' ) ),
			),
		);
		$picked = FrontCards::pick( $lists, 3, 1, array() );
		$this->assertSame( array( 'Beauty', 'Mode', 'Beauty' ), array_column( $picked, 'name' ) );
		$this->assertSame( array( 'B00000000A', 'B00000000B', 'B00000000C' ), array_map( static fn( array $p ): string => $p['row']['asin'], $picked ) );
		$this->assertCount( 1, FrontCards::pick( $lists, 3, 0, array( 'B00000000A', 'B00000000B' ) ) );
		$this->assertSame( array(), FrontCards::pick( array(), 3, 0, array() ) );
	}

	/**
	 * Karte: Anzeige, Sternchen, gesponserter Link, kein Button im Link, kein Preis.
	 */
	public function test_card(): void {
		$html = FrontCards::card( $this->row( 'B0ABCDEF12' ) + array( 'brand' => 'Marke' ), 'Mode & Bekleidung', false );
		$this->assertStringStartsWith( '<li class="bid-card bid-card--product" data-bid-partner="amazon" data-bid-item="aB0ABCDEF12">', $html );
		$this->assertStringContainsString( 'Anzeige', $html );
		$this->assertStringContainsString( 'Bei Amazon häufig gekauft · Mode &amp; Bekleidung', $html );
		$this->assertStringContainsString( 'rel="sponsored nofollow noopener"', $html );
		$this->assertStringContainsString( '<sup class="bid-shelf__mark">*</sup>', $html );
		$this->assertStringContainsString( '<span class="bid-product__image bid-product__image--empty"', $html );
		$this->assertStringNotContainsString( '€', $html );
		$this->assertStringNotContainsString( 'Bestseller', $html );
	}

	/**
	 * Jahreszeit je Monat und Abgleich mit Kategorienamen.
	 */
	public function test_season(): void {
		$this->assertSame( 'winter', FrontCards::season( 12 ) );
		$this->assertSame( 'spring', FrontCards::season( 4 ) );
		$this->assertSame( 'summer', FrontCards::season( 7 ) );
		$this->assertSame( 'autumn', FrontCards::season( 10 ) );
		$this->assertTrue( FrontCards::in_season( 'Mützen & Schals muetzen-schals', 'winter' ) );
		$this->assertFalse( FrontCards::in_season( 'Kleine Helfer kleine-helfer', 'winter' ) );
		$this->assertArrayHasKey( 'goenn-ich-mir', FrontCards::AREAS );
	}

	/**
	 * Beschriftung nennt die Datenquelle.
	 */
	public function test_card_label(): void {
		$html = FrontCards::card( $this->row( 'B0ABCDEF12' ), 'Gadgets', false, 'Neu bei Amazon' );
		$this->assertStringContainsString( 'Neu bei Amazon · Gadgets', $html );
	}
}
