<?php
/**
 * Tests für den Kernsatz eines Beitrags.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Content\Kernsatz;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Bereinigung, ersten Satz und Rückfall auf den Auszug.
 */
final class KernsatzTest extends TestCase {

	/**
	 * Gepflegte Kernsätze im Test.
	 *
	 * @var array<int, string>
	 */
	private array $meta = array();

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $s ): string => trim( strip_tags( $s ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Ersatz für WordPress im Test.
		Functions\when( 'get_post_meta' )->alias( fn( int $id ): string => $this->meta[ $id ] ?? '' );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Bereinigung entfernt Tags und doppelte Leerzeichen.
	 */
	public function test_clean_strips_tags_and_spaces(): void {
		$this->assertSame( 'Ein gutes Paar statt fünf.', Kernsatz::clean( "  <b>Ein gutes</b>\n Paar   statt fünf. " ) );
		$this->assertSame( '', Kernsatz::clean( array( 'x' ) ) );
		$this->assertSame( Kernsatz::MAX, mb_strlen( Kernsatz::clean( str_repeat( 'ä', 300 ) ) ) );
	}

	/**
	 * Erster Satz eines Auszugs.
	 */
	public function test_first_sentence(): void {
		$this->assertSame( 'Warme Füße sind kein Luxus.', Kernsatz::first_sentence( 'Warme Füße sind kein Luxus. Oft reicht ein Paar.' ) );
		$this->assertSame( 'Lohnt sich das?', Kernsatz::first_sentence( 'Lohnt sich das? Wir schauen nach.' ) );
		$this->assertSame( 'Ohne Punkt', Kernsatz::first_sentence( 'Ohne Punkt' ) );
		$this->assertSame( '', Kernsatz::first_sentence( '' ) );
	}

	/**
	 * Zu lange Sätze werden am Wortende gekürzt.
	 */
	public function test_long_sentence_is_cut_at_word(): void {
		$text = Kernsatz::first_sentence( str_repeat( 'Wort ', 40 ) . 'Ende.' );
		$this->assertLessThanOrEqual( Kernsatz::MAX, mb_strlen( $text ) );
		$this->assertStringEndsWith( 'Wort…', $text );
	}

	/**
	 * Ein gepflegter Kernsatz geht dem Auszug vor.
	 */
	public function test_own_kernsatz_wins_over_excerpt(): void {
		$this->meta[7] = 'Ein gutes Paar statt fünf mittelmäßige.';
		$this->assertSame( 'Ein gutes Paar statt fünf mittelmäßige.', Kernsatz::for_post( 7, 'Anderer Satz. Noch einer.' ) );
		$this->assertSame( 'Anderer Satz.', Kernsatz::for_post( 8, 'Anderer Satz. Noch einer.' ) );
	}
}
