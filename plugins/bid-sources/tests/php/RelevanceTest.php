<?php
/**
 * Tests für den Themenfilter der Amazon-Boxen.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use BrauchIchDoch\Sources\Amazon\Extras;
use BrauchIchDoch\Sources\Amazon\Relevance;
use BrauchIchDoch\Sources\Amazon\Shelf;
use PHPUnit\Framework\TestCase;

/**
 * Prüft, dass Zubehör mit gutem Verkaufsrang nicht vor dem eigentlichen Produkt steht.
 */
final class RelevanceTest extends TestCase {

	/**
	 * Zeilen wie auf der Kugelgrill-Seite: Anzünder verkaufen sich öfter als Grills.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function grill_rows(): array {
		$titles = array(
			'A1' => array( 'Panorama24 10 kg Kaminanzünder ca. 800 STK. Holzwolle Wachs Grillanzünder | für Kamin, Grill, Ofen', 12 ),
			'A2' => array( 'Kaminanzünder 200 Stück, Anzündwolle und Grillanzünder aus Holzwolle | für Kamin, Grill & Ofen', 20 ),
			'A3' => array( 'Weber Original Kettle E-5710 Holzkohlegrill, 57 cm, Black', 900 ),
			'A4' => array( 'Kugelgrill 47 cm mit Deckel und Aschebehälter - schwarz', 1500 ),
			'A5' => array( '800 Anzünder Holzwolle Kaminanzünder Grillanzünder Anzündwolle Ofenanzünder', 8 ),
			'A6' => array( 'Grillabdeckung für Kugelgrill 57 cm, wasserdicht', 30 ),
			'A7' => array( 'Grills für den Garten: Holzkohle Kugelgrills (Set)', 2500 ),
		);
		$rows   = array();
		foreach ( $titles as $asin => $data ) {
			$rows[] = array(
				'asin'       => $asin,
				'title'      => $data[0],
				'sales_rank' => $data[1],
			);
		}
		return $rows;
	}

	/**
	 * Suchwörter ohne Füllwörter und Zahlen.
	 */
	public function test_tokens(): void {
		$this->assertSame( array( 'kugelgrill', 'holzkohle' ), Relevance::tokens( 'Kugelgrill Holzkohle' ) );
		$this->assertSame( array( 'wollmantel' ), Relevance::tokens( 'wollmantel damen herren' ) );
		$this->assertSame( array( 'matratze' ), Relevance::tokens( 'matratze 140x200 h3' ) );
		$this->assertSame( array(), Relevance::tokens( '' ) );
	}

	/**
	 * Grundwort am Ende zählt, Bestimmungswort am Anfang nicht.
	 */
	public function test_match(): void {
		$this->assertTrue( Relevance::match( 'holzkohlegrill', 'grill' ) );
		$this->assertTrue( Relevance::match( 'holzkohlegrill', 'kugelgrill' ) );
		$this->assertTrue( Relevance::match( 'grill', 'kugelgrill' ) );
		$this->assertTrue( Relevance::match( 'pfannen', 'gusseisenpfanne' ) );
		$this->assertTrue( Relevance::match( 'kugelgrills', 'kugelgrill' ) );
		$this->assertFalse( Relevance::match( 'grillanzünder', 'grill' ) );
		$this->assertFalse( Relevance::match( 'grillanzünder', 'kugelgrill' ) );
		$this->assertFalse( Relevance::match( 'halterung', 'lieferung' ) );
	}

	/**
	 * Nur der Titelanfang zählt („für Kamin, Grill & Ofen“ macht keinen Grill).
	 */
	public function test_head_and_score(): void {
		$tokens = Relevance::tokens( 'grill holzkohle' );
		$this->assertSame( 'Panorama24 10 kg Kaminanzünder ca. 800 STK. Holzwolle Wachs Grillanzünder', Relevance::head( 'Panorama24 10 kg Kaminanzünder ca. 800 STK. Holzwolle Wachs Grillanzünder | für Kamin, Grill, Ofen' ) );
		$this->assertSame( 0, Relevance::score( 'Panorama24 10 kg Kaminanzünder ca. 800 STK. Holzwolle Wachs Grillanzünder | für Kamin, Grill, Ofen', $tokens ) );
		$this->assertSame( 1, Relevance::score( 'Weber Original Kettle E-5710 Holzkohlegrill, 57 cm, Black', $tokens ) );
	}

	/**
	 * Filter und Vorrang behalten die Reihenfolge, ohne Suchwörter bleibt alles.
	 */
	public function test_filter_and_prefer(): void {
		$rows = $this->grill_rows();
		$this->assertSame( array( 'A3', 'A4', 'A7' ), array_column( Relevance::filter( $rows, 'kugelgrill holzkohle' ), 'asin' ) );
		$this->assertSame( array( 'A3', 'A4', 'A7', 'A1', 'A2', 'A5', 'A6' ), array_column( Relevance::prefer( $rows, 'kugelgrill holzkohle' ), 'asin' ) );
		$this->assertSame( array_column( $rows, 'asin' ), array_column( Relevance::filter( $rows, '' ), 'asin' ) );
	}

	/**
	 * „Bei Amazon häufig gekauft“ zeigt Grills nach Rang statt Anzünder.
	 */
	public function test_ranked_lists_follow_the_topic(): void {
		$rows   = $this->grill_rows();
		$ranked = Shelf::ranked( $rows, array(), 'kugelgrill holzkohle' );
		$this->assertIsArray( $ranked );
		$this->assertSame( array( 'A3', 'A4', 'A7' ), array_column( $ranked, 'asin' ) );
		$this->assertNull( Shelf::ranked( array_slice( $rows, 0, 4 ), array(), 'kugelgrill holzkohle' ) );
		$this->assertSame( array( 'A3', 'A4', 'A7' ), array_column( Extras::pick( 'haeufig', $rows, 'grill holzkohle' ), 'asin' ) );
		$this->assertSame( array( 'A5', 'A1', 'A2', 'A6', 'A3', 'A4', 'A7' ), array_column( Extras::pick( 'haeufig', $rows ), 'asin' ) );
	}

	/**
	 * Material- und Hauttyp-Wörter zählen nur, wenn sonst nichts bleibt.
	 */
	public function test_attributes_only_as_last_resort(): void {
		$this->assertSame( array( 'handtuch' ), Relevance::tokens( 'Handtuch Baumwolle' ) );
		$this->assertSame( array( 'creme' ), Relevance::tokens( 'Gel Creme fettige Haut' ) );
		$this->assertSame( array( 'leinen' ), Relevance::tokens( 'Leinen' ) );
	}

	/**
	 * Kategorie Bad („Handtuch Baumwolle“): Geschirrtücher aus Baumwolle passen nicht mehr.
	 */
	public function test_material_alone_does_not_match(): void {
		$rows = array(
			array(
				'asin'  => 'B1',
				'title' => '10er Set Geschirrtücher Baumwolle in 46×70 cm',
			),
			array(
				'asin'  => 'B2',
				'title' => 'Saunahandtuch 2er Set 80×200 cm, XL Duschtuch, 100% Baumwolle',
			),
		);
		$this->assertSame( array( 'B2' ), array_column( Relevance::filter( $rows, 'Handtuch Baumwolle' ), 'asin' ) );
	}

	/**
	 * Deo-Durchblick: Bodylotion passt nicht zu „Deodorant Antitranspirant“, ein Antitranspirant-Spray schon.
	 */
	public function test_deo_topic(): void {
		$rows = array(
			array(
				'asin'  => 'D1',
				'title' => 'Feuchtigkeitslotion für trockene Haut, 120h Feuchtigkeit',
			),
			array(
				'asin'  => 'D2',
				'title' => 'Rexona Deo Spray Anti-Transpirant, 150 ml',
			),
			array(
				'asin'  => 'D3',
				'title' => 'Deodorant Roll-On ohne Aluminium, 50 ml',
			),
		);
		$this->assertSame( array( 'D2', 'D3' ), array_column( Relevance::filter( $rows, 'Deodorant Antitranspirant' ), 'asin' ) );
	}

	/**
	 * „Passende Produkte“: nur passende, wenn genug da sind, sonst alle mit passenden zuerst.
	 */
	public function test_narrow(): void {
		$rows = array(
			array(
				'asin'  => 'N1',
				'title' => '10er Set Geschirrtücher Baumwolle',
			),
			array(
				'asin'  => 'N2',
				'title' => 'Saunahandtuch 80×200 cm',
			),
			array(
				'asin'  => 'N3',
				'title' => 'Duschhandtuch Waffelpiqué',
			),
			array(
				'asin'  => 'N4',
				'title' => 'Gästehandtuch 30×50 cm',
			),
		);
		$this->assertSame( array( 'N2', 'N3', 'N4' ), array_column( Relevance::narrow( $rows, 'Handtuch Baumwolle', 3 ), 'asin' ) );
		$this->assertSame( array( 'N2', 'N3', 'N4', 'N1' ), array_column( Relevance::narrow( $rows, 'Handtuch Baumwolle', 4 ), 'asin' ) );
	}
}
