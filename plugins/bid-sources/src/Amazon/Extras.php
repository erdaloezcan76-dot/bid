<?php
/**
 * Weitere Amazon-Regale unter dem Hauptregal einer Kategorie oder Welt.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Zusätzliche Regale aus dem, was die Creators API je Suche liefert (keine Preise, ADR-0003):
 *
 * - `haeufig`: „Bei Amazon häufig gekauft“, Sortierung „Featured“, geordnet nach Amazon-Verkaufsrang
 *   (nur mit mindestens drei Rängen, entfällt, wenn das Hauptregal schon so heißt).
 * - `neu`: „Neu bei Amazon“, Amazon-Sortierung „NewestArrivals“.
 * - `bewertet`: „Bei Amazon gut bewertet“, Filter `minReviewsRating` 4, Sortierung „AvgCustomerReviews“.
 *   Sterne oder Rezensionen werden nie angezeigt.
 *
 * Bewusst nicht: Angebote, Preisgruppen, Rabatte (Preisbezug, Amazon-Preise nie) und „Bestseller“
 * (die API hat keine Bestsellerliste). Jedes Regal ist unter BrauchIchDoch → Produkte abschaltbar.
 * Suchen laufen stündlich im Hintergrund für höchstens zwölf Kategorien, jede Kategorie einmal am Tag.
 */
final class Extras {

	public const OPTION      = 'bid_amazon_extra_shelves';
	public const META_PREFIX = 'bid_amazon_extra_';
	public const META_FILLED = 'bid_amazon_extra_filled';
	public const HOOK        = 'bid_amazon_extras';
	public const PER_RUN     = 12;
	public const SHOWN       = 4;
	public const MIN_RATING  = 4;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Stündlichen Lauf einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::HOOK );
		}
	}

	/**
	 * Lauf entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Arten weiterer Regale in fester Reihenfolge.
	 *
	 * @return array<string, array{label: string, sort: string, rank: bool, rating: int, index: bool}>
	 */
	public static function kinds(): array {
		return array(
			'haeufig'  => array(
				'label'  => __( 'Bei Amazon häufig gekauft', 'bid-sources' ),
				'sort'   => 'Featured',
				'rank'   => true,
				'rating' => 0,
				'index'  => false,
			),
			'neu'      => array(
				'label'  => __( 'Neu bei Amazon', 'bid-sources' ),
				'sort'   => 'NewestArrivals',
				'rank'   => false,
				'rating' => 0,
				'index'  => true,
			),
			'bewertet' => array(
				'label'  => __( 'Bei Amazon gut bewertet', 'bid-sources' ),
				'sort'   => 'AvgCustomerReviews',
				'rank'   => false,
				'rating' => self::MIN_RATING,
				'index'  => true,
			),
		);
	}

	/**
	 * Eingeschaltete Arten aus einem gespeicherten Wert. Ohne gespeicherten Wert sind alle an.
	 *
	 * @param mixed $stored Option.
	 * @return list<string>
	 */
	public static function enabled_from( mixed $stored ): array {
		$all = array_keys( self::kinds() );
		if ( ! is_array( $stored ) ) {
			return $all;
		}
		return array_values( array_intersect( $all, array_map( 'strval', $stored ) ) );
	}

	/**
	 * Eingeschaltete Arten.
	 *
	 * @return list<string>
	 */
	public static function enabled(): array {
		return self::enabled_from( get_option( self::OPTION, null ) );
	}

	/**
	 * Suchanfrage für eine Art. Null, wenn die Art eine Suchkategorie braucht und keine gesetzt ist
	 * (Amazon sortiert in „All“ nicht).
	 *
	 * @param string $kind     Art.
	 * @param string $keywords Suchbegriffe.
	 * @param string $index    Suchkategorie.
	 * @return array{keywords: string, count: int, search_index?: string, sort?: string, min_rating?: int}|null
	 */
	public static function query( string $kind, string $keywords, string $index ): ?array {
		$kinds = self::kinds();
		if ( ! isset( $kinds[ $kind ] ) || '' === trim( $keywords ) ) {
			return null;
		}
		$conf = $kinds[ $kind ];
		if ( 'All' === $index && $conf['index'] ) {
			return null;
		}
		$query = array(
			'keywords' => $keywords,
			'count'    => Request::MAX_ITEMS,
		);
		if ( 'All' !== $index ) {
			$query['search_index'] = $index;
			$query['sort']         = $conf['sort'];
		}
		if ( $conf['rating'] > 0 ) {
			$query['min_rating'] = $conf['rating'];
		}
		return $query;
	}

	/**
	 * Alle eingeschalteten Arten einer Kategorie neu suchen.
	 *
	 * @param int $term_id Kategorie.
	 * @return bool False, wenn Amazon gerade pausiert.
	 */
	public static function fill( int $term_id ): bool {
		$keywords = Shelf::keywords( $term_id );
		$index    = Shelf::search_index( $term_id );
		$first    = true;
		foreach ( self::enabled() as $kind ) {
			$query = self::query( $kind, $keywords, $index );
			if ( null === $query ) {
				delete_term_meta( $term_id, self::META_PREFIX . $kind );
				continue;
			}
			if ( ! $first ) {
				usleep( Refresher::PAUSE_MICROS );
			}
			$first  = false;
			$result = Client::search_items( $query );
			if ( ! $result['ok'] ) {
				if ( Client::paused() ) {
					return false;
				}
				continue;
			}
			foreach ( $result['items'] as $item ) {
				Store::save( $item );
			}
			$asins = self::kinds()[ $kind ]['rank'] ? Shelf::by_rank( $result['items'] ) : array_values( array_map( static fn( array $item ): string => (string) $item['asin'], $result['items'] ) );
			update_term_meta( $term_id, self::META_PREFIX . $kind, array_slice( Shelf::asin_list( $asins ), 0, Request::MAX_ITEMS ) );
		}
		update_term_meta( $term_id, self::META_FILLED, gmdate( 'c' ) );
		Shelf::changed();
		return true;
	}

	/**
	 * Ist eine Kategorie fällig (nie gefüllt oder älter als ein Tag)?
	 *
	 * @param mixed $filled Zeitpunkt der letzten Füllung.
	 * @param int   $now    Jetzt (Unix-Zeit).
	 */
	public static function is_due( mixed $filled, int $now ): bool {
		$time = is_string( $filled ) && '' !== $filled ? strtotime( $filled ) : false;
		return false === $time || $now - $time >= 86100; // Ein Tag minus fünf Minuten Spielraum für den Stundenlauf.
	}

	/**
	 * Stündlicher Lauf: fällige Kategorien mit Suchbegriffen, höchstens zwölf.
	 */
	public static function run(): void {
		if ( array() === self::enabled() || ! Credentials::configured() || Client::paused() || ! taxonomy_exists( Shelf::TAXONOMY ) ) {
			return;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => Shelf::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => Shelf::META_KEYWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- stündlich im Hintergrund.
			)
		);
		$done  = 0;
		foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
			$term_id = (int) $term_id;
			if ( $done >= self::PER_RUN ) {
				return;
			}
			if ( '' === Shelf::keywords( $term_id ) || ! self::is_due( get_term_meta( $term_id, self::META_FILLED, true ), time() ) ) {
				continue;
			}
			if ( $done > 0 ) {
				usleep( Refresher::PAUSE_MICROS );
			}
			++$done;
			if ( ! self::fill( $term_id ) ) {
				return;
			}
		}
	}

	/**
	 * Gültige Zeilen einer Art, ohne schon gezeigte Produkte.
	 *
	 * @param string   $kind     Art.
	 * @param int[]    $term_ids Kategorien (bei Welten alle ihre Kategorien).
	 * @param string[] $exclude  Schon gezeigte ASINs.
	 * @return list<array<string, mixed>>
	 */
	private static function rows( string $kind, array $term_ids, array $exclude ): array {
		$lists = array();
		foreach ( $term_ids as $term_id ) {
			$lists[] = Shelf::asin_list( get_term_meta( (int) $term_id, self::META_PREFIX . $kind, true ) );
		}
		$rows = array();
		foreach ( Shelf::interleave( $lists, Request::MAX_ITEMS * 3 ) as $asin ) {
			if ( in_array( $asin, $exclude, true ) ) {
				continue;
			}
			$row = Store::get( $asin );
			if ( null !== $row && '' !== Parser::https_url( $row['detail_url'] ?? '' ) ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Zeilen für die Anzeige auswählen. „Häufig gekauft“ nur mit Verkaufsrang und mindestens drei Produkten,
	 * die anderen ab zwei Produkten.
	 *
	 * @param string                     $kind Art.
	 * @param list<array<string, mixed>> $rows Gültige Zeilen.
	 * @return list<array<string, mixed>>
	 */
	public static function pick( string $kind, array $rows ): array {
		$rows = Shelf::unique_rows( $rows );
		if ( 'haeufig' === $kind ) {
			$rows = array_values( array_filter( $rows, static fn( array $row ): bool => (int) ( $row['sales_rank'] ?? 0 ) > 0 ) );
			usort( $rows, static fn( array $a, array $b ): int => (int) $a['sales_rank'] <=> (int) $b['sales_rank'] );
			return count( $rows ) >= Shelf::MIN_RANKED ? array_slice( $rows, 0, self::SHOWN ) : array();
		}
		return count( $rows ) >= 2 ? array_slice( $rows, 0, self::SHOWN ) : array();
	}

	/**
	 * Hinweis unter der Überschrift.
	 *
	 * @param string $kind Art.
	 * @param string $name Name der Kategorie oder Welt.
	 */
	public static function note( string $kind, string $name ): string {
		if ( 'neu' === $kind ) {
			return '' !== $name
				/* translators: %s: Name der Kategorie oder Welt. */
				? sprintf( __( 'Passend zu „%s“, in der Amazon-Sortierung „Neuheiten“. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name )
				: __( 'In der Amazon-Sortierung „Neuheiten“. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' );
		}
		if ( 'bewertet' === $kind ) {
			return '' !== $name
				/* translators: %s: Name der Kategorie oder Welt. */
				? sprintf( __( 'Passend zu „%s“, nur Produkte mit im Schnitt mindestens 4 von 5 Sternen bei Amazon. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name )
				: __( 'Nur Produkte mit im Schnitt mindestens 4 von 5 Sternen bei Amazon. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' );
		}
		return '';
	}

	/**
	 * Weitere Regale ausgeben.
	 *
	 * @param int[]    $term_ids Kategorien.
	 * @param string   $name     Name der Kategorie oder Welt.
	 * @param string[] $shown    ASINs, die das Hauptregal schon zeigt.
	 * @param bool     $ranked   Das Hauptregal heißt schon „Bei Amazon häufig gekauft“.
	 * @param bool     $images   Bilder direkt zeigen.
	 */
	public static function render( array $term_ids, string $name, array $shown, bool $ranked, bool $images ): string {
		$html  = '';
		$kinds = self::kinds();
		foreach ( self::enabled() as $kind ) {
			if ( 'haeufig' === $kind && $ranked ) {
				continue;
			}
			$rows = self::pick( $kind, self::rows( $kind, $term_ids, $shown ) );
			if ( array() === $rows ) {
				continue;
			}
			$shown = array_merge( $shown, array_column( $rows, 'asin' ) );
			$extra = array( 'key' => $kind );
			if ( 'haeufig' !== $kind ) {
				$extra['title'] = $kinds[ $kind ]['label'];
				$extra['note']  = self::note( $kind, $name );
			}
			$html .= Shelf::html( $rows, $name, $images, 'haeufig' === $kind, $extra );
		}
		return $html;
	}
}
