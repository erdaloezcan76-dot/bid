<?php
/**
 * Tests für die Vergleichsformate: Steckbrief, Varianten, „Dies oder das?“.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\Compare;
use BrauchIchDoch\Sources\Amazon\Duel;
use BrauchIchDoch\Sources\Amazon\Formats;
use BrauchIchDoch\Sources\Amazon\Freshness;
use BrauchIchDoch\Sources\Amazon\Parser;
use BrauchIchDoch\Sources\Amazon\Request;
use BrauchIchDoch\Sources\Amazon\Variants;
use PHPUnit\Framework\TestCase;

/**
 * Nur echte Felder, leere fallen weg, nie Preise.
 */
final class VergleichTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( '_n' )->alias( static fn( string $one, string $many, int $n ): string => 1 === $n ? $one : $many );
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( $t ): string => strip_tags( (string) $t ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test-Stub.
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Steckbrief aus der Antwort: nur gefüllte Felder, Maße mit deutschem Komma und Kürzel.
	 */
	public function test_specs(): void {
		$item  = array(
			'itemInfo' => array(
				'productInfo'     => array(
					'color'          => array( 'displayValue' => 'Schwarz' ),
					'size'           => array( 'displayValue' => '' ),
					'unitCount'      => array( 'displayValue' => 2 ),
					'itemDimensions' => array(
						'length' => array(
							'displayValue' => 30.5,
							'unit'         => 'Centimeters',
						),
						'width'  => array(
							'displayValue' => 20,
							'unit'         => 'centimeters',
						),
						'height' => array(
							'displayValue' => 10,
							'unit'         => 'Zentimeter',
						),
						'weight' => array(
							'displayValue' => 1.25,
							'unit'         => 'Kilograms',
						),
					),
				),
				'manufactureInfo' => array( 'model' => array( 'displayValue' => 'X-200 <b>Pro</b>' ) ),
				'technicalInfo'   => array( 'energyEfficiencyClass' => array( 'displayValue' => 'A' ) ),
			),
		);
		$specs = Parser::specs( $item );
		$this->assertSame(
			array(
				'model'        => 'X-200 Pro',
				'color'        => 'Schwarz',
				'dimensions'   => '30,5 × 20 × 10 cm',
				'weight'       => '1,25 kg',
				'unit_count'   => '2',
				'energy_class' => 'A',
			),
			$specs
		);
		$this->assertSame( array(), Parser::specs( array() ) );
		// Fehlt eine Seite, gibt es keine Maße (nichts wird ergänzt).
		unset( $item['itemInfo']['productInfo']['itemDimensions']['height'] );
		$this->assertArrayNotHasKey( 'dimensions', Parser::specs( $item ) );
		// Stückzahl 1 ist keine Information.
		$item['itemInfo']['productInfo']['unitCount']['displayValue'] = 1;
		$this->assertArrayNotHasKey( 'unit_count', Parser::specs( $item ) );
	}

	/**
	 * Eltern-ASIN und Steckbrief kommen mit in die Zeile für den Speicher.
	 */
	public function test_items_and_row(): void {
		$json = array(
			'itemsResult' => array(
				'items' => array(
					array(
						'asin'          => 'B000000001',
						'parentASIN'    => 'B00000000P',
						'detailPageURL' => 'https://www.amazon.de/dp/B000000001',
						'itemInfo'      => array( 'productInfo' => array( 'color' => array( 'displayValue' => 'Blau' ) ) ),
					),
				),
			),
		);
		$item = Parser::items( $json )['B000000001'];
		$this->assertSame( 'B00000000P', $item['parent_asin'] );
		$this->assertSame( array( 'color' => 'Blau' ), $item['specs'] );
		$row = Freshness::row( $item, 1000 );
		$this->assertSame( 'B00000000P', $row['parent_asin'] );
		$this->assertSame( '{"color":"Blau"}', $row['specs'] );
	}

	/**
	 * Varianten aus der Zusammenfassung oder aus den einzelnen Varianten.
	 */
	public function test_variations(): void {
		$summary = Parser::variations(
			array(
				'variationsResult' => array(
					'variationSummary' => array(
						'variationCount'      => 14,
						'variationDimensions' => array(
							array(
								'name'        => 'color_name',
								'displayName' => 'Farbe',
								'values'      => array( 'Rot', 'Blau', 'Rot' ),
							),
						),
					),
				),
			)
		);
		$this->assertSame( 14, $summary['count'] );
		$this->assertSame( array( 'Rot', 'Blau' ), $summary['dimensions'][0]['values'] );

		$items = Parser::variations(
			array(
				'variationsResult' => array(
					'items' => array(
						array(
							'variationAttributes' => array(
								array(
									'name'  => 'size_name',
									'value' => 'M',
								),
								array(
									'name'  => 'color_name',
									'value' => 'Grün',
								),
							),
						),
						array(
							'variationAttributes' => array(
								array(
									'name'  => 'size_name',
									'value' => 'L',
								),
							),
						),
					),
				),
			)
		);
		$this->assertSame( 2, $items['count'] );
		$this->assertSame( array( 'M', 'L' ), $items['dimensions'][0]['values'] );
		$this->assertSame(
			array(
				'count'      => 0,
				'dimensions' => array(),
			),
			Parser::variations( array() )
		);
	}

	/**
	 * Kurzfassung: nur Dimensionen mit mindestens zwei Werten, sonst Anzahl der Varianten, sonst leer.
	 */
	public function test_variants_summary(): void {
		$data = array(
			'count'      => 12,
			'dimensions' => array(
				array(
					'name'   => 'color_name',
					'values' => array( 'Rot', 'Blau', 'Grün' ),
				),
				array(
					'name'   => 'size_name',
					'values' => array( 'S', 'M', 'L', 'XL' ),
				),
				array(
					'name'   => 'material_type',
					'values' => array( 'Wolle', 'Baumwolle' ),
				),
			),
		);
		$this->assertSame( '3 Farben und 4 Größen', Variants::summary( $data ) );
		$this->assertSame( '5 Varianten', Variants::summary( array( 'count' => 5 ) ) );
		$this->assertSame(
			'',
			Variants::summary(
				array(
					'count'      => 1,
					'dimensions' => array(
						array(
							'name'   => 'color_name',
							'values' => array( 'Rot' ),
						),
					),
				)
			)
		);
		$this->assertSame( 'Gibt’s bei Amazon in 3 Farben', Variants::sentence( '3 Farben' ) );
		$this->assertSame( '', Variants::sentence( '' ) );
	}

	/**
	 * Vergleichstabelle: Zeilen ohne jeden Wert fallen weg, Reihenfolge fest, kein Preis.
	 */
	public function test_compare_table(): void {
		$rows  = array(
			array(
				'asin'     => 'B000000001',
				'brand'    => 'Marke A',
				'features' => '["Eins","Zwei","Drei","Vier"]',
				'specs'    => '{"color":"Schwarz","weight":"1 kg"}',
			),
			array(
				'asin'     => 'B000000002',
				'brand'    => '',
				'features' => '[]',
				'specs'    => '{"color":"Weiß"}',
			),
		);
		$table = Compare::table( $rows, array( 'B000000002' => '3 Farben' ) );
		$this->assertSame( array( 'brand', 'color', 'weight', 'variants', 'features' ), array_column( $table, 'key' ) );
		$this->assertSame( array( 'Marke A', '' ), $table[0]['values'] );
		$this->assertSame( array( '', '3 Farben' ), $table[3]['values'] );
		$this->assertSame( array( array( 'Eins', 'Zwei', 'Drei' ), array() ), $table[4]['values'] );
		$json = (string) json_encode( $table, JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test.
		$this->assertDoesNotMatchRegularExpression( '/preis|€|stern/i', $json );
		$this->assertSame( array(), Compare::table( array( array( 'asin' => 'B000000003' ) ) ) );
	}

	/**
	 * ASINs aus Attribut und Inhalt, höchstens drei je Vergleich.
	 */
	public function test_compare_asins(): void {
		$this->assertSame( array( 'B000000001', 'B000000002', 'B000000003' ), Compare::asins( 'b000000001, B000000002;B000000003 B000000004' ) );
		$this->assertSame( array( 'B000000001', 'B000000002', 'B000000005' ), Compare::asins_in( 'Text [bid_amazon_vergleich asins="B000000001,B000000002" titel="X"] und [bid_amazon_vergleich asins="B000000002,B000000005"] [bid_amazon asin="B000000009"]' ) );
	}

	/**
	 * Werte für „Dies oder das?“: zwei Namen und mindestens ein Suchbegriff, sonst nichts.
	 */
	public function test_duel_clean(): void {
		$clean = Duel::clean(
			array(
				'a'          => ' Siebträger ',
				'b'          => 'Voll<b>automat</b>',
				'a_keywords' => 'Siebträger  Maschine',
			)
		);
		$this->assertNotNull( $clean );
		$this->assertSame( 'Siebträger', $clean['a'] );
		$this->assertSame( 'Vollautomat', $clean['b'] );
		$this->assertSame( 'Siebträger Maschine', $clean['a_keywords'] );
		$this->assertNull( Duel::clean( array( 'a' => 'A' ) ) );
		$this->assertNull(
			Duel::clean(
				array(
					'a' => 'A',
					'b' => 'B',
				)
			)
		);
		$this->assertNull(
			Duel::clean(
				array(
					'off'        => 1,
					'a'          => 'A',
					'b'          => 'B',
					'a_keywords' => 'x',
				)
			)
		);
		$this->assertNull( Duel::clean( 'kaputt' ) );
	}

	/**
	 * Regale vor „Häufige Fragen“, sonst ans Ende.
	 */
	public function test_duel_insert(): void {
		$this->assertSame( '<p>a</p>[X]<h2 class="wp-block-heading">Häufige Fragen</h2>', Duel::insert( '<p>a</p><h2 class="wp-block-heading">Häufige Fragen</h2>', '[X]' ) );
		$this->assertSame( '<p>a</p>[X]', Duel::insert( '<p>a</p>', '[X]' ) );
	}

	/**
	 * Vorgaben: jeder Startbeitrag „Dies oder das?“ hat gültige Regale je Seite.
	 */
	public function test_duel_defaults_cover_starter_posts(): void {
		$file  = dirname( __DIR__, 3 ) . '/bid-core/data/posts/dies-oder-das.json';
		$posts = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$this->assertIsArray( $posts );
		$defaults = Duel::defaults();
		$this->assertGreaterThanOrEqual( 11, count( $posts['posts'] ) );
		foreach ( $posts['posts'] as $post ) {
			$this->assertSame( 'dies-oder-das', $post['format'], $post['slug'] );
			$this->assertNotNull( Duel::clean( $defaults[ $post['slug'] ] ?? null ), $post['slug'] );
		}
		foreach ( $defaults as $slug => $config ) {
			$this->assertNotNull( Duel::clean( $config ), (string) $slug );
		}
	}

	/**
	 * Schalter: ohne Einstellung alle an, sonst nur bekannte.
	 */
	public function test_formats(): void {
		$this->assertSame( array( 'duel', 'compare', 'variants' ), Formats::from( null ) );
		$this->assertSame( array( 'compare' ), Formats::from( array( 'compare', 'preise' ) ) );
		$this->assertSame( array(), Formats::from( array() ) );
	}

	/**
	 * Neue Felder kosten keine Anfrage mehr und nie einen Preis; getVariations fragt nur die Eltern-ASIN.
	 */
	public function test_requests(): void {
		$body = Request::variations( 'B00000000P', 'tag-21' );
		$this->assertSame( 'B00000000P', $body['asin'] );
		$this->assertSame( 10, $body['variationCount'] );
		$this->assertContains( 'itemInfo.productInfo', Request::RESOURCES );
		foreach ( array_merge( Request::RESOURCES, Request::VARIATION_RESOURCES ) as $resource ) {
			$this->assertDoesNotMatchRegularExpression( '/price|saving|amount|offers?V2\.listings\.price/i', $resource );
		}
	}
}

