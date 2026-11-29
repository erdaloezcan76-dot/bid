<?php
/**
 * Tests für die Werbekennzeichnung.
 *
 * @package BrauchIchDoch\Affiliate\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Affiliate\Domain\Disclosure;
use PHPUnit\Framework\TestCase;

/**
 * „Anzeige“ direkt am Partnerlink, rel="sponsored", Amazon-Pflichtsatz.
 */
final class DisclosureTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_parse_url' )->alias( static fn( string $url, int $part = -1 ): mixed => parse_url( $url, $part ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Test-Stub.
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Partnerlinks bekommen „Anzeige“ und rel, normale Links nicht.
	 */
	public function test_labels_partner_links(): void {
		$html = Disclosure::label_links( '<p><a href="https://www.awin1.com/cread.php?a=1">Jacke</a> und <a href="https://example.org">Lexikon</a></p>' );
		$this->assertStringContainsString( 'rel="sponsored nofollow noopener" href="https://www.awin1.com/cread.php?a=1">Jacke</a> <span class="bid-ad-label">Anzeige</span>', $html );
		$this->assertStringContainsString( '<a href="https://example.org">Lexikon</a></p>', $html );
	}

	/**
	 * Auch rel="sponsored" oder data-bid-partner ohne bekannte Domain zählt.
	 */
	public function test_labels_by_rel_and_data(): void {
		$this->assertStringContainsString( 'Anzeige', Disclosure::label_links( '<a rel="sponsored" href="https://shop.example">Shop</a>' ) );
		$this->assertStringContainsString( 'Anzeige', Disclosure::label_links( '<a data-bid-partner="x" href="https://shop.example">Shop</a>' ) );
	}

	/**
	 * Kein doppelter Hinweis, Boxen mit eigener Kennzeichnung bleiben ohne zweiten.
	 */
	public function test_no_double_label(): void {
		$once = Disclosure::label_links( '<a href="https://amzn.to/abc">A</a>' );
		$this->assertSame( $once, Disclosure::label_links( $once ) );
		$this->assertSame( 1, substr_count( $once, 'Anzeige' ) );
		$box = Disclosure::label_links( '<a href="https://www.amazon.de/dp/B0" rel="sponsored nofollow noopener" data-bid-no-label>Box</a>' );
		$this->assertStringNotContainsString( 'Anzeige', $box );
	}

	/**
	 * Hosts: Subdomains ja, ähnliche Namen nein.
	 */
	public function test_partner_hosts(): void {
		$this->assertTrue( Disclosure::is_partner_url( 'https://www.amazon.de/dp/B0', Disclosure::HOSTS ) );
		$this->assertTrue( Disclosure::is_partner_url( 'https://clk.tradedoubler.com/x', Disclosure::HOSTS ) );
		$this->assertFalse( Disclosure::is_partner_url( 'https://fakeamazon.de/x', Disclosure::HOSTS ) );
		$this->assertFalse( Disclosure::is_partner_url( '/intern', Disclosure::HOSTS ) );
	}

	/**
	 * Vorhandenes rel wird ergänzt, nicht ersetzt.
	 */
	public function test_with_rel(): void {
		$this->assertSame( '<a href="x" rel="nofollow sponsored noopener">', Disclosure::with_rel( '<a href="x" rel="nofollow">' ) );
		$this->assertSame( '<a rel="sponsored nofollow noopener" href="x">', Disclosure::with_rel( '<a href="x">' ) );
	}

	/**
	 * Amazon-Pflichtsatz wörtlich, nur wenn Amazon an ist.
	 */
	public function test_footer_text(): void {
		$this->assertStringContainsString( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', Disclosure::footer_text( true ) );
		$this->assertStringNotContainsString( 'Amazon', Disclosure::footer_text( false ) );
		$this->assertStringContainsString( '„Anzeige“', Disclosure::footer_text( false ) );
	}
}
