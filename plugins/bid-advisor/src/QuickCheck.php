<?php
/**
 * Schnellcheck „Brauch ich das?“: Daten, Admin und Startdaten.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor;

use WP_Post;

/**
 * Ein Schnellcheck hat zwei bis sieben Ja/Nein-Fragen und zwei Ergebnisse: Ab einer Mindestzahl an „Ja“
 * gilt das Ergebnis „Ja“ (z. B. „Brauch ich doch: Siebträger“), sonst das Ergebnis „Nein“. Ausgewertet
 * wird nur im Browser, nichts wird gespeichert oder gesendet.
 *
 * Gepflegt wird unter BrauchIchDoch → Schnellchecks (eigener Inhaltstyp `bid_check`, nicht öffentlich).
 * Ein Check erscheint in den Beiträgen, deren Slugs er nennt (vor „Häufige Fragen“), oder überall per
 * Kurzcode `[bid_schnellcheck slug="…"]`. Startchecks kommen aus `data/checks.json` und werden je
 * Datenversion einmal angelegt; vorhandene bleiben unverändert.
 */
final class QuickCheck {

	public const TYPE       = 'bid_check';
	public const META       = 'bid_check';
	public const MAP        = 'bid_advisor_check_map';
	public const SEEDED     = 'bid_advisor_checks_seeded';
	public const NONCE      = 'bid_check_nonce';
	public const MAX_ASKED  = 7;
	public const MIN_ASKED  = 2;
	public const DATA_FILE  = 'checks.json';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_type' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( self::class, 'add_box' ) );
		add_action( 'save_post_' . self::TYPE, array( self::class, 'save' ), 10, 2 );
		add_action( 'admin_init', array( self::class, 'maybe_seed' ) );
		add_action( 'deleted_post', array( self::class, 'rebuild_map' ) );
		add_action( 'trashed_post', array( self::class, 'rebuild_map' ) );
	}

	/**
	 * Inhaltstyp registrieren (nicht öffentlich, nur im Admin).
	 */
	public static function register_type(): void {
		register_post_type(
			self::TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Schnellchecks', 'bid-advisor' ),
					'singular_name' => __( 'Schnellcheck', 'bid-advisor' ),
					'add_new_item'  => __( 'Neuen Schnellcheck anlegen', 'bid-advisor' ),
					'edit_item'     => __( 'Schnellcheck bearbeiten', 'bid-advisor' ),
					'menu_name'     => __( 'Schnellchecks', 'bid-advisor' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'bid',
				'menu_icon'           => 'dashicons-yes-alt',
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'query_var'           => false,
				'rewrite'             => false,
				'supports'            => array( 'title' ),
				'show_in_rest'        => false,
			)
		);
	}

	/**
	 * Leere Werte.
	 *
	 * @return array{questions: list<string>, threshold: int, yes: array{title: string, text: string, link: string, link_text: string}, no: array{title: string, text: string, link: string, link_text: string}, posts: list<string>}
	 */
	public static function blank(): array {
		$result = array(
			'title'     => '',
			'text'      => '',
			'link'      => '',
			'link_text' => '',
		);
		return array(
			'questions' => array(),
			'threshold' => 1,
			'yes'       => $result,
			'no'        => $result,
			'posts'     => array(),
		);
	}

	/**
	 * Werte bereinigen (ohne WordPress testbar). Null, wenn zu wenige Fragen oder ein Ergebnis fehlt.
	 *
	 * @param mixed $raw Werte.
	 * @return array{questions: list<string>, threshold: int, yes: array{title: string, text: string, link: string, link_text: string}, no: array{title: string, text: string, link: string, link_text: string}, posts: list<string>}|null
	 */
	public static function clean( mixed $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$questions = is_array( $raw['questions'] ?? null ) ? $raw['questions'] : preg_split( '/\R/u', (string) ( is_scalar( $raw['questions'] ?? null ) ? $raw['questions'] : '' ) );
		$questions = array_slice( array_values( array_filter( array_map( array( self::class, 'line' ), (array) $questions ), static fn( string $q ): bool => '' !== $q ) ), 0, self::MAX_ASKED );
		$posts     = is_array( $raw['posts'] ?? null ) ? $raw['posts'] : preg_split( '/[\s,]+/u', (string) ( is_scalar( $raw['posts'] ?? null ) ? $raw['posts'] : '' ) );
		$posts     = array_values( array_unique( array_filter( array_map( static fn( mixed $slug ): string => (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( is_scalar( $slug ) ? (string) $slug : '' ) ), (array) $posts ) ) ) );
		$data      = array(
			'questions' => $questions,
			'threshold' => max( 1, min( max( 1, count( $questions ) ), is_numeric( $raw['threshold'] ?? null ) ? (int) $raw['threshold'] : 1 ) ),
			'yes'       => self::result( $raw['yes'] ?? array() ),
			'no'        => self::result( $raw['no'] ?? array() ),
			'posts'     => $posts,
		);
		if ( count( $questions ) < self::MIN_ASKED || '' === $data['yes']['title'] || '' === $data['no']['title'] ) {
			return null;
		}
		return $data;
	}

	/**
	 * Ein Ergebnis bereinigen.
	 *
	 * @param mixed $raw Werte.
	 * @return array{title: string, text: string, link: string, link_text: string}
	 */
	private static function result( mixed $raw ): array {
		$raw  = is_array( $raw ) ? $raw : array();
		$link = trim( is_scalar( $raw['link'] ?? null ) ? (string) $raw['link'] : '' );
		if ( str_starts_with( $link, '#' ) ) {
			$link = '#' . (string) preg_replace( '/[^a-z0-9\-_]/i', '', substr( $link, 1 ) );
			$link = '#' === $link ? '' : $link;
		} elseif ( ! str_starts_with( $link, '/' ) && ! str_starts_with( $link, 'https://' ) ) {
			$link = '';
		}
		return array(
			'title'     => mb_substr( self::line( $raw['title'] ?? '' ), 0, 120 ),
			'text'      => mb_substr( self::line( $raw['text'] ?? '' ), 0, 600 ),
			'link'      => 1 === preg_match( '/[\s"<>]/', $link ) ? '' : $link,
			'link_text' => mb_substr( self::line( $raw['link_text'] ?? '' ), 0, 80 ),
		);
	}

	/**
	 * Eine Zeile Text ohne HTML.
	 *
	 * @param mixed $value Wert.
	 */
	public static function line( mixed $value ): string {
		$text = is_scalar( $value ) ? (string) $value : '';
		return trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, ohne WordPress testbar.
	}

	/**
	 * Gespeicherte Werte eines Checks oder null.
	 *
	 * @param int $check_id Check.
	 * @return array{questions: list<string>, threshold: int, yes: array{title: string, text: string, link: string, link_text: string}, no: array{title: string, text: string, link: string, link_text: string}, posts: list<string>}|null
	 */
	public static function get( int $check_id ): ?array {
		return self::clean( get_post_meta( $check_id, self::META, true ) );
	}

	/**
	 * Check zu einem Beitrags-Slug (0 = keiner).
	 *
	 * @param string $slug Slug.
	 */
	public static function for_slug( string $slug ): int {
		$map = get_option( self::MAP, array() );
		return is_array( $map ) && isset( $map[ $slug ] ) ? (int) $map[ $slug ] : 0;
	}

	/**
	 * Zuordnung Slug → Check neu aufbauen (nur veröffentlichte Checks).
	 */
	public static function rebuild_map(): void {
		$map = array();
		$ids = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 500,
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( $ids as $id ) {
			foreach ( self::get( (int) $id )['posts'] ?? array() as $slug ) {
				$map[ $slug ] ??= (int) $id;
			}
		}
		update_option( self::MAP, $map, true );
	}

	/**
	 * Kasten im Editor.
	 */
	public static function add_box(): void {
		add_meta_box( 'bid-check', __( 'Fragen und Ergebnisse', 'bid-advisor' ), array( self::class, 'render_box' ), self::TYPE, 'normal', 'high' );
	}

	/**
	 * Felder ausgeben.
	 *
	 * @param WP_Post $post Check.
	 */
	public static function render_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		$data = self::get( $post->ID ) ?? self::blank();
		echo '<p>' . esc_html__( 'Der Titel oben ist die Überschrift des Checks, z. B. „Brauch ich einen Siebträger?“. Ausgewertet wird nur im Browser der Leser, nichts wird gespeichert.', 'bid-advisor' ) . '</p>';
		echo '<p><label for="bid-check-questions"><strong>' . esc_html__( 'Fragen (eine je Zeile, 2 bis 7, mit Ja oder Nein zu beantworten)', 'bid-advisor' ) . '</strong></label>';
		echo '<textarea class="widefat" rows="6" id="bid-check-questions" name="bid_check[questions]">' . esc_textarea( implode( "\n", $data['questions'] ) ) . '</textarea></p>';
		echo '<p><label for="bid-check-threshold"><strong>' . esc_html__( 'Ergebnis „Ja“ ab so vielen Ja-Antworten', 'bid-advisor' ) . '</strong></label> ';
		echo '<input type="number" min="1" max="7" id="bid-check-threshold" name="bid_check[threshold]" value="' . esc_attr( (string) $data['threshold'] ) . '" /></p>';
		$labels = array(
			'yes' => __( 'Ergebnis „Ja“ (genug Ja-Antworten)', 'bid-advisor' ),
			'no'  => __( 'Ergebnis „Nein“ (sonst)', 'bid-advisor' ),
		);
		foreach ( $labels as $key => $label ) {
			echo '<fieldset style="margin:16px 0;padding:8px 12px;border:1px solid #dcdcde"><legend><strong>' . esc_html( $label ) . '</strong></legend>';
			printf( '<p><label>%1$s<input type="text" class="widefat" name="bid_check[%2$s][title]" value="%3$s" /></label></p>', esc_html__( 'Überschrift', 'bid-advisor' ), esc_attr( $key ), esc_attr( $data[ $key ]['title'] ) );
			printf( '<p><label>%1$s<textarea class="widefat" rows="3" name="bid_check[%2$s][text]">%3$s</textarea></label></p>', esc_html__( 'Text', 'bid-advisor' ), esc_attr( $key ), esc_textarea( $data[ $key ]['text'] ) );
			printf( '<p><label>%1$s<input type="text" class="widefat" name="bid_check[%2$s][link]" value="%3$s" placeholder="#bid-duel-a" /></label></p>', esc_html__( 'Link (Adresse ab „/“, „https://“ oder Anker wie #bid-duel-a für das Regal von Seite A)', 'bid-advisor' ), esc_attr( $key ), esc_attr( $data[ $key ]['link'] ) );
			printf( '<p><label>%1$s<input type="text" class="widefat" name="bid_check[%2$s][link_text]" value="%3$s" /></label></p>', esc_html__( 'Linktext', 'bid-advisor' ), esc_attr( $key ), esc_attr( $data[ $key ]['link_text'] ) );
			echo '</fieldset>';
		}
		echo '<p><label for="bid-check-posts"><strong>' . esc_html__( 'Zeigen in diesen Beiträgen (Slugs, eine je Zeile)', 'bid-advisor' ) . '</strong></label>';
		echo '<textarea class="widefat" rows="3" id="bid-check-posts" name="bid_check[posts]">' . esc_textarea( implode( "\n", $data['posts'] ) ) . '</textarea></p>';
		/* translators: %s: Kurzcode. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Überall sonst: Kurzcode %s', 'bid-advisor' ), '[bid_schnellcheck slug="' . $post->post_name . '"]' ) ) . '</p>';
	}

	/**
	 * Werte speichern.
	 *
	 * @param int     $post_id Check.
	 * @param WP_Post $post    Check.
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		unset( $post );
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw = isset( $_POST['bid_check'] ) && is_array( $_POST['bid_check'] ) ? map_deep( wp_unslash( $_POST['bid_check'] ), 'sanitize_textarea_field' ) : array();
		$raw = is_array( $raw ) ? $raw : array();
		// Unvollständige Eingaben bleiben erhalten, der Check erscheint aber erst, wenn er gültig ist.
		update_post_meta( $post_id, self::META, $raw );
		self::rebuild_map();
	}

	/**
	 * Startchecks aus `data/checks.json` einmal je Datenversion anlegen.
	 */
	public static function maybe_seed(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$data = self::data();
		$ver  = (string) ( $data['version'] ?? '' );
		if ( '' === $ver || get_option( self::SEEDED ) === $ver ) {
			return;
		}
		foreach ( is_array( $data['checks'] ?? null ) ? $data['checks'] : array() as $row ) {
			$slug  = is_array( $row ) ? (string) preg_replace( '/[^a-z0-9\-]/', '', (string) ( $row['slug'] ?? '' ) ) : '';
			$check = is_array( $row ) ? self::clean( $row ) : null;
			if ( '' === $slug || null === $check || get_page_by_path( $slug, OBJECT, self::TYPE ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'   => self::TYPE,
					'post_status' => 'publish',
					'post_title'  => sanitize_text_field( (string) ( $row['title'] ?? $slug ) ),
					'post_name'   => $slug,
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				update_post_meta( $id, self::META, $check );
			}
		}
		update_option( self::SEEDED, $ver, false );
		self::rebuild_map();
	}

	/**
	 * Inhalt von `data/checks.json`.
	 *
	 * @return array<mixed>
	 */
	public static function data(): array {
		$file = dirname( __DIR__ ) . '/data/' . self::DATA_FILE;
		$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
		return is_array( $data ) ? $data : array();
	}
}
