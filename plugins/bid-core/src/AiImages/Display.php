<?php
/**
 * Kennzeichnung „KI“ an Beitragsbildern.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

/**
 * Setzt an jedes KI-Beitragsbild einen sichtbaren Hinweis „KI“ und lässt Inhalte das Kategoriebild erben.
 */
final class Display {

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_filter( 'post_thumbnail_html', array( self::class, 'filter_thumbnail' ), 10, 3 );
		add_filter( 'post_thumbnail_id', array( self::class, 'inherit_thumbnail' ), 10, 2 );
	}

	/**
	 * Inhalte ohne eigenes Beitragsbild zeigen auf der Website das Bild ihrer Kategorie.
	 *
	 * Gilt nur außerhalb des Admins, damit im Editor sichtbar bleibt, ob ein eigenes Bild gesetzt ist.
	 *
	 * @param mixed $thumbnail_id Beitragsbild oder 0.
	 * @param mixed $post         Inhalt.
	 */
	public static function inherit_thumbnail( mixed $thumbnail_id, mixed $post ): int {
		$thumbnail_id = is_numeric( $thumbnail_id ) ? (int) $thumbnail_id : 0;
		if ( $thumbnail_id > 0 || is_admin() || ! Images::is_target( $post ) ) {
			return $thumbnail_id;
		}
		return Images::image_for_terms( taxonomy_exists( Images::TAXONOMY ) ? get_the_terms( $post, Images::TAXONOMY ) : false );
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
