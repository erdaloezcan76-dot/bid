<?php
/**
 * Standard-Suchbegriffe und erste Füllung der Regale.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Trägt einmal Standard-Suchbegriffe und Amazon-Suchkategorien in Kategorien ohne eigene Angaben ein,
 * dazu Suchbegriffe der Startbeiträge (alles aus data/shelf-keywords.json), und füllt leere Regale bald nach dem Eintragen des Amazon-Zugangs, statt bis zum nächsten
 * Tageslauf zu warten. Gepflegte Suchbegriffe werden nie überschrieben.
 */
final class DefaultKeywords {

	public const OPTION        = 'bid_sources_shelf_keywords_seeded';
	public const HOOK_FIRST    = 'bid_amazon_shelves_first';
	public const PER_RUN       = 4;
	public const BURST_PER_RUN = 30;
	public const META_TRIED    = 'bid_amazon_shelf_tried';
	public const OPTION_IDX    = 'bid_sources_shelf_index_seeded';
	public const OPTION_PST    = 'bid_sources_post_keywords_seeded';

	/**
	 * Stand von shelf-keywords.json. Höher setzen, wenn neue Kategorien dazukommen: Leere Felder werden dann einmal nachgetragen.
	 */
	public const DATA_VERSION = '2';

	private const LOCK      = 'bid_amazon_shelves_first_lock';
	private const POST_LOCK = 'bid_amazon_post_seed_lock';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'maybe_seed' ), 30 );
		add_action( 'admin_init', array( self::class, 'maybe_seed_posts' ), 30 );
		add_action( 'admin_init', array( self::class, 'maybe_schedule_first' ), 31 );
		add_action( self::HOOK_FIRST, RunLog::wrap( self::HOOK_FIRST, array( self::class, 'fill_first' ) ) );
	}

	/**
	 * Gültige Paare Kategoriename => Suchbegriffe.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return array<string, string>
	 */
	public static function pairs( array $data ): array {
		$pairs = array();
		foreach ( (array) ( $data['categories'] ?? array() ) as $name => $keywords ) {
			$name     = trim( (string) $name );
			$keywords = Shelf::clean_keywords( is_string( $keywords ) ? $keywords : '' );
			if ( '' !== $name && '' !== $keywords ) {
				$pairs[ $name ] = $keywords;
			}
		}
		return $pairs;
	}

	/**
	 * Einmal: Standard-Suchbegriffe eintragen.
	 */
	public static function maybe_seed(): void {
		if ( ! current_user_can( 'manage_options' ) || ! taxonomy_exists( Shelf::TAXONOMY ) ) {
			return;
		}
		if ( self::DATA_VERSION !== get_option( self::OPTION ) ) {
			self::seed( self::file() );
			update_option( self::OPTION, self::DATA_VERSION, false );
		}
		if ( self::DATA_VERSION !== get_option( self::OPTION_IDX ) ) {
			self::seed_indexes( self::data() );
			update_option( self::OPTION_IDX, self::DATA_VERSION, false );
		}
	}

	/**
	 * Pfad der Datendatei.
	 */
	public static function file(): string {
		return dirname( __DIR__, 2 ) . '/data/shelf-keywords.json';
	}

	/**
	 * Inhalt der Datendatei.
	 *
	 * @return array<mixed>
	 */
	public static function data(): array {
		$data = self::json( self::file() );
		// Suchbegriffe weiterer Startbeiträge, eine Datei je Welt: data/post-keywords/<welt>.json mit {"posts": {slug: Suchbegriffe}}.
		$more = glob( dirname( self::file() ) . '/post-keywords/*.json' );
		foreach ( is_array( $more ) ? $more : array() as $extra ) {
			$rows          = self::json( $extra );
			$data['posts'] = array_merge( (array) ( $data['posts'] ?? array() ), (array) ( $rows['posts'] ?? array() ) );
		}
		return $data;
	}

	/**
	 * Eine JSON-Datei des Plugins lesen.
	 *
	 * @param string $file Pfad.
	 * @return array<mixed>
	 */
	private static function json( string $file ): array {
		$data = json_decode( is_readable( $file ) ? (string) file_get_contents( $file ) : '', true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Gültige Paare Kategoriename => Amazon-Suchkategorie.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return array<string, string>
	 */
	public static function index_pairs( array $data ): array {
		$pairs = array();
		foreach ( (array) ( $data['search_index'] ?? array() ) as $name => $index ) {
			$name  = trim( (string) $name );
			$index = Shelf::clean_index( $index );
			if ( '' !== $name && 'All' !== $index ) {
				$pairs[ $name ] = $index;
			}
		}
		return $pairs;
	}

	/**
	 * Gültige Paare Beitrags-Slug => Suchbegriffe.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return array<string, string>
	 */
	public static function post_pairs( array $data ): array {
		$pairs = array();
		foreach ( (array) ( $data['posts'] ?? array() ) as $slug => $keywords ) {
			$slug     = (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $slug ) );
			$keywords = Shelf::clean_keywords( is_string( $keywords ) ? $keywords : '' );
			if ( '' !== $slug && '' !== $keywords ) {
				$pairs[ $slug ] = $keywords;
			}
		}
		return $pairs;
	}

	/**
	 * Suchkategorien in Kategorien ohne eigene Angabe eintragen.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 */
	public static function seed_indexes( array $data ): int {
		$count = 0;
		foreach ( self::index_pairs( $data ) as $name => $index ) {
			$term = self::term( $name );
			if ( null !== $term && '' === (string) get_term_meta( $term->term_id, Shelf::META_INDEX, true ) ) {
				update_term_meta( $term->term_id, Shelf::META_INDEX, $index );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Suchbegriffe der Startbeiträge eintragen, sobald es die Beiträge gibt (je Beitrag nur einmal,
	 * höchstens alle zehn Minuten geprüft). Gepflegte Suchbegriffe bleiben.
	 */
	public static function maybe_seed_posts(): void {
		if ( ! current_user_can( 'manage_options' ) || false !== get_transient( self::POST_LOCK ) ) {
			return;
		}
		set_transient( self::POST_LOCK, 1, 10 * MINUTE_IN_SECONDS );
		$done = get_option( self::OPTION_PST, array() );
		$done = is_array( $done ) ? $done : array();
		$left = array_diff_key( self::post_pairs( self::data() ), array_flip( array_map( 'strval', $done ) ) );
		if ( array() === $left ) {
			return;
		}
		$found = get_posts(
			array(
				'post_type'     => Shelf::POST_TYPES,
				'post_status'   => 'any',
				'post_name__in' => array_map( 'strval', array_keys( $left ) ),
				'numberposts'   => count( $left ),
			)
		);
		foreach ( $found as $post ) {
			if ( ! $post instanceof \WP_Post || ! isset( $left[ $post->post_name ] ) ) {
				continue;
			}
			if ( '' === Shelf::post_keywords( $post->ID ) ) {
				PostShelf::set( $post->ID, $left[ $post->post_name ], false );
			}
			$done[] = $post->post_name;
		}
		update_option( self::OPTION_PST, array_values( array_unique( $done ) ), false );
		if ( Credentials::configured() && ! wp_next_scheduled( self::HOOK_FIRST ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK_FIRST );
		}
	}

	/**
	 * Suchbegriffe in Kategorien ohne Suchbegriffe eintragen.
	 *
	 * @param string $file Pfad zur Datei.
	 * @return int Anzahl eingetragener Kategorien.
	 */
	public static function seed( string $file ): int {
		$raw   = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
		$data  = json_decode( $raw, true );
		$count = 0;
		foreach ( self::pairs( is_array( $data ) ? $data : array() ) as $name => $keywords ) {
			$term = self::term( $name );
			if ( null !== $term && '' === Shelf::keywords( $term->term_id ) ) {
				update_term_meta( $term->term_id, Shelf::META_KEYWORDS, $keywords );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Kategorie über ihren Namen finden (auch mit „&“ im Namen).
	 *
	 * @param string $name Name.
	 */
	private static function term( string $name ): ?\WP_Term {
		foreach ( array( array( 'name', $name ), array( 'name', esc_html( $name ) ), array( 'slug', sanitize_title( $name ) ) ) as list( $field, $value ) ) {
			$term = get_term_by( $field, $value, Shelf::TAXONOMY );
			if ( $term instanceof \WP_Term ) {
				return $term;
			}
		}
		return null;
	}

	/**
	 * Noch nie gefüllte und noch nicht versuchte Regale: zuerst Kategorien, dann Beiträge.
	 *
	 * @return list<array{0: string, 1: int}>
	 */
	public static function unfilled(): array {
		$jobs = array();
		foreach ( self::with_keywords() as $id ) {
			if ( '' === (string) get_term_meta( $id, Shelf::META_FILLED, true ) && '' === (string) get_term_meta( $id, self::META_TRIED, true ) ) {
				$jobs[] = array( 'term', $id );
			}
		}
		foreach ( Shelf::posts_with_keywords() as $id ) {
			if ( '' === (string) get_post_meta( $id, Shelf::POST_FILLED, true ) && '' === (string) get_post_meta( $id, self::META_TRIED, true ) ) {
				$jobs[] = array( 'post', $id );
			}
		}
		return $jobs;
	}

	/**
	 * Ein Regal füllen; bei Fehlern als versucht markieren (der Tageslauf versucht es weiter).
	 *
	 * @param array{0: string, 1: int} $job Art und ID.
	 * @return array{ok: bool, count: int, message: string}
	 */
	private static function run_job( array $job ): array {
		$post   = 'post' === $job[0];
		$result = $post ? Shelf::fill_post( $job[1] ) : Shelf::fill( $job[1] );
		if ( ! $result['ok'] && ! Client::paused() ) {
			if ( $post ) {
				update_post_meta( $job[1], self::META_TRIED, gmdate( 'c' ) );
			} else {
				update_term_meta( $job[1], self::META_TRIED, gmdate( 'c' ) );
			}
		}
		return $result;
	}

	/**
	 * Sobald der Zugang da ist: erste Füllung im Hintergrund einplanen (höchstens alle 30 Minuten geprüft).
	 */
	public static function maybe_schedule_first(): void {
		if ( ! Credentials::configured() || false !== get_transient( self::LOCK ) || wp_next_scheduled( self::HOOK_FIRST ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 30 * MINUTE_IN_SECONDS );
		if ( array() !== self::unfilled() ) {
			wp_schedule_single_event( time() + 30, self::HOOK_FIRST );
		}
	}

	/**
	 * Hintergrundlauf: einige noch nie gefüllte Regale füllen, den Rest im nächsten Lauf.
	 */
	public static function fill_first(): void {
		if ( ! Credentials::configured() ) {
			return;
		}
		$jobs = self::unfilled();
		$per  = Pace::burst() ? self::BURST_PER_RUN : self::PER_RUN;
		foreach ( array_slice( $jobs, 0, $per ) as $job ) {
			$stop = Client::paused();
			if ( ! $stop ) {
				$stop = ! self::run_job( $job )['ok'] && Client::paused();
			}
			if ( $stop ) {
				// Fenster voll oder Amazon drosselt: im nächsten Fenster weiter.
				wp_schedule_single_event( time() + max( Demand::follow_up(), Backoff::current()['until'] - time() + 5 ), self::HOOK_FIRST );
				return;
			}
		}
		if ( count( $jobs ) > $per ) {
			wp_schedule_single_event( time() + Demand::follow_up(), self::HOOK_FIRST );
		}
	}

	/**
	 * Knopf „Leere Regale jetzt füllen“: Kategorien und Beiträge mit Suchbegriffen, deren Regal leer ist.
	 *
	 * @param int $max Höchstzahl Regale in diesem Lauf.
	 * @return array{filled: int, failed: int, left: int, message: string}
	 */
	public static function fill_empty( int $max = self::PER_RUN ): array {
		$jobs  = self::empty_jobs();
		$stats = array(
			'filled'  => 0,
			'failed'  => 0,
			'left'    => max( 0, count( $jobs ) - $max ),
			'message' => '',
		);
		foreach ( array_slice( $jobs, 0, max( 0, $max ) ) as $index => $job ) {
			if ( $index > 0 ) {
				usleep( Refresher::PAUSE_MICROS );
			}
			$result = self::run_job( $job );
			if ( $result['ok'] ) {
				++$stats['filled'];
				continue;
			}
			++$stats['failed'];
			$stats['message'] = $result['message'];
			if ( Client::paused() ) {
				break;
			}
		}
		return $stats;
	}

	/**
	 * Leere Regale mit Suchbegriffen: zuerst Kategorien, dann Beiträge.
	 *
	 * @return list<array{0: string, 1: int}>
	 */
	public static function empty_jobs(): array {
		$jobs = array();
		foreach ( self::with_keywords() as $id ) {
			if ( array() === Shelf::asins( $id, 1 ) ) {
				$jobs[] = array( 'term', $id );
			}
		}
		foreach ( Shelf::posts_with_keywords() as $id ) {
			if ( array() === Shelf::post_asins( $id ) ) {
				$jobs[] = array( 'post', $id );
			}
		}
		return $jobs;
	}

	/**
	 * Kategorien mit Suchbegriffen.
	 *
	 * @return list<int>
	 */
	public static function with_keywords(): array {
		if ( ! taxonomy_exists( Shelf::TAXONOMY ) ) {
			return array();
		}

		$ids = get_terms(
			array(
				'taxonomy'   => Shelf::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => Shelf::META_KEYWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- selten, nur im Admin und im Hintergrund.
			)
		);
		return array_values( array_map( 'intval', is_array( $ids ) ? $ids : array() ) );
	}

	/**
	 * Geplante Läufe entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK_FIRST );
	}
}
