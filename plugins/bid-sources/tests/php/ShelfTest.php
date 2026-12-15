<?php
/**
 * Tests für Produktregale.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\DefaultKeywords;
use BrauchIchDoch\Sources\Amazon\Shelf;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Reihenfolge, Bereinigung und die Ausgabe ohne Preis.
 */
final class ShelfTest extends TestCase {

	/**
	 * Brain Monkey starten und Escape-Funktionen nachbilden.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $t ): string => strip_tags( $t ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Ersatz für WordPress im Test.
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * ASIN-Listen werden bereinigt, Doppelte fallen weg.
	 */
	public function test_asin_list(): void {
		$this->assertSame( array( 'B0ABCDEF12', 'B0ABCDEF13' ), Shelf::asin_list( 'b0abcdef12, B0ABCDEF13,B0ABCDEF12,kaputt' ) );
		$this->assertSame( array( 'B0ABCDEF12' ), Shelf::asin_list( array( 'B0ABCDEF12', 5, null ) ) );
		$this->assertSame( array(), Shelf::asin_list( false ) );
	}

	/**
	 * Feste Produkte zuerst, ausgeblendete automatische Treffer fehlen, Höchstzahl gilt.
	 */
	public function test_combine(): void {
		$this->assertSame(
			array( 'P000000001', 'A000000001', 'A000000003' ),
			Shelf::combine( array( 'P000000001' ), array( 'A000000001', 'A000000002', 'P000000001', 'A000000003' ), array( 'A000000002' ), 8 )
		);
		$this->assertSame( array( 'P000000001' ), Shelf::combine( array( 'P000000001' ), array( 'A000000001' ), array( 'P000000001' ), 1 ) );
		$this->assertSame( array(), Shelf::combine( array(), array( 'A000000001' ), array(), 0 ) );
	}

	/**
	 * Suchbegriffe: eine Zeile, ohne HTML, höchstens 120 Zeichen.
	 */
	public function test_clean_keywords(): void {
		$this->assertSame( 'Merino Socken', Shelf::clean_keywords( " <b>Merino</b>\n Socken " ) );
		$this->assertSame( '', Shelf::clean_keywords( array( 'x' ) ) );
		$this->assertSame( 120, mb_strlen( Shelf::clean_keywords( str_repeat( 'x', 200 ) ) ) );
	}

	/**
	 * Regal mit Hinweis „Anzeige“, Partnerlink direkt zu Amazon, ohne Preis.
	 */
	public function test_html_without_price(): void {
		$html = Shelf::html(
			array(
				array(
					'asin'       => 'B0ABCDEF12',
					'title'      => 'Merinosocken <3er>',
					'brand'      => 'Marke',
					'image_url'  => 'https://m.media-amazon.com/images/I/x.jpg',
					'detail_url' => 'https://www.amazon.de/dp/B0ABCDEF12?tag=x-21',
					'price'      => '19,99 €',
				),
			),
			'Unterwäsche & Socken',
			true
		);
		$this->assertStringContainsString( 'Anzeige', $html );
		$this->assertStringContainsString( 'Passende Produkte', $html );
		$this->assertStringContainsString( 'href="https://www.amazon.de/dp/B0ABCDEF12?tag=x-21"', $html );
		$this->assertStringContainsString( 'rel="sponsored nofollow noopener"', $html );
		$this->assertStringContainsString( 'Merinosocken &lt;3er&gt;', $html );
		$this->assertStringContainsString( '<img src="https://m.media-amazon.com/images/I/x.jpg"', $html );
		$this->assertStringNotContainsString( '19,99', $html );
		$this->assertStringNotContainsString( '€', $html );
		$this->assertStringNotContainsString( '/go/', $html );
	}

	/**
	 * Regal einer Welt mischt die Kategorien abwechselnd, ohne Doppelte.
	 */
	public function test_interleave(): void {
		$this->assertSame(
			array( 'A1', 'B1', 'A2', 'B2', 'A3' ),
			Shelf::interleave( array( array( 'A1', 'A2', 'A3' ), array( 'B1', 'B2', 'A1' ) ), 5 )
		);
		$this->assertSame( array(), Shelf::interleave( array(), 8 ) );
	}

	/**
	 * Der Hinweis für Administratoren nennt genau die fehlenden Schritte, nie Zugangswerte.
	 */
	public function test_missing_steps(): void {
		$on  = array(
			'slug'    => 'amazon',
			'enabled' => true,
		);
		$off = array(
			'slug'    => 'amazon',
			'enabled' => false,
		);
		$all = Shelf::missing_steps( false, $off, array(), false, false );
		$this->assertCount( 3, $all );
		$this->assertStringContainsString( 'wp-config.php', $all[0] );
		$this->assertStringContainsString( 'Amazon einschalten', $all[1] );

		$world = Shelf::missing_steps( true, $on, array( 'awin' ), true, false );
		$this->assertCount( 1, $world );
		$this->assertStringContainsString( 'Partner in dieser Welt', $world[0] );

		$wait = Shelf::missing_steps( true, $on, array( 'amazon' ), true, false );
		$this->assertCount( 1, $wait );
		$this->assertStringContainsString( 'Noch keine Produkte', $wait[0] );

		$this->assertSame( array(), Shelf::missing_steps( true, $on, null, true, true ) );
		$this->assertCount( 1, Shelf::missing_steps( true, array(), null, true, true ) );
	}

	/**
	 * Standard-Suchbegriffe: jede Startkategorie hat welche, bereinigt und ohne Preisbezug.
	 */
	public function test_default_keywords(): void {
		$data  = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/shelf-keywords.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$pairs = DefaultKeywords::pairs( is_array( $data ) ? $data : array() );

		$catalog = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/bid-catalog/data/categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		foreach ( (array) $catalog['worlds'] as $world ) {
			foreach ( (array) $world['categories'] as $name ) {
				$this->assertArrayHasKey( $name, $pairs, $name );
			}
		}
		foreach ( $pairs as $keywords ) {
			$this->assertDoesNotMatchRegularExpression( '/preis|euro|€|günstig|billig|bestseller|angebot/iu', $keywords );
		}
		$this->assertSame( array( 'A' => 'x y' ), DefaultKeywords::pairs( array( 'categories' => array( 'A' => " x\n y ", 'B' => '', '' => 'z' ) ) ) );
	}

	/**
	 * Reihenfolge nach Amazon-Verkaufsrang: kleinster zuerst, ohne Rang ans Ende, sonst stabil.
	 */
	public function test_by_rank(): void {
		$items = array(
			array(
				'asin'       => 'A1',
				'sales_rank' => 0,
			),
			array(
				'asin'       => 'A2',
				'sales_rank' => 500,
			),
			array(
				'asin'       => 'A3',
				'sales_rank' => 20,
			),
			array(
				'asin'       => 'A4',
				'sales_rank' => 0,
			),
		);
		$this->assertSame( array( 'A3', 'A2', 'A1', 'A4' ), Shelf::by_rank( $items ) );
		$this->assertSame( array(), Shelf::by_rank( array() ) );
	}

	/**
	 * „Bei Amazon häufig gekauft“ nur ohne feste Produkte und mit mindestens drei Rängen.
	 */
	public function test_ranked(): void {
		$rows   = array(
			array(
				'asin'       => 'A1',
				'sales_rank' => '300',
			),
			array(
				'asin'       => 'A2',
				'sales_rank' => '0',
			),
			array(
				'asin'       => 'A3',
				'sales_rank' => '10',
			),
			array(
				'asin'       => 'A4',
				'sales_rank' => '40',
			),
		);
		$ranked = Shelf::ranked( $rows, array() );
		$this->assertIsArray( $ranked );
		$this->assertSame( array( 'A3', 'A4', 'A1' ), array_column( $ranked, 'asin' ) );
		$this->assertNull( Shelf::ranked( $rows, array( 'A2' ) ) );
		$this->assertNull( Shelf::ranked( array_slice( $rows, 0, 2 ), array() ) );
	}

	/**
	 * Überschrift und Hinweis je nach Datenbeleg, nie „Bestseller“.
	 */
	public function test_html_ranked_heading(): void {
		$row  = array(
			'asin'       => 'B0ABCDEF12',
			'title'      => 'Isomatte',
			'detail_url' => 'https://www.amazon.de/dp/B0ABCDEF12?tag=x-21',
		);
		$html = Shelf::html( array( $row ), 'Camping', true, true );
		$this->assertStringContainsString( 'Bei Amazon häufig gekauft', $html );
		$this->assertStringContainsString( 'Amazon-Verkaufsrang', $html );
		$this->assertStringContainsString( 'Anzeige', $html );
		$this->assertStringNotContainsString( 'Passende Produkte', $html );
		$this->assertStringNotContainsString( 'Bestseller', $html );
		$this->assertStringContainsString( 'Passende Produkte', Shelf::html( array( $row ), 'Camping', true ) );
	}

	/**
	 * Nur bekannte Amazon-Suchkategorien, sonst „All“.
	 */
	public function test_clean_index(): void {
		$this->assertSame( 'Fashion', Shelf::clean_index( 'Fashion' ) );
		$this->assertSame( 'All', Shelf::clean_index( 'Fashion; DROP' ) );
		$this->assertSame( 'All', Shelf::clean_index( null ) );
	}

	/**
	 * Datendatei: jede Startkategorie hat eine gültige Suchkategorie, jeder Startbeitrag mit Suchbegriffen existiert.
	 */
	public function test_default_indexes_and_post_keywords(): void {
		$root = dirname( __DIR__, 3 );
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/shelf-keywords.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$data = is_array( $data ) ? $data : array();
		$idx  = DefaultKeywords::index_pairs( $data );
		$cats = json_decode( (string) file_get_contents( $root . '/bid-catalog/data/categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		foreach ( (array) ( is_array( $cats ) ? $cats['worlds'] : array() ) as $world ) {
			foreach ( (array) $world['categories'] as $name ) {
				$this->assertArrayHasKey( $name, $idx, (string) $name );
			}
		}
		$posts   = DefaultKeywords::post_pairs( $data );
		$starter = json_decode( (string) file_get_contents( $root . '/bid-core/data/starter-content.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$slugs   = array_column( (array) ( is_array( $starter ) ? $starter['posts'] : array() ), 'slug' );
		$this->assertGreaterThanOrEqual( 30, count( $posts ) );
		foreach ( $posts as $slug => $keywords ) {
			$this->assertContains( $slug, $slugs, $slug );
			$this->assertDoesNotMatchRegularExpression( '/preis|euro|€|günstig|billig|bestseller|angebot/iu', $keywords );
		}
		$this->assertSame( array( 'a-b' => 'x' ), DefaultKeywords::post_pairs( array( 'posts' => array( 'A-B!' => 'x', 'c' => '' ) ) ) );
	}

	/**
	 * Suchbegriffe für Durchblicke und Kollektionen: Jeder Slug existiert in den Startdaten, keine Preiswörter.
	 */
	public function test_guide_and_collection_keywords(): void {
		$root  = dirname( __DIR__, 3 );
		$data  = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/post-keywords/durchblicke-kollektionen.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$posts = DefaultKeywords::post_pairs( is_array( $data ) ? $data : array() );
		$this->assertGreaterThanOrEqual( 50, count( $posts ) );
		$types = array();
		foreach ( (array) glob( $root . '/bid-core/data/posts/*.json' ) as $file ) {
			$rows = json_decode( (string) file_get_contents( (string) $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
			foreach ( (array) ( is_array( $rows ) ? $rows['posts'] : array() ) as $row ) {
				$types[ (string) $row['slug'] ] = (string) $row['type'];
			}
		}
		foreach ( $posts as $slug => $keywords ) {
			$this->assertArrayHasKey( $slug, $types, $slug );
			$this->assertContains( $types[ $slug ], array( 'bid_guide', 'bid_collection' ), $slug );
			$this->assertDoesNotMatchRegularExpression( '/preis|euro|€|günstig|billig|bestseller|angebot/iu', $keywords );
		}
	}

	/**
	 * Gleiche ASIN oder gleicher Titel bei gleicher Marke erscheint nur einmal.
	 */
	public function test_unique_rows(): void {
		$rows = array(
			array(
				'asin'  => 'B000000001',
				'title' => 'JACK & JONES JPSTMARCO JJDAVE 2PK MP NOOS',
				'brand' => 'Jack & Jones',
			),
			array(
				'asin'  => 'B000000002',
				'title' => 'Jack & Jones  JPSTMARCO JJDAVE 2PK MP NOOS ',
				'brand' => 'JACK & JONES',
			),
			array(
				'asin'  => 'B000000001',
				'title' => 'Anderer Titel',
				'brand' => '',
			),
			array(
				'asin'  => 'B000000003',
				'title' => 'JACK & JONES JPSTMARCO JJDAVE 2PK MP NOOS',
				'brand' => 'Andere Marke',
			),
		);
		$this->assertSame( array( 'B000000001', 'B000000003' ), array_column( Shelf::unique_rows( $rows ), 'asin' ) );
	}

	/**
	 * Hinweis unter dem Regal: Amazon-Satz wörtlich, Sternchen am Knopf, Link nur mit Adresse.
	 */
	public function test_disclosure(): void {
		$html = Shelf::disclosure( 'https://example.org/werbung-und-partnerlinks/' );
		$this->assertStringContainsString( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', $html );
		$this->assertStringContainsString( 'Die Reihenfolge ist keine Bewertung.', $html );
		$this->assertStringContainsString( 'Mehr zur Werbung', $html );
		$this->assertStringNotContainsString( '<a', Shelf::disclosure( '' ) );
		$row = array(
			'asin'       => 'B000000001',
			'title'      => 'Zelt',
			'detail_url' => 'https://www.amazon.de/dp/B000000001',
		);
		$this->assertStringContainsString( 'Bei Amazon ansehen<sup class="bid-shelf__mark">*</sup>', Shelf::html( array( $row ), 'Camping' ) );
	}

	/**
	 * Lange Amazon-Titel werden für Karten gekürzt, nie umformuliert; kurze bleiben, wie sie sind.
	 */
	public function test_short_title(): void {
		$this->assertSame(
			'Sushi-Pressform, wiederverwendbar, glatt, Cartoon…',
			Shelf::short_title( 'Sushi-Pressform, wiederverwendbar, glatt, Cartoon, DIY-Küchenwerkzeuge | Sushi Maker Presse für Zuhause', 'GENERISCH' )
		);
		$this->assertSame(
			'Touch Küchenschere 21 cm, Haushaltsschere mit Sägeschliff…',
			Shelf::short_title( 'WMF Touch Küchenschere 21 cm, Haushaltsschere mit Sägeschliff, Schere Küche, Cromargan Edelstahl, Softgriff, schwarz', 'WMF' )
		);
		$this->assertSame( 'Philips Airfryer 2000 Serie Heißluftfritteuse, Schwarz, 4,2L', Shelf::short_title( 'Philips Airfryer 2000 Serie Heißluftfritteuse, Schwarz, 4,2L | RapidAir Technologie', '' ) );
		$this->assertSame( 'Zelt', Shelf::short_title( 'Zelt', 'Zelt' ) );
		$this->assertSame( 'iPhone Hülle aus Silikon', Shelf::short_title( 'iPhone Hülle aus Silikon', 'Apple' ) );
		$this->assertLessThanOrEqual( Shelf::MAX_TITLE + 1, mb_strlen( Shelf::short_title( str_repeat( 'Wort ', 40 ), '' ) ) );
	}
}
