<?php
/**
 * Tests für die Amazon-Anbindung ohne Netzwerk.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Filters;
use BrauchIchDoch\Sources\Amazon\Credentials;
use BrauchIchDoch\Sources\Amazon\Parser;
use BrauchIchDoch\Sources\Amazon\Request;
use BrauchIchDoch\Sources\Amazon\Usage;
use PHPUnit\Framework\TestCase;

/**
 * Prüft ADR-0003: keine Preise, Links unverändert, Zugangsdaten nur aus der Umgebung, Kontingent.
 */
final class AmazonTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Brain Monkey beenden, Umgebung aufräumen.
	 */
	protected function tearDown(): void {
		foreach ( array( Credentials::ID, Credentials::SECRET, Credentials::TAG ) as $name ) {
			putenv( $name );
		}
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Preisfelder werden nie abgefragt, auch nicht über den Filter.
	 */
	public function test_resources_never_contain_prices(): void {
		Filters\expectApplied( 'bid_amazon_resources' )->andReturn( array( 'itemInfo.title', 'offersV2.listings.price', 'offersV2.listings.savingBasis', 'offersV2.listings.availability' ) );
		$this->assertSame( array( 'itemInfo.title', 'offersV2.listings.availability' ), Request::resources() );
	}

	/**
	 * Für getItems: höchstens zehn ASINs, deutscher Marktplatz, Varianten-Hinweis.
	 */
	public function test_items_body(): void {
		$body = Request::items( array_fill( 0, 12, 'B000000001' ), 'tag-21' );
		$this->assertCount( 10, $body['itemIds'] );
		$this->assertSame( 'www.amazon.de', $body['marketplace'] );
		$this->assertSame( 'tag-21', $body['partnerTag'] );
		$this->assertContains( 'parentASIN', $body['resources'] );
		$this->assertDoesNotMatchRegularExpression( '/price/i', (string) self::json( $body ) );
	}

	/**
	 * Für searchItems: Suchindex und Browse Node aus der Welt, bereinigt, ohne Preisfilter.
	 */
	public function test_search_body_is_sanitized(): void {
		$body = Request::search(
			array(
				'keywords'     => '  Regenjacke ',
				'browse_node'  => '123abc456',
				'search_index' => 'Fashion<script>',
				'sort'         => 'Price:LowToHigh',
				'count'        => 50,
			),
			'tag-21'
		);
		$this->assertSame( 'Regenjacke', $body['keywords'] );
		$this->assertSame( '123456', $body['browseNodeId'] );
		$this->assertSame( 'Fashionscript', $body['searchIndex'] );
		$this->assertSame( 10, $body['itemCount'] );
		$this->assertArrayNotHasKey( 'sortBy', $body );
		$this->assertArrayNotHasKey( 'minPrice', $body );

		$this->assertSame( 'All', Request::search( array( 'keywords' => 'x' ), 't' )['searchIndex'] );
	}

	/**
	 * Parser übernimmt keine Preise, lässt den Link unverändert und verwirft unsichere Adressen.
	 */
	public function test_parser_drops_prices_and_keeps_link(): void {
		$json = array(
			'itemsResult' => array(
				'items' => array(
					array(
						'asin'           => 'B0TEST0001',
						'parentASIN'     => 'B0PARENT01',
						'detailPageURL'  => 'https://www.amazon.de/dp/B0TEST0001?tag=tag-21&linkCode=ogi',
						'itemInfo'       => array(
							'title'      => array( 'displayValue' => ' Leichte  <b>Regenjacke</b> ' ),
							'byLineInfo' => array( 'manufacturer' => array( 'displayValue' => 'Hersteller' ) ),
							'features'   => array( 'displayValues' => array( 'eins', '', 'zwei', 'drei', 'vier', 'fünf', 'sechs' ) ),
						),
						'images'         => array( 'primary' => array( 'medium' => array( 'url' => 'https://m.media-amazon.com/images/I/x.jpg' ) ) ),
						'offersV2'       => array(
							'listings' => array(
								array(
									'availability' => array( 'type' => 'IN_STOCK' ),
									'price'        => array( 'money' => array( 'amount' => 49.99 ) ),
								),
							),
						),
						'browseNodeInfo' => array( 'websiteSalesRank' => array( 'salesRank' => 42 ) ),
					),
					array(
						'asin'          => 'B0TEST0002',
						'detailPageURL' => 'http://www.amazon.de/dp/B0TEST0002',
					),
				),
			),
		);
		$rows = Parser::items( $json );
		$this->assertSame( array( 'B0TEST0001' ), array_keys( $rows ) );
		$row = $rows['B0TEST0001'];
		$this->assertSame( 'https://www.amazon.de/dp/B0TEST0001?tag=tag-21&linkCode=ogi', $row['detail_url'] );
		$this->assertSame( 'Leichte Regenjacke', $row['title'] );
		$this->assertSame( 'Hersteller', $row['brand'] );
		$this->assertSame( array( 'eins', 'zwei', 'drei', 'vier', 'fünf' ), $row['features'] );
		$this->assertTrue( $row['available'] );
		$this->assertTrue( $row['has_variants'] );
		$this->assertSame( 42, $row['sales_rank'] );
		$this->assertDoesNotMatchRegularExpression( '/price|amount|49\.99/i', (string) self::json( $row ) );
	}

	/**
	 * Fehlermeldungen von Amazon liefern die betroffenen ASINs.
	 */
	public function test_failed_asins(): void {
		$json = array( 'errors' => array( array( 'message' => 'The ItemId B0TEST0009 is not accessible through the API.' ) ) );
		$this->assertSame( array( 'B0TEST0009' ), Parser::failed( $json ) );
	}

	/**
	 * Zugangsdaten nur aus der Umgebung, fehlende werden nur mit Namen gemeldet.
	 */
	public function test_credentials_from_environment(): void {
		$this->assertFalse( Credentials::configured() );
		putenv( Credentials::ID . '=id' );
		putenv( Credentials::SECRET . '=secret' );
		$this->assertSame( array( Credentials::TAG ), Credentials::missing() );
		putenv( Credentials::TAG . '=tag-21' );
		$this->assertTrue( Credentials::configured() );
		$this->assertSame( '', Credentials::get( 'DB_PASSWORD' ) );
	}

	/**
	 * Tageszähler beginnt jeden Tag neu und sperrt am Kontingent.
	 */
	public function test_usage_counter(): void {
		$usage = Usage::from_stored(
			array(
				'day'   => '2026-11-29',
				'count' => 2,
			),
			'2026-11-29'
		);
		$this->assertTrue( $usage->allows( 3 ) );
		$this->assertFalse( $usage->increment()->allows( 3 ) );
		$this->assertSame( 0, Usage::from_stored( array( 'day' => '2026-11-28', 'count' => 99 ), '2026-11-29' )->count );
		$this->assertSame( 0, Usage::from_stored( 'kaputt', '2026-11-29' )->count );
	}

	/**
	 * JSON ohne WordPress.
	 *
	 * @param mixed $data Daten.
	 */
	private static function json( mixed $data ): string {
		return (string) json_encode( $data );
	}
}
