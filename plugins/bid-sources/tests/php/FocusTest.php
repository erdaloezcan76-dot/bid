<?php
/**
 * Tests für „Ein Regal je Beitrag“.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use BrauchIchDoch\Sources\Amazon\Focus;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die Reihenfolge der Quellen.
 */
final class FocusTest extends TestCase {

	/**
	 * „Dies oder das?“ vor dem eigenen Regal, das eigene Regal vor der Kategorie.
	 */
	public function test_decide_prefers_most_specific_source(): void {
		$this->assertSame( 'duel', Focus::decide( true, true ) );
		$this->assertSame( 'duel', Focus::decide( true, false ) );
		$this->assertSame( 'own', Focus::decide( false, true ) );
		$this->assertSame( 'category', Focus::decide( false, false ) );
	}
}
