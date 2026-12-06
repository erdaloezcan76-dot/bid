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
 * Prüft Emoji, Autorenseiten und Benutzer-Endpunkte.
 */
final class HardeningTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Ohne Anmeldung fehlen nur die Benutzer-Routen.
	 */
	public function test_user_routes_hidden_for_visitors(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		$endpoints = array(
			'/wp/v2/posts'          => array(),
			'/wp/v2/users'          => array(),
			'/wp/v2/users/(?P<id>)' => array(),
			'/bid/v1/click'         => array(),
		);
		$this->assertSame( array( '/wp/v2/posts', '/bid/v1/click' ), array_keys( Hardening::filter_rest_endpoints( $endpoints ) ) );
	}

	/**
	 * Angemeldet bleibt alles, damit der Editor funktioniert.
	 */
	public function test_user_routes_kept_when_logged_in(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$endpoints = array(
			'/wp/v2/users' => array(),
		);
		$this->assertSame( $endpoints, Hardening::filter_rest_endpoints( $endpoints ) );
	}

	/**
	 * Der Filter schaltet alle Härtungen ab.
	 */
	public function test_can_be_disabled(): void {
		Monkey\Filters\expectApplied( 'bid_privacy_hardening' )->once()->andReturn( false );
		Hardening::register();
		$this->assertFalse( has_action( 'init', array( Hardening::class, 'remove_emoji' ) ) );
	}

	/**
	 * Eingeschaltet werden die Hooks registriert.
	 */
	public function test_registers_hooks(): void {
		Hardening::register();
		$this->assertNotFalse( has_action( 'init', array( Hardening::class, 'remove_emoji' ) ) );
		$this->assertNotFalse( has_action( 'template_redirect', array( Hardening::class, 'redirect_author_archive' ) ) );
		$this->assertNotFalse( has_filter( 'rest_endpoints', array( Hardening::class, 'filter_rest_endpoints' ) ) );
	}

	/**
	 * Feeds und oEmbed verraten keinen Kontonamen.
	 */
	public function test_author_name_hidden(): void {
		Functions\when( 'get_bloginfo' )->justReturn( 'Brauch ich doch!' );
		Functions\when( 'is_feed' )->justReturn( true );
		$this->assertSame( 'Brauch ich doch!', Hardening::feed_author( 'Erika Mustermann' ) );
		Functions\when( 'is_feed' )->justReturn( false );
		$this->assertSame( 'Erika Mustermann', Hardening::feed_author( 'Erika Mustermann' ) );
		$data = Hardening::oembed_without_author(
			array(
				'title'       => 'X',
				'author_name' => 'Erika Mustermann',
				'author_url'  => 'https://example.de/author/erika/',
			)
		);
		$this->assertSame( array( 'title' => 'X' ), $data );
	}
}
