<?php
/**
 * KI-Bilder: Ziele, Motive, Entwürfe und Freigabe als Beitragsbild.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

use WP_Post;

/**
 * Verwaltet KI-Bilder für Beiträge, Kaufberatungen, Kollektionen und Produktwelten.
 *
 * Ein freigegebenes Bild wird zum Beitragsbild. KI-Bilder sind nur Stimmungsbilder,
 * nie Produktfotos (Entscheidung E vom 29.11.2026).
 */
final class Images {

	public const META_AI        = 'bid_ai_image';
	public const META_PROMPT    = 'bid_ai_prompt';
	public const META_DRAFT_FOR = 'bid_ai_draft_for';
	public const META_MOTIF     = 'bid_ai_motif';

	/**
	 * Inhaltstypen, die ein KI-Bild bekommen können.
	 *
	 * @var list<string>
	 */
	public const TYPES = array( 'post', 'bid_guide', 'bid_collection', 'bid_world' );

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_filter( 'image_editor_output_format', array( self::class, 'webp_output' ) );
	}

	/**
	 * Hochgeladene JPEG- und PNG-Bilder werden in den Unterformaten als WebP gespeichert.
	 *
	 * @param mixed $formats Zuordnung Quell-MIME => Ziel-MIME.
	 * @return array<string, string>
	 */
	public static function webp_output( mixed $formats ): array {
		$formats = is_array( $formats ) ? $formats : array();
		if ( ! function_exists( 'wp_image_editor_supports' ) || ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			return $formats;
		}
		$formats['image/jpeg'] = 'image/webp';
		$formats['image/png']  = 'image/webp';
		return $formats;
	}

	/**
	 * Ob ein Anhang ein KI-Bild ist.
	 *
	 * @param int $attachment_id Anhang.
	 */
	public static function is_ai( int $attachment_id ): bool {
		return $attachment_id > 0 && '1' === (string) get_post_meta( $attachment_id, self::META_AI, true );
	}

	/**
	 * Ob ein Inhalt ein KI-Bild bekommen kann.
	 *
	 * @param mixed $post Inhalt.
	 */
	public static function is_target( mixed $post ): bool {
		return $post instanceof WP_Post && in_array( $post->post_type, self::TYPES, true ) && 'trash' !== $post->post_status;
	}

	/**
	 * Bereinigt ein Motiv (englisch, eine Zeile, höchstens 400 Zeichen).
	 *
	 * @param mixed $motif Eingabe.
	 */
	public static function clean_motif( mixed $motif ): string {
		$motif = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( is_string( $motif ) ? $motif : '' ) ) );
		return mb_substr( $motif, 0, 400 );
	}

	/**
	 * Motiv eines Inhalts: gespeichert oder Vorschlag aus den Startinhalten.
	 *
	 * @param WP_Post $post Inhalt.
	 */
	public static function motif( WP_Post $post ): string {
		$motif = self::clean_motif( get_post_meta( $post->ID, self::META_MOTIF, true ) );
		if ( '' !== $motif ) {
			return $motif;
		}
		/**
		 * Vorschlag für ein Motiv, wenn keins gespeichert ist.
		 *
		 * @param string  $motif Vorschlag.
		 * @param WP_Post $post  Inhalt.
		 */
		return self::clean_motif( apply_filters( 'bid_ai_default_motif', '', $post ) );
	}

	/**
	 * Inhalte, die ein KI-Bild bekommen können, Produktwelten zuerst.
	 *
	 * @return list<WP_Post>
	 */
	public static function targets(): array {
		$posts = get_posts(
			array(
				'post_type'   => self::TYPES,
				'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'numberposts' => 300,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$posts = array_values( array_filter( $posts, static fn( mixed $post ): bool => $post instanceof WP_Post ) );
		usort( $posts, static fn( WP_Post $a, WP_Post $b ): int => (int) ( 'bid_world' !== $a->post_type ) <=> (int) ( 'bid_world' !== $b->post_type ) );
		return $posts;
	}

	/**
	 * Wartende Entwürfe eines Inhalts.
	 *
	 * @param int $post_id Inhalt.
	 * @return list<int>
	 */
	public static function drafts( int $post_id ): array {
		return array_values(
			array_map(
				'intval',
				get_posts(
					array(
						'post_type'   => 'attachment',
						'post_status' => 'inherit',
						'numberposts' => 20,
						'fields'      => 'ids',
						'meta_key'    => self::META_DRAFT_FOR, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- selten, nur im Admin.
						'meta_value'  => (string) $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- selten, nur im Admin.
					)
				)
			)
		);
	}

	/**
	 * Gibt einen Entwurf frei: wird Beitragsbild, die anderen Entwürfe werden gelöscht.
	 *
	 * @param int    $post_id       Inhalt.
	 * @param int    $attachment_id Entwurf.
	 * @param string $alt           Alt-Text.
	 */
	public static function approve( int $post_id, int $attachment_id, string $alt ): bool {
		if ( (string) $post_id !== (string) get_post_meta( $attachment_id, self::META_DRAFT_FOR, true ) ) {
			return false;
		}
		delete_post_meta( $attachment_id, self::META_DRAFT_FOR );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		wp_update_post(
			array(
				'ID'          => $attachment_id,
				'post_parent' => $post_id,
			)
		);
		set_post_thumbnail( $post_id, $attachment_id );
		foreach ( self::drafts( $post_id ) as $other ) {
			wp_delete_attachment( $other, true );
		}
		return true;
	}
}
