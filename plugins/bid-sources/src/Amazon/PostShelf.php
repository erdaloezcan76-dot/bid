<?php
/**
 * Eigenes Amazon-Regal je Beitrag.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use WP_Post;

/**
 * Feld „Amazon-Suchbegriffe für diesen Beitrag“ im Editor. Mit Suchbegriffen zeigt der Beitrag
 * Produkte genau zu seinem Thema statt des Regals seiner Kategorie. Die Suche läuft kurz nach dem
 * Speichern im Hintergrund und danach täglich mit den Kategorie-Regalen.
 */
final class PostShelf {

	public const HOOK  = 'bid_amazon_post_shelf';
	public const NONCE = 'bid_amazon_post_shelf_nonce';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
		add_action( self::HOOK, RunLog::wrap( self::HOOK, array( self::class, 'run' ) ) );
	}

	/**
	 * Kasten im Editor.
	 */
	public static function add_box(): void {
		foreach ( Shelf::POST_TYPES as $type ) {
			add_meta_box( 'bid-amazon-post-shelf', __( 'Amazon-Produkte zu diesem Beitrag', 'bid-sources' ), array( self::class, 'render' ), $type, 'side', 'low' );
		}
	}

	/**
	 * Feld ausgeben.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function render( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		$filled = (string) get_post_meta( $post->ID, Shelf::POST_FILLED, true );
		echo '<p><label for="bid-post-shelf-keywords">' . esc_html__( 'Suchbegriffe bei Amazon', 'bid-sources' ) . '</label>';
		echo '<input type="text" class="widefat" id="bid-post-shelf-keywords" name="bid_amazon_post_keywords" value="' . esc_attr( Shelf::post_keywords( $post->ID ) ) . '" placeholder="' . esc_attr__( 'z. B. Fusselrasierer', 'bid-sources' ) . '" /></p>';
		echo '<p class="description">' . esc_html__( 'Leer: Unter dem Beitrag erscheint das Regal seiner Kategorie.', 'bid-sources' );
		if ( '' !== $filled ) {
			/* translators: 1: Datum, 2: Anzahl Produkte. */
			echo ' ' . esc_html( sprintf( __( 'Zuletzt gesucht: %1$s, %2$d Produkte.', 'bid-sources' ), wp_date( 'd.m.Y H:i', (int) strtotime( $filled ) ), count( Shelf::post_asins( $post->ID ) ) ) );
		}
		echo '</p>';
	}

	/**
	 * Suchbegriffe speichern; bei Änderung die Suche im Hintergrund einplanen.
	 *
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, Shelf::POST_TYPES, true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$keywords = Shelf::clean_keywords( sanitize_text_field( wp_unslash( $_POST['bid_amazon_post_keywords'] ?? '' ) ) );
		if ( Shelf::post_keywords( $post_id ) === $keywords ) {
			return;
		}
		self::set( $post_id, $keywords );
	}

	/**
	 * Suchbegriffe setzen, alte Treffer verwerfen und die Suche einplanen.
	 *
	 * @param int    $post_id  Beitrag.
	 * @param string $keywords Suchbegriffe (leer schaltet das eigene Regal aus).
	 * @param bool   $now      Suche gleich einplanen (sonst übernimmt die Erstfüllung in Etappen).
	 */
	public static function set( int $post_id, string $keywords, bool $now = true ): void {
		delete_post_meta( $post_id, Shelf::POST_AUTO );
		delete_post_meta( $post_id, Shelf::POST_FILLED );
		delete_post_meta( $post_id, DefaultKeywords::META_TRIED );
		if ( '' === $keywords ) {
			delete_post_meta( $post_id, Shelf::POST_KEYWORDS );
			return;
		}
		update_post_meta( $post_id, Shelf::POST_KEYWORDS, $keywords );
		if ( $now && Credentials::configured() && ! wp_next_scheduled( self::HOOK, array( $post_id ) ) ) {
			wp_schedule_single_event( time() + 20, self::HOOK, array( $post_id ) );
		}
	}

	/**
	 * Hintergrundlauf für einen Beitrag.
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function run( int $post_id ): void {
		if ( Credentials::configured() && ! Client::paused() ) {
			Shelf::fill_post( (int) $post_id );
		}
	}
}
