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
	 * Bild einer Hauptkategorie. Unterkategorien haben nie ein Bild. KI-Bilder tragen den Hinweis „KI“.
	 *
	 * @param int    $term_id Kategorie.
	 * @param string $size    Bildgröße.
	 * @param bool   $eager   Oben auf der Seite (sofort laden), sonst verzögert.
	 * @return string HTML oder leer.
	 */
	function bid_core_term_image( int $term_id, string $size = 'large', bool $eager = true ): string {
		$term     = get_term( $term_id, Images::TAXONOMY );
		$image_id = Images::image_for_term( $term );
		if ( $image_id <= 0 ) {
			return '';
		}
		$html = wp_get_attachment_image( $image_id, $size, false, $eager ? array( 'fetchpriority' => 'high' ) : array( 'loading' => 'lazy' ) );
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

if ( ! function_exists( 'bid_core_kernsatz' ) ) {
	/**
	 * Kernsatz eines Beitrags (gepflegt oder erster Satz des Auszugs). Reiner Text, nicht escaped.
	 *
	 * @param int $post_id Beitrag.
	 */
	function bid_core_kernsatz( int $post_id ): string {
		return \BrauchIchDoch\Core\Content\Kernsatz::for_post( $post_id, (string) get_the_excerpt( $post_id ) );
	}
}

if ( ! function_exists( 'bid_core_verdict' ) ) {
	/**
	 * Fazit-Stempel eines Beitrags: Schlüssel (doch, nicht, kommt-drauf-an) und Beschriftung, ohne Stempel null.
	 * Gesetzt von der Redaktion oder als Vorgabe des Formats, nie aus Produktdaten.
	 *
	 * @param int $post_id Beitrag.
	 * @return array{key: string, label: string}|null
	 */
	function bid_core_verdict( int $post_id ): ?array {
		$key    = \BrauchIchDoch\Core\Content\Verdict::for_post( $post_id );
		$labels = \BrauchIchDoch\Core\Content\Verdict::labels();
		return isset( $labels[ $key ] ) ? array(
			'key'   => $key,
			'label' => $labels[ $key ],
		) : null;
	}
}

if ( ! function_exists( 'bid_core_related_posts' ) ) {
	/**
	 * Gepflegte verwandte Beiträge (Feld `bid_related`), nur veröffentlichte.
	 *
	 * @param int $post_id Beitrag.
	 * @return list<WP_Post>
	 */
	function bid_core_related_posts( int $post_id ): array {
		return \BrauchIchDoch\Core\Content\Links::related( $post_id );
	}
}
