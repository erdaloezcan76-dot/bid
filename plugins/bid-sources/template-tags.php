<?php
/**
 * Template-Tags.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

if ( ! function_exists( 'bid_sources_loaded' ) ) {
	/**
	 * Erkennungsfunktion für den Systemstatus.
	 */
	function bid_sources_loaded(): bool {
		return true;
	}
}
