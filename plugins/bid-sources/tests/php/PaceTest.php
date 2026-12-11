<?php
/**
 * Tests für Tempo, Tagesbudget und verteilte Erneuerung.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use BrauchIchDoch\Sources\Amazon\Backoff;
use BrauchIchDoch\Sources\Amazon\Pace;
use BrauchIchDoch\Sources\Amazon\ProductsPage;
use BrauchIchDoch\Sources\Amazon\RunLog;
use PHPUnit\Framework\TestCase;

/**
 * Nachtrag von E (08.12.2026): Drosselung, Verteilung über 24 Stunden, Hinweise, Tagesbudget je Seite.
 */
final class PaceTest extends TestCase {

	/**
	 * „RequestThrottled“ zählt als Drosselung, auch ohne HTTP 429.
	 */
	public function test_request_throttled_is_throttle(): void {
		$this->assertSame( Backoff::THROTTLE, Backoff::kind( 400, 'RequestThrottled – The request was denied due to request throttling.' ) );
		$this->assertSame( Backoff::THROTTLE, Backoff::kind( 503, 'TooManyRequests' ) );
		$this->assertSame( Backoff::THROTTLE, Backoff::kind( 429 ) );
		$this->assertSame( Backoff::AUTH, Backoff::kind( 403, 'AssociateNotEligible' ) );
	}

	/**
	 * Nach einer Drosselung gilt halbes Tempo nur am selben Tag.
	 */
	public function test_slow_only_today(): void {
		$this->assertTrue( Pace::slow_on( '2026-12-08', '2026-12-08' ) );
		$this->assertFalse( Pace::slow_on( '2026-12-07', '2026-12-08' ) );
		$this->assertFalse( Pace::slow_on( null, '2026-12-08' ) );
		$this->assertSame( 10, Pace::halve( 20, true ) );
		$this->assertSame( 20, Pace::halve( 20, false ) );
		$this->assertSame( 1, Pace::halve( 1, true ) );
	}

	/**
	 * Tagesbudget je Seite: 0 = keine eigene Grenze, sonst höchstens 8.640; Unsinn ergibt den Standard.
	 */
	public function test_site_budget_clean(): void {
		$this->assertSame( 2000, Pace::clean_budget( '2000' ) );
		$this->assertSame( 0, Pace::clean_budget( 0 ) );
		$this->assertSame( Pace::MAX_SITE_BUDGET, Pace::clean_budget( 99999 ) );
		$this->assertSame( Pace::DEFAULT_SITE_BUDGET, Pace::clean_budget( 'viel' ) );
	}

	/**
	 * 66 Regale mit 22 Stunden Frist: 3 Erneuerungen je Stunde, leere und wartende Boxen gehen vor und zählen nicht.
	 */
	public function test_spread_over_day(): void {
		$this->assertSame( 3, Pace::quota( 66, 22 ) );
		$this->assertSame( 1, Pace::quota( 5, 22 ) );
		$this->assertSame( 0, Pace::quota( 0, 22 ) );

		$boxes = array( 'term:7' => array( 'seen' => 1, 'pending' => true ) );
		$split = Pace::split( array( 5, 6, 7, 8, 9 ), $boxes, 'term', array( 9 => true ) );
		$this->assertSame( array( 7, 9 ), $split['urgent'] );
		$this->assertSame( array( 5, 6, 8 ), $split['renew'] );

		// Quote dieser Stunde schon verbraucht: nur dringende, kein baldiger Folgelauf für Erneuerungen.
		$pick = Pace::pick( $split, 0, 3 );
		$this->assertSame( array( 7, 9 ), $pick['ids'] );
		$this->assertSame( 0, $pick['renew'] );
		$this->assertFalse( $pick['more'] );

		// Eine Erneuerung frei.
		$pick = Pace::pick( $split, 1, 3 );
		$this->assertSame( array( 7, 9, 5 ), $pick['ids'] );
		$this->assertSame( 1, $pick['renew'] );

		// Mehr dringende als Platz: Folgelauf bald.
		$pick = Pace::pick( $split, 5, 1 );
		$this->assertSame( array( 7 ), $pick['ids'] );
		$this->assertTrue( $pick['more'] );
	}

	/**
	 * Stundenzähler beginnt in jeder neuen Stunde bei null.
	 */
	public function test_spread_state_resets_each_hour(): void {
		$stored = array(
			'hour' => '2026-12-08 13',
			'used' => array( 'terms' => 3 ),
		);
		$this->assertSame( 3, Pace::spread_state( $stored, '2026-12-08 13' )['used']['terms'] );
		$this->assertSame( array(), Pace::spread_state( $stored, '2026-12-08 14' )['used'] );
	}

	/**
	 * Rot bei gesperrtem Zugang, gelb bei Drosselung oder halbem Tempo, sonst nichts.
	 */
	public function test_notice_levels(): void {
		$state = static fn( string $kind ): array => array(
			'kind'   => $kind,
			'streak' => 1,
			'until'  => 0,
			'creds'  => '',
		);
		$this->assertSame( 'error', ProductsPage::notice_level( $state( Backoff::AUTH ), true, false ) );
		$this->assertSame( 'warning', ProductsPage::notice_level( $state( Backoff::THROTTLE ), true, false ) );
		$this->assertSame( 'warning', ProductsPage::notice_level( $state( '' ), false, true ) );
		$this->assertSame( '', ProductsPage::notice_level( $state( Backoff::AUTH ), false, false ) );
		$this->assertSame( '', ProductsPage::notice_level( $state( Backoff::SERVER ), true, false ) );
	}

	/**
	 * Laufprotokoll mit Start und Ende.
	 */
	public function test_run_log_has_end(): void {
		$log = RunLog::next( null, 'bid_amazon_queue', 1000, 1042, 7, '' );
		$this->assertSame( 1000, $log['started'] );
		$this->assertSame( 1042, $log['finished'] );
		$this->assertSame( 7, $log['requests'] );
		$this->assertFalse( $log['aborted'] );
	}
}
