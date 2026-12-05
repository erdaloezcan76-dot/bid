<?php
/**
 * Tests für die Stapel-Erzeugung von KI-Bildern.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\AiImages\Batch;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Auswahl der Bildplätze und Statuszeile.
 */
final class BatchTest extends TestCase {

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
	 * Beispiel-Bildplätze.
	 *
	 * @return list<array{key: string, type: string, open: bool}>
	 */
	private function rows(): array {
		$rows = array();
		foreach ( array( array( 'post:1', false ), array( 'post:2', true ), array( 'term:3', true ), array( 'term:4', false ), array( 'term:5', true ) ) as list( $key, $open ) ) {
			$rows[] = array(
				'key'  => $key,
				'type' => explode( ':', $key )[0],
				'open' => $open,
			);
		}
		return $rows;
	}

	/**
	 * Nur offene Bildplätze im gewählten Bereich, in Reihenfolge, begrenzt.
	 */
	public function test_select_open_targets(): void {
		$this->assertSame( array( 'post:2', 'term:3', 'term:5' ), Batch::select( $this->rows(), 'all', 0 ) );
		$this->assertSame( array( 'post:2' ), Batch::select( $this->rows(), 'worlds', 0 ) );
		$this->assertSame( array( 'term:3', 'term:5' ), Batch::select( $this->rows(), 'terms', 0 ) );
		$this->assertSame( array( 'post:2', 'term:3' ), Batch::select( $this->rows(), 'all', 2 ) );
		$this->assertSame( array( 'post:2', 'term:3', 'term:5' ), Batch::select( $this->rows(), 'unbekannt', 0 ) );
		$this->assertSame( array(), Batch::select( array(), 'all', 10 ) );
	}

	/**
	 * Statuszeile nennt Fortschritt und Grund für den Halt.
	 */
	public function test_status_text(): void {
		$state = array(
			'queue'   => array( 'term:5' ),
			'quality' => 'medium',
			'auto'    => false,
			'total'   => 3,
			'done'    => 1,
			'failed'  => 1,
			'last'    => 'Oberteile',
			'stopped' => '',
		);
		$this->assertSame( 'Stapel läuft: 1 von 3 Bildern fertig. 1 fehlgeschlagen, Grund steht in der Liste.', Batch::status_text( $state ) );
		$state['queue']   = array();
		$state['stopped'] = 'budget';
		$this->assertStringStartsWith( 'Stapel angehalten, das Monatsbudget ist erreicht.', Batch::status_text( $state ) );
		$state['stopped'] = '';
		$this->assertStringStartsWith( 'Stapel fertig.', Batch::status_text( $state ) );
		$state['total'] = 0;
		$this->assertSame( '', Batch::status_text( $state ) );
	}
}
