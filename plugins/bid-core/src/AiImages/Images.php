<?php
/**
 * KI-Bilder: Ziele, Motive, Entwürfe und Freigabe.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

use WP_Post;
use WP_Term;

/**
 * Verwaltet KI-Bilder für Produktwelten, Kategorien und einzelne Inhalte.
 *
 * Ein freigegebenes Bild wird Beitragsbild (Inhalte) oder Kategoriebild (Kategorien).
 * Inhalte ohne eigenes Bild zeigen das Bild ihrer Kategorie (Entscheidung E vom 29.11.2026).
 * KI-Bilder sind nur Stimmungsbilder, nie Produktfotos.
 */
final class Images {

	public const META_AI        = 'bid_ai_image';
	public const META_PROMPT    = 'bid_ai_prompt';
	public const META_DRAFT_FOR = 'bid_ai_draft_for';
	public const META_MOTIF     = 'bid_ai_motif';
	public const TERM_IMAGE     = 'bid_category_image';
	public const TAXONOMY       = 'bid_category';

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
	 * Motiv eines Ziels: gespeichert oder Vorschlag aus den Startinhalten.
	 *
	 * @param Target $target Ziel.
	 */
	public static function motif( Target $target ): string {
		$motif = self::clean_motif( $target->get_meta( self::META_MOTIF ) );
		if ( '' !== $motif ) {
			return $motif;
		}
		/**
		 * Vorschlag für ein Motiv, wenn keins gespeichert ist.
		 *
		 * @param string $motif  Vorschlag.
		 * @param Target $target Ziel.
		 */
		return self::clean_motif( apply_filters( 'bid_ai_default_motif', '', $target ) );
	}

	/**
	 * Alle Ziele: Produktwelten, dann Kategorien, dann Inhalte.
	 *
	 * @return list<Target>
	 */
	public static function targets(): array {
		$posts   = get_posts(
			array(
				'post_type'   => self::TYPES,
				'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'numberposts' => 100,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$worlds  = array();
		$content = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			if ( 'bid_world' === $post->post_type ) {
				$worlds[] = Target::from_post( $post );
			} else {
				$content[] = Target::from_post( $post );
			}
		}
		$terms = taxonomy_exists( self::TAXONOMY ) ? get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		) : array();
		$cats  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term instanceof WP_Term ) {
				$cats[] = Target::from_term( $term );
			}
		}
		return array_merge( $worlds, $cats, $content );
	}

	/**
	 * Wartende Entwürfe eines Ziels.
	 *
	 * @param Target $target Ziel.
	 * @return list<int>
	 */
	public static function drafts( Target $target ): array {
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
						'meta_value'  => $target->key(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- selten, nur im Admin.
					)
				)
			)
		);
	}

	/**
	 * Gibt einen Entwurf frei: wird Bild des Ziels, die anderen Entwürfe werden gelöscht.
	 *
	 * @param Target $target        Ziel.
	 * @param int    $attachment_id Entwurf.
	 * @param string $alt           Alt-Text.
	 */
	public static function approve( Target $target, int $attachment_id, string $alt ): bool {
		if ( (string) get_post_meta( $attachment_id, self::META_DRAFT_FOR, true ) !== $target->key() ) {
			return false;
		}
		delete_post_meta( $attachment_id, self::META_DRAFT_FOR );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		if ( 'post' === $target->type ) {
			wp_update_post(
				array(
					'ID'          => $attachment_id,
					'post_parent' => $target->id,
				)
			);
		}
		$target->set_image( $attachment_id );
		foreach ( self::drafts( $target ) as $other ) {
			wp_delete_attachment( $other, true );
		}
		return true;
	}

	/**
	 * Bild eines Inhalts: eigenes Beitragsbild, sonst das Bild seiner Kategorie oder deren Elternkategorie.
	 *
	 * @param int $post_id Inhalt.
	 */
	public static function image_for_post( int $post_id ): int {
		$own = (int) get_post_meta( $post_id, '_thumbnail_id', true );
		if ( $own > 0 ) {
			return $own;
		}
		return self::image_for_terms( taxonomy_exists( self::TAXONOMY ) ? get_the_terms( $post_id, self::TAXONOMY ) : false );
	}

	/**
	 * Erstes vorhandenes Kategoriebild aus einer Liste von Kategorien (mit Elternkategorien).
	 *
	 * @param mixed $terms Kategorien.
	 */
	public static function image_for_terms( mixed $terms ): int {
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			while ( $term instanceof WP_Term ) {
				$image = (int) get_term_meta( $term->term_id, self::TERM_IMAGE, true );
				if ( $image > 0 && wp_attachment_is_image( $image ) ) {
					return $image;
				}
				$term = $term->parent > 0 ? get_term( $term->parent, self::TAXONOMY ) : null;
			}
		}
		return 0;
	}
}
