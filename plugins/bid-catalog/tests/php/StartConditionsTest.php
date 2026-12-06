<?php
/**
 * Tests für Startbedingungen und Sichtbarkeit.
 *
 * @package BrauchIchDoch\Catalog\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Catalog\Domain\StartConditions;
use BrauchIchDoch\Catalog\Domain\Visibility;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die reine Logik ohne Datenbank.
 */
final class StartConditionsTest extends TestCase {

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
	 * Unbekannte Schlüssel fallen weg, Werte werden begrenzt.
	 */
	public function test_sanitize_keeps_known_keys_and_clamps(): void {
		$clean = StartConditions::sanitize(
			array(
				'min_pages'     => '7',
				'min_partners'  => -3,
				'evil'          => 5,
				'min_knowledge' => 5000,
			)
		);
		$this->assertSame(
			array(
				'min_pages'       => 7,
				'min_collections' => 0,
				'min_knowledge'   => 999,
				'min_partners'    => 0,
			),
			$clean
		);
	}

	/**
	 * Erfüllte Bedingungen.
	 */
	public function test_evaluate_met(): void {
		$result = StartConditions::evaluate(
			array( 'min_pages' => 5, 'min_partners' => 1 ),
			array( 'min_pages' => 6, 'min_partners' => 2 )
		);
		$this->assertTrue( $result['met'] );
		$this->assertSame( array(), $result['missing'] );
	}

	/**
	 * Fehlende Werte werden mit Differenz gemeldet; die Zahl der Partner ist konfigurierbar.
	 */
	public function test_evaluate_reports_missing(): void {
		$result = StartConditions::evaluate(
			array( 'min_pages' => 5, 'min_collections' => 3, 'min_partners' => 2 ),
			array( 'min_pages' => 2, 'min_collections' => 3, 'min_partners' => 1 )
		);
		$this->assertFalse( $result['met'] );
		$this->assertSame( array( 'min_pages' => 3, 'min_partners' => 1 ), $result['missing'] );
	}

	/**
	 * Mindestwert 0 ist immer erfüllt.
	 */
	public function test_zero_conditions_are_met(): void {
		$this->assertTrue( StartConditions::evaluate( array(), array() )['met'] );
	}

	/**
	 * Nur veröffentlichte Welten sind öffentlich, sortiert nach Reihenfolge.
	 */
	public function test_only_published_worlds_are_public(): void {
		$this->assertTrue( Visibility::is_public( 'publish' ) );
		foreach ( array( 'draft', 'pending', 'private', 'future', 'trash' ) as $status ) {
			$this->assertFalse( Visibility::is_public( $status ), $status );
		}
		$sorted = Visibility::public_sorted(
			array(
				array( 'slug' => 'kaffee', 'status' => 'draft', 'order' => 1 ),
				array( 'slug' => 'gadgets', 'status' => 'publish', 'order' => 60 ),
				array( 'slug' => 'mode', 'status' => 'publish', 'order' => 10 ),
			)
		);
		$this->assertSame( array( 'mode', 'gadgets' ), array_column( $sorted, 'slug' ) );
	}

	/**
	 * Startdaten: sechs gleichberechtigte Welten, vorbereitete Welten gekennzeichnet, zwölf Formate plus „Dies oder das?“ (06.12.2026).
	 */
	public function test_seed_data_matches_decisions(): void {
		$dir     = dirname( __DIR__, 2 ) . '/data';
		$worlds  = json_decode( (string) file_get_contents( $dir . '/worlds.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$formats = json_decode( (string) file_get_contents( $dir . '/formats.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$main    = array_filter( $worlds['worlds'], static fn( array $w ): bool => ! $w['prepared'] );
		$this->assertCount( 6, $main );
		$this->assertCount( 13, $formats['formats'] );
		$this->assertContains( 'dies-oder-das', array_column( $formats['formats'], 'slug' ) );
		$slugs = array_column( $worlds['worlds'], 'slug' );
		$this->assertSame( count( $slugs ), count( array_unique( $slugs ) ) );
	}
}
