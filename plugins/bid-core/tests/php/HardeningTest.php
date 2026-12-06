<?php
/**
 * Tests für die Datenschutz-Härtungen.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use BrauchIchDoch\Core\Privacy\Hardening;
use PHPUnit\Framework\TestCase;

/**
 * Prüft das Abschalten der Emojis.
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
	}
}
