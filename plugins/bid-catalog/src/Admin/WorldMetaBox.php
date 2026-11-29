<?php
/**
 * Einstellungen je Produktwelt im Editor.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Admin;

use BrauchIchDoch\Catalog\Domain\StartConditions;
use BrauchIchDoch\Catalog\Domain\WorldRules;
use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Kurzbeschreibung, erlaubte Partner, Startbedingungen, Feed-Regeln, Ausschlüsse und Amazon-Suche.
 */
final class WorldMetaBox {

	private const NONCE = 'bid_world_meta';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes_' . Registry::WORLD, array( $this, 'add' ) );
		add_action( 'save_post_' . Registry::WORLD, array( $this, 'save' ), 10, 2 );
		add_filter( 'manage_' . Registry::WORLD . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . Registry::WORLD . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
	}

	/**
	 * Box hinzufügen.
	 */
	public function add(): void {
		add_meta_box( 'bid-world-settings', __( 'Einstellungen der Produktwelt', 'bid-catalog' ), array( $this, 'render' ), Registry::WORLD, 'normal', 'high' );
	}

	/**
	 * Verfügbare Partner (kommen aus bid-affiliate).
	 *
	 * @return array<string, string> Slug => Name.
	 */
	public static function partner_choices(): array {
		/**
		 * Partner, die einer Welt zugeordnet werden können.
		 *
		 * @param array<string, string> $choices Slug => Name.
		 */
		$choices = apply_filters( 'bid_partner_choices', array() );
		return is_array( $choices ) ? array_map( 'strval', $choices ) : array();
	}

	/**
	 * Box ausgeben.
	 *
	 * @param \WP_Post $post Welt.
	 */
	public function render( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		$tagline    = (string) get_post_meta( $post->ID, WorldFields::TAGLINE, true );
		$partners   = (array) get_post_meta( $post->ID, WorldFields::PARTNERS, true );
		$conditions = StartConditions::sanitize( (array) get_post_meta( $post->ID, WorldFields::CONDITIONS, true ) );

		echo '<p><label for="bid_tagline"><strong>' . esc_html__( 'Kurzbeschreibung', 'bid-catalog' ) . '</strong></label><br>';
		echo '<input type="text" class="widefat" id="bid_tagline" name="bid_tagline" value="' . esc_attr( $tagline ) . '"></p>';

		echo '<p><strong>' . esc_html__( 'Partner in dieser Welt', 'bid-catalog' ) . '</strong></p>';
		$choices = self::partner_choices();
		if ( array() === $choices ) {
			echo '<p>' . esc_html__( 'Noch keine Partner angelegt (BrauchIchDoch → Partner).', 'bid-catalog' ) . '</p>';
		}
		foreach ( $choices as $slug => $name ) {
			printf(
				'<label style="margin-right:16px"><input type="checkbox" name="bid_partners[]" value="%1$s" %2$s> %3$s</label>',
				esc_attr( $slug ),
				checked( in_array( $slug, $partners, true ), true, false ),
				esc_html( $name )
			);
		}

		echo '<p style="margin-top:16px"><strong>' . esc_html__( 'Startbedingungen (Mindestwerte vor der Veröffentlichung)', 'bid-catalog' ) . '</strong></p>';
		foreach ( StartConditions::labels() as $key => $label ) {
			printf(
				'<label style="display:inline-block;margin-right:16px"><input type="number" min="0" max="999" name="bid_conditions[%1$s]" value="%2$d" style="width:70px"> %3$s</label>',
				esc_attr( $key ),
				(int) $conditions[ $key ],
				esc_html( $label )
			);
		}
		echo '<p class="description">' . esc_html__( 'Unveröffentlichte Welten erscheinen nirgends öffentlich. Die Bedingungen sind ein Hinweis für die Redaktion.', 'bid-catalog' ) . '</p>';

		foreach ( self::rule_fields() as $key => $field ) {
			$value = WorldRules::lines( (array) get_post_meta( $post->ID, $key, true ) );
			printf(
				'<p style="margin-top:16px"><label for="%1$s"><strong>%2$s</strong></label><br><textarea class="widefat" rows="4" id="%1$s" name="%1$s">%3$s</textarea><span class="description">%4$s</span></p>',
				esc_attr( $key ),
				esc_html( $field['label'] ),
				esc_textarea( implode( "\n", $value ) ),
				esc_html( $field['hint'] )
			);
		}
	}

	/**
	 * Listenfelder der Welt (eine Angabe je Zeile).
	 *
	 * @return array<string, array{label: string, hint: string}>
	 */
	public static function rule_fields(): array {
		return array(
			WorldFields::FEED_RULES      => array(
				'label' => __( 'Feed-Regeln', 'bid-catalog' ),
				'hint'  => __( 'Ein Begriff je Zeile. Passt er zur Kategorie eines Partnerartikels, gehört der Artikel in diese Welt. Mit „titel:“ davor wird der Produkttitel geprüft. Die erste passende Welt in der Menüreihenfolge gewinnt.', 'bid-catalog' ),
			),
			WorldFields::EXCLUDE         => array(
				'label' => __( 'Ausschlussliste', 'bid-catalog' ),
				'hint'  => __( 'Ein Begriff je Zeile. Artikel mit diesem Begriff in Kategorie oder Titel kommen nie in diese Welt.', 'bid-catalog' ),
			),
			WorldFields::AMAZON_KEYWORDS => array(
				'label' => __( 'Amazon-Suchbegriffe', 'bid-catalog' ),
				'hint'  => __( 'Ein Suchbegriff je Zeile, für die spätere automatische Amazon-Suche dieser Welt.', 'bid-catalog' ),
			),
			WorldFields::BROWSE_NODES    => array(
				'label' => __( 'Amazon Browse Nodes', 'bid-catalog' ),
				'hint'  => __( 'Eine Amazon-Kategorie-ID je Zeile (nur Ziffern).', 'bid-catalog' ),
			),
		);
	}

	/**
	 * Speichern.
	 *
	 * @param int      $post_id Welt-ID.
	 * @param \WP_Post $post    Welt.
	 */
	public function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) || Registry::WORLD !== $post->post_type ) {
			return;
		}

		$tagline = isset( $_POST['bid_tagline'] ) ? sanitize_text_field( wp_unslash( $_POST['bid_tagline'] ) ) : '';
		update_post_meta( $post_id, WorldFields::TAGLINE, $tagline );

		$allowed  = array_keys( self::partner_choices() );
		$partners = isset( $_POST['bid_partners'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['bid_partners'] ) ) : array();
		update_post_meta( $post_id, WorldFields::PARTNERS, array_values( array_intersect( $partners, $allowed ) ) );

		$raw = isset( $_POST['bid_conditions'] ) ? map_deep( (array) wp_unslash( $_POST['bid_conditions'] ), 'absint' ) : array();
		update_post_meta( $post_id, WorldFields::CONDITIONS, StartConditions::sanitize( $raw ) );

		foreach ( array_keys( self::rule_fields() ) as $key ) {
			$text  = isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
			$lines = WorldFields::BROWSE_NODES === $key ? WorldRules::nodes( $text ) : WorldRules::lines( $text );
			update_post_meta( $post_id, $key, $lines );
		}

		wp_cache_delete( 'bid_worlds_public', 'bid' );
		wp_cache_delete( 'bid_world_rules', 'bid' );
		wp_cache_delete( 'bid_worlds_all', 'bid' );
	}

	/**
	 * Spalten der Liste.
	 *
	 * @param array<string, string> $columns Spalten.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		$columns['bid_partners'] = __( 'Partner', 'bid-catalog' );
		return $columns;
	}

	/**
	 * Spalteninhalt.
	 *
	 * @param string $column  Spalte.
	 * @param int    $post_id Welt-ID.
	 */
	public function column( string $column, int $post_id ): void {
		if ( 'bid_partners' !== $column ) {
			return;
		}
		$partners = (array) get_post_meta( $post_id, WorldFields::PARTNERS, true );
		$choices  = self::partner_choices();
		$names    = array_map( static fn( $slug ): string => $choices[ $slug ] ?? (string) $slug, $partners );
		echo esc_html( array() === $names ? __( 'Noch kein Partner', 'bid-catalog' ) : implode( ' · ', $names ) );
	}
}
