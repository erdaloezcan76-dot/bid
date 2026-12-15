<?php
/**
 * Produktregale je Kategorie (nur Amazon).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use WP_Term;

/**
 * Ein Regal zeigt Amazon-Produkte zu einer Kategorie (`bid_category`) oder zu einem Beitrag.
 *
 * Inhalt eines Regals: fest gewählte Produkte zuerst, danach die Treffer der automatischen Suche
 * (Suchbegriffe je Kategorie oder je Beitrag; Kategorien täglich, Beiträge wöchentlich neu, stündlich nur wenige). Ausgeblendete Produkte kommen nicht wieder.
 * Überschrift „Bei Amazon häufig gekauft“ nur mit Datenbeleg: ohne feste Produkte, mit Amazon-Verkaufsrang
 * bei mindestens drei Produkten, geordnet nach diesem Rang (wie Tierstartklar). Sonst „Passende Produkte“.
 * Eigene Vorlage nur für Amazon, ohne Preis, Link direkt zu Amazon (ADR-0003). Ohne gültige Daten
 * oder wenn Amazon nicht freigegeben ist, wird nichts ausgegeben.
 */
final class Shelf {

	/** Höchstlänge des kurzen Produkttitels auf Karten. */
	public const MAX_TITLE = 60;

	public const TAXONOMY      = 'bid_category';
	public const META_PINNED   = 'bid_amazon_shelf';
	public const META_AUTO     = 'bid_amazon_shelf_auto';
	public const META_HIDDEN   = 'bid_amazon_shelf_hidden';
	public const META_KEYWORDS = 'bid_amazon_shelf_keywords';
	public const META_FILLED   = 'bid_amazon_shelf_filled';
	public const SHORTCODE     = 'bid_amazon_regal';
	public const HOOK          = 'bid_amazon_shelves';
	public const META_INDEX    = 'bid_amazon_shelf_index';
	public const META_ORDER    = 'bid_amazon_shelf_order';
	public const POST_KEYWORDS = 'bid_amazon_post_keywords';
	public const POST_AUTO     = 'bid_amazon_post_auto';
	public const POST_FILLED   = 'bid_amazon_post_filled';
	public const POST_TYPES    = array( 'post', 'bid_guide', 'bid_collection' );
	public const ORDER_RANK    = 'rank';
	public const ORDER_MATCH   = 'match';
	public const MAX_STORED    = 24;
	public const TERMS_PER_RUN = 3;
	public const POSTS_PER_RUN = 6;
	public const BURST_TERMS   = 30;
	public const BURST_POSTS   = 60;
	public const TERM_MAX_AGE  = 79200;
	public const EMPTY_RETRY   = 21600;
	public const POST_MAX_AGE  = 604800;
	public const MAX_SHOWN     = 8;
	public const MAX_IN_POST   = 6;
	public const MIN_RANKED    = 3;

	/**
	 * Suchkategorien (searchIndex) von amazon.de. „All“ sucht überall, sortiert aber nicht.
	 */
	public const INDEXES = array( 'All', 'Fashion', 'Shoes', 'Jewelry', 'Watches', 'Luggage', 'SportsAndOutdoors', 'Beauty', 'HealthPersonalCare', 'HomeAndKitchen', 'ToolsAndHomeImprovement', 'Electronics', 'Computers', 'Lighting', 'GardenAndOutdoor', 'OfficeProducts', 'Automotive', 'GroceryAndGourmetFood', 'ToysAndGames', 'Appliances', 'Baby', 'PetSupplies' );

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( self::HOOK, RunLog::wrap( self::HOOK, array( self::class, 'refresh_all' ) ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Tägliche Suche einplanen.
	 */
	public static function schedule(): void {
		// Früher ein großer Tageslauf, jetzt stündlich wenige Regale (Drossel, 06.12.2026).
		if ( wp_next_scheduled( self::HOOK ) && 'hourly' !== wp_get_schedule( self::HOOK ) ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 900, 'hourly', self::HOOK );
		}
	}

	/**
	 * Fällige Regale, älteste zuerst (ohne WordPress testbar).
	 *
	 * @param array<int, mixed> $stamps  Zeitpunkt der letzten Füllung (oder des letzten Versuchs) je ID.
	 * @param int               $now     Jetzt (Unix-Zeit).
	 * @param int               $max_age Höchstalter in Sekunden.
	 * @param int               $max     Höchstzahl.
	 * @return list<int>
	 */
	public static function due( array $stamps, int $now, int $max_age, int $max ): array {
		$due = array();
		foreach ( $stamps as $id => $stamp ) {
			$time = is_string( $stamp ) && '' !== $stamp ? strtotime( $stamp ) : false;
			$time = false === $time ? 0 : $time;
			if ( $now - $time >= $max_age ) {
				$due[ (int) $id ] = $time;
			}
		}
		asort( $due );
		return array_slice( array_keys( $due ), 0, max( 0, $max ) );
	}

	/**
	 * Zeitpunkt der Füllung zum Speichern. Ohne Treffer so zurückdatiert, dass die Suche nach 6 Stunden erneut läuft
	 * (ohne WordPress testbar).
	 *
	 * @param int $count   Treffer.
	 * @param int $max_age Normales Höchstalter in Sekunden.
	 * @param int $now     Jetzt.
	 */
	public static function filled_stamp( int $count, int $max_age, int $now ): string {
		return gmdate( 'c', $count > 0 ? $now : $now - max( 0, $max_age - self::EMPTY_RETRY ) );
	}

	/**
	 * Letzte Füllung oder letzter Versuch, je nachdem was später war.
	 *
	 * @param mixed $filled Gefüllt.
	 * @param mixed $tried  Versucht.
	 */
	private static function stamp( mixed $filled, mixed $tried ): string {
		$filled = is_string( $filled ) ? $filled : '';
		$tried  = is_string( $tried ) ? $tried : '';
		return (int) strtotime( $tried ) > (int) strtotime( $filled ) ? $tried : $filled;
	}

	/**
	 * Tägliche Suche entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Bereinigte ASIN-Liste aus einem gespeicherten Wert, ohne Doppelte.
	 *
	 * @param mixed $value Liste oder Text mit Kommas.
	 * @return list<string>
	 */
	public static function asin_list( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		$list = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			$asin = Parser::asin( $item );
			if ( '' !== $asin ) {
				$list[ $asin ] = $asin;
			}
		}
		return array_values( $list );
	}

	/**
	 * Reihenfolge im Regal: feste zuerst, dann automatische, ohne ausgeblendete und Doppelte.
	 *
	 * @param string[] $pinned Feste Produkte.
	 * @param string[] $auto   Automatische Treffer.
	 * @param string[] $hidden Ausgeblendet.
	 * @param int      $max    Höchstzahl.
	 * @return list<string>
	 */
	public static function combine( array $pinned, array $auto, array $hidden, int $max ): array {
		$list = array();
		foreach ( array_merge( $pinned, $auto ) as $asin ) {
			if ( ! in_array( $asin, $hidden, true ) || in_array( $asin, $pinned, true ) ) {
				$list[ $asin ] = $asin;
			}
		}
		return array_slice( array_values( $list ), 0, max( 0, $max ) );
	}

	/**
	 * Suchbegriffe bereinigen (eine Zeile, höchstens 120 Zeichen).
	 *
	 * @param mixed $keywords Eingabe.
	 */
	public static function clean_keywords( mixed $keywords ): string {
		$keywords = is_string( $keywords ) ? wp_strip_all_tags( $keywords ) : '';
		return mb_substr( trim( (string) preg_replace( '/\s+/', ' ', $keywords ) ), 0, 120 );
	}

	/**
	 * Liste aus Term-Meta.
	 *
	 * @param int    $term_id Kategorie.
	 * @param string $key     Schlüssel.
	 * @return list<string>
	 */
	public static function get_list( int $term_id, string $key ): array {
		return self::asin_list( get_term_meta( $term_id, $key, true ) );
	}

	/**
	 * Liste in Term-Meta speichern.
	 *
	 * @param int      $term_id Kategorie.
	 * @param string   $key     Schlüssel.
	 * @param string[] $asins   ASINs.
	 */
	public static function set_list( int $term_id, string $key, array $asins ): void {
		update_term_meta( $term_id, $key, array_slice( self::asin_list( $asins ), 0, self::MAX_STORED ) );
		self::changed();
	}

	/**
	 * Meldet geänderte Amazon-Daten (z. B. an den Seiten-Cache, ADR-0009).
	 */
	public static function changed(): void {
		/**
		 * Amazon-Regale oder Produktdaten haben sich geändert.
		 */
		do_action( 'bid_amazon_data_changed' );
	}

	/**
	 * Suchbegriffe einer Kategorie.
	 *
	 * @param int $term_id Kategorie.
	 */
	public static function keywords( int $term_id ): string {
		return self::clean_keywords( get_term_meta( $term_id, self::META_KEYWORDS, true ) );
	}

	/**
	 * ASINs eines Regals in Anzeigereihenfolge.
	 *
	 * @param int $term_id Kategorie.
	 * @param int $max     Höchstzahl.
	 * @return list<string>
	 */
	public static function asins( int $term_id, int $max = self::MAX_STORED ): array {
		return self::combine(
			self::get_list( $term_id, self::META_PINNED ),
			self::get_list( $term_id, self::META_AUTO ),
			self::get_list( $term_id, self::META_HIDDEN ),
			$max
		);
	}

	/**
	 * Produkt fest ins Regal legen.
	 *
	 * @param int        $term_id Kategorie.
	 * @param string|int $asin    ASIN.
	 */
	public static function pin( int $term_id, string|int $asin ): bool {
		$asin = Parser::asin( $asin );
		if ( '' === $asin ) {
			return false;
		}
		$pinned   = self::get_list( $term_id, self::META_PINNED );
		$pinned[] = $asin;
		self::set_list( $term_id, self::META_PINNED, $pinned );
		self::set_list( $term_id, self::META_HIDDEN, array_diff( self::get_list( $term_id, self::META_HIDDEN ), array( $asin ) ) );
		Store::track( $asin );
		return true;
	}

	/**
	 * Produkt aus dem Regal nehmen. Automatische Treffer bleiben dauerhaft ausgeblendet.
	 *
	 * @param int        $term_id Kategorie.
	 * @param string|int $asin    ASIN.
	 */
	public static function remove( int $term_id, string|int $asin ): void {
		$asin = Parser::asin( $asin );
		self::set_list( $term_id, self::META_PINNED, array_diff( self::get_list( $term_id, self::META_PINNED ), array( $asin ) ) );
		if ( in_array( $asin, self::get_list( $term_id, self::META_AUTO ), true ) ) {
			$hidden   = self::get_list( $term_id, self::META_HIDDEN );
			$hidden[] = $asin;
			self::set_list( $term_id, self::META_HIDDEN, $hidden );
		}
	}

	/**
	 * Suchkategorie einer Kategorie (Term-Meta, sonst „All“).
	 *
	 * @param int $term_id Kategorie.
	 */
	public static function search_index( int $term_id ): string {
		return $term_id > 0 ? self::clean_index( get_term_meta( $term_id, self::META_INDEX, true ) ) : 'All';
	}

	/**
	 * Nur bekannte Suchkategorien, sonst „All“.
	 *
	 * @param mixed $index Eingabe.
	 */
	public static function clean_index( mixed $index ): string {
		return is_string( $index ) && in_array( $index, self::INDEXES, true ) ? $index : 'All';
	}

	/**
	 * Reihenfolge eines Regals: nach Amazon-Verkaufsrang (Standard) oder wie die Suche sie liefert.
	 *
	 * @param int $term_id Kategorie.
	 */
	public static function order( int $term_id ): string {
		return $term_id > 0 && self::ORDER_MATCH === get_term_meta( $term_id, self::META_ORDER, true ) ? self::ORDER_MATCH : self::ORDER_RANK;
	}

	/**
	 * ASINs nach Amazon-Verkaufsrang, kleinster Rang zuerst; ohne Rang ans Ende, sonst stabile Reihenfolge (ohne WordPress testbar).
	 *
	 * @param array<array<string, mixed>> $items Artikel mit `asin` und `sales_rank`.
	 * @return list<string>
	 */
	public static function by_rank( array $items ): array {
		$list = array();
		foreach ( array_values( $items ) as $index => $item ) {
			$rank   = (int) ( $item['sales_rank'] ?? 0 );
			$list[] = array( $rank > 0 ? $rank : PHP_INT_MAX, $index, (string) ( $item['asin'] ?? '' ) );
		}
		usort( $list, static fn( array $a, array $b ): int => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
		return array_values( array_filter( array_map( static fn( array $row ): string => $row[2], $list ) ) );
	}

	/**
	 * Zeilen für „Bei Amazon häufig gekauft“: nur Produkte mit Verkaufsrang, die zum Thema passen (Relevance),
	 * nach Rang geordnet. Null, wenn feste Produkte im Regal liegen oder zu wenige passende Ränge vorliegen
	 * (dann „Passende Produkte“).
	 *
	 * @param list<array<string, mixed>> $rows     Gültige Zeilen aus dem Speicher.
	 * @param string[]                   $pinned   Feste Produkte.
	 * @param string                     $keywords Suchbegriffe des Regals (leer: kein Themenfilter).
	 * @return list<array<string, mixed>>|null
	 */
	public static function ranked( array $rows, array $pinned, string $keywords = '' ): ?array {
		if ( array() !== $pinned ) {
			return null;
		}
		$ranked = array_values( array_filter( Relevance::filter( $rows, $keywords ), static fn( array $row ): bool => (int) ( $row['sales_rank'] ?? 0 ) > 0 ) );
		if ( count( $ranked ) < self::MIN_RANKED ) {
			return null;
		}
		$by_asin = array();
		foreach ( $ranked as $row ) {
			$by_asin[ (string) $row['asin'] ] = $row;
		}
		$result = array();
		foreach ( self::by_rank( $ranked ) as $asin ) {
			$result[] = $by_asin[ $asin ];
		}
		return array_slice( $result, 0, self::MAX_SHOWN );
	}

	/**
	 * Eine Suche für ein Regal. In einer Suchkategorie sortiert nach „Featured“; schlägt sie fehl,
	 * folgt ein zweiter Versuch in „All“. Treffer werden gespeichert und auf Wunsch nach Rang geordnet.
	 *
	 * @param string $keywords Suchbegriffe.
	 * @param string $index    Suchkategorie.
	 * @param bool   $rank     Nach Verkaufsrang ordnen.
	 * @return array{ok: bool, asins: list<string>, message: string}
	 */
	public static function search( string $keywords, string $index, bool $rank ): array {
		$query = array(
			'keywords' => $keywords,
			'count'    => Request::MAX_ITEMS,
		);
		if ( 'All' !== $index ) {
			$query['search_index'] = $index;
			$query['sort']         = 'Featured';
		}
		$result = Client::search_items( $query );
		if ( ! $result['ok'] && 'All' !== $index && ! Client::paused() ) {
			$result = Client::search_items(
				array(
					'keywords' => $keywords,
					'count'    => Request::MAX_ITEMS,
				)
			);
		}
		if ( ! $result['ok'] ) {
			return array(
				'ok'      => false,
				'asins'   => array(),
				'message' => $result['message'],
			);
		}
		foreach ( $result['items'] as $item ) {
			Store::save( $item );
		}
		$asins = $rank ? self::by_rank( $result['items'] ) : array_values( array_map( static fn( array $item ): string => (string) $item['asin'], $result['items'] ) );
		return array(
			'ok'      => true,
			'asins'   => $asins,
			'message' => '',
		);
	}

	/**
	 * Automatische Treffer einer Kategorie neu suchen. Eine Anfrage an Amazon (zwei, wenn die Suchkategorie scheitert).
	 *
	 * @param int $term_id Kategorie.
	 * @return array{ok: bool, count: int, message: string}
	 */
	public static function fill( int $term_id ): array {
		$keywords = self::keywords( $term_id );
		if ( '' === $keywords ) {
			return array(
				'ok'      => false,
				'count'   => 0,
				'message' => __( 'Für diese Kategorie sind keine Suchbegriffe hinterlegt.', 'bid-sources' ),
			);
		}
		$result = self::search( $keywords, self::search_index( $term_id ), self::ORDER_RANK === self::order( $term_id ) );
		if ( ! $result['ok'] ) {
			return array(
				'ok'      => false,
				'count'   => 0,
				'message' => $result['message'],
			);
		}
		self::set_list( $term_id, self::META_AUTO, $result['asins'] );
		update_term_meta( $term_id, self::META_FILLED, self::filled_stamp( count( $result['asins'] ), self::TERM_MAX_AGE, time() ) );
		Demand::filled( 'term:' . $term_id );
		return array(
			'ok'      => true,
			'count'   => count( $result['asins'] ),
			'message' => '',
		);
	}

	/**
	 * Suchbegriffe eines Beitrags (eigenes Regal passend zum Thema des Beitrags).
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function post_keywords( int $post_id ): string {
		return self::clean_keywords( get_post_meta( $post_id, self::POST_KEYWORDS, true ) );
	}

	/**
	 * Treffer des eigenen Regals eines Beitrags.
	 *
	 * @param int $post_id Beitrag.
	 * @return list<string>
	 */
	public static function post_asins( int $post_id ): array {
		return '' === self::post_keywords( $post_id ) ? array() : self::asin_list( get_post_meta( $post_id, self::POST_AUTO, true ) );
	}

	/**
	 * Erste Kategorie eines Beitrags (für Suchkategorie, Reihenfolge und Freigabe), 0 ohne Kategorie.
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function post_term( int $post_id ): int {
		$terms = taxonomy_exists( self::TAXONOMY ) ? get_the_terms( $post_id, self::TAXONOMY ) : false;
		$first = is_array( $terms ) ? reset( $terms ) : false;
		return $first instanceof WP_Term ? $first->term_id : 0;
	}

	/**
	 * Eigenes Regal eines Beitrags neu suchen.
	 *
	 * @param int $post_id Beitrag.
	 * @return array{ok: bool, count: int, message: string}
	 */
	public static function fill_post( int $post_id ): array {
		$keywords = self::post_keywords( $post_id );
		if ( '' === $keywords ) {
			return array(
				'ok'      => false,
				'count'   => 0,
				'message' => __( 'Für diesen Beitrag sind keine Suchbegriffe hinterlegt.', 'bid-sources' ),
			);
		}
		$term   = self::post_term( $post_id );
		$result = self::search( $keywords, self::search_index( $term ), self::ORDER_RANK === self::order( $term ) );
		if ( ! $result['ok'] ) {
			return array(
				'ok'      => false,
				'count'   => 0,
				'message' => $result['message'],
			);
		}
		update_post_meta( $post_id, self::POST_AUTO, array_slice( $result['asins'], 0, self::MAX_STORED ) );
		update_post_meta( $post_id, self::POST_FILLED, self::filled_stamp( count( $result['asins'] ), self::POST_MAX_AGE, time() ) );
		Demand::filled( 'post:' . $post_id );
		self::changed();
		return array(
			'ok'      => true,
			'count'   => count( $result['asins'] ),
			'message' => '',
		);
	}

	/**
	 * Beiträge mit eigenen Suchbegriffen.
	 *
	 * @return list<int>
	 */
	public static function posts_with_keywords(): array {
		$ids = get_posts(
			array(
				'post_type'   => self::POST_TYPES,
				'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'numberposts' => 3000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- nur IDs, im Admin und im Hintergrund (über 1.000 Beiträge).
				'fields'      => 'ids',
				'meta_key'    => self::POST_KEYWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- selten, nur im Admin und im Hintergrund.
			)
		);
		return array_values( array_map( 'intval', is_array( $ids ) ? $ids : array() ) );
	}

	/**
	 * Stündlicher Lauf (und bald nach Seitenaufrufen mit fehlenden Daten): höchstens 3 fällige Kategorien (älter als
	 * 22 Stunden) und 6 fällige Beiträge (älter als eine Woche). Wartende und leere Boxen zuerst; reine Erneuerungen
	 * nur im Rahmen der Stundenquote (Pace), damit sie sich über den Tag verteilen. Boxen, die 7 Tage niemand gesehen
	 * hat, werden nicht mehr erneuert. Bleiben dringende Boxen offen, folgt ein Lauf in 5 Minuten.
	 */
	public static function refresh_all(): void {
		if ( ! Credentials::configured() || ! taxonomy_exists( self::TAXONOMY ) ) {
			return;
		}
		if ( Client::paused() ) {
			// Nichts verloren: Die Selbstheilung plant nach der Pause den nächsten Lauf.
			return;
		}
		$boxes  = Demand::current()['boxes'];
		$terms  = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => self::META_KEYWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- stündlich im Hintergrund.
			)
		);
		$stamps = array();
		$never  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
			$filled                   = get_term_meta( (int) $term_id, self::META_FILLED, true );
			$never[ (int) $term_id ]  = '' === (string) $filled;
			$stamps[ (int) $term_id ] = self::stamp( $filled, get_term_meta( (int) $term_id, DefaultKeywords::META_TRIED, true ) );
		}
		$due = Demand::order( self::due( $stamps, time(), self::TERM_MAX_AGE, PHP_INT_MAX ), $boxes, 'term', $never, time(), PHP_INT_MAX );
		// Erneuerungen gleichmäßig über den Tag (Pace), leere und wartende Boxen immer zuerst.
		$burst = Pace::burst();
		$pick  = Pace::pick( Pace::split( $due, $boxes, 'term', $never ), Pace::renew_left( 'terms', count( $stamps ), Pace::TERM_HOURS ), $burst ? self::BURST_TERMS : self::TERMS_PER_RUN );
		$more  = $pick['more'];
		Pace::renewed( 'terms', $pick['renew'] );
		foreach ( $pick['ids'] as $term_id ) {
			$result = self::fill( $term_id );
			if ( ! $result['ok'] && Client::paused() ) {
				// Pause oder Laufbudget aufgebraucht: Rest bleibt offen, die Selbstheilung (Demand::heal) plant weiter.
				Demand::left_open( true );
				Demand::soon( Demand::follow_up() );
				return;
			}
		}
		$posts = self::posts_with_keywords();
		update_postmeta_cache( $posts );
		$stamps = array();
		$never  = array();
		foreach ( $posts as $post_id ) {
			$filled             = get_post_meta( $post_id, self::POST_FILLED, true );
			$never[ $post_id ]  = '' === (string) $filled;
			$stamps[ $post_id ] = self::stamp( $filled, get_post_meta( $post_id, DefaultKeywords::META_TRIED, true ) );
		}
		$due  = Demand::order( self::due( $stamps, time(), self::POST_MAX_AGE, PHP_INT_MAX ), $boxes, 'post', $never, time(), PHP_INT_MAX );
		$pick = Pace::pick( Pace::split( $due, $boxes, 'post', $never ), Pace::renew_left( 'posts', count( $stamps ), Pace::POST_HOURS ), $burst ? self::BURST_POSTS : self::POSTS_PER_RUN );
		$more = $more || $pick['more'];
		Pace::renewed( 'posts', $pick['renew'] );
		foreach ( $pick['ids'] as $post_id ) {
			$result = self::fill_post( $post_id );
			if ( ! $result['ok'] && Client::paused() ) {
				Demand::left_open( true );
				Demand::soon( Demand::follow_up() );
				return;
			}
		}
		Demand::left_open( $more );
		if ( $more ) {
			Demand::soon( Demand::follow_up() );
		}
	}

	/**
	 * Kategorie eines Inhalts, deren Regal etwas enthält (sonst die Elternkategorie). 0 ohne Regal.
	 *
	 * @param int $post_id Inhalt.
	 */
	public static function term_for_post( int $post_id ): int {
		$terms = taxonomy_exists( self::TAXONOMY ) ? get_the_terms( $post_id, self::TAXONOMY ) : false;
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			for ( $depth = 0; $depth < 6 && $term instanceof WP_Term; $depth++ ) {
				if ( array() !== self::asins( $term->term_id, 1 ) ) {
					return $term->term_id;
				}
				$term = $term->parent > 0 ? get_term( $term->parent, self::TAXONOMY ) : null;
			}
		}
		return 0;
	}

	/**
	 * Ist Amazon für diese Seite oder Kategorie freigegeben? Ohne bid-affiliate: nein.
	 *
	 * @param int $term_id Kategorie.
	 * @param int $post_id Inhalt (0 auf Kategorieseiten).
	 */
	public static function enabled( int $term_id, int $post_id ): bool {
		if ( ! function_exists( 'bid_affiliate_partners' ) ) {
			return false;
		}
		foreach ( bid_affiliate_partners() as $partner ) {
			if ( 'amazon' !== ( $partner['network'] ?? '' ) || empty( $partner['enabled'] ) ) {
				continue;
			}
			$slug = (string) $partner['slug'];
			if ( $post_id > 0 ) {
				if ( ! function_exists( 'bid_affiliate_partner_active' ) || bid_affiliate_partner_active( $slug, $post_id ) ) {
					return true;
				}
				continue;
			}
			$world = function_exists( 'bid_catalog_world_partners_for_term' ) ? bid_catalog_world_partners_for_term( $term_id ) : null;
			if ( null === $world || in_array( $slug, $world, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Shortcode `[bid_amazon_regal kategorie="slug"]`.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts = shortcode_atts( array( 'kategorie' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$term = get_term_by( 'slug', sanitize_title( (string) $atts['kategorie'] ), self::TAXONOMY );
		return $term instanceof WP_Term ? self::render( $term->term_id, (int) get_the_ID() ) : '';
	}

	/**
	 * Regal ausgeben. Mit Inhalt und ohne Kategorie wird die Kategorie des Inhalts genutzt.
	 *
	 * @param int $term_id Kategorie oder 0.
	 * @param int $post_id Inhalt oder 0.
	 */
	public static function render( int $term_id, int $post_id = 0 ): string {
		$own = $term_id <= 0 && $post_id > 0 ? self::post_asins( $post_id ) : array();
		if ( $term_id <= 0 && $post_id > 0 && array() === $own && '' !== self::post_keywords( $post_id ) ) {
			// Beitrag mit eigenen Suchbegriffen, aber noch ohne eigene Treffer: den Beitrag selbst vormerken,
			// damit aufgerufene Seiten zuerst ihr eigenes Regal bekommen (sonst rückte nur die Kategorie vor).
			Demand::seen( 'post:' . $post_id, true );
		}
		if ( array() !== $own ) {
			$term_id = self::post_term( $post_id );
		} elseif ( $term_id <= 0 && $post_id > 0 ) {
			$term_id = self::term_for_post( $post_id );
		}
		if ( $term_id <= 0 && array() === $own ) {
			return '';
		}
		if ( ! self::enabled( $term_id, $post_id ) ) {
			return 0 === $post_id ? self::admin_hint( $term_id ) : '';
		}
		$pinned = array() !== $own ? array() : self::get_list( $term_id, self::META_PINNED );
		$wanted = array() !== $own ? $own : self::asins( $term_id );
		$rows   = array();
		foreach ( $wanted as $asin ) {
			$row = Store::get( $asin );
			if ( null !== $row && '' !== Parser::https_url( $row['detail_url'] ?? '' ) ) {
				$rows[] = $row;
			}
		}
		$term  = $term_id > 0 ? get_term( $term_id, self::TAXONOMY ) : null;
		$name  = $term instanceof WP_Term ? $term->name : '';
		$top   = Extras::top_rows( array( $term_id ) );
		$focus = $post_id > 0 && Focus::enabled();
		if ( $focus ) {
			// Ein Regal je Beitrag (Focus): mit „Dies oder das?“-Regalen keine Seitenleiste, sonst ohne Top-Liste der Kategorie.
			if ( 'duel' === Focus::source( $post_id ) ) {
				return '';
			}
			$top = array();
		}
		$skip     = array_merge( array_map( 'strval', array_column( $top, 'asin' ) ), Extras::used() );
		$keywords = array() !== $own ? self::post_keywords( $post_id ) : self::keywords( $term_id );
		// Zum Thema passende Produkte zuerst (Relevance), „häufig gekauft“ nur aus passenden. Ein Beitrag mit eigenen
		// Suchbegriffen ordnet auch das Ersatzregal seiner Kategorie nach seinem Thema (Kugelgrill vor Anzünder).
		$topic = $post_id > 0 && '' !== self::post_keywords( $post_id ) ? self::post_keywords( $post_id ) : $keywords;
		// Ersatzregal eines Beitrags mit eigenem Thema: nur passende Produkte der Kategorie, der Rest wird zu
		// Ersatzkacheln mit den Suchbegriffen des Beitrags (sonst stünden Bodylotions unter dem Deo-Beitrag).
		// Steht schon eine Top-Liste auf der Seite, füllt „Passende Produkte“ nicht mit Unpassendem auf (Kategorie Bad: Geschirrtücher).
		$borrowed = array() === $own && $post_id > 0 && '' !== self::post_keywords( $post_id );
		$rows     = array_values( array_filter( self::unique_rows( $rows ), static fn( array $row ): bool => ! in_array( (string) $row['asin'], $skip, true ) ) );
		$rows     = $borrowed ? Relevance::filter( $rows, $topic ) : Relevance::narrow( $rows, $topic, array() === $top ? self::MIN_RANKED : 0 );
		$ranked   = array() === $top && self::ORDER_RANK === self::order( $term_id ) ? self::ranked( $rows, $pinned, $topic ) : null;
		// In Beiträgen steht das Regal in der schmalen Textspalte: dort 6 Produkte, sonst 8.
		$limit   = $post_id > 0 ? self::MAX_IN_POST : self::MAX_SHOWN;
		$shown   = array_slice( $ranked ?? $rows, 0, $limit );
		$box     = array() !== $own ? 'post:' . $post_id : 'term:' . $term_id;
		$missing = array_values( array_diff( Store::missing( $wanted ), $skip ) );
		$tiles   = $borrowed
			? Tiles::for_box( 'post:' . $post_id, self::need( $limit, count( $shown ), 0, true ), array(), $topic, $name )
			: Tiles::for_box( $box, self::need( $limit, count( $shown ), count( $missing ), '' !== $keywords && array() === $wanted ), $missing, $keywords, $name );
		Demand::seen( $box, array() !== $missing || ( '' !== $keywords && array() === $wanted ) );
		$top_tiles = ! $focus && array() === $top && array() === $own ? Extras::top_fallback( $term_id, $name ) : '';
		if ( array() === $shown && array() === $top && array() === $tiles && '' === $top_tiles ) {
			return 0 === $post_id ? self::admin_hint( $term_id ) : '';
		}
		// Externe Bilder erst nach Einwilligung (Filter `bid_external_images_allowed`).
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		$extra  = array( 'tiles' => $tiles );
		if ( $post_id > 0 ) {
			// Beitrag: erst die eigene Auswahl, dann die Top-Liste der Kategorie.
			Extras::mark( array_merge( array_column( $shown, 'asin' ), array_column( $top, 'asin' ) ) );
			$main = array() === $shown && array() === $tiles ? '' : self::html( $shown, $name, $images, null !== $ranked, $extra );
			return $main . Extras::top_html( $top, $name, $images, true, '' === $main ) . $top_tiles;
		}
		// Kategorie: Top-Liste zuerst, dann „Passende Produkte“, dann „Neu“ und „gut bewertet“.
		$html  = Extras::top_html( $top, $name, $images, true, true ) . $top_tiles;
		$html .= array() === $shown && array() === $tiles ? '' : self::html( $shown, $name, $images, null !== $ranked, $extra + array( 'hint' => '' === $html ) );
		return $html . Extras::render( array( $term_id ), $name, array_merge( $skip, array_column( $shown, 'asin' ) ), $images );
	}

	/**
	 * Wie viele Plätze Ersatzkacheln bekommen (ohne WordPress testbar): so viele, wie im Normalbetrieb Karten
	 * stünden, abzüglich der echten Karten. Noch nie geladene Boxen mit Suchbegriff bekommen alle Plätze.
	 *
	 * @param int  $limit   Plätze der Box im Normalbetrieb.
	 * @param int  $shown   Echte Karten.
	 * @param int  $missing ASINs der Box ohne gültige Daten.
	 * @param bool $unfilled   Box hat Suchbegriffe, wurde aber noch nie gefüllt.
	 */
	public static function need( int $limit, int $shown, int $missing, bool $unfilled ): int {
		$target = $unfilled ? $limit : min( $limit, $shown + $missing );
		return max( 0, $target - $shown );
	}

	/**
	 * Was fehlt, damit an dieser Stelle Amazon-Produkte erscheinen? Nur Namen von Schritten, nie Zugangswerte.
	 *
	 * @param bool                 $credentials Zugang in wp-config.php vorhanden.
	 * @param array<string, mixed> $partner     Amazon-Partner (leer, wenn es keinen gibt oder bid-affiliate fehlt).
	 * @param string[]|null        $world       In der Welt freigegebene Partner, null ohne Welt.
	 * @param bool                 $keywords    Suchbegriffe oder feste Produkte vorhanden (bei Welten: true).
	 * @param bool                 $products    Gültige Produkte im Speicher.
	 * @return list<string>
	 */
	public static function missing_steps( bool $credentials, array $partner, ?array $world, bool $keywords, bool $products ): array {
		$steps = array();
		if ( ! $credentials ) {
			$steps[] = __( 'Amazon-Zugang in wp-config.php eintragen (BID_AMAZON_CREDENTIAL_ID, BID_AMAZON_CREDENTIAL_SECRET, BID_AMAZON_PARTNER_TAG).', 'bid-sources' );
		}
		if ( array() === $partner || empty( $partner['enabled'] ) ) {
			$steps[] = __( 'BrauchIchDoch → Partner: Amazon einschalten.', 'bid-sources' );
		} elseif ( null !== $world && ! in_array( (string) ( $partner['slug'] ?? '' ), $world, true ) ) {
			$steps[] = __( 'Produktwelt bearbeiten: unter „Einstellungen der Produktwelt“ bei „Partner in dieser Welt“ Amazon anhaken.', 'bid-sources' );
		}
		if ( ! $keywords ) {
			$steps[] = __( 'BrauchIchDoch → Produkte → Regale je Kategorie: Suchbegriffe eintragen.', 'bid-sources' );
		}
		if ( array() === $steps && ! $products ) {
			$steps[] = __( 'Noch keine Produkte geladen. Die erste Suche läuft kurz nach dem Eintragen des Zugangs im Hintergrund, sofort geht es unter BrauchIchDoch → Produkte mit „Speichern und jetzt suchen“.', 'bid-sources' );
		}
		return $steps;
	}

	/**
	 * Hinweis an Stelle eines leeren Regals, nur für Administratoren sichtbar.
	 *
	 * @param int  $term_id Kategorie (bei Welten: ihre erste Kategorie).
	 * @param bool $world   Regal einer Welt.
	 */
	public static function admin_hint( int $term_id, bool $world = false ): string {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$partner = array();
		foreach ( function_exists( 'bid_affiliate_partners' ) ? bid_affiliate_partners() : array() as $row ) {
			if ( 'amazon' === ( $row['network'] ?? '' ) ) {
				$partner = $row;
				break;
			}
		}
		$steps = self::missing_steps(
			Credentials::configured(),
			$partner,
			function_exists( 'bid_catalog_world_partners_for_term' ) ? bid_catalog_world_partners_for_term( $term_id ) : null,
			$world || '' !== self::keywords( $term_id ) || array() !== self::get_list( $term_id, self::META_PINNED ),
			false
		);
		$html  = '<aside class="bid-shelf-hint" style="margin:32px auto;max-width:var(--wp--style--global--wide-size,1200px);padding:16px 20px;border:1px dashed var(--bid-line-strong,#b9b3a8);border-radius:14px;background:var(--wp--preset--color--paper,#fff);color:var(--wp--preset--color--ink,#111);font-size:14px;line-height:1.5">';
		$html .= '<strong>' . esc_html__( 'Nur für dich sichtbar: Hier erscheinen „Passende Produkte“ von Amazon, sobald Folgendes erledigt ist:', 'bid-sources' ) . '</strong><ol style="margin:8px 0 0 20px;padding:0">';
		foreach ( $steps as $step ) {
			$html .= '<li>' . esc_html( $step ) . '</li>';
		}
		return $html . '</ol></aside>';
	}

	/**
	 * Regal einer Produktwelt: abwechselnd aus den Regalen ihrer Kategorien, ohne Doppelte.
	 *
	 * @param int $world_id Produktwelt.
	 */
	public static function render_world( int $world_id ): string {
		$categories = function_exists( 'bid_catalog_categories' ) ? bid_catalog_categories( $world_id ) : array();
		if ( array() === $categories ) {
			return '';
		}
		if ( ! self::enabled( (int) $categories[0]['id'], $world_id ) ) {
			return self::admin_hint( (int) $categories[0]['id'], true );
		}
		$ids   = array_map( static fn( array $c ): int => (int) $c['id'], $categories );
		$top   = Extras::top_rows( $ids );
		$skip  = array_map( 'strval', array_column( $top, 'asin' ) );
		$lists = array();
		foreach ( $ids as $id ) {
			$lists[] = self::asins( $id, self::MAX_SHOWN );
		}
		$rows   = array();
		$wanted = array();
		foreach ( self::interleave( $lists, self::MAX_STORED ) as $asin ) {
			if ( in_array( $asin, $skip, true ) ) {
				continue;
			}
			if ( count( $rows ) >= self::MAX_SHOWN ) {
				break;
			}
			$wanted[] = $asin;
			$row      = Store::get( $asin );
			if ( null !== $row && '' !== Parser::https_url( $row['detail_url'] ?? '' ) ) {
				$rows = self::unique_rows( array_merge( $rows, array( $row ) ) );
			}
		}
		$name    = get_the_title( $world_id );
		$missing = Store::missing( $wanted );
		$never   = array() === $wanted && '' !== self::keywords( $ids[0] ) && array() === array_filter( $ids, static fn( int $id ): bool => '' !== (string) get_term_meta( $id, self::META_FILLED, true ) );
		$tiles   = Tiles::for_box( 'world:' . $world_id, self::need( self::MAX_SHOWN, count( $rows ), count( $missing ), $never ), $missing, self::keywords( $ids[0] ), $name );
		foreach ( $ids as $id ) {
			Demand::seen( 'term:' . $id, array() !== $missing );
		}
		$top_tiles = array() === $top ? Extras::top_fallback( $ids[0], $name, $ids ) : '';
		if ( array() === $rows && array() === $top && array() === $tiles && '' === $top_tiles ) {
			return self::admin_hint( (int) $categories[0]['id'], true );
		}
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		$html   = Extras::top_html( $top, $name, $images, false, true ) . $top_tiles;
		$html  .= array() === $rows && array() === $tiles ? '' : self::html(
			$rows,
			$name,
			$images,
			false,
			array(
				'hint'  => '' === $html,
				'tiles' => $tiles,
			)
		);
		return $html . Extras::render( $ids, $name, array_merge( $skip, array_column( $rows, 'asin' ) ), $images );
	}

	/**
	 * Doppelte Produkte entfernen: gleiche ASIN oder gleicher Titel bei gleicher Marke (z. B. Farbvarianten
	 * mit identischem Namen). Die erste Fundstelle bleibt.
	 *
	 * @param list<array<string, mixed>> $rows Zeilen.
	 * @return list<array<string, mixed>>
	 */
	public static function unique_rows( array $rows ): array {
		$seen   = array();
		$result = array();
		foreach ( $rows as $row ) {
			$title = mb_strtolower( trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', (string) ( $row['title'] ?? '' ) ) ) );
			$keys  = array( 'a:' . (string) ( $row['asin'] ?? '' ) );
			if ( '' !== $title ) {
				$keys[] = 't:' . mb_strtolower( trim( (string) ( $row['brand'] ?? '' ) ) ) . '|' . $title;
			}
			if ( array() !== array_intersect( $keys, $seen ) ) {
				continue;
			}
			$seen     = array_merge( $seen, $keys );
			$result[] = $row;
		}
		return $result;
	}

	/**
	 * Listen im Reißverschluss mischen (erste aus jeder Liste, dann die zweiten …), ohne Doppelte.
	 *
	 * @param string[][] $lists Listen.
	 * @param int        $max   Höchstzahl.
	 * @return list<string>
	 */
	public static function interleave( array $lists, int $max ): array {
		$result = array();
		$depth  = array() === $lists ? 0 : max( array_map( 'count', $lists ) );
		for ( $i = 0; $i < $depth; $i++ ) {
			if ( count( $result ) >= $max ) {
				break;
			}
			foreach ( $lists as $list ) {
				if ( isset( $list[ $i ] ) && ! isset( $result[ $list[ $i ] ] ) ) {
					$result[ $list[ $i ] ] = $list[ $i ];
				}
			}
		}
		return array_slice( array_values( $result ), 0, max( 0, $max ) );
	}

	/**
	 * HTML des Regals.
	 *
	 * @param list<array<string, mixed>>                                                                                                                                       $rows   Gültige Zeilen aus dem Speicher.
	 * @param string                                                                                                                                                           $name   Name der Kategorie.
	 * @param bool                                                                                                                                                             $images Bilder direkt zeigen.
	 * @param bool                                                                                                                                                             $ranked Nach Amazon-Verkaufsrang geordnet („Bei Amazon häufig gekauft“).
	 * @param array{title?: string, note?: string, key?: string, layout?: string, hint?: bool, tiles?: list<array{title: string, icon: string, asin: string, search: string}>} $extra  Weiteres Regal: Überschrift, Hinweis, Schlüssel, Darstellung (top, top-plain, compact), Bildhinweis, Ersatzkacheln.
	 */
	public static function html( array $rows, string $name, bool $images = false, bool $ranked = false, array $extra = array() ): string {
		$tiles  = $extra['tiles'] ?? array();
		$pure   = array() === $rows && array() !== $tiles;
		$key    = (string) preg_replace( '/[^a-z0-9-]/', '', (string) ( $extra['key'] ?? '' ) );
		$id     = 'bid-shelf-title' . ( '' !== $key ? '-' . $key : '' );
		$title  = (string) ( $extra['title'] ?? '' );
		$title  = '' !== $title ? $title : ( $ranked ? __( 'Bei Amazon häufig gekauft', 'bid-sources' ) : __( 'Passende Produkte', 'bid-sources' ) );
		$layout = in_array( $extra['layout'] ?? '', array( 'top', 'top-plain', 'compact' ), true ) ? (string) $extra['layout'] : '';
		$hint   = isset( $extra['hint'] ) ? (bool) $extra['hint'] : '' === $key;
		if ( array() !== $tiles ) {
			// Mit Ersatzkacheln keine Rangliste, keine Nummern, kein „häufig gekauft“, „neu“ oder „gut bewertet“.
			$ranked = false;
			$title  = Tiles::heading( $name );
			$layout = 'compact' === $layout ? 'compact' : '';
			$hint   = $hint && ! $pure;
			unset( $extra['note'] );
		}
		if ( ! $ranked && ! in_array( $layout, array( 'top', 'top-plain' ), true ) ) {
			// Nur Regale ohne Amazon-Rang und ohne Nummern ordnen sich nach eigenen Klicks (ADR-0015).
			$rows = Popular::rows( $rows, 'shelves' );
		}
		$html  = '<section class="bid-shelf' . ( $ranked ? ' bid-shelf--ranked' : '' ) . ( '' !== $key ? ' bid-shelf--extra bid-shelf--' . esc_attr( $key ) : '' ) . ( '' !== $layout ? ' bid-shelf--' . esc_attr( $layout ) : '' ) . '" data-bid-source="amazon" data-bid-box="' . esc_attr( 'shelf' . ( '' !== $key ? '-' . $key : '' ) ) . '" aria-labelledby="' . esc_attr( $id ) . '">';
		$html .= '<div class="bid-shelf__head">';
		$html .= '<span class="bid-shelf__ad">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>';
		$html .= '<h2 class="bid-shelf__title" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h2>';
		if ( $ranked ) {
			$note = '' !== $name
				/* translators: %s: Name der Kategorie. */
				? sprintf( __( 'Passend zu „%s“, geordnet nach dem Amazon-Verkaufsrang. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name )
				: __( 'Geordnet nach dem Amazon-Verkaufsrang. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' );
		} else {
			$note = '' !== $name
				/* translators: %s: Name der Kategorie. */
				? sprintf( __( 'Passend zu „%s“. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name )
				: __( 'Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' );
		}
		if ( '' !== (string) ( $extra['note'] ?? '' ) ) {
			$note = (string) $extra['note'];
		}
		if ( $pure ) {
			$note = Tiles::notice();
		}
		$html .= '<p class="bid-shelf__note">' . esc_html( $note ) . '</p>';
		if ( $hint ) {
			$html .= self::consent_hint( $images );
		}
		/**
		 * Die Seite zeigt Amazon-Daten (z. B. für Etikett und Laufzeit im Seiten-Cache, ADR-0009).
		 */
		do_action( 'bid_amazon_rendered' );
		if ( array() !== $tiles ) {
			/**
			 * Die Seite zeigt Ersatzkacheln: höchstens 15 Minuten im Seiten-Cache halten (ADR-0018).
			 */
			do_action( 'bid_amazon_fallback_rendered' );
		}
		$tag   = 'top' === $layout ? 'ol' : 'ul';
		$html .= '</div><' . $tag . ' class="bid-shelf__list' . ( '' !== $layout ? ' bid-shelf__list--' . esc_attr( $layout ) : '' ) . '">';
		foreach ( array_values( $rows ) as $position => $row ) {
			$html .= self::item( $row, $images, 'top' === $layout ? $position + 1 : 0 );
		}
		foreach ( $tiles as $tile ) {
			$html .= Tiles::item( $tile );
		}
		$mode = array() === $tiles ? '' : ( $pure ? 'tiles' : 'mixed' );
		return $html . '</' . $tag . '>' . self::disclosure( self::ad_page_url(), $mode ) . '</section>';
	}

	/**
	 * Hinweis „Produktbilder kommen von Amazon …“ mit Knopf zu den Cookie-Einstellungen, nur ohne Einwilligung.
	 *
	 * @param bool $images Bilder werden schon direkt gezeigt.
	 */
	public static function consent_hint( bool $images ): string {
		if ( $images || ! function_exists( 'bid_core_external_image' ) ) {
			return '';
		}
		return '<p class="bid-shelf__consent" data-bid-ext-hint>' . esc_html__( 'Produktbilder kommen von Amazon. Beim Laden geht deine IP-Adresse an Amazon.', 'bid-sources' )
			. ' <button type="button" class="bid-shelf__load" data-bid-consent-open>' . esc_html__( 'Bilder anzeigen (Cookie-Einstellungen)', 'bid-sources' ) . '</button></p>';
	}

	/**
	 * Hinweis unter jedem Regal, mit Sternchen wie am Knopf „Bei Amazon ansehen*“.
	 *
	 * @param string $more Adresse der Seite „Werbung und Partnerlinks“ oder leer.
	 * @param string $mode Leer (nur Amazon-Daten), `mixed` (Daten und Ersatzkacheln) oder `tiles` (nur Ersatzkacheln).
	 */
	public static function disclosure( string $more, string $mode = '' ): string {
		$html  = '<p class="bid-shelf__disclosure"><span aria-hidden="true">* </span>';
		$html .= esc_html__( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', 'bid-sources' ) . ' ';
		if ( 'tiles' === $mode ) {
			$html .= esc_html( Tiles::footnote() );
		} elseif ( 'mixed' === $mode ) {
			$html .= esc_html__( 'Produktbilder und -angaben stammen von Amazon und können sich ändern.', 'bid-sources' ) . ' ' . esc_html( Tiles::footnote() );
		} else {
			$html .= esc_html__( 'Produktbilder und -angaben stammen von Amazon und können sich ändern. Die Reihenfolge ist keine Bewertung.', 'bid-sources' );
		}
		if ( '' !== $more ) {
			$html .= ' <a href="' . esc_url( $more ) . '">' . esc_html__( 'Mehr zur Werbung', 'bid-sources' ) . '</a>';
		}
		return $html . '</p>';
	}

	/**
	 * Veröffentlichte Seite „Werbung und Partnerlinks“ oder leer.
	 */
	public static function ad_page_url(): string {
		if ( ! function_exists( 'get_page_by_path' ) ) {
			return '';
		}
		$page = get_page_by_path( 'werbung-und-partnerlinks' );
		return $page instanceof \WP_Post && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	/**
	 * Produktbild direkt (mit Einwilligung) oder als Platzhalter von bid-core, sonst leere Fläche.
	 *
	 * @param array<string, mixed> $row    Zeile.
	 * @param bool                 $images Bild direkt zeigen.
	 * @param string               $css    CSS-Klasse des Rahmens.
	 * @param string               $tag    Element des Rahmens: div oder span.
	 */
	public static function media( array $row, bool $images, string $css, string $tag = 'div' ): string {
		$tag   = 'span' === $tag ? 'span' : 'div';
		$title = (string) ( $row['title'] ?? '' );
		$image = Parser::https_url( $row['image_url'] ?? '' );
		$media = '<' . $tag . ' class="' . esc_attr( $css ) . ' ' . esc_attr( $css ) . '--empty" aria-hidden="true"></' . $tag . '>';
		if ( $images && '' !== $image ) {
			return '<' . $tag . ' class="' . esc_attr( $css ) . '"><img src="' . esc_url( $image ) . '" alt="" loading="lazy" /></' . $tag . '>';
		}
		if ( '' !== $image && function_exists( 'bid_core_external_image' ) ) {
			// Ohne Einwilligung ein Platzhalter, den bid-core nach Einwilligung oder Klick füllt.
			$holder = bid_core_external_image( $image, $title, 'Amazon' );
			return '' === $holder ? $media : '<' . $tag . ' class="' . esc_attr( $css ) . '">' . $holder . '</' . $tag . '>';
		}
		return $media;
	}

	/**
	 * Gültige Zeilen (mit Amazon-Link) zu ASINs, ohne Dubletten.
	 *
	 * @param array<int, mixed> $asins ASINs.
	 * @param string[]          $skip  Auszulassende ASINs.
	 * @return list<array<string, mixed>>
	 */
	public static function valid_rows( array $asins, array $skip = array() ): array {
		$rows = array();
		foreach ( self::asin_list( $asins ) as $asin ) {
			if ( in_array( $asin, $skip, true ) ) {
				continue;
			}
			$row = Store::get( $asin );
			if ( null !== $row && '' !== Parser::https_url( $row['detail_url'] ?? '' ) ) {
				$rows[] = $row;
			}
		}
		return self::unique_rows( $rows );
	}

	/**
	 * Eine Produktkarte im Regal.
	 *
	 * @param array<string, mixed> $row      Zeile.
	 * @param bool                 $images   Bild direkt zeigen.
	 * @param int                  $position Platz in der Top-Liste (0 = ohne Nummer).
	 */
	public static function item( array $row, bool $images, int $position = 0 ): string {
		$url   = Parser::https_url( $row['detail_url'] ?? '' );
		$title = (string) ( $row['title'] ?? '' );
		$brand = (string) ( $row['brand'] ?? '' );
		$link  = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon"', esc_url( $url ) );
		$media = self::media( $row, $images, 'bid-shelf__image' );
		$html  = '<li class="bid-shelf__item" data-bid-item="' . esc_attr( Popular::key( $row ) ) . '">' . ( $position > 0 ? '<span class="bid-shelf__rank" aria-hidden="true">' . esc_html( (string) $position ) . '</span>' : '' ) . $media;
		$html .= '' !== $brand ? '<span class="bid-shelf__brand">' . esc_html( $brand ) . '</span>' : '';
		$html .= '<a class="bid-shelf__name"' . $link . ' title="' . esc_attr( $title ) . '">' . esc_html( self::short_title( $title, $brand ) ) . '</a>';
		$html .= '<a class="bid-shelf__button"' . $link . ' aria-hidden="true" tabindex="-1">' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '<sup class="bid-shelf__mark">*</sup></a>';
		return $html . '</li>';
	}

	/**
	 * Kurzer Produkttitel für Karten (ohne WordPress testbar): Amazon-Titel sind oft eine Liste aus Merkmalen.
	 * Gekürzt wird nur, umformuliert nie: Marke vorn weg (sie steht schon darüber), alles ab dem ersten
	 * Trenner „|“, „ – “ oder „ - “ weg, dann höchstens MAX_TITLE Zeichen am Wortende mit „…“. Der volle Titel
	 * bleibt im title-Attribut und auf der Amazon-Seite.
	 *
	 * @param string $title Titel von Amazon.
	 * @param string $brand Marke (leer: nichts abziehen).
	 */
	public static function short_title( string $title, string $brand = '' ): string {
		$full  = trim( (string) preg_replace( '/\s+/u', ' ', $title ) );
		$short = $full;
		$brand = trim( $brand );
		$upper = false;
		if ( '' !== $brand && 0 === mb_stripos( $short, $brand . ' ' ) && mb_strlen( $short ) > mb_strlen( $brand ) + 12 ) {
			$short = (string) preg_replace( '/^[\s\-–:,|]+/u', '', mb_substr( $short, mb_strlen( $brand ) ) );
			$upper = true;
		}
		$parts = preg_split( '/\s*\|\s*|\s+[–—]\s+|\s+-\s+/u', $short );
		if ( is_array( $parts ) && isset( $parts[0] ) && mb_strlen( trim( $parts[0] ) ) >= 12 ) {
			$short = trim( $parts[0] );
		}
		if ( mb_strlen( $short ) > self::MAX_TITLE ) {
			$cut   = mb_substr( $short, 0, self::MAX_TITLE );
			$short = (string) preg_replace( '/[\s,;:\-–(&]+$/u', '', (string) preg_replace( '/\s+\S*$/u', '', $cut ) ) . '…';
		}
		if ( '' === $short ) {
			return $full;
		}
		// Nach abgezogener Marke beginnt der Titel groß („WMF touch …“ → „Touch …“), sonst bleibt er, wie er ist (iPhone).
		return $upper ? mb_strtoupper( mb_substr( $short, 0, 1 ) ) . mb_substr( $short, 1 ) : $short;
	}
}
