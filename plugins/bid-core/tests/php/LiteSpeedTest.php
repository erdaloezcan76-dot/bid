<?php
/**
 * Tests für die Zusammenarbeit mit LiteSpeed Cache.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Performance\LiteSpeed;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Sperren, Grundeinstellung, Etiketten und Leeren.
 */
final class LiteSpeedTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		LiteSpeed::reset();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Ohne Freigabe bleiben alle Dienste über fremde Server aus.
	 */
	public function test_external_services_locked_by_default(): void {
		$forced = LiteSpeed::forced( false );
		foreach ( array( 'cdn-quic', 'cdn', 'guest', 'guest_optm', 'optm-ucss', 'optm-css_async', 'media-lqip', 'media-vpi', 'img_optm-auto', 'news' ) as $key ) {
			$this->assertArrayHasKey( $key, $forced, $key );
			$this->assertFalse( (bool) $forced[ $key ], $key );
		}
		$this->assertSame( 0, $forced['img_optm-webp'] );
	}

	/**
	 * Angemeldete und REST werden nie zwischengespeichert, auch mit Freigabe fremder Dienste.
	 */
	public function test_private_cache_always_off(): void {
		foreach ( array( false, true ) as $external ) {
			$forced = LiteSpeed::forced( $external );
			$this->assertFalse( $forced['cache-priv'] );
			$this->assertFalse( $forced['cache-rest'] );
			$this->assertFalse( $forced['crawler'] );
		}
		$this->assertArrayNotHasKey( 'cdn-quic', LiteSpeed::forced( true ) );
	}

	/**
	 * Grundeinstellung: Cache an, Skripte unangetastet, Sperren enthalten.
	 */
	public function test_profile_is_conservative(): void {
		$profile = LiteSpeed::profile();
		$this->assertTrue( $profile['cache'] );
		$this->assertFalse( $profile['cache-mobile'] );
		$this->assertFalse( $profile['optm-js_comb'] );
		$this->assertSame( 0, $profile['optm-js_defer'] );
		$this->assertFalse( $profile['media-lazy'] );
		$this->assertSame( array( 'kontakt' ), $profile['cache-exc_qs'] );
		$this->assertFalse( $profile['cdn-quic'] );
		$this->assertFalse( $profile['cache-priv'] );
	}

	/**
	 * Sperren gehen über den offiziellen Hook an LiteSpeed.
	 */
	public function test_force_uses_conf_force_hook(): void {
		Actions\expectDone( 'litespeed_conf_force' )->times( count( LiteSpeed::forced( false ) ) );
		LiteSpeed::force();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Grundeinstellung wird nur einmal je Profilversion gespeichert.
	 */
	public function test_profile_applied_once(): void {
		add_action( 'litespeed_save_conf', '__return_null' );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn( 0 );
		Functions\expect( 'update_option' )->once()->with( LiteSpeed::PROFILE_OPTION, LiteSpeed::PROFILE_VERSION, false );
		Actions\expectDone( 'litespeed_save_conf' )->once();
		LiteSpeed::apply_profile();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Schon gespeichert: nichts tun.
	 */
	public function test_profile_skipped_when_current(): void {
		add_action( 'litespeed_save_conf', '__return_null' );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn( LiteSpeed::PROFILE_VERSION );
		Actions\expectDone( 'litespeed_save_conf' )->never();
		LiteSpeed::apply_profile();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Amazon-Seiten: Etikett und begrenzte Laufzeit.
	 */
	public function test_amazon_pages_tagged_with_short_ttl(): void {
		Actions\expectDone( 'litespeed_tag_add' )->once()->with( LiteSpeed::TAG_AMAZON );
		Actions\expectDone( 'litespeed_control_set_ttl' )->once()->with( LiteSpeed::AMAZON_TTL, \Mockery::type( 'string' ) );
		LiteSpeed::tag_amazon();
		$this->assertLessThanOrEqual( 86400, LiteSpeed::AMAZON_TTL );
	}

	/**
	 * Viele Änderungen in einem Lauf leeren das Etikett nur einmal.
	 */
	public function test_amazon_purge_once_per_request(): void {
		Actions\expectDone( 'litespeed_purge' )->once()->with( LiteSpeed::TAG_AMAZON );
		LiteSpeed::purge_amazon();
		LiteSpeed::purge_amazon();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Nur BrauchIchDoch-Einstellungen aus dem Admin leeren, keine Zähler oder Protokolle.
	 */
	public function test_option_purge_rules(): void {
		Filters\expectApplied( 'bid_litespeed_purge_option' )->andReturnFirstArg();
		$this->assertTrue( LiteSpeed::purges_on( 'bid_partners', true ) );
		$this->assertFalse( LiteSpeed::purges_on( 'bid_partners', false ) );
		$this->assertFalse( LiteSpeed::purges_on( 'blogname', true ) );
		$this->assertFalse( LiteSpeed::purges_on( 'bid_amazon_last_error', true ) );
		$this->assertFalse( LiteSpeed::purges_on( 'bid_ai_batch_lock', true ) );
		$this->assertFalse( LiteSpeed::purges_on( LiteSpeed::PROFILE_OPTION, true ) );
	}

	/**
	 * Rückmeldung des Kontaktformulars nicht zwischenspeichern.
	 */
	public function test_contact_result_not_cached(): void {
		$_GET['kontakt'] = 'ok';
		Actions\expectDone( 'litespeed_control_set_nocache' )->once();
		LiteSpeed::request_rules();
		unset( $_GET['kontakt'] );
		$this->addToAssertionCount( 1 );
	}
}
