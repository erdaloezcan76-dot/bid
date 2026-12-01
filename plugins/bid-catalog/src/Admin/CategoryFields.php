<?php
/**
 * Zuordnung „Kategorie gehört zu Welt“.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Admin;

use BrauchIchDoch\Catalog\Domain\WorldRepository;
use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Auswahlfeld beim Anlegen und Bearbeiten einer Kategorie, Spalte in der Liste.
 */
final class CategoryFields {

	private const NONCE = 'bid_category_meta';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( Registry::CATEGORY . '_add_form_fields', array( $this, 'render_add' ) );
		add_action( Registry::CATEGORY . '_edit_form_fields', array( $this, 'render_edit' ) );
		add_action( 'created_' . Registry::CATEGORY, array( $this, 'save' ) );
		add_action( 'edited_' . Registry::CATEGORY, array( $this, 'save' ) );
		add_filter( 'manage_edit-' . Registry::CATEGORY . '_columns', array( $this, 'columns' ) );
		add_filter( 'manage_' . Registry::CATEGORY . '_custom_column', array( $this, 'column' ), 10, 3 );
		add_action( 'admin_menu', array( $this, 'menu' ), 19 );
	}

	/**
	 * Kategorien unter der BrauchIchDoch-Zentrale verlinken.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'Kategorien', 'bid-catalog' ), __( 'Kategorien', 'bid-catalog' ), 'manage_categories', 'edit-tags.php?taxonomy=' . Registry::CATEGORY );
	}

	/**
	 * Auswahl der Welten (alle, auch Entwürfe).
	 *
	 * @param int $selected Gewählte Welt.
	 */
	private function select( int $selected ): string {
		$html = '<select name="bid_world" id="bid_world"><option value="0">' . esc_html__( '– keine Welt –', 'bid-catalog' ) . '</option>';
		foreach ( ( new WorldRepository() )->all( false ) as $world ) {
			$label = 'publish' === $world['status'] ? $world['title'] : $world['title'] . ' (' . __( 'Entwurf', 'bid-catalog' ) . ')';
			$html .= '<option value="' . esc_attr( (string) $world['id'] ) . '"' . selected( $selected, $world['id'], false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * Feld beim Anlegen.
	 */
	public function render_add(): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		echo '<div class="form-field"><label for="bid_world">' . esc_html__( 'Produktwelt', 'bid-catalog' ) . '</label>';
		echo $this->select( 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in select() escaped.
		echo '<p>' . esc_html__( 'Unterkategorien erben die Welt der übergeordneten Kategorie, wenn hier nichts gewählt ist.', 'bid-catalog' ) . '</p></div>';
	}

	/**
	 * Feld beim Bearbeiten.
	 *
	 * @param \WP_Term $term Kategorie.
	 */
	public function render_edit( \WP_Term $term ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		echo '<tr class="form-field"><th scope="row"><label for="bid_world">' . esc_html__( 'Produktwelt', 'bid-catalog' ) . '</label></th><td>';
		echo $this->select( (int) get_term_meta( $term->term_id, WorldFields::CATEGORY_WORLD, true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in select() escaped.
		echo '</td></tr>';
		echo '<tr class="form-field"><th scope="row"><label for="bid_text_bottom">' . esc_html__( 'Text unten auf der Seite', 'bid-catalog' ) . '</label></th><td>';
		wp_editor(
			(string) get_term_meta( $term->term_id, WorldFields::CATEGORY_TEXT, true ),
			'bid_text_bottom',
			array(
				'textarea_name' => 'bid_text_bottom',
				'textarea_rows' => 10,
				'media_buttons' => false,
			)
		);
		echo '<p class="description">' . esc_html__( 'Erscheint unter Beiträgen und Produkten: Begriffe, Kaufhilfe, häufige Fragen. Die „Beschreibung“ oben erscheint im Kopf der Seite.', 'bid-catalog' ) . '</p></td></tr>';
	}

	/**
	 * Speichern.
	 *
	 * @param int $term_id Kategorie.
	 */
	public function save( int $term_id ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$world = isset( $_POST['bid_world'] ) ? absint( wp_unslash( $_POST['bid_world'] ) ) : 0;
		if ( $world > 0 && Registry::WORLD !== get_post_type( $world ) ) {
			$world = 0;
		}
		update_term_meta( $term_id, WorldFields::CATEGORY_WORLD, $world );
		if ( isset( $_POST['bid_text_bottom'] ) ) {
			update_term_meta( $term_id, WorldFields::CATEGORY_TEXT, wp_kses_post( wp_unslash( $_POST['bid_text_bottom'] ) ) );
		}
		wp_cache_delete( 'bid_world_rules', 'bid' );
	}

	/**
	 * Spalten der Liste.
	 *
	 * @param array<string, string> $columns Spalten.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		$columns['bid_world'] = __( 'Welt', 'bid-catalog' );
		return $columns;
	}

	/**
	 * Spalteninhalt.
	 *
	 * @param string $content Bisheriger Inhalt.
	 * @param string $column  Spalte.
	 * @param int    $term_id Kategorie.
	 */
	public function column( string $content, string $column, int $term_id ): string {
		if ( 'bid_world' !== $column ) {
			return $content;
		}
		$world = (int) get_term_meta( $term_id, WorldFields::CATEGORY_WORLD, true );
		return $world > 0 ? esc_html( get_the_title( $world ) ) : '–';
	}
}
