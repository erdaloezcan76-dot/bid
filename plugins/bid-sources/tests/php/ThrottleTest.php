<?php
/**
 * Tests für die Drossel der Amazon-Anfragen.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use BrauchIchDoch\Sources\Amazon\Shelf;
use BrauchIchDoch\Sources\Amazon\Throttle;
use PHPUnit\Framework\TestCase;

/**
 * Fenster, Pausen und fällige Regale.
 */
final class ThrottleTest extends TestCase {

	/**
	 * Neues Fenster nach zehn Minuten, sonst wird weitergezählt.
	 */
	public function test_state(): void {
		$now = 1_800_000_000;
		$this->assertSame(
			array(
				'start' => $now - 100,
				'count' => 7,
			),
			Throttle::state(
				array(
					'start' => $now - 100,
					'count' => 7,
				),
				$now
			)
		);
		$expired = array(
			'start' => $now - Throttle::WINDOW,
			'count' => 20,
		);
		$this->assertSame( 0, Throttle::state( $expired, $now )['count'] );
		$this->assertSame( 0, Throttle::state( null, $now )['count'] );
	}

	/**
	 * Pausen wachsen bei wiederholter Drosselung und bleiben bei 180 Minuten.
	 */
	public function test_backoff(): void {
		$this->assertSame( 5, Throttle::backoff_minutes( 1 ) );
		$this->assertSame( 15, Throttle::backoff_minutes( 2 ) );
		$this->assertSame( 60, Throttle::backoff_minutes( 3 ) );
		$this->assertSame( 180, Throttle::backoff_minutes( 9 ) );
		$this->assertSame( 5, Throttle::backoff_minutes( 0 ) );
	}

	/**
	 * Nur fällige Regale, nie gefüllte zuerst, dann die ältesten, höchstens so viele wie erlaubt.
	 */
	public function test_due(): void {
		$now    = 1_800_000_000;
		$stamps = array(
			11 => gmdate( 'c', $now - 3600 ),
			12 => '',
			13 => gmdate( 'c', $now - 900000 ),
			14 => gmdate( 'c', $now - 700000 ),
		);
		$this->assertSame( array( 12, 13 ), Shelf::due( $stamps, $now, Shelf::POST_MAX_AGE, 2 ) );
		$this->assertSame( array( 12, 13, 14 ), Shelf::due( $stamps, $now, Shelf::POST_MAX_AGE, 10 ) );
	}
}
