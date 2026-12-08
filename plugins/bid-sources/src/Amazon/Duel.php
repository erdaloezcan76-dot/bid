<?php
/**
 * „Dies oder das?“: ein kleines Amazon-Regal je Seite.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use WP_Post;

/**
 * Beiträge im Format „Dies oder das?“ stellen zwei Produkttypen gegenüber (z. B. Siebträger oder
 * Vollautomat). Die Entscheidung kommt aus dem Text der Redaktion, nie aus Amazon-Daten. Unter dem Text
 * (vor „Häufige Fragen“) steht je Seite ein kleines Regal mit drei Produkten, ohne Wertung und ohne Preis.
 *
 * Pflege im Editor (Kasten „Dies oder das? Regale je Seite“): Name und Suchbegriffe je Seite. Startbeiträge
 * bekommen ihre Werte aus `data/duel-keywords.json`, solange im Editor nichts gespeichert wurde.
 * Die Suche läuft im Hintergrund (zwei Anfragen je Beitrag), stündlich höchstens drei Beiträge, jeder
 * höchstens alle sieben Tage, immer über die Drossel. Die Regale haben die Anker `#bid-duel-a` und
 * `#bid-duel-b` (für den Schnellcheck).
 */
final class Duel {

	public const META        = 'bid_amazon_duel';
	public const META_A      = 'bid_amazon_duel_a';
	public const META_B      = 'bid_amazon_duel_b';
	public const META_FILLED = 'bid_amazon_duel_filled';
	public const HOOK        = 'bid_amazon_duels';
	public const HOOK_ONE    = 'bid_amazon_duel_one';
	public const NONCE       = 'bid_amazon_duel_nonce';
	public const PER_RUN     = 3;
	public const MAX_AGE     = 604800;
	public const SHOWN       = 3;
	public const STORED      = 12;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
		add_filter( 'the_content', array( self::class, 'filter' ), 22 );
		add_action( self::HOOK, RunLog::wrap( self::HOOK, array( self::class, 'run' ) ) );
		add_action( self::HOOK_ONE, RunLog::wrap( self::HOOK_ONE, array( self::class, 'run_one' ) ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Stündlichen Lauf einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 900, 'hourly', self::HOOK );
		}
	}

	/**
	 * Läufe entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Werte bereinigen (ohne WordPress testbar). Gültig mit zwei Namen und mindestens einem Suchbegriff.
	 *
	 * @param mixed $raw Gespeicherte oder eingegebene Werte.
	 * @return array{a: string, b: string, a_keywords: string, b_keywords: string}|null
	 */
	public static function clean( mixed $raw ): ?array {
		if ( ! is_array( $raw ) || ! empty( $raw['off'] ) ) {
			return null;
		}
		$text   = static fn( mixed $value ): string => mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( is_scalar( $value ) ? (string) $value : '' ) ) ), 0, 40 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, ohne WordPress testbar.
		$config = array(
			'a'          => $text( $raw['a'] ?? '' ),
			'b'          => $text( $raw['b'] ?? '' ),
			'a_keywords' => Shelf::clean_keywords( $raw['a_keywords'] ?? '' ),
			'b_keywords' => Shelf::clean_keywords( $raw['b_keywords'] ?? '' ),
		);
		if ( '' === $config['a'] || '' === $config['b'] || ( '' === $config['a_keywords'] && '' === $config['b_keywords'] ) ) {
			return null;
		}
		return $config;
	}

	/**
	 * Vorgaben aus `data/duel-keywords.json`, je Beitrags-Slug.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function defaults(): array {
		static $cache = null;
		if ( null === $cache ) {
			$file  = dirname( __DIR__, 2 ) . '/data/duel-keywords.json';
			$data  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
			$cache = is_array( $data ) && is_array( $data['posts'] ?? null ) ? array_filter( $data['posts'], 'is_array' ) : array();
		}
		return $cache;
	}

	/**
	 * Werte eines Beitrags: gespeichert, sonst Vorgabe zum Slug, sonst null.
	 *
	 * @param int $post_id Beitrag.
	 * @return array{a: string, b: string, a_keywords: string, b_keywords: string}|null
	 */
	public static function config( int $post_id ): ?array {
		$stored = get_post_meta( $post_id, self::META, true );
		if ( is_array( $stored ) && array() !== $stored ) {
			return self::clean( $stored );
		}
		$slug = (string) get_post_field( 'post_name', $post_id );
		return '' !== $slug ? self::clean( self::defaults()[ $slug ] ?? null ) : null;
	}

	/**
	 * Kasten im Editor.
	 */
	public static function add_box(): void {
		foreach ( Shelf::POST_TYPES as $type ) {
			add_meta_box( 'bid-amazon-duel', __( '„Dies oder das?“: Regale je Seite', 'bid-sources' ), array( self::class, 'render_box' ), $type, 'side', 'low' );
		}
	}

	/**
	 * Felder ausgeben.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function render_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		$config = self::config( $post->ID ) ?? array(
			'a'          => '',
			'b'          => '',
			'a_keywords' => '',
			'b_keywords' => '',
		);
		$fields = array(
			'a'          => __( 'Seite A (z. B. Siebträger)', 'bid-sources' ),
			'a_keywords' => __( 'Suchbegriffe Seite A', 'bid-sources' ),
			'b'          => __( 'Seite B (z. B. Vollautomat)', 'bid-sources' ),
			'b_keywords' => __( 'Suchbegriffe Seite B', 'bid-sources' ),
		);
		foreach ( $fields as $key => $label ) {
			printf(
				'<p><label for="bid-duel-%1$s">%2$s</label><input type="text" class="widefat" id="bid-duel-%1$s" name="bid_duel[%1$s]" value="%3$s" /></p>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $config[ $key ] )
			);
		}
		echo '<p class="description">' . esc_html__( 'Nur für Beiträge, die zwei Dinge gegenüberstellen. Unter dem Text erscheinen dann je Seite drei Amazon-Produkte, ohne Wertung. Alle Felder leeren schaltet die Regale ab.', 'bid-sources' ) . '</p>';
	}

	/**
	 * Werte speichern; bei Änderung die Suche im Hintergrund einplanen.
	 *
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, Shelf::POST_TYPES, true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw  = isset( $_POST['bid_duel'] ) && is_array( $_POST['bid_duel'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['bid_duel'] ) ) : array();
		$next = self::clean( $raw );
		if ( self::config( $post_id ) === $next ) {
			return;
		}
		// Leere Felder bei einem Startbeitrag mit Vorgabe: ausdrücklich abschalten statt auf die Vorgabe zurückfallen.
		update_post_meta( $post_id, self::META, $next ?? array( 'off' => 1 ) );
		delete_post_meta( $post_id, self::META_A );
		delete_post_meta( $post_id, self::META_B );
		delete_post_meta( $post_id, self::META_FILLED );
		if ( null !== $next && Credentials::configured() && ! wp_next_scheduled( self::HOOK_ONE, array( $post_id ) ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK_ONE, array( $post_id ) );
		}
	}

	/**
	 * Beide Regale eines Beitrags neu suchen (bis zu zwei Anfragen).
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function fill( int $post_id ): bool {
		$config = self::config( $post_id );
		if ( null === $config ) {
			return false;
		}
		$term  = Shelf::post_term( $post_id );
		$index = Shelf::search_index( $term );
		$rank  = Shelf::ORDER_RANK === Shelf::order( $term );
		$sides = array(
			'a' => self::META_A,
			'b' => self::META_B,
		);
		foreach ( $sides as $side => $key ) {
			if ( '' === $config[ $side . '_keywords' ] ) {
				delete_post_meta( $post_id, $key );
				continue;
			}
			$result = Shelf::search( $config[ $side . '_keywords' ], $index, $rank );
			if ( ! $result['ok'] ) {
				return false;
			}
			update_post_meta( $post_id, $key, array_slice( $result['asins'], 0, self::STORED ) );
		}
		update_post_meta( $post_id, self::META_FILLED, gmdate( 'c' ) );
		Shelf::changed();
		return true;
	}

	/**
	 * Einzelner Lauf nach dem Speichern.
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function run_one( int $post_id ): void {
		if ( Credentials::configured() && Formats::on( 'duel' ) && ! Client::paused() ) {
			self::fill( (int) $post_id );
		}
	}

	/**
	 * Stündlicher Lauf: die ältesten fälligen Beiträge.
	 */
	public static function run(): void {
		if ( ! Credentials::configured() || ! Formats::on( 'duel' ) || Client::paused() ) {
			return;
		}
		$stamps = array();
		foreach ( self::post_ids() as $id ) {
			$stamps[ $id ] = (string) get_post_meta( $id, self::META_FILLED, true );
		}
		foreach ( Shelf::due( $stamps, time(), self::MAX_AGE, self::PER_RUN ) as $id ) {
			if ( Client::paused() || ! self::fill( $id ) ) {
				break;
			}
		}
	}

	/**
	 * Veröffentlichte Beiträge mit Werten oder mit Vorgabe.
	 *
	 * @return list<int>
	 */
	private static function post_ids(): array {
		$base  = array(
			'post_type'      => Shelf::POST_TYPES,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 100,
			'no_found_rows'  => true,
		);
		$saved = get_posts( array_merge( $base, array( 'meta_key' => self::META ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- stündlicher Hintergrundlauf.
		$slugs = array_keys( self::defaults() );
		$files = array() === $slugs ? array() : get_posts( array_merge( $base, array( 'post_name__in' => $slugs ) ) );
		$ids   = array_unique( array_map( 'intval', array_merge( $saved, $files ) ) );
		return array_values( array_filter( $ids, static fn( int $id ): bool => null !== self::config( $id ) ) );
	}

	/**
	 * Regale vor „Häufige Fragen“ einsetzen, sonst ans Ende.
	 *
	 * @param mixed $content Inhalt.
	 */
	public static function filter( mixed $content ): string {
		$content = is_string( $content ) ? $content : '';
		if ( is_feed() || ! is_singular( Shelf::POST_TYPES ) || ! in_the_loop() || ! is_main_query() || ! Formats::on( 'duel' ) ) {
			return $content;
		}
		$post_id = (int) get_the_ID();
		$config  = $post_id > 0 ? self::config( $post_id ) : null;
		if ( null === $config || ! Shelf::enabled( Shelf::post_term( $post_id ), $post_id ) ) {
			return $content;
		}
		$used = Extras::used();
		$a    = array_slice( Shelf::valid_rows( Shelf::asin_list( get_post_meta( $post_id, self::META_A, true ) ), $used ), 0, self::SHOWN );
		$b    = array_slice( Shelf::valid_rows( Shelf::asin_list( get_post_meta( $post_id, self::META_B, true ) ), array_merge( $used, array_column( $a, 'asin' ) ) ), 0, self::SHOWN );
		if ( array() === $a && array() === $b ) {
			return $content;
		}
		Extras::mark( array_merge( array_column( $a, 'asin' ), array_column( $b, 'asin' ) ) );
		return self::insert( $content, self::html( $config, $a, $b, (bool) apply_filters( 'bid_external_images_allowed', false ) ) );
	}

	/**
	 * HTML vor die Überschrift „Häufige Fragen“ setzen, sonst anhängen (ohne WordPress testbar).
	 *
	 * @param string $content Inhalt.
	 * @param string $html    Einzusetzendes HTML.
	 */
	public static function insert( string $content, string $html ): string {
		if ( 1 === preg_match( '/<h2[^>]*>\s*Häufige Fragen\s*<\/h2>/u', $content, $match, PREG_OFFSET_CAPTURE ) ) {
			$offset = (int) $match[0][1];
			return substr( $content, 0, $offset ) . $html . substr( $content, $offset );
		}
		return $content . $html;
	}

	/**
	 * Zwei Spalten mit je bis zu drei Produkten.
	 *
	 * @param array{a: string, b: string, a_keywords: string, b_keywords: string} $config Werte.
	 * @param list<array<string, mixed>>                                          $a      Produkte Seite A.
	 * @param list<array<string, mixed>>                                          $b      Produkte Seite B.
	 * @param bool                                                                $images Bilder direkt zeigen.
	 */
	public static function html( array $config, array $a, array $b, bool $images ): string {
		do_action( 'bid_amazon_rendered' );
		$html  = '<section class="bid-shelf bid-duel" data-bid-source="amazon" aria-labelledby="bid-duel-title">';
		$html .= '<div class="bid-shelf__head"><span class="bid-shelf__ad">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>';
		/* translators: 1: Seite A, 2: Seite B. */
		$html .= '<h2 class="bid-shelf__title" id="bid-duel-title">' . esc_html( sprintf( __( '%1$s oder %2$s: beides bei Amazon', 'bid-sources' ), $config['a'], $config['b'] ) ) . '</h2>';
		$html .= '<p class="bid-shelf__note">' . esc_html__( 'Je Seite ein paar Produkte zum Anschauen, ohne Wertung und ohne Test. Entscheiden tust du. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ) . '</p>';
		$html .= Shelf::consent_hint( $images ) . '</div><div class="bid-duel__sides">';
		$sides = array(
			'a' => $a,
			'b' => $b,
		);
		foreach ( $sides as $side => $rows ) {
			if ( array() === $rows ) {
				continue;
			}
			$html .= '<div class="bid-duel__side" id="bid-duel-' . esc_attr( $side ) . '">';
			/* translators: %s: Name der Seite, z. B. „Siebträger“. */
			$html .= '<h3 class="bid-duel__label">' . esc_html( sprintf( __( 'Für Team %s', 'bid-sources' ), $config[ $side ] ) ) . '</h3>';
			$html .= '<ul class="bid-shelf__list bid-shelf__list--compact">';
			foreach ( $rows as $row ) {
				$html .= Shelf::item( $row, $images );
			}
			$html .= '</ul></div>';
		}
		return $html . '</div>' . Shelf::disclosure( Shelf::ad_page_url() ) . '</section>';
	}
}
