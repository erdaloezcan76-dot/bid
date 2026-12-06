<?php
/**
 * Tests für die Sortierung der Amazon-Karten nach eigenen Klicks (ADR-0014).
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use BrauchIchDoch\Sources\Amazon\Popular;
use PHPUnit\Framework\TestCase;

/**
 * Schlüssel, Umstellen nach Rangfolge, Filter.
 */
final class PopularTest extends TestCase {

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
	 * Schlüssel nur für gültige ASINs.
	 */
	public function test_key(): void {
		$this->assertSame( 'aB0ABCDEF12', Popular::key( array( 'asin' => 'b0abcdef12' ) ) );
		$this->assertSame( '', Popular::key( array( 'asin' => 'B0ABC' ) ) );
		$this->assertSame( '', Popular::key( array() ) );
	}

	/**
	 * Ohne Filter (bid-affiliate fehlt) bleibt alles, wie es ist; mit Filter gilt dessen Reihenfolge.
	 */
	public function test_rows_follow_filter(): void {
		$rows = array(
			array( 'asin' => 'B00000000A' ),
			array( 'asin' => 'B00000000B' ),
			array( 'asin' => 'kaputt' ),
			array( 'asin' => 'B00000000C' ),
		);
		$this->assertSame( $rows, Popular::rows( $rows, 'shelves' ) );

		Monkey\Filters\expectApplied( 'bid_popularity_order' )
			->once()
			->with( array( 'aB00000000A', 'aB00000000B', 'aB00000000C' ), 'shelves' )
			->andReturn( array( 'aB00000000C', 'aB00000000A' ) );
		$sorted = Popular::rows( $rows, 'shelves' );
		$this->assertSame( array( 'B00000000C', 'B00000000A', 'B00000000B', 'kaputt' ), array_column( $sorted, 'asin' ) );
	}

	/**
	 * Mehrere Listen: eine Abfrage, jede Liste behält ihre Einträge.
	 */
	public function test_lists(): void {
		$lists = array(
			array(
				'name'  => 'Mode',
				'label' => '',
				'rows'  => array( array( 'asin' => 'B00000000A' ), array( 'asin' => 'B00000000B' ) ),
			),
			array(
				'name'  => 'Beauty',
				'label' => '',
				'rows'  => array( array( 'asin' => 'B00000000C' ), array( 'asin' => 'B00000000D' ) ),
			),
		);
		Monkey\Filters\expectApplied( 'bid_popularity_order' )->once()->andReturn( array( 'aB00000000D', 'aB00000000B' ) );
		$sorted = Popular::lists( $lists, 'products' );
		$this->assertSame( array( 'B00000000B', 'B00000000A' ), array_column( $sorted[0]['rows'], 'asin' ) );
		$this->assertSame( array( 'B00000000D', 'B00000000C' ), array_column( $sorted[1]['rows'], 'asin' ) );
	}
}
