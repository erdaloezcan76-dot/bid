<?php
/**
 * Tests für die eigene Statistik und die Sortierung nach Beliebtheit (ADR-0014).
 *
 * @package BrauchIchDoch\Affiliate\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Affiliate\Stats\Popularity;
use BrauchIchDoch\Affiliate\Stats\Stats;
use PHPUnit\Framework\TestCase;

/**
 * Reine Logik ohne Datenbank.
 */
final class StatsTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Einstellungen mit Grenzen und nur bekannten Stellen.
	 */
	public function test_settings(): void {
		$this->assertSame( Stats::defaults(), Stats::settings( array() ) );
		$clean = Stats::settings(
			array(
				'enabled'       => '',
				'sort'          => '1',
				'contexts'      => array( 'worlds', 'erfunden' ),
				'half_life'     => 0,
				'window'        => 9999,
				'explore_every' => 99,
			)
		);
		$this->assertFalse( $clean['enabled'] );
		$this->assertTrue( $clean['sort'] );
		$this->assertSame( array( 'worlds' ), $clean['contexts'] );
		$this->assertSame( 1, $clean['half_life'] );
		$this->assertSame( Stats::RETAIN_DAYS, $clean['window'] );
		$this->assertSame( 20, $clean['explore_every'] );
		$this->assertSame( array(), Stats::settings( array( 'contexts' => array() ) )['contexts'] );
	}

	/**
	 * Herkunft: Suchmaschine, KI, soziale Netzwerke, andere Websites, intern, direkt, Kampagne.
	 */
	public function test_classify(): void {
		$this->assertSame( array( 'source' => 'direct', 'dims' => array() ), Stats::classify( '', 'brauchichdoch.de' ) );
		$this->assertSame( array( 'source' => 'internal', 'dims' => array() ), Stats::classify( 'www.brauchichdoch.de', 'brauchichdoch.de' ) );
		$this->assertSame( array( 'engine' => 'Google' ), Stats::classify( 'www.google.de', 'brauchichdoch.de' )['dims'] );
		$this->assertSame( 'search', Stats::classify( 'www.google.co.uk', 'brauchichdoch.de' )['source'] );
		$this->assertSame( array( 'engine' => 'Ecosia' ), Stats::classify( 'www.ecosia.org', 'brauchichdoch.de' )['dims'] );
		$this->assertSame( array( 'ai' => 'Gemini' ), Stats::classify( 'gemini.google.com', 'brauchichdoch.de' )['dims'] );
		$this->assertSame( array( 'ai' => 'ChatGPT' ), Stats::classify( 'chatgpt.com', 'brauchichdoch.de' )['dims'] );
		$this->assertSame( array( 'social' => 'Pinterest' ), Stats::classify( 'de.pinterest.com', 'brauchichdoch.de' )['dims'] );
		$this->assertSame( array( 'social' => 'X' ), Stats::classify( 't.co', 'brauchichdoch.de' )['dims'] );
		$this->assertSame( array( 'referrer' => 't.com.example.org' ), Stats::classify( 't.com.example.org', 'brauchichdoch.de' )['dims'] );
		$this->assertSame( array( 'source' => 'referral', 'dims' => array( 'referrer' => 'blog.example.org' ) ), Stats::classify( 'blog.example.org', 'brauchichdoch.de' ) );
		$campaign = Stats::classify( 'www.google.de', 'brauchichdoch.de', 'Newsletter', 'E-Mail', 'Winter Jacken!' );
		$this->assertSame( 'campaign', $campaign['source'] );
		$this->assertSame( array( 'campaign_source' => 'newsletter', 'campaign' => 'winter-jacken (e-mail)' ), $campaign['dims'] );
		$this->assertSame( 'direct', Stats::classify( 'https://evil/<script>', 'brauchichdoch.de' )['source'] );
	}

	/**
	 * Hostnamen und Kampagnenwerte werden streng bereinigt.
	 */
	public function test_host_and_token(): void {
		$this->assertSame( 'example.org', Stats::host( 'WWW.Example.org' ) );
		$this->assertSame( '', Stats::host( 'localhost' ) );
		$this->assertSame( '', Stats::host( 'exa mple.org' ) );
		$this->assertSame( '', Stats::host( str_repeat( 'a', 80 ) . '.de' ) );
		$this->assertSame( 'a-b_c.d', Stats::token( ' A B_c.d ' ) );
		$this->assertSame( 40, strlen( Stats::token( str_repeat( 'x', 99 ) ) ) );
	}

	/**
	 * Geräte- und Bildschirmklassen.
	 */
	public function test_device_and_screen(): void {
		$this->assertSame( 'mobile', Stats::device( 390 ) );
		$this->assertSame( 'tablet', Stats::device( 800 ) );
		$this->assertSame( 'desktop', Stats::device( 1440 ) );
		$this->assertSame( 'desktop', Stats::device( 0 ) );
		$this->assertSame( '', Stats::screen( 0 ) );
		$this->assertSame( 'xs', Stats::screen( 390 ) );
		$this->assertSame( 'xl', Stats::screen( 2560 ) );
	}

	/**
	 * Nur bekannte Schlüssel kommen durch.
	 */
	public function test_keys(): void {
		$this->assertSame( 'front', Stats::page_key( 'front' ) );
		$this->assertSame( 'p12', Stats::page_key( 'p12' ) );
		$this->assertSame( 'a-bid_guide', Stats::page_key( 'a-bid_guide' ) );
		$this->assertSame( '', Stats::page_key( 'p0' ) );
		$this->assertSame( '', Stats::page_key( '/wp-admin' ) );
		$this->assertSame( 'front/discover-neu', Stats::box_key( 'front/discover-neu' ) );
		$this->assertSame( '', Stats::box_key( 'admin/discover' ) );
		$this->assertSame( '', Stats::box_key( 'front/Discover' ) );
		$this->assertSame( '', Stats::item_key( '' ) );
		$this->assertSame( 'p7', Stats::item_key( 'p7' ) );
		$this->assertSame( 'aB0ABCDEFGH', Stats::item_key( 'aB0ABCDEFGH' ) );
		$this->assertNull( Stats::item_key( 'aB0abc' ) );
		$this->assertNull( Stats::item_key( 'x1' ) );
		$this->assertSame( array( 7, 9 ), Stats::post_ids( array( 'p7', 'aB0ABCDEFGH', 'p9', 'p7', '' ) ) );
	}

	/**
	 * Ereignisse werden je Bereich und Eintrag zusammengefasst; Klicks zählen auch für den Bereich.
	 */
	public function test_aggregate(): void {
		$rows = Stats::aggregate(
			array(
				array( 'b' => 'front/latest' ),
				array( 'b' => 'front/latest', 'i' => 'p5' ),
				array( 'b' => 'front/latest', 'i' => 'p5' ),
				array( 'b' => 'front/latest', 'i' => 'p5', 'c' => 1 ),
				array( 'b' => 'böse', 'i' => 'p5' ),
				'Unsinn',
			)
		);
		$this->assertSame(
			array(
				'front/latest|'   => array( 'box' => 'front/latest', 'item' => '', 'seen' => 1, 'clicks' => 1 ),
				'front/latest|p5' => array( 'box' => 'front/latest', 'item' => 'p5', 'seen' => 1, 'clicks' => 1 ),
			),
			$rows
		);
		$this->assertCount( Stats::MAX_EVENTS, Stats::aggregate( array_map( static fn( int $i ): array => array( 'b' => 'post/shelf', 'i' => 'p' . ( $i + 1 ) ), range( 0, 200 ) ) ) );
	}

	/**
	 * Zeitverfall und geglättete Klickrate.
	 */
	public function test_weight_and_score(): void {
		$this->assertEqualsWithDelta( 1.0, Popularity::weight( 0, 7 ), 0.0001 );
		$this->assertEqualsWithDelta( 0.5, Popularity::weight( 7, 7 ), 0.0001 );
		$this->assertEqualsWithDelta( 0.25, Popularity::weight( 14, 7 ), 0.0001 );
		// Ohne Daten: Durchschnitt.
		$this->assertEqualsWithDelta( 0.05, Popularity::score( 0, 0, 0.05, 30 ), 0.0001 );
		// Ein Zufallsklick bei 1 Sichtung hebt kaum.
		$this->assertLessThan( 0.1, Popularity::score( 1, 1, 0.05, 30 ) );
		// Viele Daten: nahe an der echten Rate.
		$this->assertEqualsWithDelta( 0.2, Popularity::score( 10000, 2000, 0.05, 30 ), 0.01 );
	}

	/**
	 * Reihenfolge: Mindestdatenmenge, Beliebtheit, Platz für Neues.
	 */
	public function test_order(): void {
		$settings = array(
			'prior'         => 10,
			'min_item'      => 20,
			'min_total'     => 100,
			'explore_every' => 0,
		);
		$keys     = array( 'p1', 'p2', 'p3', 'p4' );
		$stats    = array(
			'p1' => array( 'seen' => 100.0, 'clicks' => 2.0 ),
			'p2' => array( 'seen' => 100.0, 'clicks' => 20.0 ),
			'p3' => array( 'seen' => 100.0, 'clicks' => 10.0 ),
		);
		// Zu wenig Daten: unverändert.
		$this->assertSame( $keys, Popularity::order( $keys, $stats, 0.1, array( 'min_total' => 10000 ) + $settings ) );
		// Nach Klickrate; p4 ohne Daten steht beim Durchschnitt (0,1), gleichauf mit p3, dann zählt die alte Reihenfolge.
		$this->assertSame( array( 'p2', 'p3', 'p4', 'p1' ), Popularity::order( $keys, $stats, 0.1, $settings ) );
		// Platz für Neues: jeder 2. Platz an einen Eintrag mit wenig Daten.
		$this->assertSame( array( 'p2', 'p4', 'p3', 'p1' ), Popularity::order( $keys, $stats, 0.0, array( 'explore_every' => 2 ) + $settings ) );
		// Doppelte fallen weg, einzelne bleiben.
		$this->assertSame( array( 'p1' ), Popularity::order( array( 'p1', 'p1' ), $stats, 0.1, $settings ) );
	}

	/**
	 * Zeilen nach Schlüsseln umstellen; Unbekanntes bleibt hinten.
	 */
	public function test_apply(): void {
		$rows = array( 'A', 'B', 'C', 'D' );
		$this->assertSame( array( 'C', 'A', 'B', 'D' ), Popularity::apply( $rows, array( 'p1', 'p2', 'p3', '' ), array( 'p3', 'p1' ) ) );
	}

	/**
	 * Die Tabellen speichern keine IP-Adresse, keine Uhrzeit und keine Kennung.
	 */
	public function test_tables_without_personal_data(): void {
		$sql = implode( "\n", Stats::create_statements( 'wp_', '' ) );
		$this->assertStringContainsString( 'wp_bid_stats_pages', $sql );
		$this->assertStringContainsString( 'wp_bid_stats_items', $sql );
		foreach ( array( 'ip', 'agent', 'time', 'session', 'visitor', 'hash', 'url' ) as $column ) {
			$this->assertDoesNotMatchRegularExpression( '/^\s+' . $column . '\b/m', $sql );
		}
	}
}
