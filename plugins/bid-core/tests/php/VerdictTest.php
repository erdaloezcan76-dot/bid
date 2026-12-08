<?php
/**
 * Tests für den Fazit-Stempel eines Beitrags.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use BrauchIchDoch\Core\Content\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Bereinigung und Vorgabe je Format.
 */
final class VerdictTest extends TestCase {

	/**
	 * Nur bekannte Werte bleiben, alles andere wird leer.
	 */
	public function test_clean_keeps_known_values(): void {
		$this->assertSame( 'doch', Verdict::clean( ' Doch ' ) );
		$this->assertSame( 'kommt-drauf-an', Verdict::clean( 'kommt-drauf-an' ) );
		$this->assertSame( Verdict::NONE, Verdict::clean( 'keiner' ) );
		$this->assertSame( '', Verdict::clean( 'bestseller' ) );
		$this->assertSame( '', Verdict::clean( array( 'doch' ) ) );
	}

	/**
	 * Ohne eigene Wahl gilt die Vorgabe des Formats, sonst kein Stempel.
	 */
	public function test_resolve_uses_format_default(): void {
		$this->assertSame( 'doch', Verdict::resolve( '', 'brauch-ich-doch' ) );
		$this->assertSame( 'nicht', Verdict::resolve( '', 'brauch-ich-wirklich-nicht' ) );
		$this->assertSame( 'kommt-drauf-an', Verdict::resolve( '', 'dies-oder-das' ) );
		$this->assertSame( 'kommt-drauf-an', Verdict::resolve( '', 'teuer-oder-guenstig' ) );
		$this->assertSame( '', Verdict::resolve( '', 'kennst-du-das-schon' ) );
		$this->assertSame( '', Verdict::resolve( '', '' ) );
	}

	/**
	 * Die Redaktion kann die Vorgabe ändern oder den Stempel abschalten.
	 */
	public function test_resolve_respects_choice(): void {
		$this->assertSame( 'doch', Verdict::resolve( 'doch', 'dies-oder-das' ) );
		$this->assertSame( 'nicht', Verdict::resolve( 'nicht', 'kennst-du-das-schon' ) );
		$this->assertSame( '', Verdict::resolve( Verdict::NONE, 'brauch-ich-doch' ) );
		$this->assertSame( 'kommt-drauf-an', Verdict::resolve( 'unsinn', 'dies-oder-das' ) );
	}
}
