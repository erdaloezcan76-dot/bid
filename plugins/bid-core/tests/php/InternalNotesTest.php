<?php
/**
 * Tests für das Ausblenden interner Notizen.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use BrauchIchDoch\Core\Content\InternalNotes;
use PHPUnit\Framework\TestCase;

/**
 * Notizen wie [OFFEN: …] erscheinen nie auf der Website.
 */
final class InternalNotesTest extends TestCase {

	/**
	 * Absatz nur mit Notiz verschwindet, Notiz im Satz wird herausgenommen, Kurzcodes bleiben.
	 */
	public function test_strip(): void {
		$html = '<p>Bilder mit „KI“ sind gekennzeichnet.</p>' . "\n"
			. '<p>[OFFEN: Abhängig von der Rechtsform gegebenenfalls weitere gesetzliche Pflichtangaben ergänzen. Ausschließliche Erreichbarkeit per E-Mail rechtlich prüfen.]</p>' . "\n"
			. '<p>Stand: Dezember 2026 [PLATZHALTER: Datum]</p><ul><li>[ANNAHME: x]</li><li>Echt</li></ul>';
		$out  = InternalNotes::strip( $html );
		$this->assertStringNotContainsString( 'OFFEN', $out );
		$this->assertStringNotContainsString( 'PLATZHALTER', $out );
		$this->assertStringNotContainsString( 'ANNAHME', $out );
		$this->assertStringNotContainsString( '<p></p>', $out );
		$this->assertStringNotContainsString( '<li></li>', $out );
		$this->assertStringContainsString( '<p>Bilder mit „KI“ sind gekennzeichnet.</p>', $out );
		$this->assertStringContainsString( 'Stand: Dezember 2026', $out );
		$this->assertStringContainsString( '<li>Echt</li>', $out );

		$plain = '<p>Text mit [bid_kontakt feld="email"] und [Klammer].</p>';
		$this->assertSame( $plain, InternalNotes::strip( $plain ) );
	}

	/**
	 * Beim Import landen Notizen in der Liste offener Punkte, der Block verschwindet ganz.
	 */
	public function test_extract(): void {
		$html = "<!-- wp:paragraph -->\n<p>Hallo</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>[OFFEN: Rechtsform prüfen.]</p>\n<!-- /wp:paragraph -->";
		$out  = InternalNotes::extract( $html );
		$this->assertSame( array( 'OFFEN: Rechtsform prüfen.' ), $out['notes'] );
		$this->assertSame( "<!-- wp:paragraph -->\n<p>Hallo</p>\n<!-- /wp:paragraph -->", $out['content'] );
	}
}
