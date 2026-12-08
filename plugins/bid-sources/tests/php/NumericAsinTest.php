<?php
/**
 * Tests für ASINs nur aus Ziffern (Bücher mit ISBN-10 als ASIN).
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Sources\Amazon\Credentials;
use BrauchIchDoch\Sources\Amazon\Demand;
use BrauchIchDoch\Sources\Amazon\Freshness;
use BrauchIchDoch\Sources\Amazon\Parser;
use BrauchIchDoch\Sources\Amazon\ProductTypes;
use BrauchIchDoch\Sources\Amazon\Refresher;
use BrauchIchDoch\Sources\Amazon\Request;
use BrauchIchDoch\Sources\Amazon\RunGuard;
use BrauchIchDoch\Sources\Amazon\RunLog;
use BrauchIchDoch\Sources\Amazon\Store;
use BrauchIchDoch\Sources\Amazon\Usage;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeAmazonDb.php';

/**
 * Fund aus „Kauf bei Jack“ (08.12.2026): Eine ASIN wie 3832199370 wird als Array-Schlüssel zur Zahl.
 * Funktionen mit `string $asin` warfen dann einen TypeError und brachen den ganzen WP-Cron-Lauf ab.
 */
final class NumericAsinTest extends TestCase {

	/**
	 * Echte ISBN-10 als ASIN (rein numerisch).
	 */
	private const ISBN = '3832199370';

	/**
	 * Gespeicherte Optionen.
	 *
	 * @var array<string, mixed>
	 */
	private array $options = array();

	/**
	 * Transients.
	 *
	 * @var array<string, mixed>
	 */
	private array $transients = array();

	/**
	 * Gesendete Anfragen an Amazon (Body dekodiert).
	 *
	 * @var list<array<mixed>>
	 */
	private array $sent = array();

	/**
	 * Läuft gerade WP-Cron?
	 *
	 * @var bool
	 */
	private bool $cron = false;

	/**
	 * Brain Monkey und eine kleine WordPress-Umgebung im Speicher.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		RunGuard::reset();
		RunLog::reset();
		Demand::reset();
		ProductTypes::set( null );
		$this->options    = array();
		$this->transients = array();
		$this->sent       = array();
		$this->cron       = false;
		foreach ( array( Credentials::ID, Credentials::SECRET, Credentials::TAG ) as $name ) {
			putenv( $name . '=test-' . strtolower( $name ) );
		}
		if ( ! defined( 'ARRAY_A' ) ) {
			define( 'ARRAY_A', 'ARRAY_A' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress-Konstante für Tests.
		}
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress-Konstante für Tests.
		}
		$GLOBALS['wpdb'] = new FakeAmazonDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Nachbildung der Datenbank im Test.

		Functions\when( '__' )->returnArg();
		Functions\when( 'get_option' )->alias( fn( $name, $fallback = false ) => array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback );
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ): bool {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ): bool {
				unset( $this->options[ $name ] );
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias( fn( $name ) => $this->transients[ $name ] ?? false );
		Functions\when( 'set_transient' )->alias(
			function ( $name, $value ): bool {
				$this->transients[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			function ( $name ): bool {
				unset( $this->transients[ $name ] );
				return true;
			}
		);
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'wp_cache_set' )->justReturn( true );
		Functions\when( 'wp_cache_delete' )->justReturn( true );
		Functions\when( 'do_action' )->justReturn( null );
		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'wp_doing_cron' )->alias( fn(): bool => $this->cron );
		Functions\when( 'wp_next_scheduled' )->justReturn( false );
		Functions\when( 'wp_schedule_single_event' )->justReturn( true );
		Functions\when( 'wp_generate_password' )->justReturn( 'lauf12345678' );
		Functions\when( 'has_action' )->justReturn( true );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'taxonomy_exists' )->justReturn( false );
		Functions\when( 'sanitize_text_field' )->alias( static fn( $t ): string => trim( (string) $t ) );
		Functions\when( 'wp_json_encode' )->alias( static fn( $v ) => json_encode( $v ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test.
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( static fn( $r ): int => (int) $r['code'] );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static fn( $r ): string => (string) $r['body'] );
		Functions\when( 'wp_remote_retrieve_header' )->justReturn( '' );
		Functions\when( 'wp_remote_post' )->alias(
			function ( $url, $args ): array {
				if ( str_contains( (string) $url, 'token' ) || str_contains( (string) $url, 'auth' ) ) {
					return array(
						'code' => 200,
						'body' => (string) json_encode( array( 'access_token' => 'tok', 'expires_in' => 3600 ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test.
					);
				}
				$body         = json_decode( (string) $args['body'], true );
				$this->sent[] = is_array( $body ) ? $body : array();
				$items        = array();
				foreach ( (array) ( $body['itemIds'] ?? array() ) as $asin ) {
					$items[] = array(
						'asin'          => $asin,
						'detailPageURL' => 'https://www.amazon.de/dp/' . $asin . '?tag=test-21',
						'itemInfo'      => array( 'title' => array( 'displayValue' => 'Ein Buch mit ISBN als ASIN' ) ),
					);
				}
				return array(
					'code' => 200,
					'body' => (string) json_encode( array( 'itemsResult' => array( 'items' => $items ) ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test.
				);
			}
		);
	}

	/**
	 * Brain Monkey beenden, Umgebung aufräumen.
	 */
	protected function tearDown(): void {
		foreach ( array( Credentials::ID, Credentials::SECRET, Credentials::TAG ) as $name ) {
			putenv( $name );
		}
		unset( $GLOBALS['wpdb'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Ganzer Ladelauf: Besucherseite merkt die Buch-ASIN vor, der Hintergrundlauf lädt sie, danach zeigt die Seite
	 * das Produkt. Kein TypeError, eine Anfrage, ASIN als Text an Amazon, Laufprotokoll ohne Abbruch.
	 */
	public function test_full_run_with_isbn_asin(): void {
		// 1. Besucherseite: Daten fehlen, die ASIN wird vorgemerkt. Als Array-Schlüssel wird sie zur Zahl.
		$this->assertNull( Store::get( self::ISBN ) );
		Demand::save();
		$stored = $this->options[ Demand::OPTION ]['asins'] ?? array();
		$this->assertSame( array( (int) self::ISBN ), array_keys( $stored ), 'PHP macht aus dem Schlüssel eine Zahl.' );
		$this->assertSame( array( self::ISBN ), Demand::pending_asins( time() ) );

		// 2. Hintergrundlauf über den echten Hook-Callback (wie WP-Cron ihn aufruft).
		$this->cron = true;
		$callback   = RunLog::wrap( Refresher::HOOK, array( Refresher::class, 'run' ) );
		$callback( '' );
		$this->cron = false;

		$log = RunLog::current();
		$this->assertFalse( $log['aborted'], 'Lauf abgebrochen: ' . $log['error'] );
		$this->assertSame( '', $log['error'] );
		$this->assertSame( 1, $log['requests'] );
		$this->assertSame( Refresher::HOOK, $log['hook'] );
		$this->assertGreaterThan( 0, $log['started'] );
		$this->assertGreaterThanOrEqual( $log['started'], $log['finished'] );

		// 3. Die ASIN ging als Text an Amazon, nie als JSON-Zahl.
		$this->assertCount( 1, $this->sent );
		$this->assertSame( array( self::ISBN ), $this->sent[0]['itemIds'] );

		// 4. Gespeichert, aus der Warteliste genommen, Zähler „Anfragen heute“ gestiegen.
		$this->assertSame( 1, Usage::from_stored( $this->options[ Usage::OPTION ] ?? null, gmdate( 'Y-m-d' ) )->count );
		$this->assertSame( array(), Demand::pending_asins( time() ) );
		$this->assertSame( 1, $this->options[ Refresher::LOG_OPTION ]['saved'] ?? null );

		// 5. Besucherseite zeigt jetzt das Buch, auch wenn die ASIN als Zahl (Array-Schlüssel) ankommt.
		$row = Store::get( (int) self::ISBN );
		$this->assertNotNull( $row );
		$this->assertSame( self::ISBN, (string) $row['asin'] );
		$this->assertSame( 'Ein Buch mit ISBN als ASIN', $row['title'] );
	}

	/**
	 * Ein Fehler im Lauf bricht nicht WP-Cron ab, sondern landet im Protokoll (mit Startzeit, Anfragen, Abbruch).
	 */
	public function test_error_is_caught_and_logged(): void {
		$callback = RunLog::wrap(
			'bid_amazon_test',
			static function (): void {
				throw new \TypeError( 'BrauchIchDoch\\Sources\\Amazon\\Store::put(): Argument #1 ($asin) must be of type string, int given, called in /home/u1/public_html/wp-content/plugins/bid-sources/src/Amazon/Shelf.php on line 12' );
			}
		);
		$callback( '' );
		$log = RunLog::current();
		$this->assertTrue( $log['aborted'] );
		$this->assertSame( 'bid_amazon_test', $log['error_hook'] );
		$this->assertStringContainsString( 'TypeError: ', $log['error'] );
		$this->assertStringContainsString( 'must be of type string, int given', $log['error'] );
		$this->assertStringNotContainsString( '/home/u1', $log['error'], 'Keine Serverpfade im Admin.' );

		// Ein späterer erfolgreicher Lauf setzt „abgebrochen“ zurück, die letzte Fehlermeldung bleibt sichtbar.
		RunLog::wrap( 'bid_amazon_ok', static function (): void {} )( '' );
		$log = RunLog::current();
		$this->assertFalse( $log['aborted'] );
		$this->assertSame( 'bid_amazon_ok', $log['hook'] );
		$this->assertStringContainsString( 'int given', $log['error'] );
	}

	/**
	 * In der Warteschlange läuft nach einem Fehler in einem Schritt der nächste trotzdem, der Lauf gilt als abgebrochen.
	 */
	public function test_failing_step_does_not_stop_others(): void {
		$ran = array();
		RunLog::wrap(
			'bid_amazon_queue',
			static function () use ( &$ran ): void {
				RunLog::run(
					'regale',
					static function (): void {
						throw new \RuntimeException( 'kaputt' );
					}
				);
				RunLog::run(
					'einzelprodukte',
					static function () use ( &$ran ): void {
						$ran[] = 'einzelprodukte';
					}
				);
			}
		)( '' );
		$this->assertSame( array( 'einzelprodukte' ), $ran );
		$log = RunLog::current();
		$this->assertTrue( $log['aborted'] );
		$this->assertStringStartsWith( 'regale: RuntimeException: kaputt', $log['error'] );
	}

	/**
	 * Hilfsfunktionen vertragen ASINs als Zahl.
	 */
	public function test_helpers_accept_numeric_keys(): void {
		$this->assertSame( self::ISBN, Parser::asin( (int) self::ISBN ) );
		$this->assertSame( '', Parser::asin( 123 ) );
		$due = Freshness::due( array( self::ISBN => null ), time(), 5 );
		$this->assertSame( array( self::ISBN ), $due );
		$this->assertSame( array( self::ISBN ), Request::items( array( (int) self::ISBN ), 'tag-21' )['itemIds'] );
		$this->assertSame( array( self::ISBN ), Refresher::candidates( array_keys( array( self::ISBN => 1 ) ), array(), array(), time(), 10 ) );
		$this->assertSame( array( array( self::ISBN ) ), Refresher::batches( array_keys( array( self::ISBN => 1 ) ) ) );
	}
}
