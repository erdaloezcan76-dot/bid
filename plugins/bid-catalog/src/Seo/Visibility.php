<?php
/**
 * Sitemaps und noindex je Inhalt (ADR-0004, ADR-0006).
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

use BrauchIchDoch\Catalog\Domain\PublishCheck;
use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Nutzt die WordPress-Sitemaps und schränkt sie ein: nur redaktionelle Inhalte, Welten, Seiten,
 * Weltkategorien und aktive Formate. Keine Autorenseiten, keine Schlagwörter, keine Produktdaten.
 * Amazon- und Partnerdaten stehen nie in Sitemaps (ADR-0003), weil nur WordPress-Adressen hineinkommen.
 *
 * Inhalte mit „noindex“ (von Hand oder als dünne Seite erkannt) fehlen in der Sitemap und tragen
 * noindex im Kopf. robots.txt sperrt sie bewusst nicht, sonst sähe die Suchmaschine das noindex nie.
 */
final class Visibility {

	public const META_NOINDEX = 'bid_noindex';
	public const META_THIN    = 'bid_thin';

	private const NONCE = 'bid_noindex_box';

	/**
	 * Inhaltstypen in der Sitemap.
	 *
	 * @return string[]
	 */
	public static function sitemap_post_types(): array {
		/**
		 * Inhaltstypen in der Sitemap.
		 *
		 * @param string[] $types Standard: Seiten, Welten und redaktionelle Typen.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'bid_sitemap_post_types', array_merge( array( 'page', Registry::WORLD ), Registry::CONTENT_TYPES ) ) ) );
	}

	/**
	 * Taxonomien in der Sitemap.
	 *
	 * @return string[]
	 */
	public static function sitemap_taxonomies(): array {
		/**
		 * Taxonomien in der Sitemap.
		 *
		 * @param string[] $taxonomies Standard: Weltkategorien und Formate.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'bid_sitemap_taxonomies', array( Registry::CATEGORY, Registry::FORMAT ) ) ) );
	}

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_filter( 'wp_sitemaps_add_provider', array( self::class, 'filter_provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', array( self::class, 'filter_post_types' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( self::class, 'filter_taxonomies' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'filter_posts_query' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( Rollout::class, 'filter_sitemap_query' ), 20, 2 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( self::class, 'filter_terms_query' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_entry', array( self::class, 'filter_posts_entry' ), 10, 2 );
		add_filter( 'wp_robots', array( self::class, 'filter_robots' ) );
		add_action( 'save_post', array( self::class, 'mark_thin' ), 20, 2 );
		add_action( 'init', array( self::class, 'register_meta' ) );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
			add_action( 'save_post', array( self::class, 'save_box' ), 10, 2 );
		}
	}

	/**
	 * Meta-Felder registrieren.
	 */
	public static function register_meta(): void {
		foreach ( array_merge( array( 'page' ), Registry::CONTENT_TYPES ) as $type ) {
			foreach ( array( self::META_NOINDEX, self::META_THIN ) as $key ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'          => 'boolean',
						'single'        => true,
						'show_in_rest'  => self::META_NOINDEX === $key,
						'auth_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
					)
				);
			}
		}
	}

	/**
	 * Autorenseiten nie in die Sitemap (keine Personenprofile, Datensparsamkeit).
	 *
	 * @param mixed  $provider Anbieter.
	 * @param string $name     Name.
	 * @return mixed
	 */
	public static function filter_provider( $provider, string $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Nur erlaubte Inhaltstypen.
	 *
	 * @param array<string, mixed> $types Typen nach Name.
	 * @return array<string, mixed>
	 */
	public static function filter_post_types( array $types ): array {
		return array_intersect_key( $types, array_flip( self::sitemap_post_types() ) );
	}

	/**
	 * Nur erlaubte Taxonomien.
	 *
	 * @param array<string, mixed> $taxonomies Taxonomien nach Name.
	 * @return array<string, mixed>
	 */
	public static function filter_taxonomies( array $taxonomies ): array {
		return array_intersect_key( $taxonomies, array_flip( self::sitemap_taxonomies() ) );
	}

	/**
	 * Inhalte mit noindex oder als dünn erkannt auslassen.
	 *
	 * @param array<string, mixed> $args Abfrage.
	 * @return array<string, mixed>
	 */
	public static function filter_posts_query( array $args ): array {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap wird selten und gecacht abgerufen.
			'relation' => 'AND',
			self::not_set( self::META_NOINDEX ),
			self::not_set( self::META_THIN ),
		);
		return $args;
	}

	/**
	 * Abgeschaltete Formate auslassen.
	 *
	 * @param array<string, mixed> $args     Abfrage.
	 * @param string               $taxonomy Taxonomie.
	 * @return array<string, mixed>
	 */
	public static function filter_terms_query( array $args, string $taxonomy ): array {
		$conditions = array( self::not_set( Context::TERM_NOINDEX ) );
		if ( Registry::FORMAT === $taxonomy ) {
			$conditions[] = self::not_set( WorldFields::FORMAT_ACTIVE, '0' );
		}
		$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $conditions ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- wenige Begriffe, Sitemap wird selten abgerufen.
		return $args;
	}

	/**
	 * Änderungsdatum (lastmod) je Eintrag, damit Suchmaschinen geänderte Seiten schneller finden.
	 * Bei gestaffelter Freigabe zählt der Freigabezeitpunkt, falls er später liegt (ADR-0012).
	 *
	 * @param array<string, string> $entry Eintrag.
	 * @param \WP_Post              $post  Inhalt.
	 * @return array<string, string>
	 */
	public static function filter_posts_entry( array $entry, \WP_Post $post ): array {
		$modified = get_post_datetime( $post, 'modified', 'gmt' );
		$stamp    = false !== $modified ? $modified->getTimestamp() : 0;
		$released = (string) get_post_meta( $post->ID, Rollout::META_RELEASE, true );
		$released = '' !== $released ? (int) strtotime( $released . ' UTC' ) : 0;
		$stamp    = max( $stamp, $released );
		if ( $stamp > 0 ) {
			$entry['lastmod'] = gmdate( DATE_ATOM, $stamp );
		}
		return $entry;
	}

	/**
	 * Bedingung „Feld fehlt oder hat nicht den Wert“.
	 *
	 * @param string $key   Meta-Schlüssel.
	 * @param string $value Ausgeschlossener Wert.
	 * @return array<int|string, mixed>
	 */
	public static function not_set( string $key, string $value = '1' ): array {
		return array(
			'relation' => 'OR',
			array(
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => $key,
				'value'   => $value,
				'compare' => '!=',
			),
		);
	}

	/**
	 * Soll ein Inhalt noindex tragen?
	 *
	 * @param bool $manual Von Hand gesetzt.
	 * @param bool $thin   Als dünn erkannt.
	 */
	public static function is_noindex( bool $manual, bool $thin ): bool {
		return $manual || $thin;
	}

	/**
	 * Ist der Text kürzer als die eingestellte Mindestlänge?
	 *
	 * @param string             $type      Inhaltstyp.
	 * @param string             $content   Inhalt.
	 * @param array<string, int> $min_words Mindestwörter je Typ.
	 */
	public static function is_thin( string $type, string $content, array $min_words ): bool {
		$minimum = (int) ( $min_words[ $type ] ?? 0 );
		return $minimum > 0 && PublishCheck::word_count( PublishCheck::plain( $content ) ) < $minimum;
	}

	/**
	 * Merkmal „dünn“ beim Speichern berechnen.
	 *
	 * @param int      $post_id Inhalt.
	 * @param \WP_Post $post    Inhalt.
	 */
	public static function mark_thin( int $post_id, \WP_Post $post ): void {
		if ( false !== wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, Registry::CONTENT_TYPES, true ) ) {
			return;
		}
		$stored   = get_option( PublishCheck::OPTION, array() );
		$settings = PublishCheck::settings( is_array( $stored ) ? $stored : array() );
		if ( self::is_thin( $post->post_type, $post->post_content, $settings['min_words'] ) ) {
			update_post_meta( $post_id, self::META_THIN, '1' );
		} else {
			delete_post_meta( $post_id, self::META_THIN );
		}
	}

	/**
	 * Robots-Angabe: noindex für einzelne Inhalte.
	 *
	 * @param array<string, bool|string> $robots Direktiven.
	 * @return array<string, bool|string>
	 */
	public static function filter_robots( array $robots ): array {
		$id   = is_singular() ? (int) get_queried_object_id() : 0;
		$post = $id > 0 ? get_post( $id ) : null;
		if ( $id > 0 && ( self::is_noindex( '1' === (string) get_post_meta( $id, self::META_NOINDEX, true ), '1' === (string) get_post_meta( $id, self::META_THIN, true ) ) || ( $post instanceof \WP_Post && Rollout::is_held( $post ) ) ) ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Kasten „Suchmaschinen“ im Editor.
	 */
	public static function add_box(): void {
		foreach ( array_merge( array( 'page' ), Registry::CONTENT_TYPES ) as $type ) {
			add_meta_box( 'bid-noindex', __( 'Suchmaschinen', 'bid-catalog' ), array( self::class, 'render_box' ), $type, 'side' );
		}
	}

	/**
	 * Kasten ausgeben.
	 *
	 * @param \WP_Post $post Inhalt.
	 */
	public static function render_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		$manual = '1' === (string) get_post_meta( $post->ID, self::META_NOINDEX, true );
		echo '<label><input type="checkbox" name="bid_noindex" value="1" ' . checked( $manual, true, false ) . ' /> ' . esc_html__( 'Nicht in Suchmaschinen (noindex, nicht in der Sitemap)', 'bid-catalog' ) . '</label>';
		if ( '1' === (string) get_post_meta( $post->ID, self::META_THIN, true ) ) {
			echo '<p class="description">' . esc_html__( 'Der Text ist kürzer als die Mindestlänge und trägt deshalb automatisch noindex.', 'bid-catalog' ) . '</p>';
		}
	}

	/**
	 * Kasten speichern.
	 *
	 * @param int      $post_id Inhalt.
	 * @param \WP_Post $post    Inhalt.
	 */
	public static function save_box( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( false !== wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		if ( ! empty( $_POST['bid_noindex'] ) ) {
			update_post_meta( $post_id, self::META_NOINDEX, '1' );
		} else {
			delete_post_meta( $post_id, self::META_NOINDEX );
		}
	}
}
