<?php
/**
 * Tests für lesbare Fehlermeldungen von Amazon.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use BrauchIchDoch\Sources\Amazon\Client;
use PHPUnit\Framework\TestCase;

/**
 * Prüft, dass Meldungen aus Token- und API-Fehlern lesbar zusammengefasst werden.
 */
final class ClientMessageTest extends TestCase {

	/**
	 * Token-Fehler, API-Fehlerliste und leere Antwort.
	 */
	public function test_api_message(): void {
		$this->assertSame( 'invalid_client – Client authentication failed', Client::api_message( array( 'error' => 'invalid_client', 'error_description' => 'Client authentication failed' ) ) );
		$this->assertSame(
			'AssociateNotEligible – Your account is not eligible',
			Client::api_message(
				array(
					'errors' => array(
						array(
							'code'    => 'AssociateNotEligible',
							'message' => 'Your account is not eligible <b>',
						),
					),
				)
			)
		);
		$this->assertSame( '', Client::api_message( array() ) );
		$this->assertSame( 300, mb_strlen( Client::api_message( array( 'message' => str_repeat( 'x', 500 ) ) ) ) );
	}
}
