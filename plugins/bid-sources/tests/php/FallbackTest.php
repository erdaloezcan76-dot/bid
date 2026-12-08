<?php
/**
 * Tests für sparsame Amazon-Abfragen und Ersatzkacheln.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\Backoff;
use BrauchIchDoch\Sources\Amazon\Client;
use BrauchIchDoch\Sources\Amazon\Credentials;
use BrauchIchDoch\Sources\Amazon\Demand;
use BrauchIchDoch\Sources\Amazon\Freshness;
use BrauchIchDoch\Sources\Amazon\Icons;
use BrauchIchDoch\Sources\Amazon\ProductTypes;
use BrauchIchDoch\Sources\Amazon\Refresher;
use BrauchIchDoch\Sources\Amazon\RunGuard;
use BrauchIchDoch\Sources\Amazon\Shelf;
use BrauchIchDoch\Sources\Amazon\Tiles;
use PHPUnit\Framework\TestCase;

/**
 * Prüft den Auftrag „Amazon-Boxen sparsam, ausfallsicher und nie leer“ (08.12.2026, ADR-0018).
 */
final class FallbackTest extends TestCase {

	/**
	 * Brain Monkey starten, Escape-Funktionen nachbilden, Seitenzustand leeren.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( '__' )->returnArg();
		Tiles::reset();
		RunGuard::reset();
		Demand::reset();
		ProductTypes::set( null );
	}

	/**
	 * Brain Monkey beenden, Umgebung aufräumen.
	 */
	protected function tearDown(): void {
		foreach ( array( Credentials::ID, Credentials::SECRET, Credentials::TAG ) as $name ) {
			putenv( $name );
		}
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * 23 ASINs ergeben 3 Anfragen mit höchstens 10 ASINs, Doppelte zählen nur einmal.
	 */
	public function test_batches_of_ten(): void {
		$asins = array();
		for ( $i = 1; $i <= 23; $i++ ) {
			$asins[] = sprintf( 'B0%08d', $i );
		}
		$asins[] = 'B000000001';
		$batches = Refresher::batches( $asins );
		$this->assertCount( 3, $batches );
		$this->assertSame( array( 10, 10, 3 ), array_map( 'count', $batches ) );
	}

	/**
	 * Beim Seitenaufruf wird Amazon nie abgefragt, nur im Hintergrund, im Admin oder per WP-CLI.
	 */
	public function test_no_request_on_page_view(): void {
		$this->assertFalse( RunGuard::context_allows( false, false, false ) );
		$this->assertTrue( RunGuard::context_allows( true, false, false ) );
		$this->assertTrue( RunGuard::context_allows( false, true, false ) );

		putenv( Credentials::ID . '=id' );
		putenv( Credentials::SECRET . '=secret' );
		putenv( Credentials::TAG . '=tag-21' );
		Functions\when( 'wp_doing_cron' )->justReturn( false );
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\expect( 'wp_remote_post' )->never();
		$result = Client::search_items( array( 'keywords' => 'Skibrille' ) );
		$this->assertFalse( $result['ok'] );
		$this->assertSame( array(), $result['items'] );
	}

	/**
	 * Jeder Hintergrundlauf hat ein festes Budget an Anfragen und Zeit.
	 */
	public function test_run_budget(): void {
		$this->assertTrue( RunGuard::within( 14, 15, 5.0 ) );
		$this->assertFalse( RunGuard::within( 15, 15, 5.0 ) );
		$this->assertFalse( RunGuard::within( 3, 15, 20.0 ) );
	}

	/**
	 * Daten gelten 23 Stunden (24 minus 1 Stunde für den Seiten-Cache), die Suche erneuert vorher.
	 */
	public function test_due_after_23_hours(): void {
		$now = 1_800_000_000;
		$row = Freshness::row(
			array(
				'asin'       => 'B0ABCDEF12',
				'title'      => 'Skibrille',
				'detail_url' => 'https://www.amazon.de/dp/B0ABCDEF12',
			),
			$now
		);
		$this->assertTrue( Freshness::content_valid( $row, $now + 23 * 3600 - 1 ) );
		$this->assertFalse( Freshness::content_valid( $row, $now + 23 * 3600 ) );
		$this->assertLessThan( 23 * 3600, Shelf::TERM_MAX_AGE );
		$expiries = array( 'B0ABCDEF12' => (string) $row['content_expires_at'] );
		// Fehlende Daten: fällig ab Ablauf. Feste Produkte: eine Stunde vorher.
		$this->assertSame( array(), Refresher::candidates( array( 'B0ABCDEF12' ), $expiries, array(), $now + 22 * 3600, 10 ) );
		$this->assertSame( array( 'B0ABCDEF12' ), Refresher::candidates( array( 'B0ABCDEF12' ), $expiries, array(), $now + 23 * 3600, 10 ) );
		$this->assertSame( array( 'B0ABCDEF12' ), Refresher::candidates( array(), $expiries, array( 'B0ABCDEF12' ), $now + 22 * 3600, 10 ) );
		$this->assertSame( array( 'B0ABCDEF99' ), Refresher::candidates( array( 'B0ABCDEF99' ), $expiries, array(), $now, 10 ) );
		// Suche ohne Treffer: nach 6 Stunden erneut.
		$stamp = Shelf::filled_stamp( 0, Shelf::TERM_MAX_AGE, $now );
		$this->assertSame( array(), Shelf::due( array( 1 => $stamp ), $now + 6 * 3600 - 1, Shelf::TERM_MAX_AGE, 5 ) );
		$this->assertSame( array( 1 ), Shelf::due( array( 1 => $stamp ), $now + 6 * 3600, Shelf::TERM_MAX_AGE, 5 ) );
	}

	/**
	 * Pausen je Fehlerart, Retry-After, Zufallsanteil höchstens 20 Prozent.
	 */
	public function test_backoff_per_kind(): void {
		$this->assertSame( array( 5, 10, 20, 40, 60, 60 ), array_map( static fn( int $n ): int => Backoff::minutes( Backoff::THROTTLE, $n ), range( 1, 6 ) ) );
		$this->assertSame( array( 30, 60, 120, 240, 360, 360 ), array_map( static fn( int $n ): int => Backoff::minutes( Backoff::AUTH, $n ), range( 1, 6 ) ) );
		$this->assertSame( array( 0, 0, 5, 10, 20, 40, 60, 60 ), array_map( static fn( int $n ): int => Backoff::minutes( Backoff::SERVER, $n ), range( 1, 8 ) ) );
		$this->assertSame( 120, Backoff::seconds( Backoff::THROTTLE, 1, 120 ) );
		$this->assertSame( 60, Backoff::seconds( Backoff::THROTTLE, 4, 5 ) );
		$this->assertSame( 360, Backoff::seconds( Backoff::THROTTLE, 1, 0, 1.0 ) );
		$this->assertSame( 300, Backoff::seconds( Backoff::THROTTLE, 1, 0, 0.0 ) );
		$this->assertSame( Backoff::THROTTLE, Backoff::kind( 429 ) );
		$this->assertSame( Backoff::AUTH, Backoff::kind( 403 ) );
		$this->assertSame( Backoff::AUTH, Backoff::kind( 400, 'AssociateNotEligible – not eligible' ) );
		$this->assertSame( Backoff::SERVER, Backoff::kind( 503 ) );
		$this->assertSame( Backoff::SERVER, Backoff::kind( 0 ) );
		$this->assertSame( '', Backoff::kind( 404 ) );
		$this->assertSame( 90, Backoff::retry_after( '90', 0 ) );
		$this->assertSame( 0, Backoff::retry_after( '', 0 ) );
	}

	/**
	 * Fehler in Folge lassen die Pause wachsen; nach Ablauf geht es weiter; Erfolg und neue Zugangsdaten setzen zurück.
	 */
	public function test_backoff_streak_and_reset(): void {
		$now   = 1_800_000_000;
		$state = Backoff::state( null );
		$state = Backoff::after_error( $state, Backoff::THROTTLE, $now );
		$this->assertSame( 1, $state['streak'] );
		$this->assertSame( $now + 300, $state['until'] );
		$state = Backoff::after_error( $state, Backoff::THROTTLE, $now );
		$this->assertSame( $now + 600, $state['until'] );
		$this->assertTrue( Backoff::active( $state, $now + 599, '' ) );
		$this->assertFalse( Backoff::active( $state, $now + 600, '' ) );
		// Andere Fehlerart beginnt neu, zwei Serverfehler pausieren noch nicht.
		$server = Backoff::after_error( Backoff::after_error( Backoff::state( null ), Backoff::SERVER, $now ), Backoff::SERVER, $now );
		$this->assertSame( 2, $server['streak'] );
		$this->assertFalse( Backoff::active( $server, $now, '' ) );
		$this->assertTrue( Backoff::active( Backoff::after_error( $server, Backoff::SERVER, $now ), $now, '' ) );
		// Neue Zugangsdaten heben die Pause auf.
		$state['creds'] = 'alt';
		$this->assertTrue( Backoff::active( $state, $now, 'alt' ) );
		$this->assertFalse( Backoff::active( $state, $now, 'neu' ) );
		// Erste erfolgreiche Antwort: Zustand weg.
		Functions\when( 'get_option' )->justReturn( $state );
		Functions\expect( 'delete_option' )->once()->with( Backoff::OPTION );
		Backoff::success();
	}

	/**
	 * Nur fehlende Plätze bekommen Kacheln, die Box behält ihre Anzahl.
	 */
	public function test_only_missing_slots_same_count(): void {
		$this->assertSame( 3, Shelf::need( 8, 5, 3, false ) );
		$this->assertSame( 0, Shelf::need( 8, 8, 4, false ) );
		$this->assertSame( 2, Shelf::need( 4, 2, 5, false ) );
		$this->assertSame( 0, Shelf::need( 8, 6, 0, false ) );
		$this->assertSame( 8, Shelf::need( 8, 0, 0, true ) );
		$used  = array();
		$theme = ProductTypes::themes()['winter'];
		$tiles = Tiles::plan( 3, array( 'B0ABCDEF12' ), array( 'B0ABCDEF12' => 'Skibrille' ), $theme, array(), 'Skihandschuhe', $used, 7 );
		$this->assertCount( 3, $tiles );
		$this->assertSame( 'Skibrille', $tiles[0]['title'] );
		$this->assertSame( 'B0ABCDEF12', $tiles[0]['asin'] );
		$this->assertSame( 'Skihandschuhe', $tiles[1]['title'], 'Produktart aus dem Suchbegriff zuerst' );
		$this->assertSame( 'https://www.amazon.de/dp/B0ABCDEF12?tag=tag-21', Tiles::url( $tiles[0], 'tag-21' ) );
		$this->assertSame( 'https://www.amazon.de/s?k=Skihandschuhe&tag=tag-21', Tiles::url( $tiles[1], 'tag-21' ) );
		// Ohne Wortliste: eine Kachel zur Suche der Box.
		$used = array();
		$this->assertSame( array( 'Lavalampe' ), array_column( Tiles::plan( 4, array(), array(), null, array(), 'Lavalampe', $used, 1 ), 'title' ) );
	}

	/**
	 * Titel werden einer eigenen Produktart zugeordnet, Spezielles vor Allgemeinem.
	 */
	public function test_classify_titles(): void {
		$this->assertSame( 'Skibrille', ProductTypes::classify( 'XYZ Skibrille Damen Herren verspiegelt, UV-Schutz' ) );
		$this->assertSame( 'Schneeketten', ProductTypes::classify( 'Schneeketten 9 mm für PKW, ÖNORM' ) );
		$this->assertSame( 'Laptoprucksack', ProductTypes::classify( 'Rucksack mit Laptopfach 15,6 Zoll, wasserabweisend' ) );
		$this->assertSame( 'Eiskratzer', ProductTypes::classify( 'Eiskratzer mit Handschuh für Autoscheiben' ) );
		$this->assertSame( '', ProductTypes::classify( 'Völlig unbekanntes Ding' ) );
		$this->assertSame( 'winter', ProductTypes::theme_for( 'Skihandschuhe Wintersport' ) );
		$this->assertSame( 'auto', ProductTypes::theme_for( 'eiskratzer auto Winter & Reifen' ) );
		$this->assertSame( 'kaffee', ProductTypes::theme_for( 'kaffeemühle manuell Kaffeezubehör' ) );
		// Kurze Wörter nur als ganzes Wort: „Laptop“ ist kein „Top“.
		$this->assertNotSame( 'Tanktop', ProductTypes::classify( 'Laptop Ständer' ) );
	}

	/**
	 * Wortliste: je Thema 10 bis 25 Produktarten, jede mit bekanntem Symbol, verwandte Themen existieren.
	 */
	public function test_word_list(): void {
		$themes = ProductTypes::themes();
		$this->assertGreaterThanOrEqual( 20, count( $themes ) );
		foreach ( $themes as $key => $theme ) {
			$this->assertGreaterThanOrEqual( 10, count( $theme['types'] ), $key );
			$this->assertLessThanOrEqual( 25, count( $theme['types'] ), $key );
			foreach ( $theme['types'] as $type ) {
				$this->assertTrue( Icons::has( $type['icon'] ), $type['name'] . ': ' . $type['icon'] );
			}
			foreach ( $theme['related'] as $other ) {
				$this->assertArrayHasKey( $other, $themes );
			}
		}
	}

	/**
	 * Über mehrere Boxen einer Seite: kein Titel und kein Kurztext doppelt.
	 */
	public function test_no_duplicates_across_boxes(): void {
		putenv( Credentials::TAG . '=tag-21' );
		$themes = ProductTypes::themes();
		$used   = array();
		$tiles  = array_merge(
			Tiles::plan( 10, array(), array(), $themes['winter'], array( $themes['funktion'] ), 'Skihandschuhe', $used, 1 ),
			Tiles::plan( 8, array(), array(), $themes['winter'], array( $themes['funktion'] ), 'Skihandschuhe', $used, 2 ),
			Tiles::plan( 4, array(), array(), $themes['funktion'], array( $themes['winter'] ), 'Regenjacke', $used, 3 )
		);
		$this->assertCount( 22, $tiles );
		$titles = array_column( $tiles, 'title' );
		$this->assertSame( count( $titles ), count( array_unique( array_map( 'mb_strtolower', $titles ) ) ) );
		$html = implode( '', array_map( array( Tiles::class, 'item' ), $tiles ) );
		preg_match_all( '/<p class="bid-tile__text">([^<]+)<\/p>/', $html, $texts );
		$this->assertCount( 22, $texts[1] );
		$this->assertSame( 22, count( array_unique( $texts[1] ) ) );
		$this->assertGreaterThanOrEqual( 10, count( Tiles::texts() ) );
		$headings = array( Tiles::heading( 'Wintersport' ), Tiles::heading( 'Wintersport' ), Tiles::heading( 'Wintersport' ) );
		$this->assertSame( 3, count( array_unique( $headings ) ) );
	}

	/**
	 * Kennzeichnung wie bei echten Karten, Abzeichen „Symbolbild“, Hinweise, kein Preis, keine Rangliste.
	 */
	public function test_labels_and_no_price(): void {
		putenv( Credentials::TAG . '=tag-21' );
		$used  = array();
		$tiles = Tiles::plan( 4, array(), array(), ProductTypes::themes()['winter'], array(), 'Skibrille', $used, 1 );
		$html  = Shelf::html(
			array(),
			'Wintersport',
			false,
			true,
			array(
				'key'    => 'haeufig',
				'title'  => 'Bei Amazon häufig gekauft: Top 10',
				'layout' => 'top',
				'tiles'  => $tiles,
			)
		);
		$this->assertStringContainsString( 'Anzeige', $html );
		$this->assertStringContainsString( 'Bei Amazon ansehen<sup class="bid-shelf__mark">*</sup>', $html );
		$this->assertStringContainsString( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', $html );
		$this->assertStringContainsString( 'Symbolbilder zeigen nicht das verlinkte Produkt. Die Reihenfolge ist keine Bewertung.', $html );
		$this->assertStringContainsString( 'Produktbilder und Details sind gerade nicht abrufbar. Die Kacheln führen direkt zu Amazon.', $html );
		$this->assertSame( 4, substr_count( $html, '<span class="bid-tile__badge">Symbolbild</span>' ) );
		$this->assertSame( 8, substr_count( $html, 'rel="sponsored nofollow noopener"' ) );
		$this->assertStringContainsString( 'tag=tag-21', $html );
		$this->assertStringNotContainsString( 'häufig gekauft', $html );
		$this->assertStringNotContainsString( 'Top 10', $html );
		$this->assertStringNotContainsString( 'bid-shelf__rank', $html );
		$this->assertStringNotContainsString( '<ol', $html );
		$this->assertStringNotContainsString( '€', $html );
		$this->assertStringNotContainsString( 'itemprop', $html );
		$this->assertStringNotContainsString( 'schema.org', $html );
		$this->assertMatchesRegularExpression( '/<h2[^>]*>(Passende Auswahl|Ideen zum Thema|Rund ums Thema|Auswahl bei Amazon): Wintersport<\/h2>/', $html );
	}

	/**
	 * Gemerkte Boxen: wartende (und nie gefüllte) zuerst, dann zuletzt gesehene; 7 Tage nicht gesehene fallen weg, höchstens 600.
	 */
	public function test_demand_order_and_limits(): void {
		$now   = 1_800_000_000;
		$boxes = array(
			'term:1' => array(
				'seen'    => $now - 100,
				'pending' => false,
			),
			'term:2' => array(
				'seen'    => $now - 50,
				'pending' => false,
			),
			'term:3' => array(
				'seen'    => $now - 500,
				'pending' => true,
			),
			'term:4' => array(
				'seen'    => $now - Demand::MAX_AGE,
				'pending' => true,
			),
		);
		$this->assertSame( array( 3, 5, 2, 1 ), Demand::order( array( 1, 2, 3, 4, 5, 6 ), $boxes, 'term', array( 5 => true ), $now, 10 ) );
		$state = array(
			'boxes' => array(),
			'asins' => array(),
		);
		$seen  = array();
		for ( $i = 0; $i < 700; $i++ ) {
			$seen[ 'term:' . $i ] = false;
		}
		$merged = Demand::merge( $state, $seen, array( 'B0ABCDEF12' ), $now );
		$this->assertNotNull( $merged );
		$this->assertCount( Demand::MAX_BOXES, $merged['boxes'] );
		$this->assertNull( Demand::merge( $merged, array( 'term:1' => false ), array(), $now + 60 ), 'Ohne Änderung wird nicht geschrieben' );
	}
}
