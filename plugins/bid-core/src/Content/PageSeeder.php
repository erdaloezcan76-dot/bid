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

	public const OPTION  = 'bid_core_pages_seeded';
	public const ACTION  = 'bid_pages_refresh';
	public const META    = '_bid_seed_hash';
	public const RESULTS = 'bid_pages_refresh_result';

	/**
	 * SEO-Felder aus bid-catalog (Seo\Context). Nur gesetzt, wenn sie leer sind.
	 */
	public const SEO_META = array(
		'seo_title'       => 'bid_seo_title',
		'seo_description' => 'bid_seo_description',
	);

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
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_refresh' ) );
		add_action( 'bid_core_starter_page', array( $this, 'render_refresh' ) );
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
			self::insert( $page );
		}
		update_option( self::OPTION, gmdate( 'c' ), false );
	}

	/**
	 * Eine Seite als Entwurf anlegen und den Stand der Vorlage merken.
	 *
	 * @param array{slug: string, title: string, content: string, seo_title: string, seo_description: string} $page Seite.
	 */
	private static function insert( array $page ): void {
		$content = wp_kses_post( $page['content'] );
		$id      = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $page['title'],
				'post_name'    => $page['slug'],
				'post_content' => $content,
			)
		);
		if ( is_int( $id ) && $id > 0 ) {
			update_post_meta( $id, self::META, md5( $content ) );
			self::seo( $id, $page );
		}
	}

	/**
	 * SEO-Titel und -Beschreibung aus der Vorlage setzen, aber nur in leere Felder.
	 *
	 * @param int                                                                                             $id   Seite.
	 * @param array{slug: string, title: string, content: string, seo_title: string, seo_description: string} $page Seite aus der Vorlage.
	 */
	private static function seo( int $id, array $page ): void {
		foreach ( self::SEO_META as $field => $key ) {
			$value = sanitize_text_field( $page[ $field ] );
			if ( '' !== $value && '' === (string) get_post_meta( $id, $key, true ) ) {
				update_post_meta( $id, $key, $value );
			}
		}
	}

	/**
	 * Was mit einem vorhandenen Entwurf passiert, wenn die Vorlage neuer ist.
	 *
	 * Nur unveröffentlichte Entwürfe, die seit dem Anlegen niemand bearbeitet hat, werden ersetzt.
	 * Bearbeitet gilt, wenn der Inhalt nicht mehr dem gemerkten Stand entspricht oder, bei alten
	 * Entwürfen ohne gemerkten Stand, wenn das Änderungsdatum vom Anlegedatum abweicht.
	 *
	 * @param string $status      Status der Seite.
	 * @param string $current     Aktueller Inhalt.
	 * @param string $stored_hash Gemerkter Stand (md5) oder leer.
	 * @param bool   $untouched   Änderungsdatum gleich Anlegedatum.
	 * @param string $template    Neuer Inhalt aus der Vorlage (bereinigt).
	 * @return string update, current, published oder edited.
	 */
	public static function refresh_action( string $status, string $current, string $stored_hash, bool $untouched, string $template ): string {
		if ( 'draft' !== $status ) {
			return 'published';
		}
		if ( trim( $current ) === trim( $template ) ) {
			return 'current';
		}
		$pristine = '' !== $stored_hash ? hash_equals( $stored_hash, md5( $current ) ) : $untouched;
		return $pristine ? 'update' : 'edited';
	}

	/**
	 * Entwürfe auf den Stand der Vorlage bringen; fehlende Seiten neu anlegen.
	 *
	 * @return array<string, string> Seitentitel => Ergebnis.
	 */
	public function refresh(): array {
		$results = array();
		foreach ( self::pages( $this->read() ) as $page ) {
			$post = get_page_by_path( $page['slug'], OBJECT, 'page' );
			if ( ! $post instanceof \WP_Post ) {
				self::insert( $page );
				$results[ $page['title'] ] = 'created';
				continue;
			}
			$template = wp_kses_post( $page['content'] );
			$action   = self::refresh_action(
				$post->post_status,
				$post->post_content,
				(string) get_post_meta( $post->ID, self::META, true ),
				$post->post_modified === $post->post_date,
				$template
			);
			if ( 'update' === $action ) {
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => $template,
					)
				);
				update_post_meta( $post->ID, self::META, md5( $template ) );
			}
			if ( 'published' !== $action && 'edited' !== $action ) {
				self::seo( $post->ID, $page );
			}
			$results[ $post->post_title ] = $action;
		}
		return $results;
	}

	/**
	 * Knopf auf der Seite „Startinhalte“.
	 */
	public function render_refresh(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		$labels = array(
			'created'   => __( 'neu angelegt (Entwurf)', 'bid-core' ),
			'update'    => __( 'auf den neuen Stand gebracht', 'bid-core' ),
			'current'   => __( 'schon aktuell', 'bid-core' ),
			'published' => __( 'veröffentlicht, nicht angetastet', 'bid-core' ),
			'edited'    => __( 'von Hand bearbeitet, nicht angetastet', 'bid-core' ),
		);
		echo '<h2>' . esc_html__( 'Seitenentwürfe', 'bid-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Bringt „Über uns“, „So arbeiten wir“, „Werbung und Partnerlinks“, Impressum und Datenschutz auf den neuen Stand der Vorlage. Nur Entwürfe, die niemand bearbeitet hat. Veröffentlichte oder von Hand geänderte Seiten bleiben, wie sie sind.', 'bid-core' ) . '</p>';
		$results = get_transient( self::RESULTS );
		if ( is_array( $results ) ) {
			echo '<ul>';
			foreach ( $results as $title => $result ) {
				echo '<li>' . esc_html( (string) $title ) . ': ' . esc_html( $labels[ $result ] ?? (string) $result ) . '</li>';
			}
			echo '</ul>';
			delete_transient( self::RESULTS );
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		submit_button( __( 'Seitenentwürfe aktualisieren', 'bid-core' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Knopf verarbeiten.
	 */
	public function handle_refresh(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), 403 );
		}
		check_admin_referer( self::ACTION );
		set_transient( self::RESULTS, $this->refresh(), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . StarterContent::SLUG ) );
		exit;
	}

	/**
	 * Gültige Seiten aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt von pages.json.
	 * @return list<array{slug: string, title: string, content: string, seo_title: string, seo_description: string}>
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
				'slug'            => $slug,
				'title'           => $title,
				'content'         => (string) ( $row['content'] ?? '' ),
				'seo_title'       => trim( (string) ( $row['seo_title'] ?? '' ) ),
				'seo_description' => trim( (string) ( $row['seo_description'] ?? '' ) ),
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
