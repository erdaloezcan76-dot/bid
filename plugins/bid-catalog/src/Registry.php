<?php
/**
 * Inhaltstyp Produktwelt und Taxonomie Format.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog;

/**
 * Registriert bid_world und bid_format (ADR-0002).
 */
final class Registry {

	public const WORLD  = 'bid_world';
	public const FORMAT = 'bid_format';

	/**
	 * Registrieren.
	 */
	public static function register(): void {
		register_post_type(
			self::WORLD,
			array(
				'labels'          => array(
					'name'          => __( 'Produktwelten', 'bid-catalog' ),
					'singular_name' => __( 'Produktwelt', 'bid-catalog' ),
					'add_new_item'  => __( 'Neue Produktwelt hinzufügen', 'bid-catalog' ),
					'edit_item'     => __( 'Produktwelt bearbeiten', 'bid-catalog' ),
					'menu_name'     => __( 'Produktwelten', 'bid-catalog' ),
				),
				'public'          => true,
				'show_in_menu'    => 'bid',
				'show_in_rest'    => true,
				'hierarchical'    => false,
				'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'revisions' ),
				'has_archive'     => false,
				/**
				 * Slug der Weltseiten.
				 *
				 * @param string $slug Standard „welt“.
				 */
				'rewrite'         => array(
					'slug'       => (string) apply_filters( 'bid_world_slug', 'welt' ),
					'with_front' => false,
				),
				'capability_type' => 'page',
				'map_meta_cap'    => true,
			)
		);

		register_taxonomy(
			self::FORMAT,
			array( 'post', 'page', self::WORLD ),
			array(
				'labels'            => array(
					'name'          => __( 'Formate', 'bid-catalog' ),
					'singular_name' => __( 'Format', 'bid-catalog' ),
					'add_new_item'  => __( 'Neues Format hinzufügen', 'bid-catalog' ),
					'edit_item'     => __( 'Format bearbeiten', 'bid-catalog' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'format' ),
			)
		);

		register_post_meta(
			self::WORLD,
			WorldFields::TAGLINE,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => static fn(): bool => current_user_can( 'edit_pages' ),
			)
		);
		register_term_meta(
			self::FORMAT,
			WorldFields::FORMAT_ACTIVE,
			array(
				'type'         => 'boolean',
				'single'       => true,
				'default'      => true,
				'show_in_rest' => true,
			)
		);
	}
}
