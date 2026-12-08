<?php
/**
 * Fazit-Stempel eines Beitrags: „Brauch ich doch!“, „Brauch ich nicht“ oder „Kommt drauf an“.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

use WP_Post;

/**
 * Feld „Fazit-Stempel“ im Editor. Das Theme zeigt den Stempel auf der Karte und im Kasten „Kurz gesagt“.
 *
 * Der Stempel ist das Fazit des Textes, gesetzt von der Redaktion, nie ein Test und nie automatisch aus
 * Produktdaten. Ohne eigene Wahl gilt die Vorgabe des Formats: „Brauch ich doch!“ und „Brauch ich wirklich nicht“
 * tragen ihr Urteil schon im Namen, „Dies oder das?“ und „Teuer oder günstig?“ enden immer mit „Kommt drauf an“.
 * Alle anderen Formate haben ohne Wahl keinen Stempel. „Kein Stempel“ schaltet ihn je Beitrag ab.
 */
final class Verdict {

	public const META  = 'bid_verdict';
	public const TYPES = array( 'post', 'bid_guide', 'bid_collection' );

	/** Auswahl „Kein Stempel“ (überschreibt die Vorgabe des Formats). */
	public const NONE = 'keiner';

	/**
	 * Vorgabe je Format (Slug des Formats → Stempel).
	 */
	public const BY_FORMAT = array(
		'brauch-ich-doch'           => 'doch',
		'brauch-ich-wirklich-nicht' => 'nicht',
		'dies-oder-das'             => 'kommt-drauf-an',
		'teuer-oder-guenstig'       => 'kommt-drauf-an',
	);

	private const NONCE = 'bid_verdict_nonce';

	/**
	 * Stempel mit Beschriftung.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'doch'           => __( 'Brauch ich doch!', 'bid-core' ),
			'nicht'          => __( 'Brauch ich nicht', 'bid-core' ),
			'kommt-drauf-an' => __( 'Kommt drauf an', 'bid-core' ),
		);
	}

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
	 * Bereinigt eine Auswahl: einer der Stempel, „keiner“ oder leer (= Vorgabe des Formats).
	 *
	 * @param mixed $value Eingabe.
	 */
	public static function clean( mixed $value ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		return in_array( $value, array( 'doch', 'nicht', 'kommt-drauf-an', self::NONE ), true ) ? $value : '';
	}

	/**
	 * Stempel aus Auswahl und Format (ohne WordPress testbar). Leer heißt: kein Stempel.
	 *
	 * @param string $chosen Gespeicherte Auswahl (bereinigt).
	 * @param string $format Slug des Formats.
	 */
	public static function resolve( string $chosen, string $format ): string {
		$chosen = self::clean( $chosen );
		if ( self::NONE === $chosen ) {
			return '';
		}
		if ( '' !== $chosen ) {
			return $chosen;
		}
		return self::BY_FORMAT[ $format ] ?? '';
	}

	/**
	 * Stempel eines Beitrags (Schlüssel doch, nicht, kommt-drauf-an) oder leer.
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function for_post( int $post_id ): string {
		$terms  = taxonomy_exists( 'bid_format' ) ? get_the_terms( $post_id, 'bid_format' ) : false;
		$format = is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof \WP_Term ? $terms[0]->slug : '';
		return self::resolve( (string) get_post_meta( $post_id, self::META, true ), $format );
	}

	/**
	 * Kasten im Editor.
	 */
	public static function add_box(): void {
		add_meta_box( 'bid-verdict', __( 'Fazit-Stempel', 'bid-core' ), array( self::class, 'render' ), self::TYPES, 'side', 'high' );
	}

	/**
	 * Kasten ausgeben.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function render( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		$current = self::clean( get_post_meta( $post->ID, self::META, true ) );
		$options = array( '' => __( 'Vorgabe des Formats', 'bid-core' ) ) + self::labels() + array( self::NONE => __( 'Kein Stempel', 'bid-core' ) );
		echo '<select name="bid_verdict" style="width:100%">';
		foreach ( $options as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $value ), selected( $current, (string) $value, false ), esc_html( $label ) );
		}
		echo '</select><p class="description">' . esc_html__( 'Das Fazit des Textes als Stempel auf der Karte und unter „Kurz gesagt“. Kein Test, nur die ehrliche Antwort des Beitrags. Vorgabe: „Brauch ich doch!“ und „Brauch ich wirklich nicht“ wie das Format, „Dies oder das?“ und „Teuer oder günstig?“ = „Kommt drauf an“, sonst keiner.', 'bid-core' ) . '</p>';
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
		$value = self::clean( sanitize_key( wp_unslash( $_POST['bid_verdict'] ?? '' ) ) );
		if ( '' === $value ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		update_post_meta( $post_id, self::META, $value );
	}
}
