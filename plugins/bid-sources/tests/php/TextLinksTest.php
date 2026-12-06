<?php
/**
 * Tests für die Amazon-Textlinks.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\TextLinks;
use PHPUnit\Framework\TestCase;

/**
 * Wortwahl, Stellen im HTML, Auswahl, Adressen und Kennzeichnung.
 */
final class TextLinksTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr__' )->returnArg();
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( $t ): string => strip_tags( (string) $t ) );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Eigene Suchbegriffe: Paare und die ersten Hauptwörter, ohne Zusätze und Zielgruppen; gesucht wird der ganze Begriff.
	 */
	public function test_keys_own(): void {
		$keys = TextLinks::keys( 'Akku Staubsauger beutellos', true );
		$this->assertSame( 'Akku Staubsauger beutellos', $keys['akku staubsauger'] );
		$this->assertArrayHasKey( 'staubsauger', $keys );
		$this->assertArrayNotHasKey( 'akku', $keys );
		$this->assertArrayNotHasKey( 'beutellos', $keys );

		$keys = TextLinks::keys( 'Putzkorb mit Griff', true );
		$this->assertArrayHasKey( 'putzkorb', $keys );
		$this->assertArrayNotHasKey( 'griff', $keys );

		$this->assertArrayNotHasKey( 'jugendliche', TextLinks::keys( 'Gesichtsreinigung Jugendliche', true ) );
	}

	/**
	 * Wortschatz anderer Beiträge: nur das Produkt am Anfang, lange Wörter, Suche nach genau diesem Wort.
	 */
	public function test_keys_vocab(): void {
		$keys = TextLinks::keys( 'Schmutzradierer Schwamm', false );
		$this->assertSame( 'Schmutzradierer', $keys['schmutzradierer'] );
		$this->assertArrayNotHasKey( 'schwamm', $keys );
		$this->assertSame( array(), TextLinks::keys( 'Tasche', false ) );
	}

	/**
	 * Der beste Rang gewinnt.
	 */
	public function test_index_rank(): void {
		$index = TextLinks::index(
			array(
				array( 'Regenjacke', 2, false ),
				array( 'Regenjacke Fahrrad', 0, true ),
			)
		);
		$this->assertSame( array( 'Regenjacke Fahrrad', 0 ), $index['regenjacke'] );
	}

	/**
	 * Nur Fließtext in Absätzen und Listen, nie in Überschriften, Links, FAQ oder Boxen.
	 */
	public function test_segments(): void {
		$html = '<h2>Regenjacke</h2><p>Eine <a href="#">Regenjacke</a> und Regenjacke</p><details><summary>F</summary><p>Regenjacke</p></details><ul><li>Regenjacke</li></ul><div>Regenjacke</div>';
		$text = array_values(
			array_filter(
				TextLinks::segments( $html ),
				static fn( array $s ): bool => $s[1] > 0
			)
		);
		$this->assertSame( array( 'Eine ', ' und Regenjacke', 'Regenjacke' ), array_column( $text, 0 ) );
		$this->assertSame( array( 1, 1, 3 ), array_column( $text, 1 ) );
	}

	/**
	 * Höchstens drei Links, einer je Absatz, jedes Wort und jeder Suchbegriff einmal, Hauptwörter mit Beugung.
	 */
	public function test_run(): void {
		$index  = TextLinks::index(
			array(
				array( 'Akku Staubsauger beutellos', 0, true ),
				array( 'Saugroboter Absaugstation', 2, false ),
				array( 'Handstaubsauger Akku', 2, false ),
				array( 'Wischmopp Set', 2, false ),
			)
		);
		// Wortschatz anderer Beiträge nie am Satzanfang: „Saugrobotern“ und das erste „Handstaubsauger“ bleiben ohne Link.
		$html   = '<p>Der Akku-Staubsauger ist leicht. Ein Staubsauger mehr?</p><p>Saugrobotern fehlt Kraft. Handstaubsauger auch.</p><h2>Wischmopp</h2><p>Der Wischmopp hilft.</p><p>Noch ein Handstaubsauger.</p>';
		$result = TextLinks::run( $html, $index, array(), 'bid-21', 3 );
		$this->assertSame( array( 'Akku-Staubsauger', 'Wischmopp', 'Handstaubsauger' ), array_column( $result['links'], 'text' ) );
		$this->assertSame( array( 'Akku Staubsauger beutellos', 'Wischmopp', 'Handstaubsauger' ), array_column( $result['links'], 'query' ) );
		$this->assertSame( 3, substr_count( $result['html'], 'class="bid-textlink"' ) );
		$this->assertStringContainsString( 'href="https://www.amazon.de/s?k=Akku%20Staubsauger%20beutellos&tag=bid-21"', $result['html'] );
		$this->assertStringContainsString( 'rel="sponsored nofollow noopener"', $result['html'] );
		$this->assertStringContainsString( 'Akku-Staubsauger<sup class="bid-textlink__mark">*</sup>', $result['html'] );
		$this->assertStringContainsString( '<h2>Wischmopp</h2>', $result['html'] );
		$this->assertCount( 1, TextLinks::run( $html, $index, array(), 'bid-21', 1 )['links'] );
		$this->assertSame( $html, TextLinks::run( $html, $index, array(), 'bid-21', 0 )['html'] );
	}

	/**
	 * Klein geschriebene Wörter und Wortschatz am Satzanfang werden nicht verlinkt; ohne Partner-Tag nie.
	 */
	public function test_run_guards(): void {
		$index = TextLinks::index( array( array( 'Gewichtsweste', 2, false ) ) );
		$this->assertSame( array(), TextLinks::run( '<p>Gewichtsweste hilft.</p>', $index, array(), 'bid-21', 3 )['links'] );
		$this->assertCount( 1, TextLinks::run( '<p>Eine Gewichtsweste hilft.</p>', $index, array(), 'bid-21', 3 )['links'] );
		$this->assertSame( array(), TextLinks::run( '<p>Eine Gewichtsweste hilft.</p>', $index, array(), '', 3 )['links'] );
		$this->assertSame( array(), TextLinks::run( '<p>Eine Gewichtsweste hilft.</p>', $index, array(), 'bid-21', 3, array( 'gewichtsweste' ) )['links'] );
		$own = TextLinks::index( array( array( 'regenjacke', 0, true ) ) );
		$this->assertSame( array(), TextLinks::run( '<p>Die regenjacke.</p>', $own, array(), 'bid-21', 3 )['links'] );
	}

	/**
	 * Feste Begriffe ersetzen die Automatik; ASIN führt zur Produktseite.
	 */
	public function test_manual(): void {
		$manual = TextLinks::parse_manual( "Regenjacke fürs Rad | Regenjacke Fahrrad\nB0ABCDEFGH\nThermosflasche | B0ABCDEFGH\nzu viel" );
		$this->assertCount( 3, $manual );
		$this->assertSame( 'Regenjacke Fahrrad', $manual[0]['target'] );
		$this->assertSame( "Regenjacke fürs Rad | Regenjacke Fahrrad\nB0ABCDEFGH\nThermosflasche | B0ABCDEFGH", TextLinks::manual_text( $manual ) );
		$result = TextLinks::run( '<p>Eine Regenjacke fürs Rad.</p><p>Die thermosflasche.</p>', array(), $manual, 'bid-21', 3 );
		$this->assertSame( array( 'Regenjacke fürs Rad', 'thermosflasche' ), array_column( $result['links'], 'text' ) );
		$this->assertStringContainsString( 'https://www.amazon.de/dp/B0ABCDEFGH?tag=bid-21', $result['html'] );
	}

	/**
	 * Einstellungen mit Standardwerten.
	 */
	public function test_settings(): void {
		$this->assertSame(
			array(
				'enabled' => true,
				'max'     => 3,
				'exclude' => array(),
				'formats' => array( 'brauch-ich-wirklich-nicht' ),
			),
			TextLinks::settings( null )
		);
		$this->assertSame( 0, TextLinks::settings( array( 'max' => -2 ) )['max'] );
		$this->assertFalse( TextLinks::settings( array( 'enabled' => false ) )['enabled'] );
		$this->assertSame( array( 'kabel', 'akku pack' ), TextLinks::parse_exclude( "Kabel, Akku  Pack\nkabel" ) );
	}
}
