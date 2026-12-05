<?php
/**
 * Inhaltstyp Produktwelt und Taxonomie Format.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog;

/**
 * Registriert bid_world, bid_guide, bid_collection, bid_format und bid_category (ADR-0002, ADR-0005).
 */
final class Registry {

	public const WORLD      = 'bid_world';
	public const GUIDE      = 'bid_guide';
	public const COLLECTION = 'bid_collection';
	public const FORMAT     = 'bid_format';
	public const CATEGORY   = 'bid_category';

	/**
	 * Redaktionelle Inhaltstypen, die in Welten, Entdecken und Archiven erscheinen.
	 */
	public const CONTENT_TYPES = array( 'post', self::GUIDE, self::COLLECTION );

	/**
	 * Durchblick (früher Kaufberatung) und Kollektion registrieren.
	 */
	private static function register_content_types(): void {
		$types = array(
			self::GUIDE      => array(
				'labels'  => array(
					'name'          => __( 'Durchblick', 'bid-catalog' ),
					'singular_name' => __( 'Durchblick', 'bid-catalog' ),
					'add_new_item'  => __( 'Neuen Durchblick hinzufügen', 'bid-catalog' ),
					'edit_item'     => __( 'Durchblick bearbeiten', 'bid-catalog' ),
					'all_items'     => __( 'Alle Durchblick-Seiten', 'bid-catalog' ),
					'menu_name'     => __( 'Durchblick', 'bid-catalog' ),
				),
				'slug'    => 'durchblick',
				'archive' => 'durchblick',
				'icon'    => 'dashicons-yes-alt',
			),
			self::COLLECTION => array(
				'labels'  => array(
					'name'          => __( 'Kollektionen', 'bid-catalog' ),
					'singular_name' => __( 'Kollektion', 'bid-catalog' ),
					'add_new_item'  => __( 'Neue Kollektion hinzufügen', 'bid-catalog' ),
					'edit_item'     => __( 'Kollektion bearbeiten', 'bid-catalog' ),
					'all_items'     => __( 'Alle Kollektionen', 'bid-catalog' ),
					'menu_name'     => __( 'Kollektionen', 'bid-catalog' ),
				),
				'slug'    => 'kollektion',
				'archive' => 'kollektionen',
				'icon'    => 'dashicons-screenoptions',
			),
		);
		foreach ( $types as $type => $config ) {
			/**
			 * Pfad der Einzelseiten und des Archivs eines Inhaltstyps.
			 *
			 * @param array{slug: string, archive: string} $paths Standardpfade.
			 * @param string                               $type  Inhaltstyp.
			 */
			$paths = (array) apply_filters(
				'bid_content_type_paths',
				array(
					'slug'    => $config['slug'],
					'archive' => $config['archive'],
				),
				$type
			);
			register_post_type(
				$type,
				array(
					'labels'          => $config['labels'],
					'public'          => true,
					'show_in_rest'    => true,
					'menu_position'   => 6,
					'menu_icon'       => $config['icon'],
					'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions' ),
					'has_archive'     => (string) ( $paths['archive'] ?? $config['archive'] ),
					'rewrite'         => array(
						'slug'       => (string) ( $paths['slug'] ?? $config['slug'] ),
						'with_front' => false,
					),
					'taxonomies'      => array( 'post_tag' ),
					'capability_type' => 'post',
					'map_meta_cap'    => true,
				)
			);
		}
	}

	/**
	 * Registrieren.
	 */
	public static function register(): void {
		self::register_content_types();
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
			array( 'post', 'page', self::WORLD, self::GUIDE, self::COLLECTION ),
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

		register_taxonomy(
			self::CATEGORY,
			array( 'post', 'page', self::GUIDE, self::COLLECTION ),
			array(
				'labels'            => array(
					'name'          => __( 'Kategorien der Welten', 'bid-catalog' ),
					'singular_name' => __( 'Kategorie', 'bid-catalog' ),
					'add_new_item'  => __( 'Neue Kategorie hinzufügen', 'bid-catalog' ),
					'edit_item'     => __( 'Kategorie bearbeiten', 'bid-catalog' ),
					'parent_item'   => __( 'Übergeordnete Kategorie', 'bid-catalog' ),
					'menu_name'     => __( 'Kategorien', 'bid-catalog' ),
				),
				'public'            => true,
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array(
					'slug'         => 'kategorie',
					'hierarchical' => true,
				),
			)
		);
		register_term_meta(
			self::CATEGORY,
			WorldFields::CATEGORY_WORLD,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
			)
		);

		foreach ( array( WorldFields::FEED_RULES, WorldFields::EXCLUDE, WorldFields::AMAZON_KEYWORDS, WorldFields::BROWSE_NODES ) as $key ) {
			register_post_meta(
				self::WORLD,
				$key,
				array(
					'type'          => 'array',
					'single'        => true,
					'show_in_rest'  => false, // Interne Regeln, nicht über die öffentliche REST-API.
					'auth_callback' => static fn(): bool => current_user_can( 'edit_pages' ),
				)
			);
		}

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
