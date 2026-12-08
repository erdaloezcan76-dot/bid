<?php
/**
 * Tests für den Partner-Feed-Import (Awin).
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Feeds\Box;
use BrauchIchDoch\Sources\Feeds\Importer;
use BrauchIchDoch\Sources\Feeds\Mapping;
use BrauchIchDoch\Sources\Feeds\Reader;
use BrauchIchDoch\Sources\Feeds\Source;
use BrauchIchDoch\Sources\Feeds\Store;
use BrauchIchDoch\Sources\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Spalten, Prüfung je Artikel, Lesen in Abschnitten, Zeitplan und Box ohne Preis als Standard.
 */
final class FeedsTest extends TestCase {

	private const NOW = 1795939200; // 2026-11-29 08:00:00 UTC.

	private const AWIN_HEADER = 'aw_deep_link,product_name,aw_product_id,merchant_product_id,merchant_image_url,description,merchant_category,search_price,merchant_name,merchant_deep_link,currency,delivery_cost,brand_name,ean,in_stock';

	/**
	 * Temporäre Dateien.
	 *
	 * @var list<string>
	 */
	private array $files = array();

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( '__' )->returnArg();
	}

	/**
	 * Aufräumen.
	 */
	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Schreibt eine Testdatei.
	 *
	 * @param string $content Inhalt.
	 * @param bool   $gzip    Komprimieren.
	 */
	private function file( string $content, bool $gzip = false ): string {
		$file = (string) tempnam( sys_get_temp_dir(), 'bidfeed' );
		file_put_contents( $file, $gzip ? (string) gzencode( $content ) : $content );
		$this->files[] = $file;
		return $file;
	}

	/**
	 * Eine Awin-Zeile.
	 *
	 * @param string $id    Artikelnummer.
	 * @param string $link  Tracking-Link.
	 * @param string $stock Verfügbarkeit.
	 */
	private function awin_line( string $id, string $link = '', string $stock = '1' ): string {
		$link = '' === $link ? 'https://www.awin1.com/pclick.php?p=' . $id . '&a=1&m=2' : $link;
		return '"' . $link . '","Regenjacke ' . $id . '",' . $id . ',M-' . $id . ',https://shop.example/bild.jpg,"Beschreibung","Outdoor > Jacken",89.90,Beispielshop,https://shop.example/jacke,EUR,4.95,Marke,4006381333931,' . $stock;
	}

	/**
	 * Feed-Tabelle bleibt getrennt und kennt Lauf-Kennung und Versand.
	 */
	public function test_schema_has_run_id(): void {
		$sql = Schema::create_statements( 'wp_', '' )[ Schema::FEED ];
		$this->assertStringContainsString( 'run_id varchar(32)', $sql );
		$this->assertStringContainsString( 'shipping_cents', $sql );
	}

	/**
	 * Awin: Tracking-Link wird erkannt, der direkte Shop-Link nie.
	 */
	public function test_awin_columns(): void {
		$columns = Mapping::columns( str_getcsv( self::AWIN_HEADER, ',', '"', '' ) );
		$this->assertSame( 0, $columns['link'] );
		$this->assertSame( 2, $columns['product_id'] );
		$this->assertSame( 12, $columns['brand'] );
		$this->assertSame( array(), Mapping::missing( $columns ) );
		$this->assertNotContains( 9, $columns );
	}

	/**
	 * Ohne Preisspalte ist der Feed gültig, ohne Link nicht.
	 */
	public function test_required_fields(): void {
		$this->assertSame( array(), Mapping::missing( Mapping::columns( array( 'id', 'title', 'link' ) ) ) );
		$this->assertSame( array( 'link' ), Mapping::missing( Mapping::columns( array( 'id', 'title', 'price', 'merchant_deep_link' ) ) ) );
	}

	/**
	 * Beträge in Cent, deutsch und englisch geschrieben.
	 */
	public function test_cents(): void {
		$this->assertSame( 1299, Mapping::cents( '12,99 EUR' ) );
		$this->assertSame( 129900, Mapping::cents( '1.299,00' ) );
		$this->assertSame( 1299, Mapping::cents( '12.99' ) );
		$this->assertSame( 129900, Mapping::cents( '1,299.00' ) );
		$this->assertNull( Mapping::cents( 'auf Anfrage' ) );
	}

	/**
	 * Verfügbarkeit.
	 */
	public function test_in_stock(): void {
		$this->assertTrue( Mapping::in_stock( '1' ) );
		$this->assertTrue( Mapping::in_stock( 'in stock' ) );
		$this->assertTrue( Mapping::in_stock( '' ) );
		$this->assertFalse( Mapping::in_stock( '0' ) );
		$this->assertFalse( Mapping::in_stock( 'out of stock' ) );
	}

	/**
	 * Artikel: Link bleibt unverändert und muss zum Netzwerk gehören, Texte werden bereinigt.
	 */
	public function test_article_checks(): void {
		$hosts = Source::NETWORK_HOSTS['awin'];
		$link  = 'https://www.awin1.com/pclick.php?p=1&a=1&m=2';
		$base  = array(
			'product_id' => '1',
			'title'      => '<b>Jacke</b> &amp; Hose',
			'link'       => $link,
			'price'      => '89,90',
			'image'      => 'http://unsicher.example/bild.jpg',
			'ean'        => '400-638-133-3931',
		);

		$article = Mapping::article( $base, $hosts );
		$this->assertNotNull( $article );
		$this->assertSame( $link, $article['tracking_url'] );
		$this->assertSame( 'Jacke & Hose', $article['title'] );
		$this->assertSame( 8990, $article['price_cents'] );
		$this->assertSame( '', $article['image_url'] );
		$this->assertSame( '4006381333931', $article['ean'] );
		$this->assertSame( 'EUR', $article['currency'] );

		$this->assertNull( Mapping::article( array( 'link' => 'https://shop.example/jacke' ) + $base, $hosts ) );
		$this->assertNull( Mapping::article( array( 'link' => 'http://www.awin1.com/pclick.php?p=1' ) + $base, $hosts ) );
		$this->assertNull( Mapping::article( array( 'link' => 'https://awin1.com.boese.example/x' ) + $base, $hosts ) );
		$this->assertNull( Mapping::article( array( 'title' => ' ' ) + $base, $hosts ) );
		$this->assertNotNull( Mapping::article( array( 'link' => 'https://awin1.com/cread.php?x=1' ) + $base, $hosts ) );
	}

	/**
	 * Welt über die Zuordnung aus bid-catalog, ohne bid-catalog leer.
	 */
	public function test_world_assignment(): void {
		$assign = static fn( string $category, string $title ): ?string => str_contains( $category . ' ' . $title, 'Jacke' ) ? 'Mode' : null;
		$this->assertSame( 'mode', Mapping::world( 'Damen > Jacken', 'Regenjacke', $assign ) );
		$this->assertSame( '', Mapping::world( 'Küche', 'Pfanne', $assign ) );
		$this->assertSame( '', Mapping::world( 'Damen > Jacken', 'Regenjacke', null ) );
		$this->assertSame( '5', Schema::VERSION );
		$this->assertStringContainsString( 'kind varchar(60)', Schema::create_statements( 'wp_', '' )[ Schema::AMAZON ] );
		$this->assertStringContainsString( 'world varchar(64)', Schema::create_statements( 'wp_', '' )[ Schema::FEED ] );
	}

	/**
	 * CSV in Abschnitten, auch gzip-komprimiert.
	 */
	public function test_reader_csv_in_batches(): void {
		$lines = array( self::AWIN_HEADER );
		for ( $i = 1; $i <= 5; $i++ ) {
			$lines[] = $this->awin_line( (string) $i );
		}
		foreach ( array( false, true ) as $gzip ) {
			$file  = $this->file( implode( "\n", $lines ) . "\n", $gzip );
			$first = Reader::read( $file, 0, 3 );
			$this->assertCount( 3, $first['rows'] );
			$this->assertFalse( $first['done'] );
			$this->assertSame( 'Regenjacke 1', $first['rows'][0]['title'] );
			$this->assertStringStartsWith( 'https://www.awin1.com/', $first['rows'][0]['link'] );
			$second = Reader::read( $file, $first['offset'], 3 );
			$this->assertCount( 2, $second['rows'] );
			$this->assertSame( '5', $second['rows'][1]['product_id'] );
			$this->assertTrue( $second['done'] );
		}
	}

	/**
	 * XML mit Artikel-Elementen.
	 */
	public function test_reader_xml(): void {
		$xml  = '<?xml version="1.0"?><products>';
		$xml .= '<product><aw_product_id>7</aw_product_id><product_name>Mütze</product_name><aw_deep_link>https://www.awin1.com/pclick.php?p=7</aw_deep_link></product>';
		$xml .= '<product><aw_product_id>8</aw_product_id><product_name>Schal</product_name><aw_deep_link>https://www.awin1.com/pclick.php?p=8</aw_deep_link></product>';
		$xml .= '</products>';
		$file = $this->file( $xml );
		$read = Reader::read( $file, 0, 1 );
		$this->assertSame( 'Mütze', $read['rows'][0]['title'] );
		$this->assertFalse( $read['done'] );
		$next = Reader::read( $file, $read['offset'], 10 );
		$this->assertSame( '8', $next['rows'][0]['product_id'] );
		$this->assertTrue( $next['done'] );
	}

	/**
	 * Fehlende Pflichtspalten werden gemeldet.
	 */
	public function test_reader_reports_missing_columns(): void {
		$read = Reader::read( $this->file( "id,title,merchant_deep_link\n1,Jacke,https://shop.example\n" ), 0, 10 );
		$this->assertSame( array( 'link' ), $read['missing'] );
		$this->assertSame( array(), $read['rows'] );
	}

	/**
	 * Feed-Adresse nur aus Konstante oder Umgebung, nur HTTPS.
	 */
	public function test_feed_url_from_environment(): void {
		$this->assertSame( 'BID_FEED_URL_AWIN_BEISPIEL_SHOP', Source::constant_name( 'awin-beispiel_shop' ) );
		putenv( 'BID_FEED_URL_AWIN_TEST=https://productdata.awin.com/datafeed/download/apikey/x/fid/1/' );
		$this->assertStringStartsWith( 'https://productdata.awin.com/', Source::url( 'awin-test' ) );
		putenv( 'BID_FEED_URL_AWIN_TEST=http://productdata.awin.com/unsicher' );
		$this->assertSame( '', Source::url( 'awin-test' ) );
		putenv( 'BID_FEED_URL_AWIN_TEST' );
		$this->assertSame( '', Source::url( 'awin-test' ) );
	}

	/**
	 * Zeitplan: nach Abstand, Fehler nach höchstens sechs Stunden erneut, hängende Läufe nach sechs Stunden.
	 */
	public function test_due(): void {
		$this->assertTrue( Importer::due( array(), self::NOW, 24 ) );
		$this->assertFalse( Importer::due( array( 'state' => Importer::DONE, 'started' => self::NOW - 3600 ), self::NOW, 24 ) );
		$this->assertTrue( Importer::due( array( 'state' => Importer::DONE, 'started' => self::NOW - 24 * 3600 ), self::NOW, 24 ) );
		$this->assertFalse( Importer::due( array( 'state' => Importer::RUNNING, 'started' => self::NOW - 3600 ), self::NOW, 1 ) );
		$this->assertTrue( Importer::due( array( 'state' => Importer::RUNNING, 'started' => self::NOW - 7 * 3600 ), self::NOW, 24 ) );
		$this->assertTrue( Importer::due( array( 'state' => Importer::FAILED, 'started' => self::NOW - 6 * 3600 ), self::NOW, 24 ) );
		$this->assertFalse( Importer::due( array( 'state' => Importer::FAILED, 'started' => self::NOW - 3600 ), self::NOW, 24 ) );
	}

	/**
	 * Ablauf nach doppeltem Importabstand.
	 */
	public function test_expiry(): void {
		$this->assertSame( self::NOW + 48 * 3600, Store::expires_at( self::NOW, 24 ) );
		$this->assertTrue( Store::valid( array( 'expires_at' => '2026-11-29 09:00:00' ), self::NOW ) );
		$this->assertFalse( Store::valid( array( 'expires_at' => '2026-11-29 07:00:00' ), self::NOW ) );
		$this->assertFalse( Store::valid( array(), self::NOW ) );
	}

	/**
	 * Box: Tracking-Link unverändert, Preis nur mit Freigabe und mit Datum, nicht lieferbar = keine Box.
	 */
	public function test_box_html(): void {
		$row     = array(
			'title'        => 'Regenjacke <script>',
			'brand'        => 'Marke',
			'tracking_url' => 'https://www.awin1.com/pclick.php?p=1&a=1&m=2',
			'image_url'    => 'https://shop.example/bild.jpg',
			'price_cents'  => '8990',
			'currency'     => 'EUR',
			'in_stock'     => '1',
			'imported_at'  => '2026-11-29 06:00:00',
		);
		$partner = array(
			'slug'        => 'awin-beispielshop',
			'name'        => 'Beispielshop',
			'network'     => 'awin',
			'enabled'     => true,
			'show_prices' => false,
		);

		$html = Box::html( $row, $partner );
		$this->assertStringContainsString( 'href="https://www.awin1.com/pclick.php?p=1&a=1&m=2" rel="sponsored nofollow noopener"', $html );
		$this->assertStringContainsString( 'data-bid-source="feed"', $html );
		$this->assertStringContainsString( 'Bei Beispielshop ansehen', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( 'bid-amazon-box', $html );
		$this->assertStringNotContainsString( '/go/', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '89,90', $html );

		$with_price = Box::html( $row, array( 'show_prices' => true ) + $partner );
		$this->assertStringContainsString( '89,90 €', $with_price );
		$this->assertStringContainsString( 'Preis vom 29.11.2026', $with_price );
		$this->assertStringContainsString( '<img', Box::html( $row, $partner, true ) );

		$this->assertSame( '', Box::html( array( 'in_stock' => '0' ) + $row, $partner ) );
		$this->assertSame( '', Box::html( array( 'tracking_url' => 'http://unsicher.example' ) + $row, $partner ) );
		$this->assertStringNotContainsString( '89,90', Box::html( $row, array( 'network' => 'amazon', 'show_prices' => true ) + $partner ) );
	}

	/**
	 * Preistext.
	 */
	public function test_price_text(): void {
		$this->assertSame( '1.299,00 €', Box::price_text( 129900, 'EUR' ) );
		$this->assertSame( '5,00 CHF', Box::price_text( 500, 'CHF' ) );
		$this->assertSame( '', Box::price_text( null, 'EUR' ) );
		$this->assertSame( '', Box::price_text( 0, 'EUR' ) );
	}
}
