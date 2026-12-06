<?php
/**
 * Tests für Ablaufzeiten und Produktbox.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\Box;
use BrauchIchDoch\Sources\Amazon\Freshness;
use BrauchIchDoch\Sources\Amazon\Refresher;
use PHPUnit\Framework\TestCase;

/**
 * Prüft 23 h / 1 h, Reihenfolge der Aktualisierung, Budget je Lauf und die Box ohne Preis.
 */
final class AmazonBoxTest extends TestCase {

	private const NOW = 1795939200; // 2026-11-29 08:00:00 UTC.

	/**
	 * Brain Monkey starten und Escape-Funktionen nachbilden.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html__' )->returnArg();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Gespeicherte Zeile: Texte 23 Stunden, Verfügbarkeit eine Stunde, kein Preis.
	 */
	public function test_row_expiry(): void {
		$row = Freshness::row(
			array(
				'asin'       => 'B0TEST0001',
				'title'      => 'Jacke',
				'features'   => array( 'leicht' ),
				'detail_url' => 'https://www.amazon.de/dp/B0TEST0001',
				'available'  => true,
				'price'      => 49.99,
			),
			self::NOW
		);
		$this->assertSame( '2026-11-30 07:00:00', $row['content_expires_at'] );
		$this->assertSame( '2026-11-29 09:00:00', $row['offer_expires_at'] );
		$this->assertSame( 1, $row['available'] );
		$this->assertArrayNotHasKey( 'price', $row );
		$this->assertTrue( Freshness::content_valid( $row, self::NOW + 22 * 3600 ) );
		$this->assertFalse( Freshness::content_valid( $row, self::NOW + 23 * 3600 ) );
		$this->assertFalse( Freshness::offer_valid( $row, self::NOW + 3600 ) );
	}

	/**
	 * Nie geladene zuerst, dann die am frühesten ablaufenden; frische bleiben liegen.
	 */
	public function test_due_order(): void {
		$due = Freshness::due(
			array(
				'B0FRESH001' => '2026-11-30 07:00:00',
				'B0SOON0001' => '2026-11-29 09:00:00',
				'B0NEVER001' => null,
				'B0EXPIRED1' => '2026-11-29 01:00:00',
			),
			self::NOW,
			10
		);
		$this->assertSame( array( 'B0NEVER001', 'B0EXPIRED1', 'B0SOON0001' ), $due );
		$this->assertCount( 1, Freshness::due( array( 'A' => null, 'B' => null ), self::NOW, 1 ) );
	}

	/**
	 * Ein Vierundzwanzigstel des Aktualisierungsbudgets je Lauf, gedeckelt.
	 */
	public function test_requests_per_run(): void {
		$this->assertSame( Refresher::MAX_PER_RUN, Refresher::requests_per_run( 8640, 0.6 ) );
		$this->assertSame( 5, Refresher::requests_per_run( 250, 0.5 ) );
		$this->assertSame( 0, Refresher::requests_per_run( 0, 0.6 ) );
	}

	/**
	 * Box: Link direkt zu Amazon mit rel sponsored, höchstens drei Merkmale, kein Preis, Bild nur mit Erlaubnis.
	 */
	public function test_box_html(): void {
		$row  = array(
			'title'      => 'Jacke <script>',
			'brand'      => 'Marke',
			'features'   => '["eins","zwei","drei","vier"]',
			'image_url'  => 'https://m.media-amazon.com/images/I/x.jpg',
			'detail_url' => 'https://www.amazon.de/dp/B0TEST0001?tag=tag-21',
		);
		$html = Box::html( $row );
		$this->assertStringContainsString( 'href="https://www.amazon.de/dp/B0TEST0001?tag=tag-21" rel="sponsored nofollow noopener"', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( 'vier', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '/go/', $html );
		$this->assertDoesNotMatchRegularExpression( '/€|EUR|preis/i', $html );
		$this->assertStringContainsString( '<span class="bid-box__ad">Anzeige</span>', $html );
		$this->assertStringContainsString( 'data-bid-no-label', $html );
		$this->assertStringContainsString( '<img', Box::html( $row, true ) );
		$this->assertSame( '', Box::html( array( 'detail_url' => 'http://unsicher.example' ) ) );
	}

	/**
	 * ASINs werden aus Shortcodes gelesen.
	 */
	public function test_asins_in_content(): void {
		$content = 'Text [bid_amazon asin="b0test0001"] und [bid_amazon asin=B0TEST0002] [bid_amazon asin="B0TEST0001"] [andere asin="B0TEST0003"]';
		$this->assertSame( array( 'B0TEST0001', 'B0TEST0002' ), Box::asins_in( $content ) );
	}
}
