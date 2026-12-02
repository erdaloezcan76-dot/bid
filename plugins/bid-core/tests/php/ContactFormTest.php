<?php
/**
 * Tests für Kontaktformular und Aktualisierung der Seitenentwürfe.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Content\PageSeeder;
use BrauchIchDoch\Core\Legal\ContactForm;
use PHPUnit\Framework\TestCase;

/**
 * Eingaben, Zeitstempel, Empfänger und Regeln für Entwürfe.
 */
final class ContactFormTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_hash' )->alias( static fn( string $data ): string => md5( 'salt' . $data ) );
		Functions\when( 'sanitize_email' )->alias( 'trim' );
		Functions\when( 'is_email' )->alias( static fn( string $mail ): bool => false !== filter_var( $mail, FILTER_VALIDATE_EMAIL ) );
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
		Functions\when( 'sanitize_textarea_field' )->alias( 'trim' );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * E-Mail und Nachricht sind Pflicht, zu viele Links werden abgelehnt.
	 */
	public function test_validate(): void {
		$ok = ContactForm::validate(
			array(
				'bid_name'      => 'Alex',
				'bid_mail'      => 'alex@example.test',
				'bid_nachricht' => 'Eine Frage zum Impressum.',
			)
		);
		$this->assertSame( array(), $ok['errors'] );
		$this->assertSame( 'alex@example.test', $ok['data']['mail'] );

		$bad = ContactForm::validate(
			array(
				'bid_mail'      => 'kein-mail',
				'bid_nachricht' => 'kurz',
			)
		);
		$this->assertSame( array( 'mail', 'nachricht' ), $bad['errors'] );

		$spam = ContactForm::validate(
			array(
				'bid_mail'      => 'a@example.test',
				'bid_nachricht' => 'https://a.test https://b.test https://c.test https://d.test',
			)
		);
		$this->assertContains( 'links', $spam['errors'] );
	}

	/**
	 * Zeitstempel: echt, nicht zu frisch, nicht zu alt.
	 */
	public function test_token(): void {
		$now = 1800000000;
		$this->assertTrue( ContactForm::check_token( ContactForm::token( $now - 10 ), $now ) );
		$this->assertFalse( ContactForm::check_token( ContactForm::token( $now - 1 ), $now ) );
		$this->assertFalse( ContactForm::check_token( ContactForm::token( $now - 4 * 86400 ), $now ) );
		$this->assertFalse( ContactForm::check_token( ( $now - 10 ) . '.0000000000000000', $now ) );
		$this->assertFalse( ContactForm::check_token( 'x', $now ) );
	}

	/**
	 * Empfänger aus dem Filter, ohne gültige Adresse leer (dann wird nichts verschickt).
	 */
	public function test_inbox(): void {
		Functions\when( 'get_option' )->justReturn( 'admin@example.test' );
		Functions\when( 'apply_filters' )->returnArg( 2 );
		$this->assertSame( 'admin@example.test', ContactForm::inbox() );
		Functions\when( 'apply_filters' )->justReturn( 'kaputt' );
		$this->assertSame( '', ContactForm::inbox() );
	}

	/**
	 * Entwürfe nur ersetzen, wenn niemand sie bearbeitet hat.
	 */
	public function test_refresh_action(): void {
		$old = '<p>alt</p>';
		$new = '<p>neu</p>';
		$this->assertSame( 'published', PageSeeder::refresh_action( 'publish', $old, '', true, $new ) );
		$this->assertSame( 'current', PageSeeder::refresh_action( 'draft', $new, '', false, $new ) );
		$this->assertSame( 'update', PageSeeder::refresh_action( 'draft', $old, '', true, $new ) );
		$this->assertSame( 'edited', PageSeeder::refresh_action( 'draft', $old, '', false, $new ) );
		$this->assertSame( 'update', PageSeeder::refresh_action( 'draft', $old, md5( $old ), false, $new ) );
		$this->assertSame( 'edited', PageSeeder::refresh_action( 'draft', '<p>von Hand</p>', md5( $old ), true, $new ) );
	}
}
