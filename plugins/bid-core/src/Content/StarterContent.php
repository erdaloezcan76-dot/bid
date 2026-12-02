<?php
/**
 * Startinhalte für die geschützte Testumgebung, auf Knopfdruck.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

use BrauchIchDoch\Core\AiImages\Target;

/**
 * Veröffentlicht Startwelten und legt redaktionelle Startbeiträge an, Welt für Welt.
 *
 * Läuft nur auf Knopfdruck unter BrauchIchDoch → Startinhalte, je Welt ein Knopf. Jeder angelegte Beitrag trägt
 * das Merkmal `bid_starter`, damit er sich mit einem Klick wieder entfernen lässt. Autor ist der
 * angemeldete Nutzer, keine erfundene Person. Keine Produktdaten, keine Preise.
 */
final class StarterContent {

	public const META = 'bid_starter';
	public const SLUG = 'bid-starter';

	private const ACTION = 'bid_starter_run';

	/**
	 * Konstruktor.
	 *
	 * @param string $file Pfad zu starter-content.json.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_filter( 'bid_ai_default_motif', array( $this, 'default_motif' ), 10, 2 );
	}

	/**
	 * Motiv-Vorschlag für KI-Bilder aus der Datei.
	 *
	 * @param mixed $motif  Bisheriger Vorschlag.
	 * @param mixed $target Ziel (Inhalt oder Kategorie).
	 */
	public function default_motif( mixed $motif, mixed $target ): string {
		$motif = is_string( $motif ) ? $motif : '';
		if ( '' !== $motif || ! $target instanceof Target ) {
			return $motif;
		}
		if ( 'term' === $target->type ) {
			return self::motif_for( $this->read(), 'bid_category', $target->title );
		}
		$post = get_post( $target->id );
		return $post instanceof \WP_Post ? self::motif_for( $this->read(), $post->post_type, $post->post_name ) : '';
	}

	/**
	 * Motiv zu einem Inhalt aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @param string       $type Inhaltstyp oder `bid_category`.
	 * @param string       $slug Slug, bei Kategorien der Name.
	 */
	public static function motif_for( array $data, string $type, string $slug ): string {
		if ( 'bid_world' === $type || 'bid_category' === $type ) {
			$motifs = (array) ( $data[ 'bid_world' === $type ? 'world_motifs' : 'category_motifs' ] ?? array() );
			return is_string( $motifs[ $slug ] ?? null ) ? $motifs[ $slug ] : '';
		}
		foreach ( (array) ( $data['posts'] ?? array() ) as $row ) {
			if ( is_array( $row ) && ( $row['slug'] ?? '' ) === $slug ) {
				return (string) ( $row['motif'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * Daten lesen.
	 *
	 * @return array<mixed>
	 */
	private function read(): array {
		$raw  = is_readable( $this->file ) ? (string) file_get_contents( $this->file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Gültige Beiträge aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return list<array{slug: string, world: string, type: string, title: string, excerpt: string, category: string, format: string, tags: string[], content: string}>
	 */
	public static function posts( array $data ): array {
		$posts = array();
		foreach ( (array) ( $data['posts'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$slug  = (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) ( $row['slug'] ?? '' ) ) );
			$title = trim( (string) ( $row['title'] ?? '' ) );
			$type  = (string) ( $row['type'] ?? 'post' );
			if ( '' === $slug || '' === $title || ! in_array( $type, array( 'post', 'bid_guide', 'bid_collection' ), true ) ) {
				continue;
			}
			$posts[] = array(
				'slug'     => $slug,
				'world'    => sanitize_title( (string) ( $row['world'] ?? '' ) ),
				'type'     => $type,
				'title'    => $title,
				'excerpt'  => trim( (string) ( $row['excerpt'] ?? '' ) ),
				'category' => trim( (string) ( $row['category'] ?? '' ) ),
				'format'   => (string) preg_replace( '/[^a-z0-9\-]/', '', (string) ( $row['format'] ?? '' ) ),
				'tags'     => array_values( array_filter( array_map( 'strval', (array) ( $row['tags'] ?? array() ) ) ) ),
				'content'  => self::blocks( array_map( 'strval', (array) ( $row['paragraphs'] ?? array() ) ) ),
			);
		}
		return $posts;
	}

	/**
	 * Gültige Welten aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return string[]
	 */
	public static function worlds( array $data ): array {
		return array_values( array_filter( array_map( static fn( $slug ): string => sanitize_title( (string) $slug ), (array) ( $data['worlds'] ?? array() ) ) ) );
	}

	/**
	 * Absätze und Zwischenüberschriften („h2:“) als Blöcke.
	 *
	 * @param string[] $paragraphs Absätze.
	 */
	public static function blocks( array $paragraphs ): string {
		$html = array();
		foreach ( $paragraphs as $paragraph ) {
			$paragraph = trim( $paragraph );
			if ( '' === $paragraph ) {
				continue;
			}
			if ( str_starts_with( $paragraph, 'h2:' ) ) {
				$html[] = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( trim( substr( $paragraph, 3 ) ) ) . "</h2>\n<!-- /wp:heading -->";
			} else {
				$html[] = "<!-- wp:paragraph -->\n<p>" . esc_html( $paragraph ) . "</p>\n<!-- /wp:paragraph -->";
			}
		}
		return implode( "\n\n", $html );
	}

	/**
	 * Untermenü.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'Startinhalte', 'bid-core' ), __( 'Startinhalte', 'bid-core' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$data   = $this->read();
		$posts  = self::posts( $data );
		$exists = self::starter_ids();
		echo '<div class="wrap"><h1>' . esc_html__( 'Startinhalte', 'bid-core' ) . '</h1>';
		echo '<p>' . esc_html__( 'Für die geschützte Testseite, Welt für Welt: ein Knopf veröffentlicht genau eine Welt und legt nur deren redaktionelle Beiträge an. Keine Produktdaten, keine Preise. Autor bist du. Alles lässt sich hier wieder entfernen.', 'bid-core' ) . '</p>';
		/* translators: 1: Anzahl in der Datei, 2: Anzahl bereits angelegt. */
		echo '<p>' . esc_html( sprintf( __( '%1$d Startinhalte vorbereitet, %2$d davon angelegt.', 'bid-core' ), count( $posts ), count( $exists ) ) ) . '</p>';
		echo '<table class="widefat striped" style="max-width:720px"><tbody>';
		foreach ( self::worlds( $data ) as $slug ) {
			$world = get_page_by_path( $slug, OBJECT, 'bid_world' );
			$name  = $world instanceof \WP_Post ? $world->post_title : $slug;
			$count = count( array_filter( $posts, static fn( array $post ): bool => $post['world'] === $slug ) );
			$live  = $world instanceof \WP_Post && 'publish' === $world->post_status;
			echo '<tr><td><strong>' . esc_html( $name ) . '</strong><br />';
			/* translators: %d: Anzahl Beiträge. */
			echo esc_html( sprintf( _n( '%d Beitrag', '%d Beiträge', $count, 'bid-core' ), $count ) ) . ' · ' . esc_html( $live ? __( 'veröffentlicht', 'bid-core' ) : __( 'Entwurf', 'bid-core' ) ) . '</td><td>';
			self::button( 'create', $slug, __( 'Anlegen', 'bid-core' ), 'primary' );
			echo '</td></tr>';
		}
		echo '</tbody></table><p>';
		self::button( 'remove', '', __( 'Startinhalte entfernen', 'bid-core' ), 'secondary' );
		echo '</p>';
		/**
		 * Weitere Abschnitte auf der Seite „Startinhalte“ (z. B. Seitenentwürfe aktualisieren).
		 */
		do_action( 'bid_core_starter_page' );
		echo '</div>';
	}

	/**
	 * Ein Formular mit einem Knopf.
	 *
	 * @param string $task  Aufgabe.
	 * @param string $world Welt-Slug oder leer.
	 * @param string $label Beschriftung.
	 * @param string $kind  Knopfart.
	 */
	private static function button( string $task, string $world, string $label, string $kind ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="' . esc_attr( $task ) . '" /><input type="hidden" name="bid_world" value="' . esc_attr( $world ) . '" />';
		submit_button( $label, $kind, 'submit', false );
		echo '</form>';
	}

	/**
	 * IDs der bereits angelegten Startinhalte.
	 *
	 * @return int[]
	 */
	private static function starter_ids(): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => array( 'post', 'bid_guide', 'bid_collection' ),
					'post_status' => 'any',
					'numberposts' => 100,
					'fields'      => 'ids',
					'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- selten, nur im Admin.
				)
			)
		);
	}

	/**
	 * Knöpfe verarbeiten.
	 */
	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$task  = isset( $_POST['bid_task'] ) ? sanitize_key( wp_unslash( $_POST['bid_task'] ) ) : '';
		$world = isset( $_POST['bid_world'] ) ? sanitize_title( wp_unslash( $_POST['bid_world'] ) ) : '';
		if ( 'create' === $task && '' !== $world ) {
			$this->create( $world );
		} elseif ( 'remove' === $task ) {
			foreach ( self::starter_ids() as $id ) {
				wp_delete_post( $id, true );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&updated=1' ) );
		exit;
	}

	/**
	 * Eine Welt veröffentlichen und nur ihre Beiträge anlegen; vorhandene werden übersprungen.
	 *
	 * @param string $slug Welt-Slug aus der Datei.
	 */
	private function create( string $slug ): void {
		$data = $this->read();
		if ( ! in_array( $slug, self::worlds( $data ), true ) ) {
			return;
		}
		$world = get_page_by_path( $slug, OBJECT, 'bid_world' );
		if ( $world instanceof \WP_Post && 'publish' !== $world->post_status ) {
			wp_update_post(
				array(
					'ID'          => $world->ID,
					'post_status' => 'publish',
				)
			);
		}
		foreach ( self::posts( $data ) as $post ) {
			if ( $post['world'] !== $slug || ! post_type_exists( $post['type'] ) || get_page_by_path( $post['slug'], OBJECT, $post['type'] ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => $post['type'],
					'post_status'  => 'publish',
					'post_title'   => $post['title'],
					'post_name'    => $post['slug'],
					'post_excerpt' => $post['excerpt'],
					'post_content' => $post['content'],
					'post_author'  => get_current_user_id(),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, self::META, '1' );
			$term = '' !== $post['category'] && taxonomy_exists( 'bid_category' ) ? get_term_by( 'name', $post['category'], 'bid_category' ) : false;
			if ( $term instanceof \WP_Term ) {
				wp_set_object_terms( $id, array( $term->term_id ), 'bid_category' );
			}
			if ( '' !== $post['format'] && taxonomy_exists( 'bid_format' ) ) {
				wp_set_object_terms( $id, array( $post['format'] ), 'bid_format' );
			}
			if ( array() !== $post['tags'] ) {
				wp_set_object_terms( $id, $post['tags'], 'post_tag' );
			}
			// Kategorien setzen nach dem Einfügen: Merkmal „dünn“ und Entdecken-Zwischenspeicher neu berechnen.
			wp_update_post( array( 'ID' => $id ) );
		}
	}
}
