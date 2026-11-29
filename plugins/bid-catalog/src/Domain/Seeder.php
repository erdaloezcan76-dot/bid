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

	public const OPTION = 'bid_catalog_seeded';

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
