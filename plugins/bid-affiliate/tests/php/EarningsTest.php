<?php
/**
 * Tests für die Einnahmen-Übersicht.
 *
 * @package BrauchIchDoch\Affiliate\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Affiliate\Earnings\Earnings;
use PHPUnit\Framework\TestCase;

/**
 * Reine Logik ohne Datenbank.
 */
final class EarningsTest extends TestCase {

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
	 * Beträge aus deutscher und englischer Schreibweise.
	 */
	public function test_cents(): void {
		$this->assertSame( 1234, Earnings::cents( '12,34' ) );
		$this->assertSame( 1234, Earnings::cents( '12.34 €' ) );
		$this->assertSame( 123450, Earnings::cents( '1.234,50' ) );
		$this->assertSame( 500, Earnings::cents( '5' ) );
		$this->assertSame( -250, Earnings::cents( '-2,5' ) );
		$this->assertNull( Earnings::cents( 'zwölf' ) );
		$this->assertNull( Earnings::cents( '1,234,5' ) );
	}

	/**
	 * Zeilen: Pflichtangaben, Amazon nie je Artikel.
	 */
	public function test_row(): void {
		$base = array(
			'partner'          => 'Amazon',
			'day'              => '2026-11-01',
			'status'           => 'confirmed',
			'commission_cents' => 990,
			'post_id'          => 42,
			'world'            => 'Mode',
		);
		$row  = Earnings::row( $base );
		$this->assertNotNull( $row );
		$this->assertSame( 'amazon', $row['partner'] );
		$this->assertSame( 0, $row['post_id'] );
		$this->assertSame( 'mode', $row['world'] );
		$this->assertNull( Earnings::row( array( 'status' => 'geschätzt' ) + $base ) );
		$this->assertNull( Earnings::row( array( 'commission_cents' => null ) + $base ) );
		$this->assertNull( Earnings::row( array( 'day' => '1.11.2026' ) + $base ) );
		$awin = Earnings::row( array( 'partner' => 'awin' ) + $base );
		$this->assertNotNull( $awin );
		$this->assertSame( 42, $awin['post_id'] );
	}

	/**
	 * Awin-Buchungen: Status zuordnen, unbekannte verwerfen.
	 */
	public function test_from_awin(): void {
		$transaction = array(
			'id'               => 987654,
			'commissionStatus' => 'approved',
			'commissionAmount' => array(
				'amount'   => 3.21,
				'currency' => 'EUR',
			),
			'transactionDate'  => '2026-11-20T14:03:00',
		);
		$row         = Earnings::from_awin( $transaction, 'awin' );
		$this->assertNotNull( $row );
		$this->assertSame( 'confirmed', $row['status'] );
		$this->assertSame( 321, $row['commission_cents'] );
		$this->assertSame( 'awin:987654', $row['source_ref'] );
		$this->assertSame( '2026-11-20', $row['day'] );
		$this->assertSame( 'declined', Earnings::from_awin( array( 'commissionStatus' => 'deleted' ) + $transaction, 'awin' )['status'] ?? '' );
		$this->assertNull( Earnings::from_awin( array( 'commissionStatus' => 'irgendwas' ) + $transaction, 'awin' ) );
	}

	/**
	 * Summen getrennt nach Status und Währung.
	 */
	public function test_summarize(): void {
		$rows       = array(
			array(
				'partner'          => 'awin',
				'day'              => '2026-11-03',
				'status'           => 'confirmed',
				'commission_cents' => 100,
				'currency'         => 'EUR',
				'world'            => 'mode',
			),
			array(
				'partner'          => 'awin',
				'day'              => '2026-11-09',
				'status'           => 'pending',
				'commission_cents' => 50,
				'currency'         => 'EUR',
				'world'            => '',
			),
			array(
				'partner'          => 'amazon',
				'day'              => '2026-10-01',
				'status'           => 'confirmed',
				'commission_cents' => 70,
				'currency'         => 'EUR',
				'world'            => 'mode',
			),
		);
		$by_partner = Earnings::summarize( $rows, 'partner' );
		$this->assertSame( 100, $by_partner['awin|EUR']['confirmed'] );
		$this->assertSame( 50, $by_partner['awin|EUR']['pending'] );
		$this->assertSame( 0, $by_partner['awin|EUR']['declined'] );
		$by_world = Earnings::summarize( $rows, 'world' );
		$this->assertSame( 170, $by_world['mode|EUR']['confirmed'] );
		$this->assertSame( 50, $by_world['-|EUR']['pending'] );
		$this->assertSame( array( '2026-10|EUR', '2026-11|EUR' ), array_keys( Earnings::summarize( $rows, 'month' ) ) );
		$this->assertSame( '1.234,50 €', Earnings::money( 123450, 'EUR' ) );
	}
}
