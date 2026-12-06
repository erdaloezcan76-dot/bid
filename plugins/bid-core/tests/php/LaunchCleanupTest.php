<?php
/**
 * Tests für die einmaligen Aufräumarbeiten nach dem Livegang.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use BrauchIchDoch\Core\Content\LaunchCleanup;
use PHPUnit\Framework\TestCase;

/**
 * Prüft, dass nur der unveränderte Platzhalter ersetzt wird.
 */
final class LaunchCleanupTest extends TestCase {

	/**
	 * Der Platzhalter aus pages.json wird durch den Redaktionstext ersetzt.
	 */
	public function test_placeholder_is_replaced(): void {
		$content = "<h2>Wer hier schreibt</h2>\n\n" . LaunchCleanup::PLACEHOLDER;
		$result  = LaunchCleanup::replace_placeholder( str_replace( "\n", "\r\n", $content ) );
		$this->assertStringNotContainsString( 'PLATZHALTER', $result );
		$this->assertStringContainsString( 'Brauch ich doch! Redaktion', $result );
	}

	/**
	 * Von Hand geänderte Inhalte bleiben unangetastet.
	 */
	public function test_edited_content_stays(): void {
		$content = '<p>Hier schreibt E selbst.</p>';
		$this->assertSame( $content, LaunchCleanup::replace_placeholder( $content ) );
	}

	/**
	 * Vorlage und Code nutzen denselben Text, und er hält die Textregeln ein.
	 */
	public function test_pages_json_matches(): void {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/pages.json' ), true );
		$page = array_values( array_filter( $data['pages'], static fn( array $p ): bool => 'so-arbeiten-wir' === $p['slug'] ) )[0];
		$this->assertStringContainsString( LaunchCleanup::WHO, $page['content'] );
		$this->assertStringNotContainsString( 'PLATZHALTER', $page['content'] );
		$this->assertDoesNotMatchRegularExpression( '/getestet|empfehl|Testsieger/i', LaunchCleanup::WHO );
	}
}
