<?php
/**
 * Tests für die Seitendaten (Titel, Beschreibung, Canonical, Brotkrumen) mit nachgebildetem WordPress.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Catalog\Seo\Context;
use BrauchIchDoch\Catalog\Seo\Head;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'BrauchIchDoch\Catalog\PLUGIN_FILE' ) ) {
	define( 'BrauchIchDoch\Catalog\PLUGIN_FILE', dirname( __DIR__, 2 ) . '/bid-catalog.php' );
}

/**
 * Spielt Beitrag, Kategorie, Suche und Filterseite durch.
 */
final class SeoContextTest extends TestCase {

	/**
	 * Upload-Ordner für Vorschaubilder.
	 *
	 * @var string
	 */
	private string $uploads = '';

	/**
	 * Brain Monkey starten und Grundfunktionen nachbilden.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Context::reset();
		$_GET          = array();
		$this->uploads = sys_get_temp_dir() . '/bid-seo-' . getmypid();

		Functions\when( 'get_option' )->alias(
			static fn( string $name, mixed $fallback = false ): mixed => array(
				'permalink_structure' => '/%postname%/',
				'page_for_posts'      => 0,
			)[ $name ] ?? $fallback
		);
		Functions\when( 'get_bloginfo' )->alias( static fn( string $show ): string => 'name' === $show ? 'Brauch ich doch!' : 'Zeigen statt verkaufen' );
		Functions\when( 'home_url' )->justReturn( 'https://example.org/' );
		Functions\when( 'get_query_var' )->justReturn( '' );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\when( 'trailingslashit' )->alias( static fn( string $s ): string => rtrim( $s, '/' ) . '/' );
		Functions\when( 'wp_upload_dir' )->justReturn(
			array(
				'basedir' => $this->uploads,
				'baseurl' => 'https://example.org/wp-content/uploads',
				'error'   => false,
			)
		);
		Functions\when( 'wp_delete_file' )->alias( 'unlink' );
		Functions\when( 'plugins_url' )->alias( static fn( string $path ): string => 'https://example.org/wp-content/plugins/bid-catalog/' . $path );
		foreach ( array( 'is_front_page', 'is_home', 'is_singular', 'is_category', 'is_tag', 'is_tax', 'is_post_type_archive', 'is_search', 'is_404', 'is_page' ) as $conditional ) {
			Functions\when( $conditional )->justReturn( false );
		}
	}

	/**
	 * Brain Monkey beenden, Bilder aufräumen.
	 */
	protected function tearDown(): void {
		$files = glob( $this->uploads . '/bid-og/*' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Testdatei.
		}
		Monkey\tearDown();
		$_GET = array();
		parent::tearDown();
	}

	/**
	 * Beitrag: Titel mit Marke, Beschreibung aus dem Auszug, Canonical, Artikel und FAQ.
	 */
	public function test_post(): void {
		$post               = new \WP_Post();
		$post->ID           = 42;
		$post->post_title   = 'Regenjacke fürs Rad';
		$post->post_name    = 'regenjacke-fuers-rad';
		$post->post_excerpt = 'Kapuze, Schnitt, Wassersäule: was beim Pendeln im Regen wirklich zählt und was nur gut klingt.';
		$post->post_content = '<p>Text</p><h2>Häufige Fragen</h2><details><summary>Wie dicht?</summary><p>Ab 10.000 mm.</p></details>';

		Functions\when( 'is_singular' )->justReturn( true );
		Functions\when( 'get_queried_object' )->justReturn( $post );
		Functions\when( 'get_the_title' )->justReturn( 'Regenjacke f&uuml;rs Rad' );
		Functions\when( 'has_excerpt' )->justReturn( true );
		Functions\when( 'get_post_meta' )->alias( static fn( int $id, string $key ): string => 'bid_released' === $key ? '2026-12-01 09:00:00' : '' );
		Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.org/regenjacke-fuers-rad/' );
		Functions\when( 'post_password_required' )->justReturn( false );
		Functions\when( 'get_post_datetime' )->justReturn( new \DateTimeImmutable( '2026-12-01T10:00:00+01:00' ) );
		Functions\when( 'taxonomy_exists' )->justReturn( false );
		Functions\when( 'get_post_type_object' )->justReturn( null );
		Functions\when( 'has_post_thumbnail' )->justReturn( false );
		Functions\when( 'wp_get_attachment_image_src' )->justReturn( false );

		$page = Context::current();
		$this->assertSame( 'Regenjacke fürs Rad | Brauch ich doch!', $page['title'] );
		$this->assertSame( $post->post_excerpt, $page['description'] );
		$this->assertSame( 'https://example.org/regenjacke-fuers-rad/', $page['url'] );
		$this->assertFalse( $page['noindex'] );
		$this->assertTrue( $page['article'] );
		$this->assertSame( 'article', $page['og_type'] );
		$this->assertSame( array( 'Start', 'Regenjacke fürs Rad' ), array_column( $page['crumbs'], 'name' ) );
		$this->assertSame( 'Wie dicht?', $page['faq'][0]['q'] );
		$this->assertSame( '2026-12-01T10:00:00+01:00', $page['published'] );

		if ( function_exists( 'imagettftext' ) ) {
			$this->assertMatchesRegularExpression( '#^https://example.org/wp-content/uploads/bid-og/p42-[0-9a-f]{10}\.png$#', $page['image']['url'] );
			$this->assertStringContainsString( 'Regenjacke fürs Rad', $page['image']['alt'] );
		}

		ob_start();
		Head::print_head();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<meta name="description" content="Kapuze, Schnitt', $html );
		$this->assertStringContainsString( '<link rel="canonical" href="https://example.org/regenjacke-fuers-rad/" />', $html );
		$this->assertStringContainsString( '"@type":["WebPage","FAQPage"]', $html );
		$this->assertStringContainsString( '"headline":"Regenjacke fürs Rad"', $html );
		$this->assertSame( 'Regenjacke fürs Rad | Brauch ich doch!', Head::filter_title( 'alt' ) );
	}

	/**
	 * Kategorie: Canonical mit Seitenzahl, Beschreibung aus dem Text oben, noindex per Schalter.
	 */
	public function test_term_paged_and_noindex(): void {
		$term              = new \WP_Term();
		$term->term_id     = 7;
		$term->name        = 'Kleider &amp; Röcke';
		$term->taxonomy    = 'bid_category';
		$term->description = '<p>Vom Alltagskleid bis zum Rock fürs Büro: Schnitt, Stoff und Länge, und was im Alltag bequem bleibt.</p>';

		Functions\when( 'is_tax' )->justReturn( true );
		Functions\when( 'get_queried_object' )->justReturn( $term );
		Functions\when( 'get_query_var' )->alias( static fn( string $key ): mixed => 'paged' === $key ? 2 : '' );
		Functions\when( 'get_term_meta' )->alias( static fn( int $id, string $key ): string => 'bid_noindex' === $key ? '1' : '' );
		Functions\when( 'get_term_link' )->justReturn( 'https://example.org/kategorie/kleider/' );
		Functions\when( 'get_posts' )->justReturn( array() );
		Functions\when( 'wp_cache_get' )->justReturn( array() );
		Functions\when( 'get_ancestors' )->justReturn( array() );
		Functions\when( 'get_taxonomy' )->justReturn( false );

		$page = Context::current();
		$this->assertSame( 'Kleider & Röcke – Seite 2 | Brauch ich doch!', $page['title'] );
		$this->assertStringStartsWith( 'Seite 2: Vom Alltagskleid', $page['description'] );
		$this->assertTrue( $page['noindex'] );
		$this->assertSame( '', $page['url'] );
		$this->assertSame( 'CollectionPage', $page['type'] );
		$robots = Head::filter_robots( array( 'max-image-preview' => 'large' ) );
		$this->assertTrue( $robots['noindex'] );
		$this->assertTrue( $robots['follow'] );
	}

	/**
	 * Suche und Filterseiten tragen noindex und keinen Canonical.
	 */
	public function test_search_and_filters(): void {
		Functions\when( 'is_search' )->justReturn( true );
		Functions\when( 'get_search_query' )->justReturn( 'Regen &amp; Wind' );
		$page = Context::current();
		$this->assertSame( 'Suche nach „Regen & Wind“ | Brauch ich doch!', $page['title'] );
		$this->assertTrue( $page['noindex'] );
		$this->assertSame( '', $page['url'] );

		Context::reset();
		Functions\when( 'is_search' )->justReturn( false );
		Functions\when( 'is_front_page' )->justReturn( true );
		$_GET['bidf_farbe'] = 'rot';
		$page               = Context::current();
		$this->assertTrue( $page['noindex'] );
		$this->assertSame( 'Brauch ich doch! – Zeigen statt verkaufen', $page['title'] );
	}
}
