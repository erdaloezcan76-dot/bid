<?php
/**
 * Veröffentlichungsprüfung im Editor und als Sperre beim Veröffentlichen.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Admin;

use BrauchIchDoch\Catalog\Domain\PublishCheck;
use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Zeigt Befunde je Inhalt, verhindert bei Fehlern die Veröffentlichung und bietet die Einstellungen.
 */
final class PublishCheckBox {

	private const SLUG   = 'bid-publish-check';
	private const ACTION = 'bid_publish_check_save';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'admin_menu', array( $this, 'menu' ), 21 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save_settings' ) );
	}

	/**
	 * Sperre für alle Wege (Block-Editor über REST, Schnellbearbeitung, Planung, WP-CLI), auch außerhalb des Admins.
	 */
	public static function register_guards(): void {
		foreach ( Registry::CONTENT_TYPES as $type ) {
			add_filter( 'rest_pre_insert_' . $type, array( self::class, 'guard_rest' ) );
		}
		add_filter( 'wp_insert_post_data', array( self::class, 'guard_insert' ) );
	}

	/**
	 * Gespeicherte Einstellungen.
	 *
	 * @return array{min_words: array<string, int>, claims: string[]}
	 */
	public static function settings(): array {
		$stored = get_option( PublishCheck::OPTION, array() );
		return PublishCheck::settings( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Kasten im Editor.
	 */
	public function add_box(): void {
		foreach ( Registry::CONTENT_TYPES as $type ) {
			add_meta_box( 'bid-publish-check', __( 'Veröffentlichungsprüfung', 'bid-catalog' ), array( $this, 'render_box' ), $type, 'side', 'high' );
		}
	}

	/**
	 * Befunde zum gespeicherten Stand anzeigen.
	 *
	 * @param \WP_Post $post Inhalt.
	 */
	public function render_box( \WP_Post $post ): void {
		$findings = PublishCheck::run( self::input( $post ), self::settings() );
		if ( array() === $findings ) {
			echo '<p>' . esc_html__( 'Keine Befunde beim zuletzt gespeicherten Stand.', 'bid-catalog' ) . '</p>';
			return;
		}
		echo '<ul>';
		foreach ( $findings as $finding ) {
			$label = 'error' === $finding['level'] ? __( 'Sperrt die Veröffentlichung', 'bid-catalog' ) : __( 'Hinweis', 'bid-catalog' );
			echo '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $finding['message'] ) . '</li>';
		}
		echo '</ul><p class="description">' . esc_html__( 'Geprüft wird der zuletzt gespeicherte Stand.', 'bid-catalog' ) . '</p>';
	}

	/**
	 * Prüfdaten zu einem gespeicherten Inhalt.
	 *
	 * @param \WP_Post $post Inhalt.
	 * @return array{type: string, content: string, excerpt: string, has_world: bool, world_public: bool}
	 */
	public static function input( \WP_Post $post ): array {
		$world = self::world_of( $post->ID );
		return array(
			'type'         => $post->post_type,
			'content'      => $post->post_content,
			'excerpt'      => $post->post_excerpt,
			'has_world'    => null !== $world,
			'world_public' => null !== $world && 'publish' === $world->post_status,
		);
	}

	/**
	 * Welt über die Kategorien, Unterkategorien erben von oben.
	 *
	 * @param int $post_id Inhalt.
	 */
	private static function world_of( int $post_id ): ?\WP_Post {
		$terms = get_the_terms( $post_id, Registry::CATEGORY );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$current = $term;
			for ( $depth = 0; $depth < 6 && $current instanceof \WP_Term; $depth++ ) {
				$world_id = (int) get_term_meta( $current->term_id, WorldFields::CATEGORY_WORLD, true );
				if ( $world_id > 0 ) {
					$world = get_post( $world_id );
					return $world instanceof \WP_Post ? $world : null;
				}
				$current = $current->parent > 0 ? get_term( $current->parent, Registry::CATEGORY ) : null;
			}
		}
		return null;
	}

	/**
	 * Fehler beim Veröffentlichen über den Block-Editor als Meldung zurückgeben.
	 *
	 * @param \stdClass|\WP_Error $prepared Vorbereiteter Inhalt.
	 * @return \stdClass|\WP_Error
	 */
	public static function guard_rest( $prepared ) {
		if ( ! $prepared instanceof \stdClass ) {
			return $prepared;
		}
		$id     = (int) ( $prepared->ID ?? 0 );
		$status = isset( $prepared->post_status ) ? (string) $prepared->post_status : (string) get_post_status( $id );
		if ( ! in_array( $status, array( 'publish', 'future' ), true ) ) {
			return $prepared;
		}
		$content = isset( $prepared->post_content ) ? (string) $prepared->post_content : self::stored_content( $id );
		$errors  = self::errors( $content );
		if ( array() === $errors ) {
			return $prepared;
		}
		return new \WP_Error( 'bid_publish_blocked', implode( ' ', $errors ), array( 'status' => 400 ) );
	}

	/**
	 * Rückfallebene für alle anderen Wege: bei Fehlern bleibt der Inhalt „Ausstehend“.
	 *
	 * @param array<string, mixed> $data Bereinigte Daten (mit Slashes).
	 * @return array<string, mixed>
	 */
	public static function guard_insert( array $data ): array {
		$type = (string) ( $data['post_type'] ?? '' );
		if ( ! in_array( $type, Registry::CONTENT_TYPES, true ) || ! in_array( (string) ( $data['post_status'] ?? '' ), array( 'publish', 'future' ), true ) ) {
			return $data;
		}
		if ( array() !== self::errors( (string) wp_unslash( (string) ( $data['post_content'] ?? '' ) ) ) ) {
			$data['post_status'] = 'pending';
		}
		return $data;
	}

	/**
	 * Nur die sperrenden Befunde.
	 *
	 * @param string $content Inhalt.
	 * @return string[]
	 */
	private static function errors( string $content ): array {
		$messages = array();
		foreach ( PublishCheck::run( array( 'content' => $content ) ) as $finding ) {
			if ( 'error' === $finding['level'] ) {
				$messages[] = $finding['message'];
			}
		}
		return $messages;
	}

	/**
	 * Gespeicherter Inhalt, wenn die Anfrage keinen mitschickt.
	 *
	 * @param int $post_id Inhalt.
	 */
	private static function stored_content( int $post_id ): string {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		return $post instanceof \WP_Post ? $post->post_content : '';
	}

	/**
	 * Einstellungsseite.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'Veröffentlichungsprüfung', 'bid-catalog' ), __( 'Prüfung', 'bid-catalog' ), 'manage_options', self::SLUG, array( $this, 'render_settings' ) );
	}

	/**
	 * Einstellungen ausgeben.
	 */
	public function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		$labels   = array(
			'post'           => __( 'Beitrag', 'bid-catalog' ),
			'bid_guide'      => __( 'Kaufberatung', 'bid-catalog' ),
			'bid_collection' => __( 'Kollektion', 'bid-catalog' ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'Veröffentlichungsprüfung', 'bid-catalog' ) . '</h1>';
		echo '<p>' . esc_html__( 'Fest eingebaut und nicht abschaltbar: Ein Eurobetrag im selben Abschnitt wie ein Amazon-Produkt verhindert die Veröffentlichung. Alles andere sind Hinweise im Editor.', 'bid-catalog' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<h2>' . esc_html__( 'Mindestlänge in Wörtern (0 = keine Prüfung)', 'bid-catalog' ) . '</h2><table class="form-table">';
		foreach ( $settings['min_words'] as $type => $value ) {
			echo '<tr><th scope="row">' . esc_html( $labels[ $type ] ?? $type ) . '</th><td><input type="number" min="0" max="5000" name="min_words[' . esc_attr( $type ) . ']" value="' . esc_attr( (string) $value ) . '" /></td></tr>';
		}
		echo '</table><h2>' . esc_html__( 'Begriffe, die einen Datenbeleg brauchen', 'bid-catalog' ) . '</h2>';
		echo '<textarea name="claims" rows="8" class="large-text">' . esc_textarea( implode( "\n", $settings['claims'] ) ) . '</textarea><p class="description">' . esc_html__( 'Ein Begriff je Zeile.', 'bid-catalog' ) . '</p>';
		submit_button( __( 'Speichern', 'bid-catalog' ) );
		echo '</form></div>';
	}

	/**
	 * Einstellungen speichern.
	 */
	public function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-catalog' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$min_words = isset( $_POST['min_words'] ) && is_array( $_POST['min_words'] ) ? array_map( 'absint', wp_unslash( $_POST['min_words'] ) ) : array();
		$claims    = isset( $_POST['claims'] ) ? sanitize_textarea_field( wp_unslash( $_POST['claims'] ) ) : '';
		$lines     = preg_split( '/\R/u', $claims );
		update_option(
			PublishCheck::OPTION,
			PublishCheck::settings(
				array(
					'min_words' => $min_words,
					'claims'    => array_map( 'sanitize_text_field', false === $lines ? array() : $lines ),
				)
			),
			false
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&updated=1' ) );
		exit;
	}
}
