<?php
/**
 * Kernsatz eines Beitrags: ein kurzer Satz für die Textkachel.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

use WP_Post;

/**
 * Feld „Kernsatz“ im Editor. Das Theme zeigt ihn auf Karten ohne Bild und im Kasten „Kurz gesagt“.
 *
 * Ohne Kernsatz nimmt das Theme den ersten Satz des Auszugs.
 */
final class Kernsatz {

	public const META  = 'bid_kernsatz';
	public const MAX   = 120;
	public const TYPES = array( 'post', 'bid_guide', 'bid_collection' );

	private const NONCE = 'bid_kernsatz_nonce';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
	}

	/**
	 * Meta-Feld anmelden (auch für die REST-API des Editors).
	 */
	public static function register_meta(): void {
		foreach ( self::TYPES as $type ) {
			register_post_meta(
				$type,
				self::META,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => array( self::class, 'clean' ),
					'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
				)
			);
		}
	}

	/**
	 * Bereinigt einen Kernsatz: eine Zeile, ohne HTML, höchstens 120 Zeichen.
	 *
	 * @param mixed $value Eingabe.
	 */
	public static function clean( mixed $value ): string {
		$value = is_string( $value ) ? wp_strip_all_tags( $value ) : '';
		return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $value ) ), 0, self::MAX );
	}

	/**
	 * Kasten im Editor.
	 */
	public static function add_box(): void {
		add_meta_box( 'bid-kernsatz', __( 'Kernsatz', 'bid-core' ), array( self::class, 'render' ), self::TYPES, 'side', 'high' );
	}

	/**
	 * Kasten ausgeben.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function render( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		printf(
			'<textarea name="bid_kernsatz" rows="3" maxlength="%1$d" style="width:100%%">%2$s</textarea><p class="description">%3$s</p>',
			(int) self::MAX,
			esc_textarea( (string) get_post_meta( $post->ID, self::META, true ) ),
			esc_html__( 'Ein kurzer Satz, der den Beitrag auf den Punkt bringt. Er steht groß auf der Karte und oben im Beitrag unter „Kurz gesagt“. Beiträge haben kein eigenes Bild.', 'bid-core' )
		);
	}

	/**
	 * Speichern.
	 *
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! in_array( $post->post_type, self::TYPES, true ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$value = self::clean( sanitize_textarea_field( wp_unslash( $_POST['bid_kernsatz'] ?? '' ) ) );
		if ( '' === $value ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		update_post_meta( $post_id, self::META, $value );
	}

	/**
	 * Kernsatz eines Beitrags; ohne gepflegten Satz der erste Satz des Auszugs, sonst leer.
	 *
	 * @param int    $post_id Beitrag.
	 * @param string $excerpt Auszug.
	 */
	public static function for_post( int $post_id, string $excerpt ): string {
		$own = self::clean( get_post_meta( $post_id, self::META, true ) );
		return '' !== $own ? $own : self::first_sentence( $excerpt );
	}

	/**
	 * Erster Satz eines Textes, höchstens 120 Zeichen (dann am Wortende gekürzt).
	 *
	 * @param string $text Text.
	 */
	public static function first_sentence( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		if ( 1 === preg_match( '/^(.+?[.!?])(\s|$)/u', $text, $match ) ) {
			$text = $match[1];
		}
		if ( mb_strlen( $text ) > self::MAX ) {
			$cut  = mb_substr( $text, 0, self::MAX - 1 );
			$text = rtrim( (string) preg_replace( '/\s+\S*$/u', '', $cut ), ' ,;:' ) . '…';
		}
		return $text;
	}
}
