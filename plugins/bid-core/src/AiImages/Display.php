<?php
/**
 * Kennzeichnung „KI“ an Beitragsbildern.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

/**
 * Setzt an jedes KI-Beitragsbild einen sichtbaren Hinweis „KI“.
 */
final class Display {

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_filter( 'post_thumbnail_html', array( self::class, 'filter_thumbnail' ), 10, 3 );
	}

	/**
	 * Kennzeichnung als HTML.
	 */
	public static function badge(): string {
		return '<span class="bid-ki__badge" title="' . esc_attr__( 'Mit künstlicher Intelligenz erstelltes Bild', 'bid-core' ) . '">' . esc_html__( 'KI', 'bid-core' ) . '</span>';
	}

	/**
	 * Umschließt ein KI-Beitragsbild mit der Kennzeichnung.
	 *
	 * @param mixed $html          Bild-HTML.
	 * @param mixed $post_id       Inhalt.
	 * @param mixed $attachment_id Anhang.
	 */
	public static function filter_thumbnail( mixed $html, mixed $post_id, mixed $attachment_id ): string {
		$html = is_string( $html ) ? $html : '';
		if ( '' === $html || (int) $post_id <= 0 || ! Images::is_ai( (int) $attachment_id ) ) {
			return $html;
		}
		return self::wrap( $html );
	}

	/**
	 * Bild mit Kennzeichnung.
	 *
	 * @param string $html Bild-HTML.
	 */
	public static function wrap( string $html ): string {
		return '<span class="bid-ki">' . $html . self::badge() . '</span>';
	}
}
