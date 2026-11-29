<?php
/**
 * Template-Tags für Theme und andere Plugins.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

use BrauchIchDoch\Core\AiImages\Display;
use BrauchIchDoch\Core\AiImages\Images;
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

if ( ! function_exists( 'bid_core_term_image' ) ) {
	/**
	 * Bild einer Kategorie (mit Elternkategorien). KI-Bilder tragen den Hinweis „KI“.
	 *
	 * @param int    $term_id Kategorie.
	 * @param string $size    Bildgröße.
	 * @return string HTML oder leer.
	 */
	function bid_core_term_image( int $term_id, string $size = 'large' ): string {
		$term     = get_term( $term_id, Images::TAXONOMY );
		$image_id = Images::image_for_terms( $term instanceof WP_Term ? array( $term ) : array() );
		if ( $image_id <= 0 ) {
			return '';
		}
		$html = wp_get_attachment_image( $image_id, $size, false, array( 'loading' => 'lazy' ) );
		return Images::is_ai( $image_id ) && '' !== $html ? Display::wrap( $html ) : $html;
	}
}

if ( ! function_exists( 'bid_core_consent_active' ) ) {
	/**
	 * Läuft etwas, das eine Einwilligung braucht (z. B. Statistik)? Dann zeigt das Theme den Link „Datenschutz-Einstellungen“.
	 */
	function bid_core_consent_active(): bool {
		return \BrauchIchDoch\Core\Privacy\Consent::active();
	}
}
