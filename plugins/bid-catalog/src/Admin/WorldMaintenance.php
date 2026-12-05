<?php
/**
 * Aufräumen alter Weltdaten.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Admin;

use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Hält zwei Altlasten der Startwelten sauber.
 *
 * 1. Die Markierung „intern vorbereitet“ fällt weg, sobald eine Welt veröffentlicht wird. Öffentlich oder
 *    nicht entscheidet allein der Status der Welt.
 * 2. Welten, die ohne angemeldeten Nutzer angelegt wurden (Autor 0 oder gelöschter Nutzer), bekommen den
 *    ersten Administrator mit Recht `bid_manage` als Autor, der den Admin öffnet. Sonst fehlen sie unter „Meine“.
 */
final class WorldMaintenance {

	public const OPTION  = 'bid_catalog_world_maintenance';
	public const VERSION = '1';
	private const CAP    = 'bid_manage';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
		add_action( 'admin_init', array( self::class, 'maybe_run' ) );
	}

	/**
	 * Beim Veröffentlichen die Markierung „intern vorbereitet“ entfernen.
	 *
	 * @param string   $new_status Neuer Status.
	 * @param string   $old_status Alter Status.
	 * @param \WP_Post $post       Beitrag.
	 */
	public static function on_transition( string $new_status, string $old_status, \WP_Post $post ): void {
		unset( $old_status );
		if ( Registry::WORLD === $post->post_type && 'publish' === $new_status ) {
			delete_post_meta( $post->ID, WorldFields::PREPARED );
		}
	}

	/**
	 * Braucht die Welt einen neuen Autor?
	 *
	 * @param int  $author      Gespeicherter Autor.
	 * @param bool $user_exists Ob es den Nutzer gibt.
	 */
	public static function needs_author( int $author, bool $user_exists ): bool {
		return $author <= 0 || ! $user_exists;
	}

	/**
	 * Einmalig nachziehen (auch nach einem Datei-Update ohne Aktivierung).
	 */
	public static function maybe_run(): void {
		if ( get_option( self::OPTION ) === self::VERSION || ! current_user_can( self::CAP ) || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$user = get_current_user_id();
		$ids  = get_posts(
			array(
				'post_type'   => Registry::WORLD,
				'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'numberposts' => 100,
				'fields'      => 'ids',
			)
		);
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( 'publish' === get_post_status( $id ) ) {
				delete_post_meta( $id, WorldFields::PREPARED );
			}
			$author = (int) get_post_field( 'post_author', $id );
			if ( $user > 0 && self::needs_author( $author, $author > 0 && false !== get_userdata( $author ) ) ) {
				wp_update_post(
					array(
						'ID'          => $id,
						'post_author' => $user,
					)
				);
			}
		}
		wp_cache_delete( 'bid_worlds_public', 'bid' );
		wp_cache_delete( 'bid_worlds_all', 'bid' );
		update_option( self::OPTION, self::VERSION, false );
	}
}
