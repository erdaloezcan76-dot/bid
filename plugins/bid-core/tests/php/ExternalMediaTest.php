<?php
/**
 * Tests für externe Bilder nach Einwilligung.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Privacy\ExternalMedia;
use PHPUnit\Framework\TestCase;

/**
 * Platzhalter statt Bild.
 */
final class ExternalMediaTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'did_action' )->justReturn( 0 );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Kein img-Element und kein Laden ohne Klick; unsichere Adressen ergeben nichts.
	 */
	public function test_placeholder(): void {
		$html = ExternalMedia::placeholder( 'https://m.media-amazon.com/images/I/x.jpg', 'Jacke "warm"', 'Amazon' );
		// Merkt sich, dass das Skript gebraucht wird (Block-Themes rendern vor wp_enqueue_scripts).
		$this->assertTrue( ExternalMedia::needed() );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( 'src=', str_replace( 'data-bid-ext-src=', '', $html ) );
		$this->assertStringContainsString( 'data-bid-ext-src="https://m.media-amazon.com/images/I/x.jpg"', $html );
		$this->assertStringContainsString( 'Bild von Amazon laden', $html );
		$this->assertSame( '', ExternalMedia::placeholder( 'http://unsicher.example/x.jpg', '', 'Shop' ) );
		$this->assertSame( '', ExternalMedia::placeholder( 'https://x.example/a"b.jpg', '', 'Shop' ) );
	}

	/**
	 * Stufe „Externe Medien“ steht vor den übrigen, ohne sie zu überschreiben.
	 */
	public function test_consent_category(): void {
		$list = ExternalMedia::consent_category( array( 'statistics' => array( 'label' => 'Statistik' ) ) );
		$this->assertSame( array( 'media', 'statistics' ), array_keys( $list ) );
		$this->assertSame( array( 'media' ), array_keys( ExternalMedia::consent_category( null ) ) );
	}
}
