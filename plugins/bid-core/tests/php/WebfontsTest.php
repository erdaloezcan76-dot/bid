<?php
/**
 * Tests für die Webfont-Sperre.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Privacy\Webfonts;
use PHPUnit\Framework\TestCase;

/**
 * Webfonts.
 */
final class WebfontsTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Erkennt Schriftdienste, aber nicht die eigene Domain.
	 */
	public function test_is_font_url(): void {
		$this->assertTrue( Webfonts::is_font_url( 'https://fonts.googleapis.com/css2?family=Roboto' ) );
		$this->assertTrue( Webfonts::is_font_url( '//fonts.gstatic.com/s/roboto/v1/x.woff2' ) );
		$this->assertTrue( Webfonts::is_font_url( 'https://FONTS.BUNNY.NET/css' ) );
		$this->assertFalse( Webfonts::is_font_url( 'https://brauchichdoch.de/wp-content/themes/brauchichdoch/style.css' ) );
		$this->assertFalse( Webfonts::is_font_url( 'https://evilfonts.googleapis.com.example.de/x.css' ) );
		$this->assertFalse( Webfonts::is_font_url( '' ) );
	}

	/**
	 * Stylesheets von Schriftdiensten werden nicht geladen.
	 */
	public function test_filter_style_src(): void {
		$this->assertFalse( Webfonts::filter_style_src( 'https://fonts.googleapis.com/css?family=Open+Sans' ) );
		$this->assertSame( '/wp-includes/css/dist/block-library/style.min.css', Webfonts::filter_style_src( '/wp-includes/css/dist/block-library/style.min.css' ) );
		$this->assertFalse( Webfonts::filter_style_src( false ) );
	}

	/**
	 * Ressourcen-Hinweise zu Schriftdiensten entfallen.
	 */
	public function test_filter_resource_hints(): void {
		$hints = array(
			'https://fonts.gstatic.com',
			array(
				'href'        => 'https://fonts.googleapis.com',
				'crossorigin' => 'anonymous',
			),
			'https://brauchichdoch.de',
		);
		$this->assertSame( array( 'https://brauchichdoch.de' ), Webfonts::filter_resource_hints( $hints ) );
	}

	/**
	 * Schriftbibliothek im Editor aus.
	 */
	public function test_editor_settings(): void {
		$this->assertSame( array( 'fontLibraryEnabled' => false ), Webfonts::editor_settings( array( 'fontLibraryEnabled' => true ) ) );
	}

	/**
	 * Hooks hängen, Filter schaltet ab.
	 */
	public function test_register(): void {
		Webfonts::register();
		$this->assertNotFalse( has_filter( 'style_loader_src', array( Webfonts::class, 'filter_style_src' ) ) );
		$this->assertNotFalse( has_filter( 'block_editor_settings_all', array( Webfonts::class, 'editor_settings' ) ) );
	}

	/**
	 * Der Filter schaltet die Sperre ab.
	 */
	public function test_can_be_disabled(): void {
		Monkey\Filters\expectApplied( 'bid_no_webfonts' )->once()->andReturn( false );
		Webfonts::register();
		$this->assertFalse( has_filter( 'style_loader_src', array( Webfonts::class, 'filter_style_src' ) ) );
	}

	/**
	 * Das Theme liefert keine Schriftdateien und keine fontFace-Angaben aus.
	 */
	public function test_theme_has_no_webfonts(): void {
		$theme = dirname( __DIR__, 4 ) . '/theme/brauchichdoch';
		$this->assertDirectoryDoesNotExist( $theme . '/assets/fonts' );
		$json = (string) file_get_contents( $theme . '/theme.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei im Test.
		$this->assertStringNotContainsString( 'fontFace', $json );
		$this->assertStringNotContainsString( '.woff', $json );
		$this->assertStringContainsString( '-apple-system', $json );
		$this->assertStringContainsString( 'Roboto', $json );
	}
}
