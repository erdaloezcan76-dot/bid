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
		$this->assertStringNotContainsString( 'checked', $html );
		$this->assertStringContainsString( 'class="bid-consent__button" data-bid-consent="reject">Nur notwendige', $html );
		$this->assertStringContainsString( 'class="bid-consent__button" data-bid-consent="accept">', $html );
		$this->assertStringContainsString( 'https://example.org/datenschutz/', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}
}
