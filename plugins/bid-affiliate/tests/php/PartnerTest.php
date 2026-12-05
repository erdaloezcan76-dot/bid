<?php
/**
 * Tests für Partner, Schalter, Linkregeln und Vergütungssätze.
 *
 * @package BrauchIchDoch\Affiliate\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Affiliate\Admin\PageSwitches;
use BrauchIchDoch\Affiliate\Domain\LinkPolicy;
use BrauchIchDoch\Affiliate\Domain\Partner;
use BrauchIchDoch\Affiliate\Domain\PartnerRules;
use BrauchIchDoch\Affiliate\Domain\Rate;
use BrauchIchDoch\Affiliate\Plugin;
use PHPUnit\Framework\TestCase;

/**
 * Prüft ADR-0003 ohne Datenbank.
 */
final class PartnerTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'sanitize_key' )->alias( static fn( $k ): string => strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ) );
		Functions\when( 'sanitize_text_field' )->alias( static fn( $t ): string => trim( strip_tags( (string) $t ) ) );
		Functions\when( 'esc_url_raw' )->alias( static fn( $u ): string => str_starts_with( (string) $u, 'http' ) ? (string) $u : '' );
		Functions\when( 'wp_parse_url' )->alias( static fn( string $u, int $c = -1 ) => parse_url( $u, $c ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Amazon zeigt nie Preise, auch wenn es eingestellt wird.
	 */
	public function test_amazon_never_shows_prices(): void {
		$amazon = Partner::from_array( array( 'slug' => 'amazon', 'network' => 'amazon', 'enabled' => true, 'show_prices' => true ) );
		$this->assertNotNull( $amazon );
		$this->assertFalse( $amazon->show_prices );
		$this->assertFalse( PartnerRules::may_show_price( $amazon ) );
	}

	/**
	 * Partnerpreise nur, wenn aktiv und ausdrücklich eingeschaltet. Standard: aus.
	 */
	public function test_partner_prices_are_opt_in(): void {
		$default = Partner::from_array( array( 'slug' => 'bergfreunde', 'network' => 'awin', 'enabled' => true ) );
		$on      = Partner::from_array( array( 'slug' => 'bergfreunde', 'network' => 'awin', 'enabled' => true, 'show_prices' => '1' ) );
		$this->assertFalse( PartnerRules::may_show_price( $default ) );
		$this->assertTrue( PartnerRules::may_show_price( $on ) );
	}

	/**
	 * Unbekanntes Netzwerk wird zu „other“, leerer Schlüssel abgelehnt.
	 */
	public function test_from_array_sanitizes(): void {
		$this->assertNull( Partner::from_array( array( 'slug' => '' ) ) );
		$p = Partner::from_array( array( 'slug' => 'X Shop!', 'network' => 'hack' ) );
		$this->assertSame( 'xshop', $p->slug );
		$this->assertSame( 'other', $p->network );
		$this->assertFalse( $p->enabled );
	}

	/**
	 * Drei Ebenen: global, Welt, Seite.
	 */
	public function test_rules_global_world_page(): void {
		$off = new Partner( 'awin', 'Awin', 'awin', false, false );
		$on  = new Partner( 'awin', 'Awin', 'awin', true, false );
		$this->assertFalse( PartnerRules::is_active( $off, null ) );
		$this->assertTrue( PartnerRules::is_active( $on, null ) );
		$this->assertTrue( PartnerRules::is_active( $on, array( 'amazon', 'awin' ) ) );
		$this->assertFalse( PartnerRules::is_active( $on, array( 'amazon' ) ) );
		$this->assertFalse( PartnerRules::is_active( $on, array(), array() ) );
		$this->assertFalse( PartnerRules::is_active( $on, array( 'awin' ), array( 'awin' ) ) );
	}

	/**
	 * Amazon-Links gehen unverändert direkt zu Amazon, nie über /go/ oder fremde Hosts.
	 */
	public function test_amazon_links_are_direct(): void {
		$amazon = new Partner( 'amazon', 'Amazon', 'amazon', true, false );
		$url    = 'https://www.amazon.de/dp/B000000000?tag=bid-21';
		$this->assertSame( $url, LinkPolicy::href( $amazon, $url ) );
		$this->assertNull( LinkPolicy::href( $amazon, 'https://brauchichdoch.de/go/abc' ) );
		$this->assertNull( LinkPolicy::href( $amazon, 'http://www.amazon.de/dp/B000000000' ) );
	}

	/**
	 * Partner-Tracking bleibt unverändert; Amazon-Adressen laufen nie über Partnerboxen.
	 */
	public function test_partner_links_are_unchanged_and_not_amazon(): void {
		$awin = new Partner( 'awin', 'Awin', 'awin', true, false );
		$url  = 'https://www.awin1.com/cread.php?awinmid=14102&awinaffid=1&clickref=welt-mode&ued=https%3A%2F%2Fwww.bergfreunde.de%2F';
		$this->assertSame( $url, LinkPolicy::href( $awin, $url ) );
		$this->assertNull( LinkPolicy::href( $awin, 'https://www.amazon.de/dp/B000000000' ) );
		$this->assertNull( LinkPolicy::href( $awin, 'javascript:alert(1)' ) );
	}

	/**
	 * Linkattribute sind für alle Partner gleich.
	 */
	public function test_link_attributes(): void {
		$attrs = LinkPolicy::attributes( new Partner( 'amazon', 'Amazon', 'amazon', true, false ) );
		$this->assertSame( 'sponsored nofollow noopener', $attrs['rel'] );
		$this->assertSame( 'amazon', $attrs['data-bid-partner'] );
	}

	/**
	 * Sätze: Komma, Grenzen, Datum, Standard für Bestandskunden.
	 */
	public function test_rate_sanitize(): void {
		$rate = Rate::sanitize(
			array(
				'partner'     => 'amazon',
				'scope'       => 'Bekleidung',
				'rate_new'    => '8,5',
				'cookie_days' => 999,
				'checked_at'  => '2026-11-29',
				'source'      => 'https://partnernet.amazon.de/',
			)
		);
		$this->assertSame( 8.5, $rate['rate_new'] );
		$this->assertSame( 8.5, $rate['rate_existing'] );
		$this->assertSame( 365, $rate['cookie_days'] );
		$this->assertSame( '2026-11-29', $rate['checked_at'] );
		$this->assertNull( Rate::sanitize( array( 'rate_new' => 5 ) ) );
		$this->assertSame( '', Rate::sanitize( array( 'partner' => 'x', 'checked_at' => 'gestern' ) )['checked_at'] );
	}

	/**
	 * Älter als 90 Tage oder ohne Datum: neu prüfen.
	 */
	public function test_rate_staleness(): void {
		$now = (int) strtotime( '2026-11-29 12:00:00 UTC' );
		$this->assertFalse( Rate::is_stale( '2026-11-01', $now ) );
		$this->assertTrue( Rate::is_stale( '2026-08-01', $now ) );
		$this->assertTrue( Rate::is_stale( '', $now ) );
	}

	/**
	 * Seitenschalter: nur Listen von Schlüsseln, sonst nichts abgeschaltet.
	 */
	public function test_page_switches(): void {
		Functions\when( 'get_post_meta' )->alias( static fn( int $id ): mixed => 1 === $id ? array( 'awin' ) : 'kaputt' );
		$this->assertSame( array( 'awin' ), PageSwitches::disabled( 1 ) );
		$this->assertSame( array(), PageSwitches::disabled( 2 ) );
	}

	/**
	 * Fakten für den Rechtstexte-Generator: nur eingeschaltete Partner, Amazon mit Sonderregeln.
	 */
	public function test_legal_facts(): void {
		Functions\stubTranslationFunctions();
		$this->assertStringContainsString( 'kein Partnerprogramm', Plugin::partner_facts( array( new Partner( 'awin', 'Awin', 'awin', false, false ) ) )[0] );
		$facts = Plugin::partner_facts(
			array(
				new Partner( 'amazon', 'Amazon', 'amazon', true, false ),
				new Partner( 'shop', 'Shop X', 'direct', true, true ),
				new Partner( 'aus', 'Aus', 'awin', false, false ),
			)
		);
		$this->assertCount( 2, $facts );
		$this->assertStringContainsString( 'nie angezeigt', $facts[0] );
		$this->assertStringContainsString( 'Shop X', $facts[1] );
		$this->assertStringContainsString( 'Preise dieses Partners', $facts[1] );
	}
}
