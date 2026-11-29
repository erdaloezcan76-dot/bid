<?php
/**
 * Tests für das Klicksignal.
 *
 * @package BrauchIchDoch\Affiliate\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Tests;

use Brain\Monkey;
use BrauchIchDoch\Affiliate\Clicks\Clicks;
use PHPUnit\Framework\TestCase;

/**
 * Reine Logik ohne Datenbank.
 */
final class ClicksTest extends TestCase {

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
	 * Einstellungen mit Grenzen.
	 */
	public function test_settings(): void {
		$this->assertSame( Clicks::defaults(), Clicks::settings( array() ) );
		$clean = Clicks::settings(
			array(
				'enabled'    => '',
				'daily_cap'  => 0,
				'min_clicks' => 999999,
			)
		);
		$this->assertFalse( $clean['enabled'] );
		$this->assertSame( 1, $clean['daily_cap'] );
		$this->assertSame( 10000, $clean['min_clicks'] );
	}

	/**
	 * Programme und leere Kennungen werden nicht gezählt.
	 */
	public function test_bots(): void {
		$this->assertTrue( Clicks::is_bot( '' ) );
		$this->assertTrue( Clicks::is_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1)' ) );
		$this->assertTrue( Clicks::is_bot( 'curl/8.4' ) );
		$this->assertFalse( Clicks::is_bot( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1' ) );
		$this->assertSame( 'awinscript', Clicks::partner_key( ' AWIN<script> ' ) );
	}

	/**
	 * Rangliste nur mit Datenbeleg, bei Gleichstand die kleinere ID zuerst.
	 */
	public function test_rank(): void {
		$rows = array(
			array(
				'post_id' => '7',
				'clicks'  => '3',
			),
			array(
				'post_id' => 9,
				'clicks'  => 8,
			),
			array(
				'post_id' => 7,
				'clicks'  => 5,
			),
			array(
				'post_id' => 4,
				'clicks'  => 8,
			),
			array(
				'post_id' => 2,
				'clicks'  => 4,
			),
			array(
				'post_id' => 0,
				'clicks'  => 99,
			),
		);
		$this->assertSame( array( 4, 7, 9 ), Clicks::rank( $rows, 5 ) );
		$this->assertSame( array(), Clicks::rank( $rows, 100 ) );
	}

	/**
	 * Tabelle speichert nur Tag, Inhalt, Partner, Anzahl.
	 */
	public function test_schema_has_no_personal_data(): void {
		$sql = Clicks::create_statement( 'wp_', '' );
		$this->assertStringContainsString( 'PRIMARY KEY  (day, post_id, partner)', $sql );
		$this->assertDoesNotMatchRegularExpression( '/\b(ip|agent|cookie|session|user)\b/i', $sql );
	}
}
