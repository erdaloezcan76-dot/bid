<?php
/**
 * Standard-Suchbegriffe und erste Füllung der Regale.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Trägt einmal Standard-Suchbegriffe in Kategorien ohne Suchbegriffe ein (data/shelf-keywords.json)
 * und füllt leere Regale bald nach dem Eintragen des Amazon-Zugangs, statt bis zum nächsten
 * Tageslauf zu warten. Gepflegte Suchbegriffe werden nie überschrieben.
 */
final class DefaultKeywords {

	public const OPTION     = 'bid_sources_shelf_keywords_seeded';
	public const HOOK_FIRST = 'bid_amazon_shelves_first';
	public const PER_RUN    = 12;
	public const META_TRIED = 'bid_amazon_shelf_tried';

	private const LOCK = 'bid_amazon_shelves_first_lock';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'maybe_seed' ), 30 );
		add_action( 'admin_init', array( self::class, 'maybe_schedule_first' ), 31 );
		add_action( self::HOOK_FIRST, array( self::class, 'fill_first' ) );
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
		if ( get_option( self::OPTION ) || ! current_user_can( 'manage_options' ) || ! taxonomy_exists( Shelf::TAXONOMY ) ) {
			return;
		}
		self::seed( dirname( __DIR__, 2 ) . '/data/shelf-keywords.json' );
		update_option( self::OPTION, gmdate( 'c' ), false );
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
	 * Kategorien mit Suchbegriffen, die noch nie gesucht oder versucht wurden.
	 *
	 * @return list<int>
	 */
	public static function unfilled(): array {
		return array_values( array_filter( self::with_keywords(), static fn( int $id ): bool => '' === (string) get_term_meta( $id, Shelf::META_FILLED, true ) && '' === (string) get_term_meta( $id, self::META_TRIED, true ) ) );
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
		$ids = self::unfilled();
		foreach ( array_slice( $ids, 0, self::PER_RUN ) as $index => $term_id ) {
			if ( $index > 0 ) {
				usleep( Refresher::PAUSE_MICROS );
			}
			$result = Shelf::fill( $term_id );
			if ( ! $result['ok'] ) {
				// Zugang abgelehnt, gedrosselt oder kein Treffer: als versucht markieren, der Tageslauf versucht es weiter.
				update_term_meta( $term_id, self::META_TRIED, gmdate( 'c' ) );
				if ( Client::paused() ) {
					return;
				}
			}
		}
		if ( count( $ids ) > self::PER_RUN ) {
			wp_schedule_single_event( time() + 120, self::HOOK_FIRST );
		}
	}

	/**
	 * Knopf „Leere Regale jetzt füllen“: Kategorien mit Suchbegriffen, deren Regal leer ist.
	 *
	 * @param int $max Höchstzahl Kategorien in diesem Lauf.
	 * @return array{filled: int, failed: int, left: int, message: string}
	 */
	public static function fill_empty( int $max = self::PER_RUN ): array {
		$ids   = array_values( array_filter( self::with_keywords(), static fn( int $id ): bool => array() === Shelf::asins( $id, 1 ) ) );
		$stats = array(
			'filled'  => 0,
			'failed'  => 0,
			'left'    => max( 0, count( $ids ) - $max ),
			'message' => '',
		);
		foreach ( array_slice( $ids, 0, max( 0, $max ) ) as $index => $term_id ) {
			if ( $index > 0 ) {
				usleep( Refresher::PAUSE_MICROS );
			}
			$result = Shelf::fill( $term_id );
			if ( $result['ok'] ) {
				++$stats['filled'];
				continue;
			}
			++$stats['failed'];
			$stats['message'] = $result['message'];
			update_term_meta( $term_id, self::META_TRIED, gmdate( 'c' ) );
			if ( Client::paused() ) {
				break;
			}
		}
		return $stats;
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
