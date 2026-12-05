<?php
/**
 * Tests für das Freischalten eines Partners in allen Welten.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use BrauchIchDoch\Catalog\Admin\WorldPartnersBulk;
use PHPUnit\Framework\TestCase;

/**
 * Prüft das Zusammenführen der Partnerliste.
 */
final class WorldPartnersBulkTest extends TestCase {

	/**
	 * Der Partner kommt dazu, vorhandene bleiben, keine Doppelten, kaputte Werte fallen weg.
	 */
	public function test_with_partner(): void {
		$this->assertSame( array( 'amazon' ), WorldPartnersBulk::with_partner( '', 'amazon' ) );
		$this->assertSame( array( 'awin', 'amazon' ), WorldPartnersBulk::with_partner( array( 'awin' ), 'amazon' ) );
		$this->assertSame( array( 'amazon', 'awin' ), WorldPartnersBulk::with_partner( array( 'amazon', 'awin', '' ), 'amazon' ) );
	}

	/**
	 * Abschalten entfernt nur den Partner, auch doppelte Einträge, und räumt kaputte Werte weg.
	 */
	public function test_without_partner(): void {
		$this->assertSame( array(), WorldPartnersBulk::without_partner( '', 'amazon' ) );
		$this->assertSame( array( 'awin' ), WorldPartnersBulk::without_partner( array( 'amazon', 'awin', 'amazon', '' ), 'amazon' ) );
		$this->assertSame( array( 'awin' ), WorldPartnersBulk::without_partner( array( 'awin' ), 'amazon' ) );
	}
}
