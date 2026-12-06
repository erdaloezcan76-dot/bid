<?php
/**
 * Ausgabe im Seitenkopf: Titel, Beschreibung, Canonical, Robots, Open Graph, X Cards, JSON-LD.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

/**
 * Schreibt die SEO-Angaben der aktuellen Seite in den Kopf. Ist ein fremdes SEO-Plugin aktiv, bleibt alles
 * aus, damit nichts doppelt erscheint. Die Testumgebung behält noindex, nofollow (bid-core, ADR-0004).
 */
final class Head {

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'wp', array( self::class, 'setup' ) );
	}

	/**
	 * Ausgaben einhängen, sobald die Abfrage feststeht.
	 */
	public static function setup(): void {
		if ( is_admin() || is_feed() || is_robots() || self::foreign_plugin() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( self::class, 'filter_title' ), 20 );
		add_filter( 'wp_robots', array( self::class, 'filter_robots' ), 20 );
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( self::class, 'print_head' ), 2 );
	}

	/**
	 * Ist ein anderes SEO-Plugin aktiv?
	 */
	public static function foreign_plugin(): bool {
		$active = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );

		/**
		 * Eigene SEO-Ausgabe abschalten, z. B. wenn ein anderes Plugin übernimmt.
		 *
		 * @param bool $active Fremdes Plugin erkannt.
		 */
		return (bool) apply_filters( 'bid_seo_disabled', $active );
	}

	/**
	 * Dokumenttitel.
	 *
	 * @param string $title Bisheriger Titel.
	 */
	public static function filter_title( string $title ): string {
		$page = Context::current();
		return '' !== (string) $page['title'] ? esc_html( (string) $page['title'] ) : $title;
	}

	/**
	 * Robots: noindex für Suche, 404, Filter, Archive ohne eigenen Inhalt und abgeschaltete Kategorien.
	 * Links bleiben verfolgbar (kein nofollow), damit Suchmaschinen die verlinkten Inhalte finden.
	 *
	 * @param array<string, bool|string> $robots Direktiven.
	 * @return array<string, bool|string>
	 */
	public static function filter_robots( array $robots ): array {
		$page = Context::current();
		if ( ! empty( $page['noindex'] ) ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Angaben im Kopf ausgeben.
	 */
	public static function print_head(): void {
		$page     = Context::current();
		$settings = Settings::get();
		$lines    = array( '<!-- BrauchIchDoch SEO -->' );

		if ( '' !== (string) $page['description'] ) {
			$lines[] = self::meta( 'name', 'description', (string) $page['description'] );
		}
		$publisher = (string) ( $page['org']['name'] ?? $page['site'] );
		if ( '' !== $publisher ) {
			if ( 'singular' === $page['kind'] || 'front' === $page['kind'] ) {
				/* translators: %s: Marke. */
				$lines[] = self::meta( 'name', 'author', sprintf( __( 'Redaktion %s', 'bid-catalog' ), $publisher ) );
			}
			$lines[] = self::meta( 'name', 'publisher', $publisher );
		}
		if ( '' !== (string) $page['url'] ) {
			$lines[] = '<link rel="canonical" href="' . esc_url( (string) $page['url'] ) . '" />';
		}

		if ( $settings['og'] ) {
			$lines = array_merge( $lines, self::social( $page, $settings['twitter_site'] ) );
		}

		if ( $settings['schema'] && 'other' !== $page['kind'] ) {
			$json = Schema::json( Schema::graph( $page ) );
			if ( '' !== $json ) {
				$lines[] = '<script type="application/ld+json">' . $json . '</script>'; // JSON mit JSON_HEX_TAG, siehe Schema::json().
			}
		}
		echo implode( "\n", $lines ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- jede Zeile oben escapt.
	}

	/**
	 * Open Graph und X Cards.
	 *
	 * @param array<string, mixed> $page    Seitendaten.
	 * @param string               $twitter X-Konto.
	 * @return list<string>
	 */
	public static function social( array $page, string $twitter ): array {
		$title = '' !== (string) $page['name'] ? (string) $page['name'] : (string) $page['site'];
		if ( 'front' === ( $page['kind'] ?? '' ) && '' !== (string) ( $page['title'] ?? '' ) ) {
			$title = (string) $page['title'];
		}
		$lines = array(
			self::meta( 'property', 'og:locale', 'de_DE' ),
			self::meta( 'property', 'og:type', (string) $page['og_type'] ),
			self::meta( 'property', 'og:site_name', (string) $page['site'] ),
			self::meta( 'property', 'og:title', $title ),
		);
		if ( '' !== (string) $page['description'] ) {
			$lines[] = self::meta( 'property', 'og:description', (string) $page['description'] );
		}
		if ( '' !== (string) $page['url'] ) {
			$lines[] = self::meta( 'property', 'og:url', (string) $page['url'] );
		}
		$image = is_array( $page['image'] ) ? $page['image'] : null;
		if ( null !== $image ) {
			$lines[] = self::meta( 'property', 'og:image', (string) $image['url'] );
			$lines[] = self::meta( 'property', 'og:image:width', (string) $image['width'] );
			$lines[] = self::meta( 'property', 'og:image:height', (string) $image['height'] );
			if ( '' !== (string) ( $image['type'] ?? '' ) ) {
				$lines[] = self::meta( 'property', 'og:image:type', (string) $image['type'] );
			}
			$lines[] = self::meta( 'property', 'og:image:alt', (string) $image['alt'] );
		}
		if ( 'article' === $page['og_type'] ) {
			if ( '' !== (string) $page['published'] ) {
				$lines[] = self::meta( 'property', 'article:published_time', (string) $page['published'] );
			}
			if ( '' !== (string) $page['modified'] ) {
				$lines[] = self::meta( 'property', 'article:modified_time', (string) $page['modified'] );
			}
			if ( '' !== (string) $page['section'] ) {
				$lines[] = self::meta( 'property', 'article:section', (string) $page['section'] );
			}
		}
		$lines[] = self::meta( 'name', 'twitter:card', null !== $image && (int) $image['width'] >= 600 ? 'summary_large_image' : 'summary' );
		$lines[] = self::meta( 'name', 'twitter:title', $title );
		if ( '' !== (string) $page['description'] ) {
			$lines[] = self::meta( 'name', 'twitter:description', (string) $page['description'] );
		}
		if ( null !== $image ) {
			$lines[] = self::meta( 'name', 'twitter:image', (string) $image['url'] );
			$lines[] = self::meta( 'name', 'twitter:image:alt', (string) $image['alt'] );
		}
		if ( '' !== $twitter ) {
			$lines[] = self::meta( 'name', 'twitter:site', $twitter );
		}
		return $lines;
	}

	/**
	 * Ein Meta-Tag.
	 *
	 * @param string $attribute name oder property.
	 * @param string $key       Schlüssel.
	 * @param string $value     Wert.
	 */
	private static function meta( string $attribute, string $key, string $value ): string {
		return '<meta ' . $attribute . '="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '" />';
	}
}
