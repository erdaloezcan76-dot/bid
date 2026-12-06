<?php
/**
 * Legt Startdaten einmalig an.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Domain;

use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Liest data/worlds.json und data/formats.json. Alle Welten starten als Entwurf.
 */
final class Seeder {

	public const OPTION            = 'bid_catalog_seeded';
	public const OPTION_CATEGORIES = 'bid_catalog_categories_seeded';

	/**
	 * Stand von categories.json. Höher setzen, wenn neue Kategorien dazukommen: Fehlende werden dann einmal nachgetragen.
	 */
	public const CATEGORIES_VERSION = '2';

	public const OPTION_FORMATS = 'bid_catalog_formats_seeded';

	/**
	 * Stand von formats.json. Höher setzen, wenn ein Format dazukommt: Fehlende werden einmal nachgetragen,
	 * vorhandene (auch umbenannte oder abgeschaltete) bleiben unverändert.
	 */
	public const FORMATS_VERSION = '2';

	/**
	 * Konstruktor.
	 *
	 * @param string $data_dir Ordner mit den JSON-Dateien.
	 */
	public function __construct( private readonly string $data_dir ) {}

	/**
	 * Einmalig ausführen.
	 */
	public function run(): void {
		if ( get_option( self::OPTION ) ) {
			return;
		}
		$worlds  = $this->read( 'worlds.json' );
		$formats = $this->read( 'formats.json' );
		$default = StartConditions::sanitize( (array) ( $worlds['conditions'] ?? array() ) );

		foreach ( (array) ( $worlds['worlds'] ?? array() ) as $world ) {
			$this->insert_world( (array) $world, $default );
		}
		foreach ( (array) ( $formats['formats'] ?? array() ) as $format ) {
			$this->insert_format( (array) $format );
		}
		update_option( self::OPTION, gmdate( 'c' ), false );
	}

	/**
	 * Startkategorien und Feed-Regeln einmalig anlegen (auch auf bestehenden Installationen).
	 *
	 * Vorhandene Kategorien und bereits gepflegte Regeln bleiben unverändert.
	 */
	public function run_categories(): void {
		if ( self::CATEGORIES_VERSION === get_option( self::OPTION_CATEGORIES ) ) {
			return;
		}
		$data = $this->read( 'categories.json' );
		foreach ( (array) ( $data['worlds'] ?? array() ) as $slug => $world ) {
			$post = get_page_by_path( sanitize_title( (string) $slug ), OBJECT, Registry::WORLD );
			if ( ! $post instanceof \WP_Post || ! is_array( $world ) ) {
				continue;
			}
			$fields = array(
				WorldFields::FEED_RULES => 'feed_rules',
				WorldFields::EXCLUDE    => 'exclude',
			);
			foreach ( $fields as $key => $field ) {
				if ( array() === WorldRules::lines( (array) get_post_meta( $post->ID, $key, true ) ) ) {
					update_post_meta( $post->ID, $key, WorldRules::lines( (array) ( $world[ $field ] ?? array() ) ) );
				}
			}
			foreach ( (array) ( $world['categories'] ?? array() ) as $name ) {
				$this->insert_category( (string) $name, (int) $post->ID );
			}
		}
		update_option( self::OPTION_CATEGORIES, self::CATEGORIES_VERSION, false );
		wp_cache_delete( 'bid_world_rules', 'bid' );
	}

	/**
	 * Neue Formate einmal je Version nachtragen (auch auf bestehenden Installationen).
	 */
	public function run_formats(): void {
		if ( self::FORMATS_VERSION === get_option( self::OPTION_FORMATS ) ) {
			return;
		}
		$formats = $this->read( 'formats.json' );
		foreach ( (array) ( $formats['formats'] ?? array() ) as $format ) {
			$this->insert_format( (array) $format );
		}
		update_option( self::OPTION_FORMATS, self::FORMATS_VERSION, false );
	}

	/**
	 * Kategorie anlegen und der Welt zuordnen, falls es den Namen noch nicht gibt.
	 *
	 * @param string $name     Name.
	 * @param int    $world_id Welt.
	 */
	private function insert_category( string $name, int $world_id ): void {
		$name = sanitize_text_field( $name );
		if ( '' === $name || term_exists( $name, Registry::CATEGORY ) ) {
			return;
		}
		$term = wp_insert_term( $name, Registry::CATEGORY );
		if ( ! is_wp_error( $term ) ) {
			update_term_meta( (int) $term['term_id'], WorldFields::CATEGORY_WORLD, $world_id );
		}
	}

	/**
	 * Welt als Entwurf anlegen, falls es den Slug noch nicht gibt.
	 *
	 * @param array<string, mixed> $world      Daten.
	 * @param array<string, int>   $conditions Startbedingungen.
	 */
	private function insert_world( array $world, array $conditions ): void {
		$slug = sanitize_title( (string) ( $world['slug'] ?? '' ) );
		if ( '' === $slug || get_page_by_path( $slug, OBJECT, Registry::WORLD ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => Registry::WORLD,
				'post_status' => 'draft',
				'post_author' => get_current_user_id(),
				'post_title'  => sanitize_text_field( (string) ( $world['title'] ?? $slug ) ),
				'post_name'   => $slug,
				'menu_order'  => (int) ( $world['order'] ?? 0 ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return;
		}
		update_post_meta( $id, WorldFields::TAGLINE, sanitize_text_field( (string) ( $world['tagline'] ?? '' ) ) );
		update_post_meta( $id, WorldFields::CONDITIONS, $conditions );
		update_post_meta( $id, WorldFields::PARTNERS, array() );
		update_post_meta( $id, WorldFields::PREPARED, ! empty( $world['prepared'] ) );
	}

	/**
	 * Format anlegen, falls es fehlt.
	 *
	 * @param array<string, mixed> $format Daten.
	 */
	private function insert_format( array $format ): void {
		$slug = sanitize_title( (string) ( $format['slug'] ?? '' ) );
		if ( '' === $slug || term_exists( $slug, Registry::FORMAT ) ) {
			return;
		}
		$term = wp_insert_term(
			sanitize_text_field( (string) ( $format['name'] ?? $slug ) ),
			Registry::FORMAT,
			array(
				'slug'        => $slug,
				'description' => sanitize_text_field( (string) ( $format['description'] ?? '' ) ),
			)
		);
		if ( ! is_wp_error( $term ) ) {
			update_term_meta( (int) $term['term_id'], WorldFields::FORMAT_ACTIVE, true );
		}
	}

	/**
	 * JSON-Datei lesen.
	 *
	 * @param string $file Dateiname.
	 * @return array<string, mixed>
	 */
	private function read( string $file ): array {
		$path = $this->data_dir . '/' . $file;
		if ( ! is_readable( $path ) ) {
			return array();
		}
		$data = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei im Plugin.
		return is_array( $data ) ? $data : array();
	}
}
