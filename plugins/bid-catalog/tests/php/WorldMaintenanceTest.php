<?php
/**
 * Tests für das Aufräumen der Weltdaten.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use BrauchIchDoch\Catalog\Admin\WorldMaintenance;
use PHPUnit\Framework\TestCase;

/**
 * Prüft, wann eine Welt einen neuen Autor bekommt.
 */
final class WorldMaintenanceTest extends TestCase {

	/**
	 * Ohne Autor oder mit gelöschtem Nutzer ja, mit vorhandenem Nutzer nein.
	 */
	public function test_needs_author(): void {
		$this->assertTrue( WorldMaintenance::needs_author( 0, false ) );
		$this->assertTrue( WorldMaintenance::needs_author( 7, false ) );
		$this->assertFalse( WorldMaintenance::needs_author( 1, true ) );
	}
}
