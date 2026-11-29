<?php
/**
 * Partner je Seite abschalten.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Admin;

use BrauchIchDoch\Affiliate\Domain\PartnerStore;

/**
 * Kasten „Partner auf dieser Seite“ im Editor. Gespeichert werden nur die abgeschalteten Partner.
 */
final class PageSwitches {

	public const META = 'bid_partners_off';

	private const NONCE = 'bid_partners_off_box';

	/**
	 * Inhaltstypen mit Kasten.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = function_exists( 'bid_catalog_content_types' ) ? bid_catalog_content_types() : array( 'post' );
		return array_values( array_unique( array_merge( array_map( 'strval', $types ), array( 'page', 'bid_world' ) ) ) );
	}

	/**
	 * Konstruktor.
	 *
	 * @param PartnerStore $store Partner.
	 */
	public function __construct( private readonly PartnerStore $store ) {}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Auf einem Inhalt abgeschaltete Partner.
	 *
	 * @param int $post_id Inhalt.
	 * @return string[]
	 */
	public static function disabled( int $post_id ): array {
		$value = get_post_meta( $post_id, self::META, true );
		return array_values( array_map( 'strval', is_array( $value ) ? $value : array() ) );
	}

	/**
	 * Kasten anlegen.
	 */
	public function add_box(): void {
		foreach ( self::post_types() as $type ) {
			add_meta_box( 'bid-partners-off', __( 'Partner auf dieser Seite', 'bid-affiliate' ), array( $this, 'render' ), $type, 'side' );
		}
	}

	/**
	 * Kasten ausgeben.
	 *
	 * @param \WP_Post $post Inhalt.
	 */
	public function render( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		$off = self::disabled( $post->ID );
		echo '<p class="description">' . esc_html__( 'Angehakt = auf dieser Seite aus. Zusätzlich gelten der globale Schalter und die Freigabe der Produktwelt.', 'bid-affiliate' ) . '</p>';
		foreach ( $this->store->all() as $partner ) {
			echo '<label style="display:block"><input type="checkbox" name="bid_partners_off[]" value="' . esc_attr( $partner->slug ) . '" ' . checked( in_array( $partner->slug, $off, true ), true, false ) . ' /> ' . esc_html( $partner->name );
			if ( ! $partner->enabled ) {
				echo ' <small>(' . esc_html__( 'global aus', 'bid-affiliate' ) . ')</small>';
			}
			echo '</label>';
		}
	}

	/**
	 * Speichern.
	 *
	 * @param int      $post_id Inhalt.
	 * @param \WP_Post $post    Inhalt.
	 */
	public function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( false !== wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		$known = array_map( static fn( $partner ): string => $partner->slug, $this->store->all() );
		$given = isset( $_POST['bid_partners_off'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['bid_partners_off'] ) ) : array();
		$off   = array_values( array_intersect( $given, $known ) );
		if ( array() === $off ) {
			delete_post_meta( $post_id, self::META );
		} else {
			update_post_meta( $post_id, self::META, $off );
		}
	}
}
