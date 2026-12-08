<?php
/**
 * Tests für die Datenschutz-Härtungen.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Privacy\Hardening;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Emoji, oEmbed und Ressourcen-Hinweise.
 */
final class HardeningTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'home_url' )->justReturn( 'https://brauchichdoch.de/' );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Der Filter schaltet alle Härtungen ab.
	 */
	public function test_can_be_disabled(): void {
		Monkey\Filters\expectApplied( 'bid_privacy_hardening' )->once()->andReturn( false );
		Hardening::register();
		$this->assertFalse( has_action( 'init', array( Hardening::class, 'remove_emoji' ) ) );
		$this->assertFalse( has_action( 'init', array( Hardening::class, 'remove_oembed' ) ) );
		$this->assertFalse( has_filter( 'wp_resource_hints', array( Hardening::class, 'filter_resource_hints' ) ) );
	}

	/**
	 * Eingeschaltet werden die Hooks registriert.
	 */
	public function test_registers_hooks(): void {
		Hardening::register();
		$this->assertNotFalse( has_action( 'init', array( Hardening::class, 'remove_emoji' ) ) );
		$this->assertNotFalse( has_action( 'init', array( Hardening::class, 'remove_oembed' ) ) );
		$this->assertNotFalse( has_action( 'init', array( Hardening::class, 'clean_head' ) ) );
		$this->assertNotFalse( has_filter( 'emoji_svg_url', '__return_false' ) );
		$this->assertNotFalse( has_filter( 'embed_oembed_discover', '__return_false' ) );
		$this->assertNotFalse( has_filter( 'wp_resource_hints', array( Hardening::class, 'filter_resource_hints' ) ) );
		$this->assertNotFalse( has_action( 'template_redirect', array( Hardening::class, 'redirect_embed' ) ) );
	}

	/**
	 * Fremde Server erkennen, eigene Adressen nicht.
	 */
	public function test_is_foreign(): void {
		$this->assertTrue( Hardening::is_foreign( 's.w.org', 'brauchichdoch.de' ) );
		$this->assertTrue( Hardening::is_foreign( '//s.w.org', 'brauchichdoch.de' ) );
		$this->assertTrue( Hardening::is_foreign( 'https://s.w.org/images/core/emoji/16.0.1/svg/', 'brauchichdoch.de' ) );
		$this->assertTrue( Hardening::is_foreign( 'https://m.media-amazon.com', 'brauchichdoch.de' ) );
		$this->assertFalse( Hardening::is_foreign( 'https://brauchichdoch.de/wp-content/x.css', 'brauchichdoch.de' ) );
		$this->assertFalse( Hardening::is_foreign( 'https://www.brauchichdoch.de', 'brauchichdoch.de' ) );
		$this->assertFalse( Hardening::is_foreign( '/wp-content/x.css', 'brauchichdoch.de' ) );
		$this->assertFalse( Hardening::is_foreign( '', 'brauchichdoch.de' ) );
	}

	/**
	 * DNS-Vorabruf zu s.w.org fällt weg, eigene Hinweise und andere Arten bleiben.
	 */
	public function test_filter_resource_hints(): void {
		$urls = array(
			'https://s.w.org/images/core/emoji/16.0.1/svg/',
			array( 'href' => 'https://m.media-amazon.com' ),
			'https://brauchichdoch.de',
		);
		$this->assertSame( array( 'https://brauchichdoch.de' ), Hardening::filter_resource_hints( $urls, 'dns-prefetch' ) );
		$this->assertSame( array( 'https://brauchichdoch.de' ), Hardening::filter_resource_hints( $urls, 'preconnect' ) );
		$this->assertSame( $urls, Hardening::filter_resource_hints( $urls, 'preload' ) );
	}

	/**
	 * Die Emoji-Erweiterung des klassischen Editors fällt weg.
	 */
	public function test_tiny_mce_plugins(): void {
		$this->assertSame( array( 'lists', 'wplink' ), Hardening::tiny_mce_plugins( array( 'lists', 'wpemoji', 'wplink' ) ) );
		$this->assertSame( array(), Hardening::tiny_mce_plugins( null ) );
	}

	/**
	 * Die oEmbed-Anbieterfunktionen werden ausgehängt.
	 */
	public function test_remove_oembed(): void {
		add_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		add_action( 'wp_head', 'wp_maybe_enqueue_oembed_host_js' );
		add_action( 'rest_api_init', 'wp_oembed_register_route' );
		Hardening::remove_oembed();
		$this->assertFalse( has_action( 'wp_head', 'wp_oembed_add_discovery_links' ) );
		$this->assertFalse( has_action( 'wp_head', 'wp_maybe_enqueue_oembed_host_js' ) );
		$this->assertFalse( has_action( 'rest_api_init', 'wp_oembed_register_route' ) );
	}
}
