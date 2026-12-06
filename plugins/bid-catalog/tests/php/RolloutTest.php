<?php
/**
 * Tests für die gestaffelte Freigabe (ADR-0012).
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Catalog\Seo\Rollout;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Regeln, Rangfolge und Sitemap-Filter ohne Datenbank.
 */
final class RolloutTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Einstellungen: Standard an, 200 alle 3 Tage, Grenzen eingehalten.
	 */
	public function test_settings(): void {
		$this->assertSame(
			array(
				'enabled'  => true,
				'auto'     => true,
				'batch'    => 200,
				'interval' => 3,
			),
			Rollout::merge( array() )
		);
		$merged = Rollout::merge(
			array(
				'enabled'  => '0',
				'auto'     => '',
				'batch'    => '5000',
				'interval' => '0',
			)
		);
		$this->assertFalse( $merged['enabled'] );
		$this->assertFalse( $merged['auto'] );
		$this->assertSame( 1000, $merged['batch'] );
		$this->assertSame( 1, $merged['interval'] );
		$this->assertSame( 10, Rollout::merge( array( 'batch' => '3' ) )['batch'] );
	}

	/**
	 * Nur redaktionelle Inhalte ohne Freigabe werden zurückgehalten, und nur bei aktiver Staffelung.
	 */
	public function test_held(): void {
		$this->assertTrue( Rollout::held( true, 'post', '' ) );
		$this->assertTrue( Rollout::held( true, 'bid_guide', '' ) );
		$this->assertTrue( Rollout::held( true, 'bid_collection', '' ) );
		$this->assertFalse( Rollout::held( true, 'post', '2026-12-06 10:00:00' ) );
		$this->assertFalse( Rollout::held( false, 'post', '' ) );
		$this->assertFalse( Rollout::held( true, 'page', '' ) );
		$this->assertFalse( Rollout::held( true, 'bid_world', '' ) );
	}

	/**
	 * Punkte: Typ, Links, Umfang, FAQ, jeweils gedeckelt.
	 */
	public function test_score(): void {
		$this->assertSame(
			10,
			Rollout::score(
				array(
					'type'    => 'post',
					'inbound' => 0,
					'words'   => 100,
					'faq'     => false,
				)
			)
		);
		$this->assertSame(
			30 + 6 + 8 + 5,
			Rollout::score(
				array(
					'type'    => 'bid_guide',
					'inbound' => 2,
					'words'   => 1200,
					'faq'     => true,
				)
			)
		);
		$this->assertSame(
			20 + 30 + 15,
			Rollout::score(
				array(
					'type'    => 'bid_collection',
					'inbound' => 50,
					'words'   => 9000,
					'faq'     => false,
				)
			)
		);
	}

	/**
	 * Links werden je Quelle einmal gezählt, Selbstlinks und fremde Adressen nicht.
	 */
	public function test_count_inbound(): void {
		$paths    = array(
			1 => 'mode/regenjacke',
			2 => 'durchblick/regenjacken',
			3 => 'mode/softshell',
		);
		$contents = array(
			1 => '<a href="https://example.org/durchblick/regenjacken/">x</a><a href="/mode/regenjacke/">selbst</a>',
			2 => '<a href="https://example.org/mode/regenjacke/">a</a><a href="/mode/regenjacke/#faq">doppelt</a><a href="/mode/softshell/?x=1">b</a>',
			3 => '<a href="https://amazon.de/dp/123">extern</a><a href=\'/mode/regenjacke/\'>c</a>',
		);
		$this->assertSame(
			array(
				1 => 2,
				2 => 1,
				3 => 1,
			),
			Rollout::count_inbound( $contents, $paths )
		);
	}

	/**
	 * Rangfolge: Vorgezogene zuerst, dann reihum je Welt, in der Welt nach Punkten, ohne Welt am Ende jeder Runde.
	 */
	public function test_order(): void {
		$item  = static fn( int $id, int $world, int $score, bool $pin = false, string $date = '2026-12-01 00:00:00' ): array => array(
			'id'    => $id,
			'world' => $world,
			'score' => $score,
			'pin'   => $pin,
			'date'  => $date,
		);
		$items = array(
			$item( 1, 100, 10 ),
			$item( 2, 100, 40 ),
			$item( 3, 200, 20 ),
			$item( 4, 200, 20, false, '2026-11-01 00:00:00' ),
			$item( 5, 0, 99 ),
			$item( 6, 200, 1, true ),
			$item( 7, 100, 30 ),
		);
		$this->assertSame( array( 6, 2, 4, 5, 7, 3, 1 ), Rollout::order( $items, array( 100, 200 ) ) );
		$this->assertSame( array( 6, 4, 2, 5, 3, 7, 1 ), Rollout::order( $items, array( 200, 100 ) ) );
	}

	/**
	 * Fälligkeit: erste Charge sofort, danach nach dem Abstand (eine Stunde Spielraum).
	 */
	public function test_is_due(): void {
		$day = 86400;
		$now = 1_800_000_000;
		$this->assertTrue( Rollout::is_due( 0, $now, 3 ) );
		$this->assertFalse( Rollout::is_due( $now - 2 * $day, $now, 3 ) );
		$this->assertTrue( Rollout::is_due( $now - 3 * $day + 1800, $now, 3 ) );
		$this->assertTrue( Rollout::is_due( $now - $day, $now, 1 ) );
	}

	/**
	 * Sitemap: bei aktiver Staffelung nur freigegebene redaktionelle Inhalte; Seiten unverändert.
	 */
	public function test_sitemap_query(): void {
		Functions\when( 'get_option' )->justReturn( array() );
		$args = Rollout::filter_sitemap_query( array( 'meta_query' => array( 'relation' => 'AND' ) ), 'post' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Testdaten.
		$this->assertSame(
			array(
				'relation' => 'AND',
				array(
					'key'     => 'bid_released',
					'compare' => 'EXISTS',
				),
			),
			$args['meta_query']
		);
		$this->assertSame( array( 'x' => 1 ), Rollout::filter_sitemap_query( array( 'x' => 1 ), 'page' ) );

		Functions\when( 'get_option' )->justReturn( array( 'enabled' => '0' ) );
		$this->assertSame( array( 'x' => 1 ), Rollout::filter_sitemap_query( array( 'x' => 1 ), 'post' ) );
	}
}
