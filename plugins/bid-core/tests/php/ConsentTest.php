<?php
/**
 * Tests für den Einwilligungs-Banner.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Privacy\Consent;
use PHPUnit\Framework\TestCase;

/**
 * Stufen bereinigen, Banner ohne Vorauswahl, beide Knöpfe gleichwertig.
 */
final class ConsentTest extends TestCase {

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
	 * Nur gültige Schlüssel mit Namen; „notwendig“ braucht keine Einwilligung.
	 */
	public function test_sanitize_categories(): void {
		$clean = Consent::sanitize_categories(
			array(
				'statistics' => array(
					'label' => 'Statistik',
					'text'  => ' Klicks ',
				),
				'necessary'  => array( 'label' => 'Notwendig' ),
				'Bad Key'    => array( 'label' => 'x' ),
				'media'      => array( 'label' => '' ),
				5            => array( 'label' => 'y' ),
			)
		);
		$this->assertSame(
			array(
				'statistics' => array(
					'label' => 'Statistik',
					'text'  => 'Klicks',
				),
			),
			$clean
		);
		$this->assertSame( array(), Consent::sanitize_categories( 'kaputt' ) );
	}

	/**
	 * Ohne angemeldete Stufe kein Banner.
	 */
	public function test_inactive_without_categories(): void {
		Functions\when( 'apply_filters' )->justReturn( array() );
		$this->assertFalse( Consent::active() );
	}

	/**
	 * Banner: versteckt bis zum Skript, keine vorausgewählten Kästchen, beide Wege gleich gestaltet.
	 */
	public function test_banner_html(): void {
		$html = Consent::banner_html(
			array(
				'statistics' => array(
					'label' => 'Statistik',
					'text'  => '<b>Klicks</b>',
				),
			),
			'https://example.org/datenschutz/'
		);
		$this->assertStringContainsString( ' hidden>', $html );
		$this->assertDoesNotMatchRegularExpression( '/data-bid-consent-choice="[a-z]+" checked/', $html );
		$this->assertStringContainsString( 'data-bid-consent="accept">Alle akzeptieren', $html );
		$this->assertStringContainsString( 'class="bid-consent__button" data-bid-consent="reject">Nur notwendige', $html );
		$this->assertStringContainsString( 'class="bid-consent__button" data-bid-consent="accept">', $html );
		$this->assertStringContainsString( 'https://example.org/datenschutz/', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	/**
	 * Eine neue Stufe ändert die gespeicherte Version, die Reihenfolge nicht.
	 */
	public function test_storage_version(): void {
		$one = Consent::storage_version( '1', array( 'statistics' ) );
		$two = Consent::storage_version( '1', array( 'media', 'statistics' ) );
		$this->assertNotSame( $one, $two );
		$this->assertSame( $two, Consent::storage_version( '1', array( 'statistics', 'media' ) ) );
		$this->assertStringStartsWith( '1.', $one );
	}

	/**
	 * Abdruck je Stufe: Änderung an einer Stufe lässt die andere unberührt.
	 */
	public function test_category_hashes(): void {
		$media = array(
			'label' => 'Externe Medien',
			'text'  => 'Bilder',
		);

		$one = Consent::category_hashes(
			'1',
			array(
				'media'      => $media,
				'statistics' => array(
					'label' => 'Statistik',
					'text'  => 'Klicks',
				),
			)
		);

		$two = Consent::category_hashes(
			'1',
			array(
				'media'      => $media,
				'statistics' => array(
					'label' => 'Statistik',
					'text'  => 'Klicks und Aufrufe',
				),
			)
		);
		$this->assertSame( $one['media'], $two['media'] );
		$this->assertNotSame( $one['statistics'], $two['statistics'] );
		$this->assertNotSame( $one['media'], Consent::category_hashes( '2', array( 'media' => $media ) )['media'] );
	}

	/**
	 * Jede Stufe einzeln wählbar, ohne Vorauswahl, dazu „Auswahl speichern“.
	 */
	public function test_banner_choices(): void {
		$html = Consent::banner_html(
			array(
				'media'      => array(
					'label' => 'Externe Medien',
					'text'  => '',
				),
				'statistics' => array(
					'label' => 'Statistik',
					'text'  => '',
				),
			),
			''
		);
		$this->assertStringContainsString( 'data-bid-consent-choice="media"', $html );
		$this->assertStringContainsString( 'data-bid-consent-choice="statistics"', $html );
		$this->assertStringContainsString( 'data-bid-consent="save"', $html );
		$this->assertDoesNotMatchRegularExpression( '/data-bid-consent-choice="[a-z]+" checked/', $html );
		$this->assertStringContainsString( 'Externe Medien und Statistik', $html );
		$this->assertStringContainsString( 'id="bid-consent-details" hidden', $html );
		$this->assertStringContainsString( 'autocomplete="off"', $html );
		$this->assertStringNotContainsString( 'data-bid-consent-state', $html );
	}
}
