<?php
/**
 * Tests für die Interessenauswahl.
 *
 * @package BrauchIchDoch\Advisor\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Advisor\Interests;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die Ausgabe ohne WordPress.
 */
final class InterestsTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_enqueue_script' )->justReturn( null );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Ohne veröffentlichte Welten keine Auswahl.
	 */
	public function test_empty_without_worlds(): void {
		$this->assertSame( '', Interests::render_picker( array() ) );
	}

	/**
	 * Ein Knopf je veröffentlichter Welt, Hinweis auf lokale Speicherung, kein Formular an den Server.
	 */
	public function test_renders_chip_per_world_without_server_form(): void {
		$html = Interests::render_picker(
			array(
				array( 'slug' => 'mode', 'title' => 'Mode & Bekleidung' ),
				array( 'slug' => 'gadgets', 'title' => 'Gadgets & Entdeckungen' ),
			)
		);
		$this->assertSame( 2, substr_count( $html, 'data-bid-interest="' ) );
		$this->assertStringContainsString( 'nur in diesem Browser', $html );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringContainsString( 'data-bid-storage="bid_interests"', $html );
	}
}
