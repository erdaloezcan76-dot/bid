<?php
/**
 * Tests für die Starttexte von Welten und Kategorien.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Content\PageTexts;
use BrauchIchDoch\Core\Content\StarterContent;
use PHPUnit\Framework\TestCase;

/**
 * Daten, HTML und Überschreib-Regel ohne Datenbank.
 */
final class PageTextsTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubEscapeFunctions();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Inhalt der Datei.
	 *
	 * @return array<mixed>
	 */
	private static function data(): array {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/page-texts.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Alle sechs öffentlichen Welten und alle Startkategorien haben Text oben und unten.
	 */
	public function test_file_covers_worlds_and_categories(): void {
		$data       = self::data();
		$worlds     = PageTexts::worlds( $data );
		$categories = PageTexts::categories( $data );
		$this->assertSame( array( 'mode', 'schuhe-accessoires', 'outdoor-sport', 'beauty-pflege', 'alltag-haushalt', 'gadgets' ), array_keys( $worlds ) );

		$catalog = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/bid-catalog/data/categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		foreach ( (array) $catalog['worlds'] as $world ) {
			foreach ( (array) $world['categories'] as $name ) {
				$this->assertArrayHasKey( $name, $categories, $name );
			}
		}
		foreach ( array_merge( $worlds, $categories ) as $name => $row ) {
			$this->assertNotSame( '', $row['top'], (string) $name );
			$this->assertGreaterThanOrEqual( 2, count( $row['bottom'] ), (string) $name );
		}
	}

	/**
	 * Keine Prüfwörter aus der Veröffentlichungsprüfung und keine Baustand-Wörter (TEXTREGELN.md).
	 */
	public function test_file_avoids_claims(): void {
		$text = mb_strtolower( (string) json_encode( self::data(), JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test ohne WordPress.
		foreach ( array( 'bestseller', 'testsieger', 'getestet', 'im test', 'garantiert', 'klinisch', 'bewiesen', 'beliebt', 'kaufberatung', 'kaufempfehlung', 'wir empfehlen', 'unsere empfehlung', 'jetzt kaufen', 'demnächst', ' bald ' ) as $word ) {
			$this->assertStringNotContainsString( $word, $text, $word );
		}
	}

	/**
	 * Überschriften und Absätze werden zu schlichtem HTML, Markup wird escaped.
	 */
	public function test_html(): void {
		$html = PageTexts::html( array( 'h2:Titel', 'Text <b>fett</b>' ) );
		$this->assertSame( "<h2>Titel</h2>\n<p>Text &lt;b&gt;fett&lt;/b&gt;</p>", $html );
	}

	/**
	 * Leere Felder und unveränderte eingesetzte Texte werden ersetzt, eigene Texte nie.
	 */
	public function test_action(): void {
		$next = '<p>Neu</p>';
		$old  = '<p>Alt</p>';
		$this->assertSame( 'update', PageTexts::action( '', '', $next ) );
		$this->assertSame( 'update', PageTexts::action( "<!-- wp:paragraph -->\n<!-- /wp:paragraph -->", '', $next ) );
		$this->assertSame( 'current', PageTexts::action( 'Neu', '', $next ) );
		$this->assertSame( 'update', PageTexts::action( $old, StarterContent::fingerprint( $old ), $next ) );
		$this->assertSame( 'skip', PageTexts::action( '<p>Von Hand</p>', StarterContent::fingerprint( $old ), $next ) );
		$this->assertSame( 'skip', PageTexts::action( '<p>Von Hand</p>', '', $next ) );
	}
}

