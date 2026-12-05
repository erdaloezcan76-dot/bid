<?php
/**
 * Tests der Veröffentlichungsprüfung.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Catalog\Domain\PublishCheck;
use PHPUnit\Framework\TestCase;

/**
 * Reine Prüflogik ohne Datenbank.
 */
final class PublishCheckTest extends TestCase {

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
	 * Codes der Befunde.
	 *
	 * @param list<array{code: string, level: string, message: string}> $findings Befunde.
	 * @return string[]
	 */
	private function codes( array $findings ): array {
		return array_column( $findings, 'code' );
	}

	/**
	 * Betrag neben Amazon-Box sperrt, in einem anderen Abschnitt nicht.
	 */
	public function test_amazon_money_blocks(): void {
		$base = array(
			'has_world'    => true,
			'world_public' => true,
			'excerpt'      => 'Kurz',
		);
		$same = PublishCheck::run( $base + array( 'content' => '<!-- wp:paragraph --><p>Gibt es schon ab 19,99 € [bid_amazon asin="B000"]</p><!-- /wp:paragraph -->' ), array( 'min_words' => array( 'post' => 0 ) ) );
		$this->assertTrue( PublishCheck::blocks( $same ) );
		$this->assertSame( array( 'amazon_money' ), $this->codes( $same ) );

		$link = PublishCheck::run( $base + array( 'content' => '<p>Für 20 EUR bei <a href="https://www.amazon.de/dp/B000">Amazon</a></p>' ), array( 'min_words' => array( 'post' => 0 ) ) );
		$this->assertTrue( PublishCheck::blocks( $link ) );

		$apart = PublishCheck::run( $base + array( 'content' => "<!-- wp:paragraph --><p>Kleines Geld: unter 20 €.</p><!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->[bid_amazon asin=\"B000\"]<!-- /wp:shortcode -->" ), array( 'min_words' => array( 'post' => 0 ) ) );
		$this->assertFalse( PublishCheck::blocks( $apart ) );
	}

	/**
	 * Hinweise zu Welt, Auszug, Länge und Superlativen.
	 */
	public function test_warnings(): void {
		$findings = PublishCheck::run(
			array(
				'type'    => 'bid_guide',
				'content' => '<p>Der Testsieger unter den Jacken. Bestsellerliste egal.</p>',
			)
		);
		$this->assertSame( array( 'no_world', 'no_excerpt', 'thin', 'claims' ), $this->codes( $findings ) );
		$this->assertFalse( PublishCheck::blocks( $findings ) );
		$this->assertStringContainsString( 'Testsieger', $findings[3]['message'] );
		$this->assertStringNotContainsString( 'Bestseller,', $findings[3]['message'] );

		$tested = PublishCheck::run(
			array(
				'type'         => 'post',
				'content'      => '<p>Von uns getestet und klinisch bewiesen.</p>',
				'excerpt'      => 'Auszug',
				'has_world'    => true,
				'world_public' => true,
			),
			array( 'min_words' => array( 'post' => 0 ) )
		);
		$this->assertSame( array( 'claims' ), $this->codes( $tested ) );
		$this->assertStringContainsString( 'getestet', $tested[0]['message'] );

		$advice = PublishCheck::run(
			array(
				'type'         => 'post',
				'content'      => '<p>Unsere Kaufempfehlung: jetzt kaufen.</p>',
				'excerpt'      => 'Auszug',
				'has_world'    => true,
				'world_public' => true,
			),
			array( 'min_words' => array( 'post' => 0 ) )
		);
		$this->assertSame( array( 'claims' ), $this->codes( $advice ) );
		$this->assertStringContainsString( 'Kaufempfehlung, jetzt kaufen', $advice[0]['message'] );

		$hidden = PublishCheck::run(
			array(
				'type'      => 'post',
				'content'   => str_repeat( 'Wort ', 200 ),
				'excerpt'   => 'Auszug',
				'has_world' => true,
			)
		);
		$this->assertSame( array( 'world_hidden' ), $this->codes( $hidden ) );
	}

	/**
	 * Einstellungen: Grenzen, eigene Begriffe, Wortzählung mit Umlauten.
	 */
	public function test_settings_and_helpers(): void {
		$settings = PublishCheck::settings(
			array(
				'min_words' => array(
					'post'      => -5,
					'bid_guide' => 99999,
				),
				'claims'    => array( ' Hammer ', 'Hammer', '' ),
			)
		);
		$this->assertSame( 0, $settings['min_words']['post'] );
		$this->assertSame( 5000, $settings['min_words']['bid_guide'] );
		$this->assertSame( 60, $settings['min_words']['bid_collection'] );
		$this->assertSame( array( 'Hammer' ), $settings['claims'] );
		$this->assertSame( 4, PublishCheck::word_count( 'Schöne Grüße aus Köln' ) );
		$this->assertSame( 'a b', PublishCheck::plain( '<p>a</p>[bid_amazon asin="x"]<!-- wp:x --><b>b</b>' ) );
		$this->assertTrue( PublishCheck::contains_claim( 'Die Nr. 1 im Test', 'Nr. 1' ) );
		$this->assertFalse( PublishCheck::contains_claim( 'Bestsellerliste', 'Bestseller' ) );
	}
}
