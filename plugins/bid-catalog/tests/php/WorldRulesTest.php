<?php
/**
 * Tests für die Zuordnung von Produkten zu Welten.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use BrauchIchDoch\Catalog\Domain\WorldRules;
use PHPUnit\Framework\TestCase;

/**
 * Feed-Regeln, Ausschlüsse, Browse Nodes und Startdaten.
 */
final class WorldRulesTest extends TestCase {

	/**
	 * Zeilen werden bereinigt, doppelte entfernt, Länge begrenzt.
	 */
	public function test_lines(): void {
		$this->assertSame( array( 'Jacken', 'Hosen', 'titel:Regenjacke' ), WorldRules::lines( " Jacken \n\nHosen;hosen\r\n<b>titel:Regenjacke</b>\njacken" ) );
		$this->assertSame( array( 'Jacken' ), WorldRules::lines( array( 'Jacken', array( 'x' ), '' ) ) );
		$this->assertSame( WorldRules::MAX_LENGTH, mb_strlen( WorldRules::lines( str_repeat( 'ä', 300 ) )[0] ) );
		$this->assertCount( WorldRules::MAX_LINES, WorldRules::lines( implode( "\n", range( 1, 500 ) ) ) );
	}

	/**
	 * Browse Nodes: nur Ziffern.
	 */
	public function test_nodes(): void {
		$this->assertSame( array( '12345', '678' ), WorldRules::nodes( "12345\nabc\n678\n12 34" ) );
	}

	/**
	 * Kategorie-Regel, Titel-Regel, Ausschluss mit Vorrang, Groß- und Kleinschreibung egal.
	 */
	public function test_matches(): void {
		$rules = array( 'Jacken', 'titel:Regenmantel' );
		$this->assertTrue( WorldRules::matches( $rules, array(), 'Damen > JACKEN > Übergang', 'Steppjacke' ) );
		$this->assertTrue( WorldRules::matches( $rules, array(), 'Sonstiges', 'Leichter Regenmantel blau' ) );
		$this->assertFalse( WorldRules::matches( $rules, array(), 'Sonstiges', 'Jacken-Bügel' ) );
		$this->assertFalse( WorldRules::matches( $rules, array( 'Kostüm' ), 'Jacken', 'Piraten-Kostüm Jacke' ) );
		$this->assertFalse( WorldRules::matches( array( 'titel:' ), array(), 'x', 'y' ) );
		$this->assertFalse( WorldRules::matches( array(), array(), 'Jacken', 'Jacke' ) );
	}

	/**
	 * Erste passende Welt in Menüreihenfolge, sonst null.
	 */
	public function test_assign(): void {
		$worlds = array(
			array(
				'slug'       => 'mode',
				'feed_rules' => array( 'Bekleidung' ),
				'exclude'    => array( 'Kostüm' ),
			),
			array(
				'slug'       => 'outdoor-sport',
				'feed_rules' => array( 'Outdoor', 'Zelt' ),
				'exclude'    => array(),
			),
		);
		$this->assertSame( 'mode', WorldRules::assign( $worlds, 'Outdoor > Bekleidung', 'Jacke' ) );
		$this->assertSame( 'outdoor-sport', WorldRules::assign( $worlds, 'Camping > Zelte', 'Kuppelzelt' ) );
		$this->assertSame( 'outdoor-sport', WorldRules::assign( $worlds, 'Outdoor > Bekleidung', 'Kostüm Ranger' ) );
		$this->assertNull( WorldRules::assign( $worlds, 'Küche', 'Pfanne' ) );
	}

	/**
	 * Startdaten: nur die sechs öffentlichen Welten, jede mit Kategorien und Feed-Regeln.
	 */
	public function test_seed_data(): void {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/categories.json' ), true );
		$this->assertIsArray( $data );
		$this->assertSame( array( 'mode', 'schuhe-accessoires', 'outdoor-sport', 'beauty-pflege', 'alltag-haushalt', 'gadgets', 'kaffee-genuss', 'kueche', 'wohnen-schlafen', 'auto-zubehoer', 'freizeit-reisen' ), array_keys( $data['worlds'] ) );
		foreach ( $data['worlds'] as $world ) {
			$this->assertNotEmpty( $world['categories'] );
			$this->assertNotEmpty( $world['feed_rules'] );
			$this->assertSame( $world['feed_rules'], WorldRules::lines( $world['feed_rules'] ) );
		}
	}
}
