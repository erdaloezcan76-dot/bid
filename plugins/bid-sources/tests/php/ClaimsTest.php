<?php
/**
 * Tests für das Ausblenden von Werbeversprechen in Amazon-Titeln.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\Claims;
use PHPUnit\Framework\TestCase;

/**
 * Prüft TEXTREGELN.md: kein Test-Eindruck durch Amazon-Titel.
 */
final class ClaimsTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Die Titel, die auf der Live-Seite am 06.12.2026 auffielen, werden erkannt.
	 */
	public function test_live_titles_are_blocked(): void {
		$titles = array(
			'Nassrasierer Herren inkl. Reise-Etui mit Spiegel – *TESTSIEGER* Stiftung Warentest (12/2024)',
			'Isomatte Outdoor [Kleines Packmaß & Ultraleicht] – Testsieger 2026 – 100 Tage risikofrei testen',
			'SOS-Pflege ohne Duftstoffe. Mit Dexpanthenol & Madecassosid, Nr.1 Apotheke',
			'Amazon-Bestseller Wanderschuh',
			'Platz 1 im Vergleich',
			'Die #1 für Ihre Haut',
		);
		foreach ( $titles as $title ) {
			$this->assertNotSame( '', Claims::match( $title, Claims::DEFAULTS ), $title );
		}
	}

	/**
	 * Harmlose Titel bleiben sichtbar.
	 */
	public function test_harmless_titles_pass(): void {
		$titles = array(
			'Feuchtigkeitscreme mit Hyaluronsäure, dermatologisch getestet',
			'Socken Gr. 39-42, Nr. 10',
			'Schwimm Testpaket für Kinder',
			'Ladegerät 100 W, 1 Stück',
			'Wanderschuh Damen, Größe 41',
		);
		foreach ( $titles as $title ) {
			$this->assertSame( '', Claims::match( $title, Claims::DEFAULTS ), $title );
		}
	}

	/**
	 * Zeilen aus der Tabelle: Titel und Merkmale zählen, gespeicherte Liste ersetzt die Standardliste.
	 */
	public function test_blocked_uses_saved_terms(): void {
		Functions\when( 'get_option' )->justReturn( array( 'Superangebot' ) );
		$this->assertTrue( Claims::blocked( array( 'title' => 'Jacke', 'features' => '["Unser Superangebot"]' ) ) );
		$this->assertFalse( Claims::blocked( array( 'title' => 'Jacke Testsieger' ) ) );
	}

	/**
	 * Ohne gespeicherte Liste gelten die Standardbegriffe.
	 */
	public function test_defaults_without_option(): void {
		Functions\when( 'get_option' )->justReturn( null );
		$this->assertSame( Claims::DEFAULTS, Claims::terms() );
		$this->assertTrue( Claims::blocked( array( 'title' => 'Jacke Testsieger' ) ) );
	}

	/**
	 * Eingaben aus dem Admin werden bereinigt.
	 */
	public function test_from_cleans_input(): void {
		$this->assertSame( array( 'Nr. 1', 'Testsieger' ), Claims::from( "  Nr.   1 \n\nTestsieger\nTestsieger\n" ) );
		$this->assertSame( array(), Claims::from( 42 ) );
	}
}
