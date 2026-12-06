<?php
/**
 * Tests für Titel, Beschreibungen, FAQ, Schema.org und Vorschaubilder.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Catalog\Seo\Context;
use BrauchIchDoch\Catalog\Seo\Faq;
use BrauchIchDoch\Catalog\Seo\Head;
use BrauchIchDoch\Catalog\Seo\OgImage;
use BrauchIchDoch\Catalog\Seo\Schema;
use BrauchIchDoch\Catalog\Seo\Settings;
use BrauchIchDoch\Catalog\Seo\Text;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die reinen Funktionen des SEO-Moduls.
 */
final class SeoTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Reiner Text ohne Entities, Blöcke und Kurzcodes.
	 */
	public function test_plain(): void {
		$this->assertSame( 'Kleider & Röcke „cool“', Text::plain( 'Kleider &amp; R&ouml;cke &bdquo;cool&ldquo;' ) );
		$this->assertSame( 'Eins Zwei', Text::plain( "<!-- wp:paragraph --><p>Eins</p><!-- /wp:paragraph -->\n[bid_regal id=\"3\"]<p>Zwei</p>" ) );
	}

	/**
	 * Kürzen an der Wortgrenze, höchstens 155 Zeichen.
	 */
	public function test_shorten_and_description(): void {
		$long  = str_repeat( 'Regenjacke fürs Rad ', 20 );
		$short = Text::shorten( $long, Text::DESCRIPTION_MAX );
		$this->assertLessThanOrEqual( Text::DESCRIPTION_MAX, mb_strlen( $short ) );
		$this->assertStringEndsWith( '…', $short );
		$this->assertSame( 'kurz', Text::shorten( 'kurz', 10 ) );

		$this->assertSame( 'Erster Satz. Zweiter Satz, damit es reicht und die Beschreibung nicht zu kurz ausfällt.', Text::description( array( '', 'Erster Satz.', 'Erster Satz.', 'Zweiter Satz, damit es reicht und die Beschreibung nicht zu kurz ausfällt.', 'Dritter.' ) ) );
	}

	/**
	 * Marke nur, wenn es in 60 Zeichen passt; kein doppelter Markenname.
	 */
	public function test_title(): void {
		$this->assertSame( 'Regenjacken | Brauch ich doch!', Text::title( 'Regenjacken', 'Brauch ich doch!' ) );
		$long = 'Regenjacke fürs Rad: Worauf es bei Kapuze und Schnitt ankommt';
		$this->assertSame( $long, Text::title( $long, 'Brauch ich doch!' ) );
		$this->assertSame( 'Brauch ich doch! erklärt', Text::title( 'Brauch ich doch! erklärt', 'Brauch ich doch!' ) );
		$this->assertSame( 'Kleider & Röcke – Mode', Text::title( 'Kleider &amp; Röcke – Mode', '' ) );
		$this->assertSame( 'gut', Text::rating( str_repeat( 'a', 50 ), 30, 60 ) );
		$this->assertSame( 'lang', Text::rating( str_repeat( 'a', 61 ), 30, 60 ) );
	}

	/**
	 * FAQ aus Details-Blöcken und als Rückfall aus Überschriften.
	 */
	public function test_faq(): void {
		$details = '<!-- wp:heading --><h2>Häufige Fragen</h2><!-- /wp:heading --><!-- wp:details --><details class="wp-block-details"><summary>Ist Merino &amp; Wolle warm?</summary><!-- wp:paragraph --><p>Ja, auch <strong>feucht</strong>.</p><!-- /wp:paragraph --></details><!-- /wp:details --><details><summary>Leer?</summary></details>';
		$this->assertSame(
			array(
				array(
					'q' => 'Ist Merino & Wolle warm?',
					'a' => 'Ja, auch feucht.',
				),
			),
			Faq::extract( $details )
		);

		$headings = '<h2>Worauf achten?</h2><h3>Kein FAQ?</h3><p>x</p><h2>Häufige Fragen</h2><h3>Wie lange hält das?</h3><p>Meist Jahre.</p><p>Mit Pflege länger.</p><h3>Kein Fragesatz</h3><p>y</p><h2>Fazit</h2><h3>Noch was?</h3><p>z</p>';
		$this->assertSame(
			array(
				array(
					'q' => 'Wie lange hält das?',
					'a' => 'Meist Jahre. Mit Pflege länger.',
				),
			),
			Faq::extract( $headings )
		);
		$this->assertSame( array(), Faq::extract( '<p>Nur Text</p>' ) );
	}

	/**
	 * Graph mit Organisation, Website, Seite, Brotkrumen, Artikel und FAQ; keine Produkte, keine Preise.
	 */
	public function test_schema(): void {
		$graph = Schema::graph(
			array(
				'home'        => 'https://example.org/',
				'site'        => 'Brauch ich doch!',
				'tagline'     => 'Untertitel',
				'search'      => true,
				'org'         => array(
					'name'    => 'Brauch ich doch!',
					'logo'    => 'https://example.org/logo.png',
					'same_as' => array( 'https://instagram.com/x' ),
				),
				'url'         => 'https://example.org/regenjacke/',
				'name'        => 'Regenjacke fürs Rad',
				'description' => 'Was zählt.',
				'type'        => 'WebPage',
				'article'     => true,
				'published'   => '2026-12-01T10:00:00+01:00',
				'modified'    => '2026-12-02T10:00:00+01:00',
				'section'     => 'Mode & Bekleidung',
				'words'       => 600,
				'image'       => array(
					'url'    => 'https://example.org/og.png',
					'width'  => 1200,
					'height' => 630,
					'alt'    => 'Grafik',
				),
				'crumbs'      => array(
					array(
						'name' => 'Start',
						'url'  => 'https://example.org/',
					),
					array(
						'name' => 'Regenjacke fürs Rad',
						'url'  => 'https://example.org/regenjacke/',
					),
				),
				'faq'         => array(
					array(
						'q' => 'Wie dicht?',
						'a' => 'Sehr.',
					),
				),
			)
		);
		$types = array_map( static fn( array $node ) => $node['@type'], $graph['@graph'] );
		$this->assertSame( array( 'Organization', 'WebSite', 'ImageObject', array( 'WebPage', 'FAQPage' ), 'BreadcrumbList', 'Article' ), $types );
		$this->assertSame( 'https://example.org/?s={search_term_string}', $graph['@graph'][1]['potentialAction']['target']['urlTemplate'] );
		$this->assertSame( 2, $graph['@graph'][4]['itemListElement'][1]['position'] );
		$this->assertSame( 'Wie dicht?', $graph['@graph'][3]['mainEntity'][0]['name'] );
		$this->assertSame( array( '@id' => 'https://example.org/#organization' ), $graph['@graph'][5]['author'] );

		$json = Schema::json( $graph );
		$this->assertStringContainsString( 'Mode & Bekleidung', $json );
		$this->assertStringContainsString( 'fürs', $json );
		$this->assertStringNotContainsString( '&amp;', $json );
		$this->assertStringNotContainsString( '\/', $json );
		foreach ( array( 'Product', 'Offer', 'price', 'aggregateRating', 'Review' ) as $forbidden ) {
			$this->assertStringNotContainsString( '"' . $forbidden, $json );
		}

		$evil = Schema::json( array( 'name' => '</script><script>alert(1)</script>' ) );
		$this->assertStringNotContainsString( '</script>', $evil );

		$minimal = Schema::graph(
			array(
				'home' => 'https://example.org/',
				'site' => 'X',
				'url'  => '',
			)
		);
		$this->assertCount( 2, $minimal['@graph'] );
	}

	/**
	 * Einstellungen werden bereinigt.
	 */
	public function test_settings(): void {
		$s = Settings::merge(
			array(
				'separator'    => '<b>',
				'twitter_site' => '@brauch_ich',
				'same_as'      => "https://instagram.com/a\nhttp://unsicher.de\njavascript:alert(1)\nhttps://instagram.com/a",
				'og'           => '0',
			)
		);
		$this->assertSame( '|', $s['separator'] );
		$this->assertSame( '@brauch_ich', $s['twitter_site'] );
		$this->assertSame( 'https://instagram.com/a', $s['same_as'] );
		$this->assertFalse( $s['og'] );
		$this->assertTrue( $s['schema'] );
		$this->assertSame( '', Settings::merge( array( 'twitter_site' => 'kein gültiger name!' ) )['twitter_site'] );
	}

	/**
	 * Startseite: feste Vorgaben in den Google-Längen, auch ohne Untertitel.
	 */
	public function test_front_defaults(): void {
		$title = Context::front_title( '', 'Brauch ich doch!', '' );
		$this->assertSame( 'Brauch ich doch! – Shopping-Magazin für Mode & Alltag', $title );
		$this->assertSame( 'gut', Text::rating( $title, 50, 60 ) );
		$this->assertSame( 'Eigener Titel', Context::front_title( 'Eigener Titel', 'Brauch ich doch!', 'x' ) );
		$this->assertSame( 'Brauch ich doch! – Zeigen statt verkaufen', Context::front_title( '', 'Brauch ich doch!', 'Zeigen statt verkaufen' ) );
		$this->assertSame( $title, Context::front_title( '', 'Brauch ich doch!', 'Ja' ) );
		$this->assertSame( 'gut', Text::rating( Context::front_description(), 140, 155 ) );
		$this->assertSame( '<h2>Hallo</h2>x<p>Text</p>', Settings::merge( array( 'home_text' => '<h2>Hallo</h2><script>x</script><p>Text</p>' ) )['home_text'] );
	}

	/**
	 * Filterseiten und Seitenzahlen.
	 */
	public function test_context_helpers(): void {
		$this->assertTrue( Context::is_filtered( array( 'bidf_farbe' => 'rot' ) ) );
		$this->assertFalse( Context::is_filtered( array( 'utm_source' => 'x' ) ) );
		$this->assertSame( 'https://example.org/kategorie/jacken/page/2/', Context::paged_url( 'https://example.org/kategorie/jacken/', 2, true ) );
		$this->assertSame( 'https://example.org/?cat=3&paged=3', Context::paged_url( 'https://example.org/?cat=3', 3, false ) );
		$this->assertSame( 'https://example.org/x/', Context::paged_url( 'https://example.org/x/', 1, true ) );
		$alt = Context::alt(
			array(
				'label'   => '',
				'title'   => 'Regenjacke',
				'sub'     => '„Nass ist out.“',
				'tint'    => 0,
				'variant' => 1,
				'domain'  => '',
			)
		);
		$this->assertSame( 'Grafik von Brauch ich doch!: „Regenjacke“ – Nass ist out.', $alt );
	}

	/**
	 * Open Graph und X Cards: Bild, Typ, Artikeldaten.
	 */
	public function test_social(): void {
		$lines = implode(
			"\n",
			Head::social(
				array(
					'name'        => 'Regenjacke',
					'site'        => 'Brauch ich doch!',
					'description' => 'Was zählt.',
					'url'         => 'https://example.org/r/',
					'og_type'     => 'article',
					'published'   => '2026-12-01T10:00:00+01:00',
					'modified'    => '',
					'section'     => 'Mode',
					'image'       => array(
						'url'    => 'https://example.org/og.png',
						'width'  => 1200,
						'height' => 630,
						'type'   => 'image/png',
						'alt'    => 'Grafik',
					),
				),
				'@bid'
			)
		);
		foreach ( array( 'og:locale" content="de_DE', 'og:type" content="article', 'og:image:width" content="1200', 'og:image:alt" content="Grafik', 'twitter:card" content="summary_large_image', 'article:section" content="Mode', 'twitter:site" content="@bid' ) as $needle ) {
			$this->assertStringContainsString( $needle, $lines );
		}
		$this->assertStringNotContainsString( 'article:modified_time', $lines );
	}

	/**
	 * Vorschaubild: Umbruch, Varianten, Dateiname, Zeichnen.
	 */
	public function test_og_image(): void {
		$measure = static fn( string $t ): int => mb_strlen( $t ) * 10;
		$this->assertSame( array( 'eins zwei', 'drei' ), OgImage::wrap( 'eins zwei drei', $measure, 90, 3 ) );
		$cut     = OgImage::wrap( 'eins zwei drei vier fünf sechs', $measure, 90, 2 );
		$this->assertCount( 2, $cut );
		$this->assertStringEndsWith( '…', $cut[1] );

		$this->assertGreaterThanOrEqual( 1, OgImage::variant( 'p1' ) );
		$this->assertLessThanOrEqual( 4, OgImage::variant( 'p1' ) );
		$this->assertSame( 0, OgImage::tint( '' ) );
		$this->assertSame( 1 + crc32( 'mode' ) % 6, OgImage::tint( 'mode' ) );

		$card = array(
			'label'   => 'Kategorie',
			'title'   => 'Kleider & Röcke',
			'sub'     => 'Schnitt, Stoff, Länge.',
			'tint'    => 2,
			'variant' => 3,
			'domain'  => 'brauchichdoch.de',
		);
		$name = OgImage::filename( 't12', $card );
		$this->assertMatchesRegularExpression( '/^t12-[0-9a-f]{10}\.png$/', $name );
		$this->assertNotSame( $name, OgImage::filename( 't12', array( 'title' => 'Anders' ) + $card ) );

		if ( ! OgImage::available() ) {
			$this->markTestSkipped( 'GD mit FreeType fehlt.' );
		}
		$path = sys_get_temp_dir() . '/bid-og-test-' . getmypid() . '.png';
		$this->assertTrue( ( new OgImage( dirname( __DIR__, 2 ) . '/assets' ) )->render( $card, $path ) );
		$size = getimagesize( $path );
		$this->assertIsArray( $size );
		$this->assertSame( array( 1200, 630 ), array( $size[0], $size[1] ) );
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Testdatei.
	}
}
