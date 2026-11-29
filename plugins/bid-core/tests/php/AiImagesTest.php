<?php
/**
 * Tests für KI-Bilder (Kennzeichnung, Budget, Prompt).
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\AiImages\Display;
use BrauchIchDoch\Core\AiImages\Generator;
use BrauchIchDoch\Core\AiImages\Images;
use BrauchIchDoch\Core\AiImages\Xmp;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die reinen Funktionen des Moduls KI-Bilder.
 */
final class AiImagesTest extends TestCase {

	/**
	 * Gespeicherte Optionen im Test.
	 *
	 * @var array<string, mixed>
	 */
	private array $options = array();

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $text ): string => trim( strip_tags( $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Ersatz für WordPress im Test.
		Functions\when( 'get_option' )->alias( fn( string $name, mixed $fallback = false ): mixed => $this->options[ $name ] ?? $fallback );
		Functions\when( 'update_option' )->alias(
			function ( string $name, mixed $value ): bool {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'get_post_meta' )->justReturn( '' );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Kleines WebP mit GD erzeugen.
	 *
	 * @param int $quality Qualität; 100 erzeugt bei GD ein verlustfreies Bild (VP8L).
	 */
	private function webp( int $quality = 80 ): string {
		$image = imagecreatetruecolor( 64, 48 );
		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, 255, 212, 0 ) );
		ob_start();
		imagewebp( $image, null, $quality );
		return (string) ob_get_clean();
	}

	/**
	 * Die IPTC-Kennzeichnung wird ergänzt, das Bild bleibt lesbar, doppeltes Markieren ändert nichts.
	 */
	public function test_xmp_marks_webp_once(): void {
		foreach ( array( 80, 100 ) as $quality ) {
			$data   = $this->webp( $quality );
			$marked = Xmp::add( $data );
			$this->assertNotSame( $data, $marked );
			$this->assertTrue( Xmp::has_chunk( $marked, 'XMP ' ) );
			$this->assertStringContainsString( 'trainedAlgorithmicMedia', $marked );
			$this->assertSame( $marked, Xmp::add( $marked ) );
			$image = imagecreatefromstring( $marked );
			$this->assertNotFalse( $image );
			$this->assertSame( 64, imagesx( $image ) );
		}
		$this->assertSame( 'kein Bild', Xmp::add( 'kein Bild' ) );
	}

	/**
	 * Der Prompt beschreibt ein Stimmungsbild ohne Text, Marken und Gesichter.
	 */
	public function test_prompt(): void {
		$prompt = Generator::prompt( "wool socks\n on <b>wooden</b> floor", 'right' );
		$this->assertStringContainsString( 'Subject: wool socks on wooden floor.', $prompt );
		$this->assertStringContainsString( 'right third', $prompt );
		$this->assertStringContainsString( '#FFD400', $prompt );
		$this->assertStringContainsString( 'not a product photo', $prompt );
		$this->assertStringContainsString( 'No text', $prompt );
		$this->assertStringContainsString( 'no brand names', $prompt );
		$this->assertStringContainsString( 'no recognizable human faces', $prompt );
		$this->assertStringContainsString( 'left third', Generator::prompt( 'x', 'oben' ) );
	}

	/**
	 * Kosten und Budgetsperre: Standard 10 € im Monat, mittlere Qualität als Standard.
	 */
	public function test_budget(): void {
		$this->assertNull( Generator::key() );
		$this->assertSame( 'medium', Generator::sanitize_quality( 'ultra' ) );
		$this->assertSame( 5, Generator::cost( 1, 'medium' ) );
		$this->assertSame( 20, Generator::cost( 1, 'high' ) );
		$this->assertSame( 1000, Generator::budget_cent() );
		$this->assertSame( 0, Generator::spent_cent() );
		Generator::add_spent( 990 );
		$this->assertSame( 990, Generator::spent_cent() );
		$this->assertTrue( Generator::within_budget( 2, 'medium' ) );
		$this->assertFalse( Generator::within_budget( 3, 'medium' ) );
		$this->assertFalse( Generator::within_budget( 1, 'high' ) );
		$this->options[ Generator::OPTION_SPENT ] = array(
			'monat' => '2000-01',
			'cent'  => 5000,
		);
		$this->assertSame( 0, Generator::spent_cent() );
	}

	/**
	 * PNG wird in WebP umgewandelt, WebP bleibt.
	 */
	public function test_to_webp(): void {
		$image = imagecreatetruecolor( 20, 10 );
		ob_start();
		imagepng( $image );
		$webp = Generator::to_webp( (string) ob_get_clean() );
		$this->assertSame( 'WEBP', substr( $webp, 8, 4 ) );
		$this->assertSame( $webp, Generator::to_webp( $webp ) );
	}

	/**
	 * Motive werden auf eine Zeile ohne HTML gekürzt; Nicht-KI-Bilder bleiben ohne Hinweis.
	 */
	public function test_motif_and_badge(): void {
		$this->assertSame( 'a b', Images::clean_motif( "a\n <i>b</i>" ) );
		$this->assertSame( '', Images::clean_motif( array( 'x' ) ) );
		$this->assertSame( 400, mb_strlen( Images::clean_motif( str_repeat( 'x', 500 ) ) ) );
		$this->assertFalse( Images::is_ai( 5 ) );
		$this->assertSame( '<img />', Display::filter_thumbnail( '<img />', 3, 5 ) );
		$this->assertStringContainsString( 'bid-ki__badge', Display::wrap( '<img />' ) );
	}
}
