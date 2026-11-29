<?php
/**
 * Schalter „aktiv“ für redaktionelle Formate.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Admin;

use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Formate lassen sich im Admin umbenennen (WordPress-Standard) und abschalten (dieses Feld).
 */
final class FormatFields {

	private const NONCE = 'bid_format_meta';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( Registry::FORMAT . '_edit_form_fields', array( $this, 'render' ) );
		add_action( 'edited_' . Registry::FORMAT, array( $this, 'save' ) );
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
	}

	/**
	 * Formate unter der BrauchIchDoch-Zentrale verlinken.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'Formate', 'bid-catalog' ), __( 'Formate', 'bid-catalog' ), 'manage_categories', 'edit-tags.php?taxonomy=' . Registry::FORMAT );
	}

	/**
	 * Feld ausgeben.
	 *
	 * @param \WP_Term $term Format.
	 */
	public function render( \WP_Term $term ): void {
		$active = '0' !== (string) get_term_meta( $term->term_id, WorldFields::FORMAT_ACTIVE, true );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Aktiv', 'bid-catalog' ) . '</th><td>';
		echo '<label><input type="checkbox" name="bid_active" value="1" ' . checked( $active, true, false ) . '> ' . esc_html__( 'Format auf der Website verwenden', 'bid-catalog' ) . '</label>';
		echo '</td></tr>';
	}

	/**
	 * Speichern.
	 *
	 * @param int $term_id Format-ID.
	 */
	public function save( int $term_id ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		update_term_meta( $term_id, WorldFields::FORMAT_ACTIVE, isset( $_POST['bid_active'] ) ? '1' : '0' );
	}
}
