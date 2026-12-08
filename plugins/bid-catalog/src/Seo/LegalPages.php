<?php
/**
 * Rechtsseiten aus dem Suchindex (ADR-0011, Nachtrag 08.12.2026).
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Setzt bei Impressum, Datenschutz, Cookies und dem Werbehinweis einmalig den Haken
 * „Nicht in Suchmaschinen“ (Meta bid_noindex). Damit tragen sie „noindex, follow“ und fehlen
 * in der Sitemap. robots.txt sperrt sie bewusst nicht, sonst sähe Google das noindex nie.
 *
 * Jede Seite wird nur einmal angefasst (Merker bid_legal_noindex_set). Nimmt E den Haken
 * später im Kasten „Suchmaschinen“ heraus, bleibt das so. Seiten, die erst später angelegt
 * werden, bekommen den Haken beim nächsten Admin-Aufruf.
 */
final class LegalPages {

	/**
	 * Merker: Haken wurde für diese Seite schon einmal gesetzt.
	 */
	public const META_DONE = 'bid_legal_noindex_set';

	/**
	 * Standard-Slugs der Rechtsseiten (bid-core data/pages.json).
	 */
	public const DEFAULT_SLUGS = array( 'impressum', 'datenschutz', 'cookies', 'werbung-und-partnerlinks' );

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			add_action( 'admin_init', array( self::class, 'run' ) );
		}
	}

	/**
	 * Slugs der Rechtsseiten.
	 *
	 * @return list<string>
	 */
	public static function slugs(): array {
		/**
		 * Slugs der Seiten, die einmalig auf noindex gesetzt werden.
		 *
		 * @param list<string> $slugs Slugs.
		 */
		$slugs = (array) apply_filters( 'bid_seo_legal_page_slugs', self::DEFAULT_SLUGS );
		return self::clean( $slugs );
	}

	/**
	 * Slugs vereinheitlichen: klein, nur a–z, 0–9 und Bindestrich, ohne Dubletten.
	 *
	 * @param array<mixed> $slugs Slugs.
	 * @return list<string>
	 */
	public static function clean( array $slugs ): array {
		$out = array();
		foreach ( $slugs as $slug ) {
			$slug = (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( trim( (string) $slug ) ) );
			if ( '' !== $slug && ! in_array( $slug, $out, true ) ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	/**
	 * IDs der Rechtsseiten, inklusive der WordPress-Datenschutzseite.
	 *
	 * @return list<int>
	 */
	public static function page_ids(): array {
		$ids = array();
		foreach ( self::slugs() as $slug ) {
			$page = get_page_by_path( $slug, 'OBJECT', 'page' );
			if ( $page instanceof \WP_Post ) {
				$ids[] = (int) $page->ID;
			}
		}
		$privacy = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		if ( $privacy > 0 ) {
			$ids[] = $privacy;
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Admin-Aufruf: Rechtsseiten suchen und markieren.
	 */
	public static function run(): void {
		self::mark( self::page_ids() );
	}

	/**
	 * Haken einmalig je Seite setzen.
	 *
	 * @param array<int, int> $ids Seiten.
	 * @return int Anzahl neu markierter Seiten.
	 */
	public static function mark( array $ids ): int {
		$count = 0;
		foreach ( $ids as $id ) {
			if ( '1' === (string) get_post_meta( $id, self::META_DONE, true ) ) {
				continue;
			}
			update_post_meta( $id, Visibility::META_NOINDEX, '1' );
			update_post_meta( $id, self::META_DONE, '1' );
			++$count;
		}
		return $count;
	}
}
