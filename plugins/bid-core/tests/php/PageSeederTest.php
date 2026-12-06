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
	 * @return list<array{slug: string, title: string, content: string, seo_title: string, seo_description: string}>
	 */
	private function pages(): array {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/pages.json' ), true );
		return PageSeeder::pages( is_array( $data ) ? $data : array() );
	}

	/**
	 * Fünf Seiten mit gültigen Schlüsseln.
	 */
	public function test_pages_are_valid(): void {
		$this->assertSame( array( 'ueber-uns', 'so-arbeiten-wir', 'werbung-und-partnerlinks', 'impressum', 'datenschutz', 'cookies' ), array_column( $this->pages(), 'slug' ) );
	}

	/**
	 * Ungültige Einträge fallen weg.
	 */
	public function test_invalid_rows_are_skipped(): void {
		$pages = PageSeeder::pages( array( 'pages' => array( array( 'slug' => '', 'title' => 'X' ), array( 'slug' => 'Ok Seite', 'title' => 'Ok' ), 'kaputt' ) ) );
		$this->assertSame( array( 'okseite' ), array_column( $pages, 'slug' ) );
		$this->assertSame( '', $pages[0]['seo_title'] );
		$this->assertSame( '', $pages[0]['seo_description'] );
	}

	/**
	 * „Über uns“: SEO-Felder in den Längen des SEO-Moduls, Partnerhinweis bei „Wir verkaufen nichts“,
	 * keine Platzhalter und keine erfundenen Personen, Tests oder Zahlen.
	 */
	public function test_about_page(): void {
		$about = array_values( array_filter( $this->pages(), static fn( array $p ): bool => 'ueber-uns' === $p['slug'] ) )[0];
		$this->assertSame( 'Über uns', $about['title'] );
		$this->assertGreaterThanOrEqual( 30, mb_strlen( $about['seo_title'] ) );
		$this->assertLessThanOrEqual( 60, mb_strlen( $about['seo_title'] ) );
		$this->assertGreaterThanOrEqual( 70, mb_strlen( $about['seo_description'] ) );
		$this->assertLessThanOrEqual( 155, mb_strlen( $about['seo_description'] ) );
		$this->assertStringContainsString( 'Wir verkaufen nichts', $about['content'] );
		$this->assertStringContainsString( 'Provision', $about['content'] );
		$this->assertStringContainsString( 'als Anzeige gekennzeichnet', $about['content'] );
		$this->assertStringContainsString( '/werbung-und-partnerlinks/', $about['content'] );
		$this->assertStringContainsString( '<s class="bid-strike">nicht</s>', $about['content'] );
		$this->assertStringNotContainsString( '[PLATZHALTER', $about['content'] );
		$this->assertDoesNotMatchRegularExpression( '/getestet|im Test|Redaktion|Team|Experte|seit \\d|\\d+\\s?(Prozent|%|Produkte|Leser)|beliebt|Bestseller/iu', $about['content'] );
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
