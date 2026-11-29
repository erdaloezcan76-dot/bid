<?php
/**
 * Treffer der Entdeckungsbereiche.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor\Discovery;

/**
 * Sucht je Bereich passende Beiträge. Partner- und Amazon-Produkte kommen hier nie gemischt hinein
 * (ADR-0003); Produktlisten liefern später eigene Bereiche über `bid_discovery_items`.
 */
final class Query {

	public const CACHE_PREFIX = 'bid_discovery_';
	public const CACHE_TTL    = 600;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'save_post', array( self::class, 'flush_for_post' ), 10, 2 );
		add_action( 'update_option_' . Areas::OPTION, array( self::class, 'flush' ) );
	}

	/**
	 * Redaktionelle Inhaltstypen; ohne bid-catalog nur Beiträge.
	 *
	 * @return string[]
	 */
	public static function content_types(): array {
		return function_exists( 'bid_catalog_content_types' ) ? array_values( array_map( 'strval', bid_catalog_content_types() ) ) : array( 'post' );
	}

	/**
	 * Zwischenspeicher leeren, wenn ein redaktioneller Inhalt gespeichert wird.
	 *
	 * @param int      $post_id Beitrag.
	 * @param \WP_Post $post    Beitrag.
	 */
	public static function flush_for_post( int $post_id, \WP_Post $post ): void {
		if ( false !== wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( in_array( $post->post_type, self::content_types(), true ) ) {
			self::flush();
		}
	}

	/**
	 * Zwischenspeicher aller Bereiche leeren.
	 */
	public static function flush(): void {
		foreach ( Areas::all() as $area ) {
			delete_transient( self::CACHE_PREFIX . $area['slug'] );
		}
	}

	/**
	 * Treffer eines Bereichs (gecacht), mit der Überschrift, die gerade gilt.
	 *
	 * @param array<string, mixed> $area Bereich aus Areas::all().
	 * @return array{label: string, items: list<array{id: int, title: string, url: string, excerpt: string, world: string, format: string}>}
	 */
	public static function area( array $area ): array {
		$key    = self::CACHE_PREFIX . (string) $area['slug'];
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['label'], $cached['items'] ) ) {
			return $cached;
		}
		$result = self::fetch( $area, time() );
		set_transient( $key, $result, self::CACHE_TTL );
		return $result;
	}

	/**
	 * Treffer ermitteln.
	 *
	 * @param array<string, mixed> $area Bereich.
	 * @param int                  $now  Zeitpunkt (Unix).
	 * @return array{label: string, items: list<array{id: int, title: string, url: string, excerpt: string, world: string, format: string}>}
	 */
	public static function fetch( array $area, int $now ): array {
		$label = (string) $area['label'];
		$args  = array(
			'post_type'           => self::content_types(),
			'post_status'         => 'publish',
			'posts_per_page'      => Areas::MAX_ITEMS,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);

		switch ( $area['criterion'] ) {
			case 'latest':
				$args['date_query'] = array( array( 'after' => gmdate( 'Y-m-d H:i:s', $now - (int) $area['days'] * DAY_IN_SECONDS ) ) );
				break;
			case 'formats':
				if ( array() === $area['formats'] || ! taxonomy_exists( 'bid_format' ) ) {
					return self::none( $label );
				}
				$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- wenige Begriffe, Ergebnis gecacht.
					array(
						'taxonomy' => 'bid_format',
						'field'    => 'slug',
						'terms'    => $area['formats'],
					),
				);
				break;
			case 'types':
				$types = array_values( array_intersect( (array) ( $area['types'] ?? array() ), self::content_types() ) );
				if ( array() === $types ) {
					return self::none( $label );
				}
				$args['post_type'] = $types;
				break;
			case 'season':
				$season = Areas::season( (array) $area['seasons'], $now );
				if ( null === $season ) {
					return self::none( $label );
				}
				$label             = '' !== $season['label'] ? $season['label'] : $label;
				$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- ein Schlagwort, Ergebnis gecacht.
					array(
						'taxonomy' => 'post_tag',
						'field'    => 'slug',
						'terms'    => array( $season['tag'] ),
					),
				);
				break;
			case 'clicks':
				/**
				 * Beitrags-IDs nach Klicks der letzten 30 Tage, meistgeklickte zuerst. Liefert bid-affiliate ab Phase 2.
				 *
				 * @param int[]                $ids  Beitrags-IDs.
				 * @param array<string, mixed> $area Bereich.
				 */
				$ids = array_values( array_filter( array_map( 'intval', (array) apply_filters( 'bid_discovery_clicks', array(), $area ) ) ) );
				if ( array() === $ids ) {
					return self::none( $label );
				}
				$args['post__in'] = array_slice( $ids, 0, Areas::MAX_ITEMS );
				$args['orderby']  = 'post__in';
				break;
			case 'provider':
				/**
				 * Fertige Einträge für einen Bereich, z. B. Markenwelten oder Kollektionen.
				 *
				 * @param list<array<string, mixed>> $items Einträge mit title, url, excerpt, world, format.
				 * @param string                     $slug  Bereich.
				 */
				$items = apply_filters( 'bid_discovery_items', array(), (string) $area['slug'] );
				return array(
					'label' => $label,
					'items' => self::clean_items( is_array( $items ) ? $items : array() ),
				);
			default:
				return self::none( $label );
		}

		$query  = new \WP_Query( $args );
		$public = self::public_worlds();
		$items  = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$world = self::world_of( $post->ID );
			if ( null === $world ) {
				continue; // Beitrag gehört zu einer unveröffentlichten Welt.
			}
			if ( '' !== $world && ! in_array( $world, $public, true ) ) {
				continue;
			}
			$items[] = array(
				'id'      => $post->ID,
				'title'   => get_the_title( $post ),
				'url'     => (string) get_permalink( $post ),
				'excerpt' => wp_trim_words( get_the_excerpt( $post ), 18 ),
				'world'   => $world,
				'format'  => self::format_of( $post->ID, $post->post_type ),
			);
		}
		return array(
			'label' => $label,
			'items' => $items,
		);
	}

	/**
	 * Leeres Ergebnis.
	 *
	 * @param string $label Überschrift.
	 * @return array{label: string, items: list<array{id: int, title: string, url: string, excerpt: string, world: string, format: string}>}
	 */
	private static function none( string $label ): array {
		return array(
			'label' => $label,
			'items' => array(),
		);
	}

	/**
	 * Einträge aus Fremdquellen bereinigen.
	 *
	 * @param array<mixed> $items Rohdaten.
	 * @return list<array{id: int, title: string, url: string, excerpt: string, world: string, format: string}>
	 */
	public static function clean_items( array $items ): array {
		$clean = array();
		foreach ( array_slice( $items, 0, Areas::MAX_ITEMS ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = trim( wp_strip_all_tags( (string) ( $item['title'] ?? '' ) ) );
			$url   = (string) ( $item['url'] ?? '' );
			if ( '' === $title || 1 !== preg_match( '#^(https?:)?//|^/#', $url ) ) {
				continue;
			}
			$clean[] = array(
				'id'      => (int) ( $item['id'] ?? 0 ),
				'title'   => $title,
				'url'     => $url,
				'excerpt' => trim( wp_strip_all_tags( (string) ( $item['excerpt'] ?? '' ) ) ),
				'world'   => Areas::key( (string) ( $item['world'] ?? '' ) ),
				'format'  => trim( wp_strip_all_tags( (string) ( $item['format'] ?? '' ) ) ),
			);
		}
		return $clean;
	}

	/**
	 * Schlüssel der veröffentlichten Welten.
	 *
	 * @return string[]
	 */
	private static function public_worlds(): array {
		$worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
		return array_map( static fn( array $w ): string => (string) $w['slug'], $worlds );
	}

	/**
	 * Welt eines Beitrags über seine Kategorien: '' = keine Welt, null = nur Welten, die es nicht (mehr) gibt.
	 *
	 * @param int $post_id Beitrag.
	 */
	private static function world_of( int $post_id ): ?string {
		if ( ! taxonomy_exists( 'bid_category' ) ) {
			return '';
		}
		$terms = get_the_terms( $post_id, 'bid_category' );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		foreach ( $terms as $term ) {
			$current = $term;
			for ( $depth = 0; $depth < 5 && $current instanceof \WP_Term; $depth++ ) {
				$world_id = (int) get_term_meta( $current->term_id, 'bid_world', true );
				if ( $world_id > 0 ) {
					$world = get_post( $world_id );
					return $world instanceof \WP_Post ? $world->post_name : null;
				}
				$current = $current->parent > 0 ? get_term( $current->parent, 'bid_category' ) : null;
			}
		}
		return '';
	}

	/**
	 * Name des ersten aktiven Formats eines Beitrags.
	 *
	 * Ohne Format zeigt die Karte den Inhaltstyp (Kaufberatung, Kollektion), bei Beiträgen nichts.
	 *
	 * @param int    $post_id   Beitrag.
	 * @param string $post_type Inhaltstyp.
	 */
	private static function format_of( int $post_id, string $post_type = 'post' ): string {
		$format = self::format_term( $post_id );
		if ( '' !== $format || 'post' === $post_type ) {
			return $format;
		}
		$object = get_post_type_object( $post_type );
		return $object instanceof \WP_Post_Type ? (string) $object->labels->singular_name : '';
	}

	/**
	 * Name des ersten aktiven Formats.
	 *
	 * @param int $post_id Beitrag.
	 */
	private static function format_term( int $post_id ): string {
		if ( ! taxonomy_exists( 'bid_format' ) ) {
			return '';
		}
		$terms = get_the_terms( $post_id, 'bid_format' );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( '0' !== (string) get_term_meta( $term->term_id, 'bid_active', true ) ) {
				return $term->name;
			}
		}
		return '';
	}
}
