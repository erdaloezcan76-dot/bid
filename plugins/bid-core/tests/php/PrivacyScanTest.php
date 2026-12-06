<?php
/**
 * Tests für den Datenschutz-Scan (Auswertung, Liste, Cookie-Seite, Einbettungen).
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Privacy\ExternalMedia;
use BrauchIchDoch\Core\Privacy\Scan\Analyzer;
use BrauchIchDoch\Core\Privacy\Scan\CookieList;
use BrauchIchDoch\Core\Privacy\Scan\Inventory;
use BrauchIchDoch\Core\Privacy\Scan\Scanner;
use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.WP.EnqueuedResources -- Test-HTML mit <script> und <link>, nichts wird ausgegeben.

/**
 * Erkennt fremde Server, Speicherschlüssel und Cookies; teilt in bekannt und unbekannt.
 */
final class PrivacyScanTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wp_date' )->alias( static fn( string $f, int $t ): string => gmdate( $f, $t ) );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Fremde Server beim Seitenaufruf, auch Preconnect und DNS-Prefetch; Links und Platzhalter nicht.
	 */
	public function test_html_finds_foreign_hosts_but_not_links_or_placeholders(): void {
		$html  = '<html><head>'
			. '<link rel="preconnect" href="https://fonts.gstatic.com">'
			. '<link rel="dns-prefetch" href="//m.media-amazon.com">'
			. '<link rel="stylesheet" href="https://brauchichdoch.de/wp-content/themes/x/style.css?ver=1">'
			. '<link rel="canonical" href="https://other.example/">'
			. '<link rel="alternate" type="application/json+oembed" href="https://brauchichdoch.de/wp-json/oembed">'
			. '<script src="https://www.googletagmanager.com/gtag/js"></script>'
			. '<script src="https://www.brauchichdoch.de/wp-content/plugins/bid-core/assets/consent.js?ver=2"></script>'
			. '<style>body{background:url("https://cdn.example.org/bg.png")}</style>'
			. '</head><body>'
			. '<a href="https://www.amazon.de/dp/X">Amazon</a>'
			. '<span class="bid-ext-media" data-bid-ext-src="https://m.media-amazon.com/images/I/1.jpg"></span>'
			. '<span class="bid-ext-media" data-bid-ext-frame="https://www.youtube-nocookie.com/embed/x"></span>'
			. '<img src="/wp-content/uploads/a.jpg" srcset="https://i0.wp.com/a.jpg 2x">'
			. '<div style="background-image:url(https://img.example.net/x.png)"></div>'
			. '<iframe src="https://maps.example.com/embed"></iframe>'
			. '<script>try{c=localStorage.getItem(\'bid_color_scheme\')}catch(e){};document.cookie="tracker_id=1"</script>'
			. '</body></html>';
		$found = Analyzer::html( $html, array( 'brauchichdoch.de' ) );

		$this->assertEqualsCanonicalizing(
			array( 'fonts.gstatic.com', 'm.media-amazon.com', 'www.googletagmanager.com', 'i0.wp.com', 'maps.example.com', 'cdn.example.org', 'img.example.net' ),
			array_keys( $found['loaded'] )
		);
		$this->assertSame( '<link rel="preconnect">', $found['loaded']['fonts.gstatic.com'] );
		$this->assertArrayNotHasKey( 'www.amazon.de', $found['loaded'] );
		$this->assertArrayNotHasKey( 'other.example', $found['loaded'] );
		$this->assertSame( array( 'm.media-amazon.com', 'www.youtube-nocookie.com' ), array_keys( $found['consent'] ) );
		$this->assertSame( array( 'bid_color_scheme' ), $found['keys'] );
		$this->assertSame( array( 'tracker_id' ), $found['cookies'] );
		$this->assertContains( 'https://www.brauchichdoch.de/wp-content/plugins/bid-core/assets/consent.js?ver=2', $found['assets'] );
		$this->assertContains( 'https://brauchichdoch.de/wp-content/themes/x/style.css?ver=1', $found['assets'] );
	}

	/**
	 * Eine Seite nur mit Platzhaltern lädt nichts Fremdes.
	 */
	public function test_placeholder_only_page_is_clean(): void {
		$found = Analyzer::html( '<p><span data-bid-ext-src="https://m.media-amazon.com/a.jpg"><button>Bild laden</button></span></p>', array( 'brauchichdoch.de' ) );
		$this->assertSame( array(), $found['loaded'] );
	}

	/**
	 * Speicherschlüssel aus den eigenen Skripten.
	 */
	public function test_script_keys(): void {
		$consent = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/consent.js' );
		$this->assertSame( array( 'bid_consent' ), Analyzer::script( $consent )['keys'] );
		$media = Analyzer::script( (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/external-media.js' ) );
		$this->assertSame( array( 'bid_external_media' ), $media['keys'] );
		$this->assertTrue( $media['storage'] );

		$opaque = Analyzer::script( 'var k=getName();localStorage.setItem(k,1);' );
		$this->assertTrue( $opaque['opaque'] );
		$this->assertSame( array(), $opaque['keys'] );

		$none = Analyzer::script( 'console.log(1)' );
		$this->assertFalse( $none['storage'] );
	}

	/**
	 * Cookie-Namen aus Kopfzeilen; CSS-Hosts.
	 */
	public function test_cookie_names_and_css_hosts(): void {
		$this->assertSame( array( '_ga', 'PHPSESSID' ), Analyzer::cookie_names( array( '_ga=GA1.2; Path=/', 'PHPSESSID=abc; HttpOnly', '_ga=x' ) ) );
		$this->assertSame( array( 'fonts.gstatic.com' ), Analyzer::css_hosts( '@font-face{src:url(https://fonts.gstatic.com/a.woff2)} a{background:url(/img.png)}', array( 'brauchichdoch.de' ) ) );
		$this->assertFalse( Analyzer::is_foreign( 'www.brauchichdoch.de', array( 'brauchichdoch.de' ) ) );
	}

	/**
	 * Eingebaute Einträge decken die eigenen Funde, Fremdes bleibt unbekannt.
	 */
	public function test_split_known_and_unknown(): void {
		$findings = array(
			'storage:bid_consent'             => array(
				'type' => 'storage',
				'key'  => 'bid_consent',
			),
			'cookie:wordpress_logged_in_ab'   => array(
				'type' => 'cookie',
				'key'  => 'wordpress_logged_in_ab',
			),
			'script:/wp-content/themes/brauchichdoch/assets/js/header.js' => array(
				'type' => 'script',
				'key'  => '/wp-content/themes/brauchichdoch/assets/js/header.js',
			),
			'consent-host:m.media-amazon.com' => array(
				'type' => 'consent-host',
				'key'  => 'm.media-amazon.com',
			),
			'cookie:_ga'                      => array(
				'type' => 'cookie',
				'key'  => '_ga',
			),
			'host:fonts.gstatic.com'          => array(
				'type' => 'host',
				'key'  => 'fonts.gstatic.com',
			),
		);

		$split = Inventory::split( $findings, Inventory::builtin() );
		$this->assertSame( array( 'cookie:_ga', 'host:fonts.gstatic.com' ), array_keys( $split['unknown'] ) );
		$this->assertCount( 4, $split['known'] );
	}

	/**
	 * Bestätigte Einträge: nur gültige Arten, Stufen und Namen.
	 */
	public function test_sanitize_entry(): void {
		$ok = Inventory::sanitize_entry(
			array(
				'type'     => 'cookie',
				'key'      => '__cf_bm',
				'category' => 'necessary',
				'purpose'  => '<b>Schutz</b> vor Bots',
			),
			array( 'necessary' )
		);
		$this->assertNotNull( $ok );
		$this->assertSame( 'Schutz vor Bots', $ok['purpose'] );
		$this->assertSame( 'visitors', $ok['audience'] );
		$this->assertNull( Inventory::sanitize_entry( array( 'type' => 'host', 'key' => 'x.example', 'category' => 'media' ), array( 'necessary' ) ) );
		$this->assertNull( Inventory::sanitize_entry( array( 'type' => 'evil', 'key' => 'x', 'category' => 'necessary' ), array( 'necessary' ) ) );
		$this->assertNull( Inventory::sanitize_entry( array( 'type' => 'cookie', 'key' => 'a b', 'category' => 'necessary' ), array( 'necessary' ) ) );
		$this->assertTrue( Inventory::matches( 'wp-settings-*', 'wp-settings-time-1' ) );
		$this->assertFalse( Inventory::matches( 'bid_consent', 'bid_consent2' ) );
	}

	/**
	 * Einstellungen: standardmäßig an, täglich, E-Mail an.
	 */
	public function test_settings_defaults(): void {
		$this->assertSame(
			array(
				'enabled'  => true,
				'interval' => 'daily',
				'mail'     => true,
				'urls'     => array(),
			),
			Scanner::sanitize_settings( array() )
		);
		$off = Scanner::sanitize_settings(
			array(
				'enabled'  => false,
				'interval' => 'hourly',
				'urls'     => "https://brauchichdoch.de/a/\njavascript:alert(1)\n",
			)
		);
		$this->assertFalse( $off['enabled'] );
		$this->assertSame( 'daily', $off['interval'] );
		$this->assertSame( array( 'https://brauchichdoch.de/a/' ), $off['urls'] );
	}

	/**
	 * Cookie-Seite: Besucher-Einträge je Stufe, Redaktion getrennt, Bildserver unter Externe Medien.
	 */
	public function test_cookie_list(): void {
		$rows  = CookieList::rows( Inventory::builtin(), array( 'm.media-amazon.com' ), array( 'necessary', 'media' ) );
		$names = array_column( $rows['necessary'], 'name' );
		$this->assertContains( 'bid_consent', $names );
		$this->assertNotContains( '*/bid-core/assets/consent.js', $names );
		$this->assertSame( 'm.media-amazon.com', $rows['media'][0]['name'] );
		$this->assertSame( 'Amazon', $rows['media'][0]['provider'] );
		$this->assertArrayNotHasKey( 'statistics', $rows );

		$html = CookieList::html( $rows, array( 'necessary' => 'Notwendig', 'media' => 'Externe Medien' ), 1765000000 );
		$this->assertStringContainsString( '<h3>Notwendig</h3>', $html );
		$this->assertStringContainsString( '<h3>Externe Medien</h3>', $html );
		$this->assertStringContainsString( '<th scope="col">Zweck</th>', $html );
		$this->assertStringContainsString( 'data-label="Dauer"', $html );
		$this->assertStringContainsString( 'Nur für die Redaktion', $html );
		$this->assertStringContainsString( 'wordpress_logged_in_*', $html );
		$this->assertStringContainsString( 'Zuletzt automatisch geprüft', $html );
	}

	/**
	 * Fremde iframes werden Platzhalter, fremde Skripte fallen weg, eigene bleiben.
	 */
	public function test_gate_embeds(): void {
		$html = '<figure><iframe title="Video" src="https://www.youtube.com/embed/abc" width="560"></iframe></figure>'
			. '<iframe src="https://brauchichdoch.de/karte/"></iframe>'
			. '<blockquote><a href="https://x.example/p">Post</a></blockquote><script async src="https://platform.x.example/widgets.js"></script>'
			. '<script src="/wp-content/x.js"></script>';
		$out  = ExternalMedia::gate( $html, 'brauchichdoch.de' );
		$this->assertStringNotContainsString( 'youtube.com/embed/abc" width', $out );
		$this->assertStringContainsString( 'data-bid-ext-frame="https://www.youtube.com/embed/abc"', $out );
		$this->assertStringContainsString( 'data-bid-ext-alt="Video"', $out );
		$this->assertStringContainsString( '<iframe src="https://brauchichdoch.de/karte/"></iframe>', $out );
		$this->assertStringNotContainsString( 'widgets.js', $out );
		$this->assertStringContainsString( '<script src="/wp-content/x.js"></script>', $out );
		$this->assertSame( array(), Analyzer::html( $out, array( 'brauchichdoch.de' ) )['loaded'] );
	}

	/**
	 * Wartungs- oder Sperrseiten zählen nicht als geprüft.
	 */
	public function test_page_check(): void {
		$site = Scanner::page_check( '<html><head><title>Mode &amp; mehr</title><script src="/wp-content/themes/brauchichdoch/assets/js/header.js"></script></head><body><div id="bid-consent" hidden></div></body></html>' );
		$this->assertTrue( $site['site'] );
		$this->assertSame( 'Mode & mehr', $site['title'] );
		$this->assertSame( 1, $site['scripts'] );

		$maintenance = Scanner::page_check( '<html><head><title>Coming soon</title></head><body>Wartung</body></html>' );
		$hostinger   = Scanner::page_check( '<html><head><title>Demnächst verfügbar</title><link rel="icon" href="/wp-content/themes/brauchichdoch/assets/brand/icon.svg"></head><body class="wp-site-blocks"><script>var x=1;</script></body></html>' );
		$this->assertFalse( $hostinger['site'] );
		$this->assertFalse( $maintenance['site'] );
		$this->assertSame( 0, $maintenance['scripts'] );
	}
}
