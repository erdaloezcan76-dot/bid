<?php
/**
 * Tests für den Rechtstexte-Generator.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Legal\Contact;
use BrauchIchDoch\Core\Legal\Generator;
use PHPUnit\Framework\TestCase;

/**
 * Prompt ohne persönliche Daten, JSON lesen, Pflicht-Kurzcodes prüfen.
 */
final class GeneratorTest extends TestCase {

	/**
	 * Frei erfundene Angaben.
	 *
	 * @var array<string, string>
	 */
	private const DATA = array(
		'name'           => 'Erika Muster',
		'strasse'        => 'Hauptstr. 5',
		'ort'            => '10115 Berlin',
		'land'           => '',
		'email'          => 'erika@muster.example',
		'telefon'        => '+49 30 1234567',
		'ustid'          => '',
		'mstv_name'      => '',
		'mstv_anschrift' => '',
	);

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $text ): string => strip_tags( $text ) );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Gespeicherte Werte werden zu Kurzcodes, fremde Adressen und Nummern zu Platzhaltern, Paragrafen bleiben.
	 */
	public function test_scrub(): void {
		$out = Generator::scrub( 'Erika Muster, Hauptstr. 5, 10115 Berlin, erika@muster.example, Tel. +49 30 1234567, info@andere.example, 030 / 98765432, Art. 6 Abs. 1 DSGVO, Stand 05.12.2026, 400 Tage', self::DATA );
		$this->assertStringNotContainsString( 'Erika', $out );
		$this->assertStringNotContainsString( 'Hauptstr', $out );
		$this->assertStringNotContainsString( '@', $out );
		$this->assertStringNotContainsString( '1234567', $out );
		$this->assertStringNotContainsString( '98765432', $out );
		$this->assertStringContainsString( '[bid_kontakt feld="name"]', $out );
		$this->assertStringContainsString( '[bid_kontakt feld="email"]', $out );
		$this->assertStringContainsString( '[E-MAIL ENTFERNT]', $out );
		$this->assertStringContainsString( 'Art. 6 Abs. 1 DSGVO, Stand 05.12.2026, 400 Tage', $out );
	}

	/**
	 * Der Prompt enthält Regeln, Fakten und bisherige Texte, aber keine persönlichen Angaben.
	 */
	public function test_prompt_has_no_personal_data(): void {
		$prompt = Generator::prompt(
			array( 'Fakt mit erika@muster.example' ),
			array(
				'impressum'   => '<p>Erika Muster, Hauptstr. 5</p>',
				'datenschutz' => '',
			),
			self::DATA
		);
		foreach ( array( 'Erika', 'Hauptstr', 'muster.example', '1234567' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $prompt );
		}
		$this->assertStringContainsString( '[bid_kontakt feld="anschrift"]', $prompt );
		$this->assertStringContainsString( '"impressum"', $prompt );
		$this->assertStringContainsString( 'Kein Kontaktformular', $prompt );
		$this->assertStringContainsString( '(noch leer)', $prompt );
	}

	/**
	 * JSON wird auch mit Code-Zaun und Text drumherum gelesen; Fehler werden gemeldet.
	 */
	public function test_parse(): void {
		$parsed = Generator::parse( "Hier ist es:\n```json\n{\"impressum\": \"<p>A</p>\", \"datenschutz\": \" \", \"offen\": [\"Hoster prüfen\", 3]}\n```" );
		$this->assertSame( '', $parsed['error'] );
		$this->assertSame( array( 'impressum' => '<p>A</p>' ), $parsed['pages'] );
		$this->assertSame( array( 'Hoster prüfen', '3' ), $parsed['open'] );
		$this->assertNotSame( '', Generator::parse( '' )['error'] );
		$this->assertNotSame( '', Generator::parse( 'kein json' )['error'] );
		$this->assertNotSame( '', Generator::parse( '{"anderes": "x"}' )['error'] );
	}

	/**
	 * Impressum braucht Name, Anschrift und E-Mail als Kurzcode; echte Werte und Formular verschwinden.
	 */
	public function test_prepare(): void {
		$ok = Generator::prepare( 'impressum', '<p>Erika Muster<br>[bid_kontakt feld="anschrift"]<br>[bid_kontakt feld="email"]</p>' . "\n[bid_kontaktformular]", self::DATA );
		$this->assertSame( '', $ok['error'] );
		$this->assertStringContainsString( '[bid_kontakt feld="name"]', $ok['content'] );
		$this->assertStringNotContainsString( 'Erika', $ok['content'] );
		$this->assertStringNotContainsString( 'kontaktformular', $ok['content'] );

		$bad = Generator::prepare( 'impressum', '<p>[bid_kontakt feld="name"]</p>', array() );
		$this->assertSame( '', $bad['content'] );
		$this->assertStringContainsString( 'feld="email"', $bad['error'] );

		$this->assertSame( '', Generator::prepare( 'datenschutz', '<p>[bid_kontakt feld="name"]</p>', array() )['error'] );
		$this->assertNotSame( '', Generator::prepare( 'datenschutz', '<p>ohne</p>', array() )['error'] );
	}

	/**
	 * Formular-Abschnitt aus dem alten Entwurf wird vollständig entfernt.
	 */
	public function test_strip_contact_form(): void {
		$content = "<p>Oben</p>\n\n" . Contact::OLD_FORM_SECTION . '<p>Unten</p>';
		$this->assertSame( "<p>Oben</p>\n\n<p>Unten</p>", Contact::strip_contact_form( $content ) );
		$this->assertSame( '<p>A</p>', Contact::strip_contact_form( "<p>A</p>\n<!-- wp:shortcode -->\n[bid_kontaktformular]\n<!-- /wp:shortcode -->" ) );
	}
}
