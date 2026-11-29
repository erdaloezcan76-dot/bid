<?php
/**
 * Template-Tags.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

use BrauchIchDoch\Advisor\Discovery\Areas;
use BrauchIchDoch\Advisor\Discovery\Query;
use BrauchIchDoch\Advisor\Discovery\Render;
use BrauchIchDoch\Advisor\Interests;

if ( ! function_exists( 'bid_advisor_loaded' ) ) {
	/**
	 * Erkennungsfunktion für den Systemstatus.
	 */
	function bid_advisor_loaded(): bool {
		return true;
	}
}

if ( ! function_exists( 'bid_advisor_interest_picker' ) ) {
	/**
	 * Auswahl der Lieblingswelten als HTML. Leer, wenn keine Welt veröffentlicht ist.
	 */
	function bid_advisor_interest_picker(): string {
		$worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
		return Interests::render_picker( $worlds );
	}
}

if ( ! function_exists( 'bid_advisor_discovery' ) ) {
	/**
	 * Entdeckungsbereiche als HTML. Nur Bereiche mit genug belegten Treffern, sonst leer.
	 */
	function bid_advisor_discovery(): string {
		return Render::all( Areas::all(), array( Query::class, 'area' ) );
	}
}
