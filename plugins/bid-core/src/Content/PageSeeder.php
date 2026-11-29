<?php
/**
 * Legt die ersten Seiten als Entwurf an.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

/**
 * Liest data/pages.json und legt fehlende Seiten einmalig als Entwurf an.
 *
 * Nichts wird veröffentlicht oder überschrieben. Platzhalter ersetzt der Inhaber vor der Freigabe.
 */
final class PageSeeder {

	public const OPTION = 'bid_core_pages_seeded';

	/**
	 * Konstruktor.
	 *
	 * @param string $file Pfad zu pages.json.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_run' ) );
	}

	/**
	 * Einmalig ausführen, nur für Berechtigte.
	 */
	public function maybe_run(): void {
		if ( get_option( self::OPTION ) || ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		foreach ( self::pages( $this->read() ) as $page ) {
			if ( get_page_by_path( $page['slug'], OBJECT, 'page' ) ) {
				continue;
			}
			wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $page['title'],
					'post_name'    => $page['slug'],
					'post_content' => wp_kses_post( $page['content'] ),
				)
			);
		}
		update_option( self::OPTION, gmdate( 'c' ), false );
	}

	/**
	 * Gültige Seiten aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt von pages.json.
	 * @return list<array{slug: string, title: string, content: string}>
	 */
	public static function pages( array $data ): array {
		$pages = array();
		foreach ( (array) ( $data['pages'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$slug  = (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) ( $row['slug'] ?? '' ) ) );
			$title = trim( (string) ( $row['title'] ?? '' ) );
			if ( '' === $slug || '' === $title ) {
				continue;
			}
			$pages[] = array(
				'slug'    => $slug,
				'title'   => $title,
				'content' => (string) ( $row['content'] ?? '' ),
			);
		}
		return $pages;
	}

	/**
	 * Datei lesen.
	 *
	 * @return array<mixed>
	 */
	private function read(): array {
		if ( ! is_readable( $this->file ) ) {
			return array();
		}
		$data = json_decode( (string) file_get_contents( $this->file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei im Plugin.
		return is_array( $data ) ? $data : array();
	}
}
