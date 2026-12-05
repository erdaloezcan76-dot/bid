<?php
/**
 * Ziel eines KI-Bildes: ein Inhalt oder eine Kategorie.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

use WP_Post;
use WP_Term;

/**
 * Einheitliche Sicht auf Inhalte (Beiträge, Welten) und Kategorien (`bid_category`).
 */
final class Target {

	/**
	 * Konstruktor.
	 *
	 * @param string $type  `post` oder `term`.
	 * @param int    $id    ID.
	 * @param string $title Titel.
	 * @param string $slug  Slug.
	 * @param string $label Art für die Anzeige.
	 */
	public function __construct(
		public readonly string $type,
		public readonly int $id,
		public readonly string $title,
		public readonly string $slug,
		public readonly string $label
	) {}

	/**
	 * Schlüssel wie `post:12` oder `term:5`.
	 */
	public function key(): string {
		return $this->type . ':' . $this->id;
	}

	/**
	 * Zerlegt einen Schlüssel streng; null bei ungültiger Eingabe.
	 *
	 * @param mixed $key Eingabe.
	 * @return array{0: string, 1: int}|null
	 */
	public static function parse_key( mixed $key ): ?array {
		if ( ! is_string( $key ) || 1 !== preg_match( '/^(post|term):([1-9][0-9]{0,18})$/', $key, $match ) ) {
			return null;
		}
		return array( $match[1], (int) $match[2] );
	}

	/**
	 * Ziel aus einem Schlüssel, nur wenn es ein erlaubtes Ziel ist.
	 *
	 * @param mixed $key Schlüssel.
	 */
	public static function from_key( mixed $key ): ?self {
		$parsed = self::parse_key( $key );
		if ( null === $parsed ) {
			return null;
		}
		if ( 'post' === $parsed[0] ) {
			$post = get_post( $parsed[1] );
			return Images::is_target( $post ) ? self::from_post( $post ) : null;
		}
		$term = get_term( $parsed[1], Images::TAXONOMY );
		return $term instanceof WP_Term && Images::term_allowed( $term ) ? self::from_term( $term ) : null;
	}

	/**
	 * Ziel aus einem Inhalt.
	 *
	 * @param WP_Post $post Inhalt.
	 */
	public static function from_post( WP_Post $post ): self {
		$object = get_post_type_object( $post->post_type );
		return new self( 'post', $post->ID, get_the_title( $post ), $post->post_name, $object ? (string) $object->labels->singular_name : $post->post_type );
	}

	/**
	 * Ziel aus einer Kategorie.
	 *
	 * @param WP_Term $term Kategorie.
	 */
	public static function from_term( WP_Term $term ): self {
		return new self( 'term', $term->term_id, html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $term->slug, __( 'Kategorie', 'bid-core' ) );
	}

	/**
	 * Metawert lesen.
	 *
	 * @param string $key Schlüssel.
	 */
	public function get_meta( string $key ): string {
		$value = 'post' === $this->type ? get_post_meta( $this->id, $key, true ) : get_term_meta( $this->id, $key, true );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Metawert schreiben.
	 *
	 * @param string $key   Schlüssel.
	 * @param string $value Wert.
	 */
	public function set_meta( string $key, string $value ): void {
		if ( 'post' === $this->type ) {
			update_post_meta( $this->id, $key, $value );
		} else {
			update_term_meta( $this->id, $key, $value );
		}
	}

	/**
	 * Aktuelles Bild (Beitragsbild oder Kategoriebild).
	 */
	public function image_id(): int {
		return 'post' === $this->type ? (int) get_post_thumbnail_id( $this->id ) : (int) $this->get_meta( Images::TERM_IMAGE );
	}

	/**
	 * Bild setzen.
	 *
	 * @param int $attachment_id Anhang.
	 */
	public function set_image( int $attachment_id ): void {
		if ( 'post' === $this->type ) {
			set_post_thumbnail( $this->id, $attachment_id );
		} else {
			$this->set_meta( Images::TERM_IMAGE, (string) $attachment_id );
		}
		/**
		 * Ein Bild wurde einem Beitrag oder einer Kategorie zugeordnet (z. B. für den Seiten-Cache).
		 *
		 * @param string $type `post` oder `term`.
		 * @param int    $id   ID.
		 */
		do_action( 'bid_ai_image_set', $this->type, $this->id );
	}
}
