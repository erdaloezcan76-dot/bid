<?php
/**
 * Einen Partner in allen Produktwelten auf einmal freischalten.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Admin;

use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Knopf je Partner auf der Seite BrauchIchDoch → Partner (über den Hook `bid_affiliate_partners_page`).
 *
 * Hakt den Partner in allen Produktwelten an oder ab, gleich ob veröffentlicht oder Entwurf. Ob eine Welt
 * öffentlich erscheint, entscheidet allein ihr Status. Einzeln geht es weiter je Welt im Kasten
 * „Einstellungen der Produktwelt“. Der globale Schalter des Partners bleibt davon unberührt.
 */
final class WorldPartnersBulk {

	private const ACTION = 'bid_world_partners_bulk';
	private const CAP    = 'bid_manage';
	private const NOTICE = 'bid_world_partners_bulk_notice';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'bid_affiliate_partners_page', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Liste mit dem Partner, ohne Doppelte.
	 *
	 * @param mixed  $stored Gespeicherte Liste.
	 * @param string $slug   Partner.
	 * @return list<string>
	 */
	public static function with_partner( mixed $stored, string $slug ): array {
		$slugs   = array_values( array_filter( array_map( 'strval', is_array( $stored ) ? $stored : array() ), static fn( string $s ): bool => '' !== $s ) );
		$slugs[] = $slug;
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Liste ohne den Partner.
	 *
	 * @param mixed  $stored Gespeicherte Liste.
	 * @param string $slug   Partner.
	 * @return list<string>
	 */
	public static function without_partner( mixed $stored, string $slug ): array {
		$slugs = array_map( 'strval', is_array( $stored ) ? $stored : array() );
		return array_values( array_unique( array_filter( $slugs, static fn( string $s ): bool => '' !== $s && $slug !== $s ) ) );
	}

	/**
	 * Welten, für die der Knopf gilt: alle, auch Entwürfe und früher intern vorbereitete.
	 *
	 * @return list<int>
	 */
	private static function world_ids(): array {
		$ids = get_posts(
			array(
				'post_type'   => Registry::WORLD,
				'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'numberposts' => 200,
				'fields'      => 'ids',
			)
		);
		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Abschnitt auf der Partnerseite.
	 *
	 * @param mixed $partners Partner als Arrays (slug, name).
	 */
	public function render( mixed $partners ): void {
		if ( ! current_user_can( self::CAP ) || ! is_array( $partners ) || array() === $partners ) {
			return;
		}
		$worlds = self::world_ids();
		echo '<h2>' . esc_html__( 'Partner in allen Produktwelten', 'bid-catalog' ) . '</h2>';
		echo '<p>' . esc_html__( 'Hakt einen Partner in allen Produktwelten auf einmal an oder ab, auch in Entwürfen. Einzeln geht es je Welt unter „Einstellungen der Produktwelt“. Der Schalter „Aktiv“ oben bleibt davon unberührt.', 'bid-catalog' ) . '</p>';
		$notice = get_transient( self::NOTICE );
		if ( is_string( $notice ) && '' !== $notice ) {
			delete_transient( self::NOTICE );
			echo '<div class="notice notice-success inline"><p>' . esc_html( $notice ) . '</p></div>';
		}
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ( $partners as $partner ) {
			$slug = sanitize_key( (string) ( is_array( $partner ) ? ( $partner['slug'] ?? '' ) : '' ) );
			if ( '' === $slug ) {
				continue;
			}
			$on = count( array_filter( $worlds, static fn( int $id ): bool => in_array( $slug, array_map( 'strval', (array) get_post_meta( $id, WorldFields::PARTNERS, true ) ), true ) ) );
			echo '<tr><td><strong>' . esc_html( (string) ( $partner['name'] ?? $slug ) ) . '</strong><br />';
			/* translators: 1: Welten mit Partner, 2: alle Welten. */
			echo esc_html( sprintf( __( 'in %1$d von %2$d Welten freigeschaltet', 'bid-catalog' ), $on, count( $worlds ) ) ) . '</td><td>';
			foreach ( array( 'on', 'off' ) as $mode ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 4px 0">';
				wp_nonce_field( self::ACTION );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_partner" value="' . esc_attr( $slug ) . '" /><input type="hidden" name="bid_mode" value="' . esc_attr( $mode ) . '" />';
				$label = 'on' === $mode
					/* translators: %s: Name des Partners. */
					? sprintf( __( '%s in allen Welten freischalten', 'bid-catalog' ), (string) ( $partner['name'] ?? $slug ) )
					/* translators: %s: Name des Partners. */
					: sprintf( __( '%s in allen Welten abschalten', 'bid-catalog' ), (string) ( $partner['name'] ?? $slug ) );
				submit_button( $label, 'on' === $mode ? 'secondary' : 'delete', 'submit', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Knopf verarbeiten.
	 */
	public function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-catalog' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$slug = isset( $_POST['bid_partner'] ) ? sanitize_key( wp_unslash( $_POST['bid_partner'] ) ) : '';
		$off  = isset( $_POST['bid_mode'] ) && 'off' === sanitize_key( wp_unslash( $_POST['bid_mode'] ) );
		if ( '' !== $slug ) {
			$worlds = self::world_ids();
			foreach ( $worlds as $id ) {
				$stored = get_post_meta( $id, WorldFields::PARTNERS, true );
				update_post_meta( $id, WorldFields::PARTNERS, $off ? self::without_partner( $stored, $slug ) : self::with_partner( $stored, $slug ) );
			}
			wp_cache_delete( 'bid_worlds_public', 'bid' );
			wp_cache_delete( 'bid_world_rules', 'bid' );
			wp_cache_delete( 'bid_worlds_all', 'bid' );
			$notice = $off
				/* translators: %d: Anzahl Welten. */
				? sprintf( __( 'In %d Welten abgeschaltet.', 'bid-catalog' ), count( $worlds ) )
				/* translators: %d: Anzahl Welten. */
				: sprintf( __( 'In %d Welten freigeschaltet.', 'bid-catalog' ), count( $worlds ) );
			set_transient( self::NOTICE, $notice, 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=bid-partners' ) );
		exit;
	}
}
