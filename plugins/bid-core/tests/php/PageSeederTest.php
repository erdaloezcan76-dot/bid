<?php
/**
 * Tests für die Startseiten-Entwürfe.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use BrauchIchDoch\Core\Content\PageSeeder;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die Daten und die Redaktionsregeln der ersten Seiten.
 */
final class PageSeederTest extends TestCase {

	/**
	 * Gelesene Seiten.
	 *
	 * @return list<array{slug: string, title: string, content: string}>
	 */
	private function pages(): array {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/pages.json' ), true );
		return PageSeeder::pages( is_array( $data ) ? $data : array() );
	}

	/**
	 * Vier Seiten mit gültigen Schlüsseln.
	 */
	public function test_pages_are_valid(): void {
		$this->assertSame( array( 'so-arbeiten-wir', 'werbung-und-partnerlinks', 'impressum', 'datenschutz' ), array_column( $this->pages(), 'slug' ) );
	}

	/**
	 * Ungültige Einträge fallen weg.
	 */
	public function test_invalid_rows_are_skipped(): void {
		$pages = PageSeeder::pages( array( 'pages' => array( array( 'slug' => '', 'title' => 'X' ), array( 'slug' => 'Ok Seite', 'title' => 'Ok' ), 'kaputt' ) ) );
		$this->assertSame( array( 'okseite' ), array_column( $pages, 'slug' ) );
	}

	/**
	 * Amazon-Pflichthinweis wörtlich, keine Amazon-Preise, keine erfundenen Personen.
	 */
	public function test_editorial_rules(): void {
		$all = implode( "\n", array_column( $this->pages(), 'content' ) );
		$this->assertStringContainsString( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', $all );
		$this->assertStringContainsString( 'Preise von Amazon zeigen wir nie', $all );
		$this->assertDoesNotMatchRegularExpression( '/\bRedaktionsteam\b|\bunser Team\b|Testsieger|Kaufberatung|Kaufempfehlung|wir empfehlen|unsere Empfehlung|jetzt kaufen|\bbeste[nrs]?\b/i', $all );
	}

	/**
	 * Die Datenschutzerklärung ist ohne Platzhalter und nennt Hoster, Aufsicht und Speicherdauer (Angaben des Inhabers, 06.12.2026).
	 */
	public function test_privacy_complete(): void {
		$privacy = array_column( $this->pages(), 'content', 'slug' )['datenschutz'];
		$this->assertStringNotContainsString( 'PLATZHALTER', $privacy );
		$this->assertStringNotContainsString( 'Awin', $privacy );
		$this->assertStringContainsString( 'Hostinger International Ltd.', $privacy );
		$this->assertStringContainsString( 'Hessische Beauftragte für Datenschutz', $privacy );
		$this->assertStringContainsString( 'spätestens 12 Monate', $privacy );
	}
}
