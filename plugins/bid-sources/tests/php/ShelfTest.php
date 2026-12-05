<?php
/**
 * Tests für Produktregale.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\DefaultKeywords;
use BrauchIchDoch\Sources\Amazon\Shelf;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Reihenfolge, Bereinigung und die Ausgabe ohne Preis.
 */
final class ShelfTest extends TestCase {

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
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $t ): string => strip_tags( $t ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Ersatz für WordPress im Test.
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * ASIN-Listen werden bereinigt, Doppelte fallen weg.
	 */
	public function test_asin_list(): void {
		$this->assertSame( array( 'B0ABCDEF12', 'B0ABCDEF13' ), Shelf::asin_list( 'b0abcdef12, B0ABCDEF13,B0ABCDEF12,kaputt' ) );
		$this->assertSame( array( 'B0ABCDEF12' ), Shelf::asin_list( array( 'B0ABCDEF12', 5, null ) ) );
		$this->assertSame( array(), Shelf::asin_list( false ) );
	}

	/**
	 * Feste Produkte zuerst, ausgeblendete automatische Treffer fehlen, Höchstzahl gilt.
	 */
	public function test_combine(): void {
		$this->assertSame(
			array( 'P000000001', 'A000000001', 'A000000003' ),
			Shelf::combine( array( 'P000000001' ), array( 'A000000001', 'A000000002', 'P000000001', 'A000000003' ), array( 'A000000002' ), 8 )
		);
		$this->assertSame( array( 'P000000001' ), Shelf::combine( array( 'P000000001' ), array( 'A000000001' ), array( 'P000000001' ), 1 ) );
		$this->assertSame( array(), Shelf::combine( array(), array( 'A000000001' ), array(), 0 ) );
	}

	/**
	 * Suchbegriffe: eine Zeile, ohne HTML, höchstens 120 Zeichen.
	 */
	public function test_clean_keywords(): void {
		$this->assertSame( 'Merino Socken', Shelf::clean_keywords( " <b>Merino</b>\n Socken " ) );
		$this->assertSame( '', Shelf::clean_keywords( array( 'x' ) ) );
		$this->assertSame( 120, mb_strlen( Shelf::clean_keywords( str_repeat( 'x', 200 ) ) ) );
	}

	/**
	 * Regal mit Hinweis „Anzeige“, Partnerlink direkt zu Amazon, ohne Preis.
	 */
	public function test_html_without_price(): void {
		$html = Shelf::html(
			array(
				array(
					'asin'       => 'B0ABCDEF12',
					'title'      => 'Merinosocken <3er>',
					'brand'      => 'Marke',
					'image_url'  => 'https://m.media-amazon.com/images/I/x.jpg',
					'detail_url' => 'https://www.amazon.de/dp/B0ABCDEF12?tag=x-21',
					'price'      => '19,99 €',
				),
			),
			'Unterwäsche & Socken',
			true
		);
		$this->assertStringContainsString( 'Anzeige', $html );
		$this->assertStringContainsString( 'Passende Produkte', $html );
		$this->assertStringContainsString( 'href="https://www.amazon.de/dp/B0ABCDEF12?tag=x-21"', $html );
		$this->assertStringContainsString( 'rel="sponsored nofollow noopener"', $html );
		$this->assertStringContainsString( 'Merinosocken &lt;3er&gt;', $html );
		$this->assertStringContainsString( '<img src="https://m.media-amazon.com/images/I/x.jpg"', $html );
		$this->assertStringNotContainsString( '19,99', $html );
		$this->assertStringNotContainsString( '€', $html );
		$this->assertStringNotContainsString( '/go/', $html );
	}

	/**
	 * Regal einer Welt mischt die Kategorien abwechselnd, ohne Doppelte.
	 */
	public function test_interleave(): void {
		$this->assertSame(
			array( 'A1', 'B1', 'A2', 'B2', 'A3' ),
			Shelf::interleave( array( array( 'A1', 'A2', 'A3' ), array( 'B1', 'B2', 'A1' ) ), 5 )
		);
		$this->assertSame( array(), Shelf::interleave( array(), 8 ) );
	}

	/**
	 * Der Hinweis für Administratoren nennt genau die fehlenden Schritte, nie Zugangswerte.
	 */
	public function test_missing_steps(): void {
		$on  = array(
			'slug'    => 'amazon',
			'enabled' => true,
		);
		$off = array(
			'slug'    => 'amazon',
			'enabled' => false,
		);
		$all = Shelf::missing_steps( false, $off, array(), false, false );
		$this->assertCount( 3, $all );
		$this->assertStringContainsString( 'wp-config.php', $all[0] );
		$this->assertStringContainsString( 'Amazon einschalten', $all[1] );

		$world = Shelf::missing_steps( true, $on, array( 'awin' ), true, false );
		$this->assertCount( 1, $world );
		$this->assertStringContainsString( 'Partner in dieser Welt', $world[0] );

		$wait = Shelf::missing_steps( true, $on, array( 'amazon' ), true, false );
		$this->assertCount( 1, $wait );
		$this->assertStringContainsString( 'Noch keine Produkte', $wait[0] );

		$this->assertSame( array(), Shelf::missing_steps( true, $on, null, true, true ) );
		$this->assertCount( 1, Shelf::missing_steps( true, array(), null, true, true ) );
	}

	/**
	 * Standard-Suchbegriffe: jede Startkategorie hat welche, bereinigt und ohne Preisbezug.
	 */
	public function test_default_keywords(): void {
		$data  = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/shelf-keywords.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$pairs = DefaultKeywords::pairs( is_array( $data ) ? $data : array() );

		$catalog = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/bid-catalog/data/categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		foreach ( (array) $catalog['worlds'] as $world ) {
			foreach ( (array) $world['categories'] as $name ) {
				$this->assertArrayHasKey( $name, $pairs, $name );
			}
		}
		foreach ( $pairs as $keywords ) {
			$this->assertDoesNotMatchRegularExpression( '/preis|euro|€|günstig|billig|bestseller|angebot/iu', $keywords );
		}
		$this->assertSame( array( 'A' => 'x y' ), DefaultKeywords::pairs( array( 'categories' => array( 'A' => " x\n y ", 'B' => '', '' => 'z' ) ) ) );
	}
}
