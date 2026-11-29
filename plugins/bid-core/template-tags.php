<?php
/**
 * Template-Tags für Theme und andere Plugins.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

use BrauchIchDoch\Core\Privacy\ExternalMedia;

if ( ! function_exists( 'bid_core_external_image' ) ) {
	/**
	 * Platzhalter für ein externes Bild, das erst nach Einwilligung lädt.
	 *
	 * @param string $url      Bildadresse (https).
	 * @param string $alt      Alternativtext.
	 * @param string $provider Anbieter.
	 */
	function bid_core_external_image( string $url, string $alt, string $provider ): string {
		return ExternalMedia::placeholder( $url, $alt, $provider );
	}
}
