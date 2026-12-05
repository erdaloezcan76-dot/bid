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
 * - `haeufig`: „Bei Amazon häufig gekauft: Top 10“, Sortierung „Featured“, geordnet nach Amazon-Verkaufsrang,
 *   bis zu zehn Produkte als nummerierte Liste (wie die Box `bestseller` von Tierstartklar/Kauf bei Jack).
 *   Nur mit mindestens drei Rängen. Steht auf Kategorie- und Weltseiten vor „Passende Produkte“, in Beiträgen danach.
 * - `neu`: „Neu bei Amazon“, Amazon-Sortierung „NewestArrivals“.
 * - `bewertet`: „Bei Amazon gut bewertet“, Filter `minReviewsRating` 4, Sortierung „AvgCustomerReviews“.
 *   Sterne oder Rezensionen werden nie angezeigt.
 *
 * Bewusst nicht: Angebote, Preisgruppen, Rabatte (Preisbezug, Amazon-Preise nie) und „Bestseller“
 * (die API hat keine Bestsellerliste). Jedes Regal ist unter BrauchIchDoch → Produkte abschaltbar.
 * Suchen laufen stündlich im Hintergrund für höchstens zwölf Kategorien, jede Kategorie einmal am Tag.
 * Sind danach noch Kategorien offen, folgt der nächste Lauf nach zwei Minuten statt nach einer Stunde.
 *
 * In Beiträgen steht zusätzlich vor der dritten Zwischenüberschrift eine kleine Box mit drei Produkten
 * („gut bewertet“, sonst „neu“), abschaltbar über die Option `bid_amazon_inline_box`.
 */
final class Extras {

	public const OPTION      = 'bid_amazon_extra_shelves';
	public const META_PREFIX = 'bid_amazon_extra_';
	public const META_FILLED = 'bid_amazon_extra_filled';
	public const HOOK        = 'bid_amazon_extras';
	public const HOOK_SOON   = 'bid_amazon_extras_soon';
	public const OPTION_INL  = 'bid_amazon_inline_box';
	public const OPTION_VER  = 'bid_amazon_extras_version';
	public const VERSION     = '2';
	public const PER_RUN     = 12;
	public const SHOWN       = 4;
	public const TOP         = 10;
	public const INLINE      = 3;
	public const MIN_RATING  = 4;

	/**
	 * ASINs, die die Box im Beitrag schon zeigt (damit das Regal am Ende sie nicht wiederholt).
	 *
	 * @var list<string>
	 */
	private static array $used = array();

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( self::HOOK_SOON, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_filter( 'the_content', array( self::class, 'inline' ), 20 );
	}

	/**
	 * Stündlichen Lauf einplanen. Nach einem Update einmal gleich füllen statt auf die volle Stunde zu warten.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::HOOK );
		}
		if ( self::VERSION !== get_option( self::OPTION_VER ) ) {
			update_option( self::OPTION_VER, self::VERSION, false );
			self::soon( 30 );
		}
	}

	/**
	 * Einen zusätzlichen Lauf bald einplanen.
	 *
	 * @param int $delay Sekunden bis zum Lauf.
	 */
	public static function soon( int $delay = 120 ): void {
		if ( ! wp_next_scheduled( self::HOOK_SOON ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK_SOON );
		}
	}

	/**
	 * Läufe entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK_SOON );
	}

	/**
	 * Ist die Box im Beitrag eingeschaltet (Standard: ja)?
	 */
	public static function inline_enabled(): bool {
		return '0' !== (string) get_option( self::OPTION_INL, '1' );
	}

	/**
	 * ASINs, die die Box im Beitrag schon zeigt.
	 *
	 * @return list<string>
	 */
	public static function used(): array {
		return self::$used;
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
				// Noch Kategorien offen: in zwei Minuten weiter statt in einer Stunde.
				self::soon();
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
			return count( $rows ) >= Shelf::MIN_RANKED ? array_slice( $rows, 0, self::TOP ) : array();
		}
		return count( $rows ) >= 2 ? $rows : array();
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
	 * Weitere Regale „Neu“ und „gut bewertet“ ausgeben („häufig gekauft“ steht als Top-10-Liste oben, siehe top_html()).
	 *
	 * @param int[]    $term_ids Kategorien.
	 * @param string   $name     Name der Kategorie oder Welt.
	 * @param string[] $shown    ASINs, die schon gezeigt werden.
	 * @param bool     $images   Bilder direkt zeigen.
	 */
	public static function render( array $term_ids, string $name, array $shown, bool $images ): string {
		$html  = '';
		$kinds = self::kinds();
		foreach ( self::enabled() as $kind ) {
			if ( 'haeufig' === $kind ) {
				continue;
			}
			$rows = self::pick( $kind, self::rows( $kind, $term_ids, $shown ) );
			if ( array() === $rows ) {
				continue;
			}
			$shown = array_merge( $shown, array_column( $rows, 'asin' ) );
			$html .= Shelf::html(
				array_slice( $rows, 0, self::SHOWN ),
				$name,
				$images,
				false,
				array(
					'key'   => $kind,
					'title' => $kinds[ $kind ]['label'],
					'note'  => self::note( $kind, $name ),
				)
			);
		}
		return $html;
	}

	/**
	 * Top-Liste „Bei Amazon häufig gekauft“: bis zu zehn Produkte nach Amazon-Verkaufsrang.
	 *
	 * Bei einer Kategorie in Rangfolge. Bei einer Welt abwechselnd aus den Listen ihrer Kategorien
	 * (die Plätze sind dort die Reihenfolge der Liste, der Hinweis sagt „je Kategorie nach Verkaufsrang“).
	 *
	 * @param int[] $term_ids Kategorien.
	 * @return list<array<string, mixed>>
	 */
	public static function top_rows( array $term_ids ): array {
		if ( ! in_array( 'haeufig', self::enabled(), true ) || array() === $term_ids ) {
			return array();
		}
		$lists = array();
		$found = array();
		foreach ( $term_ids as $term_id ) {
			$rows = self::pick( 'haeufig', self::rows( 'haeufig', array( (int) $term_id ), array() ) );
			foreach ( $rows as $row ) {
				$found[ (string) $row['asin'] ] = $row;
			}
			$lists[] = array_column( $rows, 'asin' );
		}
		return self::merge_top( $lists, $found );
	}

	/**
	 * Mehrere Top-Listen abwechselnd zu einer zusammenführen, ohne Dubletten (ohne WordPress testbar).
	 *
	 * @param array<int, array<int, mixed>>       $lists ASIN-Listen in Rangfolge.
	 * @param array<string, array<string, mixed>> $found Zeilen je ASIN.
	 * @return list<array<string, mixed>>
	 */
	public static function merge_top( array $lists, array $found ): array {
		$rows = array();
		foreach ( Shelf::interleave( $lists, self::TOP * 2 ) as $asin ) {
			if ( isset( $found[ $asin ] ) ) {
				$rows[] = $found[ $asin ];
			}
		}
		return array_slice( Shelf::unique_rows( $rows ), 0, self::TOP );
	}

	/**
	 * Überschrift der Top-Liste mit der tatsächlichen Zahl der Produkte.
	 *
	 * @param int $count Zahl der Produkte.
	 */
	public static function top_title( int $count ): string {
		/* translators: %d: Zahl der Produkte (höchstens 10). */
		return sprintf( __( 'Bei Amazon häufig gekauft: Top %d', 'bid-sources' ), $count );
	}

	/**
	 * Top-Liste ausgeben.
	 *
	 * @param list<array<string, mixed>> $rows     Zeilen aus top_rows().
	 * @param string                     $name     Name der Kategorie oder Welt.
	 * @param bool                       $images   Bilder direkt zeigen.
	 * @param bool                       $numbered Eine Kategorie (Hinweis „nach Verkaufsrang“); sonst Welt (je Kategorie). Plätze 1–10 zeigt die Liste immer (Wunsch von E).
	 * @param bool                       $hint     Hinweis zu Amazon-Bildern zeigen.
	 */
	public static function top_html( array $rows, string $name, bool $images, bool $numbered, bool $hint ): string {
		if ( array() === $rows ) {
			return '';
		}
		if ( $numbered ) {
			$note = '' !== $name
				/* translators: %s: Name der Kategorie. */
				? sprintf( __( 'Passend zu „%s“, geordnet nach dem Amazon-Verkaufsrang. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name )
				: __( 'Geordnet nach dem Amazon-Verkaufsrang. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' );
		} else {
			$note = '' !== $name
				/* translators: %s: Name der Welt. */
				? sprintf( __( 'Aus allen Kategorien von „%s“, je Kategorie nach dem Amazon-Verkaufsrang. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name )
				: __( 'Je Kategorie nach dem Amazon-Verkaufsrang. Kein Test, keine Empfehlung. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' );
		}
		return Shelf::html(
			$rows,
			$name,
			$images,
			true,
			array(
				'key'    => 'haeufig',
				'title'  => self::top_title( count( $rows ) ),
				'note'   => $note,
				'layout' => 'top',
				'hint'   => $hint,
			)
		);
	}

	/**
	 * Stelle vor der dritten Zwischenüberschrift (h2) finden, sonst null (ohne WordPress testbar).
	 *
	 * @param string $content Inhalt.
	 */
	public static function inline_offset( string $content ): ?int {
		if ( preg_match_all( '/<h2[\s>]/i', $content, $matches, PREG_OFFSET_CAPTURE ) < 3 ) {
			return null;
		}
		return (int) $matches[0][2][1];
	}

	/**
	 * Kleine Box mit drei Produkten mitten im Beitrag (wie „beliebt“ bei Tierstartklar), nur im Hauptinhalt.
	 *
	 * @param mixed $content Inhalt.
	 */
	public static function inline( mixed $content ): string {
		$content = is_string( $content ) ? $content : '';
		if ( ! self::inline_enabled() || is_feed() || ! is_singular( Shelf::POST_TYPES ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$offset  = self::inline_offset( $content );
		$post_id = (int) get_the_ID();
		if ( null === $offset || $post_id <= 0 ) {
			return $content;
		}
		$term_id = Shelf::term_for_post( $post_id );
		if ( $term_id <= 0 || ! Shelf::enabled( $term_id, $post_id ) ) {
			return $content;
		}
		$on   = self::enabled();
		$kind = '';
		$rows = array();
		foreach ( array( 'bewertet', 'neu' ) as $candidate ) {
			if ( in_array( $candidate, $on, true ) ) {
				$rows = self::pick( $candidate, self::rows( $candidate, array( $term_id ), array() ) );
				$kind = $candidate;
			}
			if ( count( $rows ) >= self::INLINE ) {
				break;
			}
		}
		if ( count( $rows ) < self::INLINE ) {
			return $content;
		}
		$rows       = array_slice( $rows, 0, self::INLINE );
		self::$used = array_values( array_unique( array_merge( self::$used, array_map( 'strval', array_column( $rows, 'asin' ) ) ) ) );
		$term       = get_term( $term_id, Shelf::TAXONOMY );
		$name       = $term instanceof \WP_Term ? $term->name : '';
		$box        = Shelf::html(
			$rows,
			$name,
			(bool) apply_filters( 'bid_external_images_allowed', false ),
			false,
			array(
				'key'    => 'mitte',
				'title'  => self::kinds()[ $kind ]['label'],
				'note'   => self::note( $kind, $name ),
				'layout' => 'compact',
				'hint'   => true,
			)
		);
		return substr( $content, 0, $offset ) . $box . substr( $content, $offset );
	}
}
