<?php
/**
 * Tests für Selbstheilung, zügiges Laden, Tempo nach Drosselung und Laufanzeige (11.12.2026).
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use BrauchIchDoch\Sources\Amazon\Demand;
use BrauchIchDoch\Sources\Amazon\Pace;
use BrauchIchDoch\Sources\Amazon\Parser;
use BrauchIchDoch\Sources\Amazon\RunGuard;
use BrauchIchDoch\Sources\Amazon\RunLog;
use BrauchIchDoch\Sources\Amazon\Throttle;
use PHPUnit\Framework\TestCase;

/**
 * Anlass: Auf brauchichdoch.de waren am 11.12. nur 41 von 600 Boxen gefüllt, 176 Anfragen bis zum Nachmittag.
 */
final class HealTest extends TestCase {

	/**
	 * Grundlage für heal_at().
	 *
	 * @param array<string, mixed> $change Abweichungen.
	 * @return array{configured: bool, scheduled: bool, locked: bool, open: bool, budget: bool, paused_until: int, last: int, burst: bool}
	 */
	private function situation( array $change = array() ): array {
		/**
		 * Lage für den Test.
		 *
		 * @var array{configured: bool, scheduled: bool, locked: bool, open: bool, budget: bool, paused_until: int, last: int, burst: bool} $s
		 */
		$s = array_merge(
			array(
				'configured'   => true,
				'scheduled'    => false,
				'locked'       => false,
				'open'         => true,
				'budget'       => true,
				'paused_until' => 0,
				'last'         => 0,
				'burst'        => false,
			),
			$change
		);
		return $s;
	}

	/**
	 * Selbstheilung: offen, nichts geplant, kein Lauf aktiv → gleich einplanen; sonst nicht.
	 */
	public function test_heal_schedules_when_work_is_left(): void {
		$now = 1_800_000_000;
		$this->assertSame( $now, Demand::heal_at( $this->situation(), $now ) );
		$this->assertSame( 0, Demand::heal_at( $this->situation( array( 'scheduled' => true ) ), $now ), 'Schon geplant.' );
		$this->assertSame( 0, Demand::heal_at( $this->situation( array( 'locked' => true ) ), $now ), 'Lauf aktiv.' );
		$this->assertSame( 0, Demand::heal_at( $this->situation( array( 'open' => false ) ), $now ), 'Nichts offen.' );
		$this->assertSame( 0, Demand::heal_at( $this->situation( array( 'budget' => false ) ), $now ), 'Tagesbudget erreicht.' );
		$this->assertSame( 0, Demand::heal_at( $this->situation( array( 'configured' => false ) ), $now ), 'Kein Zugang.' );
	}

	/**
	 * Nach einer Pause geht es von selbst weiter; normal höchstens alle 5 Minuten, beim zügigen Laden sofort.
	 */
	public function test_heal_respects_pause_and_gap(): void {
		$now = 1_800_000_000;
		$this->assertSame( $now + 605, Demand::heal_at( $this->situation( array( 'paused_until' => $now + 600 ) ), $now ) );
		$this->assertSame( 0, Demand::heal_at( $this->situation( array( 'last' => $now - 60 ) ), $now ) );
		$this->assertSame( $now, Demand::heal_at( $this->situation( array( 'last' => $now - 300 ) ), $now ) );
		$this->assertSame( $now, Demand::heal_at( $this->situation( array( 'last' => $now - 20, 'burst' => true ) ), $now ) );
	}

	/**
	 * Zügiges Laden: 100 Anfragen und 40 Sekunden je Lauf, sonst 15 und 20; nach Drosselung halbes Budget.
	 */
	public function test_run_limits(): void {
		$this->assertSame( array( 'budget' => 15, 'seconds' => 20 ), RunGuard::limits( 15, false, false ) );
		$this->assertSame( array( 'budget' => 100, 'seconds' => 40 ), RunGuard::limits( 15, true, false ) );
		$this->assertSame( array( 'budget' => 50, 'seconds' => 40 ), RunGuard::limits( 15, true, true ) );
		$this->assertSame( array( 'budget' => 7, 'seconds' => 20 ), RunGuard::limits( 15, false, true ) );
		$this->assertTrue( RunGuard::within( 50, 100, 30.0, 40 ) );
		$this->assertFalse( RunGuard::within( 50, 100, 40.0, 40 ) );
		$this->assertFalse( RunGuard::within( 50, 100, 25.0 ), 'Ohne Angabe gelten 20 Sekunden.' );
	}

	/**
	 * Zügiges Laden gilt höchstens 2 Stunden.
	 */
	public function test_burst_window(): void {
		$now = 1_800_000_000;
		$this->assertTrue( Pace::burst_on( $now + 3600, $now ) );
		$this->assertTrue( Pace::burst_on( $now + Pace::BURST_SECONDS, $now ) );
		$this->assertFalse( Pace::burst_on( $now + Pace::BURST_SECONDS + 1, $now ), 'Nie länger als 2 Stunden.' );
		$this->assertFalse( Pace::burst_on( $now - 1, $now ) );
		$this->assertFalse( Pace::burst_on( false, $now ) );
	}

	/**
	 * Nach „RequestThrottled“ bis Mitternacht 4 Sekunden Abstand, sonst 1,1; Drosselungen werden gezählt.
	 */
	public function test_slow_gap_and_counter(): void {
		$this->assertSame( 4.0, Throttle::gap( true ) );
		$this->assertSame( 1.1, Throttle::gap( false ) );
		$this->assertSame( 1, Pace::slow_state( '2026-12-11', '2026-12-11' )['count'], 'Alter Speicherstand (nur Datum).' );
		$this->assertSame( 3, Pace::slow_state( array( 'day' => '2026-12-11', 'count' => 3 ), '2026-12-11' )['count'] );
		$this->assertSame( 0, Pace::slow_state( array( 'day' => '2026-12-10', 'count' => 3 ), '2026-12-11' )['count'] );
		$this->assertTrue( Pace::slow_on( array( 'day' => '2026-12-11', 'count' => 1 ), '2026-12-11' ) );
		$this->assertFalse( Pace::slow_on( array( 'day' => '2026-12-10', 'count' => 9 ), '2026-12-11' ), 'Am nächsten Tag wieder normal.' );
		$this->assertGreaterThanOrEqual( 100, Throttle::DEFAULT_LIMIT, 'Das Fenster ist nur noch Notbremse.' );
	}

	/**
	 * Tagesbudget: Standard, 0 = nur Kontingent des Zugangs, Höchstwert 8.640.
	 */
	public function test_daily_budget(): void {
		$this->assertSame( Pace::DEFAULT_SITE_BUDGET, Pace::clean_budget( null ) );
		$this->assertSame( 0, Pace::clean_budget( '0' ) );
		$this->assertSame( 8640, Pace::clean_budget( 20000 ) );
		$this->assertSame( 8640, Pace::effective_limit( 8640, 0 ) );
		$this->assertSame( 1500, Pace::effective_limit( 8640, 1500 ) );
		$this->assertSame( 100, Pace::effective_limit( 100, 1500 ) );
	}

	/**
	 * Laufanzeige: läuft, vom Server abgebrochen (ohne Ende nach 2 Minuten), Fehler, ok.
	 */
	public function test_run_status(): void {
		$now   = 1_800_000_000;
		$state = RunLog::started( RunLog::state( null ), 'bid_amazon_queue', $now - 30 );
		$this->assertSame( 0, $state['finished'] );
		$this->assertSame( 'running', RunLog::status( $state, $now ) );
		$this->assertSame( 'killed', RunLog::status( $state, $now + 200 ) );
		$done = RunLog::next( $state, 'bid_amazon_queue', $now - 30, $now - 5, 12, '' );
		$this->assertSame( 'ok', RunLog::status( $done, $now ) );
		$this->assertSame( 12, $done['requests'] );
		$fail = RunLog::next( $state, 'bid_amazon_queue', $now - 30, $now - 5, 3, 'RuntimeException: kaputt' );
		$this->assertSame( 'error', RunLog::status( $fail, $now ) );
		$this->assertSame( 'ok', RunLog::status( RunLog::state( array( 'started' => $now - 999, 'finished' => $now - 990 ) ), $now ), 'Alter Eintrag mit Ende.' );
	}

	/**
	 * Die erste Warnung eines Laufs wird ohne Serverpfad gespeichert.
	 */
	public function test_first_warning_is_recorded_without_paths(): void {
		RunLog::reset();
		$this->assertFalse( RunLog::warning( E_WARNING, 'Undefined array key 2', '/home/u1/public_html/wp-content/plugins/x/Parser.php', 221 ) );
		RunLog::warning( E_WARNING, 'zweite', '/a/b.php', 1 );
		$clean = RunLog::clean( 'Fehler in /home/u1/public_html/wp-content/plugins/x/Shelf.php hier' );
		$this->assertSame( 'Fehler in Shelf.php hier', $clean );
		$next = RunLog::next( null, 'h', 1, 2, 0, '', 'PHP-Warnung: Undefined array key 2 (Parser.php:221)' );
		$this->assertStringContainsString( 'Parser.php:221', $next['warning'] );
		$this->assertStringNotContainsString( '/home/', $next['warning'] );
		RunLog::reset();
	}

	/**
	 * Maße mit unterschiedlichen Einheiten erzeugen keine Warnung mehr (Parser Zeile 221).
	 */
	public function test_mixed_units_without_warning(): void {
		$item  = array(
			'itemInfo' => array(
				'productInfo' => array(
					'itemDimensions' => array(
						'length' => array(
							'displayValue' => 30,
							'unit'         => 'centimeters',
						),
						'width'  => array(
							'displayValue' => 20,
							'unit'         => 'centimeters',
						),
						'height' => array(
							'displayValue' => 5,
							'unit'         => 'millimeters',
						),
					),
				),
			),
		);
		$specs = Parser::specs( $item );
		$this->assertSame( '30 cm × 20 cm × 5 mm', $specs['dimensions'] ?? '' );
	}
}
