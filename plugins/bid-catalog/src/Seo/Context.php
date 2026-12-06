<?php
/**
 * SEO-Daten der aktuell aufgerufenen Seite.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

use BrauchIchDoch\Catalog\Domain\PublishCheck;
use BrauchIchDoch\Catalog\Domain\WorldRepository;
use BrauchIchDoch\Catalog\Registry;
use BrauchIchDoch\Catalog\WorldFields;

/**
 * Ermittelt für jeden Seitentyp Titel, Beschreibung, Canonical, Indexierung, Brotkrumen, Bild und
 * Angaben für Schema.org. Gepflegte Felder haben Vorrang, sonst greifen automatische Vorgaben.
 *
 * Nur WordPress-Inhalte fließen ein, nie Amazon- oder Partnerdaten (ADR-0003).
 */
final class Context {

	public const META_TITLE       = 'bid_seo_title';
	public const META_DESCRIPTION = 'bid_seo_description';
	public const TERM_NOINDEX     = 'bid_noindex';

	/**
	 * Ergebnis je Aufruf.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Zwischenspeicher leeren (für Tests und Vorschau).
	 */
	public static function reset(): void {
		self::$cache = null;
	}

	/**
	 * Daten der aktuellen Seite.
	 *
	 * @return array<string, mixed>
	 */
	public static function current(): array {
		if ( null === self::$cache ) {
			self::$cache = self::build();
		}
		return self::$cache;
	}

	/**
	 * Titel der Startseite: gepflegt, sonst „Marke – Untertitel“, wenn das 30–60 Zeichen ergibt, sonst eine feste Vorgabe.
	 *
	 * @param string $custom  Gepflegter Titel.
	 * @param string $site    Marke.
	 * @param string $tagline Untertitel der Website.
	 */
	public static function front_title( string $custom, string $site, string $tagline ): string {
		if ( '' !== $custom ) {
			return $custom;
		}
		$with = '' !== $tagline ? $site . ' – ' . $tagline : '';
		if ( '' !== $with && Text::rating( $with, Text::TITLE_MIN, Text::TITLE_MAX ) === 'gut' ) {
			return $with;
		}
		/* translators: %s: Marke. */
		return sprintf( __( '%s – Shopping-Magazin für Mode & Alltag', 'bid-catalog' ), $site );
	}

	/**
	 * Feste Vorgabe für die Beschreibung der Startseite (155 Zeichen).
	 */
	public static function front_description(): string {
		return __( 'Mode, Schuhe, Outdoor, Beauty, Haushalt und Gadgets: Brauch ich doch! zeigt, was im Alltag wirklich zählt, und erklärt Materialien, Unterschiede und Ideen.', 'bid-catalog' );
	}

	/**
	 * Wird gerade gefiltert (Filterparameter in der Adresse)?
	 *
	 * @param array<string, mixed> $query Abfrageparameter.
	 */
	public static function is_filtered( array $query ): bool {
		foreach ( array_keys( $query ) as $key ) {
			if ( str_starts_with( (string) $key, 'bidf_' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adresse einer Unterseite einer Liste (Seite 2, 3 …).
	 *
	 * @param string $base   Adresse der ersten Seite.
	 * @param int    $paged  Seitenzahl.
	 * @param bool   $pretty Schöne Permalinks aktiv.
	 */
	public static function paged_url( string $base, int $paged, bool $pretty ): string {
		if ( $paged <= 1 || '' === $base ) {
			return $base;
		}
		if ( ! $pretty ) {
			return $base . ( str_contains( $base, '?' ) ? '&' : '?' ) . 'paged=' . $paged;
		}
		return rtrim( $base, '/' ) . '/page/' . $paged . '/';
	}

	/**
	 * Seitendaten zusammenstellen.
	 *
	 * @return array<string, mixed>
	 */
	private static function build(): array {
		$settings = Settings::get();
		$site     = Text::plain( (string) get_bloginfo( 'name' ) );
		$tagline  = Text::plain( (string) get_bloginfo( 'description' ) );
		$home     = home_url( '/' );
		$paged    = max( 1, (int) get_query_var( 'paged' ), is_front_page() ? (int) get_query_var( 'page' ) : 0 );
		$pretty   = '' !== (string) get_option( 'permalink_structure' );
		$host     = (string) wp_parse_url( $home, PHP_URL_HOST );
		$sep      = $settings['separator'];

		$page  = array(
			'home'        => $home,
			'site'        => $site,
			'tagline'     => $tagline,
			'search'      => true,
			'org'         => array(
				'name'    => '' !== $settings['org_name'] ? $settings['org_name'] : $site,
				'logo'    => Cards::logo(),
				'same_as' => Settings::urls( $settings['same_as'] ),
			),
			'kind'        => 'other',
			'key'         => '',
			'name'        => '',
			'title'       => '',
			'description' => '',
			'url'         => '',
			'noindex'     => false,
			'og_type'     => 'website',
			'type'        => 'WebPage',
			'article'     => false,
			'crumbs'      => array(),
			'faq'         => array(),
			'card'        => null,
			'image'       => null,
			'published'   => '',
			'modified'    => '',
			'section'     => '',
			'words'       => 0,
		);
		$card  = array(
			'label'   => '',
			'title'   => '',
			'sub'     => '',
			'tint'    => 0,
			'variant' => 1,
			'domain'  => (string) preg_replace( '/^www\./', '', $host ),
		);
		$start = array(
			'name' => __( 'Start', 'bid-catalog' ),
			'url'  => $home,
		);

		if ( is_front_page() ) {
			$front               = is_page() ? get_queried_object() : null;
			$page['kind']        = 'front';
			$page['key']         = 'home';
			$page['name']        = $site;
			$page['title']       = self::front_title( $settings['home_title'], $site, $tagline );
			$page['description'] = Text::description( array( $settings['home_description'], $front instanceof \WP_Post ? (string) get_post_meta( $front->ID, self::META_DESCRIPTION, true ) : '', self::front_description() ) );
			$page['url']         = self::paged_url( $home, $paged, $pretty );
			$card['title']       = $site;
			$card['sub']         = '' !== $tagline ? $tagline : __( 'Was cool ist, was du brauchst. Und was eher nicht.', 'bid-catalog' );
			$card['label']       = __( 'Shopping-Magazin', 'bid-catalog' );
			$card['variant']     = 3;
		} elseif ( is_home() ) {
			$posts_page          = (int) get_option( 'page_for_posts' );
			$name                = $posts_page > 0 ? Text::plain( get_the_title( $posts_page ) ) : __( 'Beiträge', 'bid-catalog' );
			$page['kind']        = 'archive';
			$page['key']         = 'blog';
			$page['name']        = $name;
			$page['title']       = Text::title( $name, $site, $sep );
			$page['url']         = self::paged_url( $posts_page > 0 ? (string) get_permalink( $posts_page ) : $home, $paged, $pretty );
			$page['type']        = 'CollectionPage';
			$page['description'] = Text::description( array( $posts_page > 0 ? (string) get_post_meta( $posts_page, self::META_DESCRIPTION, true ) : '', sprintf( /* translators: %s: Marke. */ __( 'Alle Beiträge von %s: Alltagssituationen, Materialwissen und Produktideen, verständlich erklärt.', 'bid-catalog' ), $site ) ) );
			$page['crumbs']      = array(
				$start,
				array(
					'name' => $name,
					'url'  => $page['url'],
				),
			);
			$card['title']       = $name;
			$card['label']       = $site;
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$page = self::singular( $page, $card, $post, $site, $sep, $start );
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$page = self::term( $page, $card, $term, $site, $sep, $start, $paged, $pretty );
			}
		} elseif ( is_post_type_archive() ) {
			$type                = get_query_var( 'post_type' );
			$type                = is_array( $type ) ? (string) reset( $type ) : (string) $type;
			$queried             = get_queried_object();
			$type                = '' !== $type ? $type : ( $queried instanceof \WP_Post_Type ? $queried->name : '' );
			$object              = get_post_type_object( $type );
			$name                = null !== $object ? Text::plain( (string) $object->labels->name ) : $site;
			$auto                = array(
				Registry::GUIDE      => __( 'Durchblick: Was bei Produkten im Alltag wirklich zählt, verständlich erklärt. Eigenschaften, Materialien und typische Situationen im Überblick.', 'bid-catalog' ),
				Registry::COLLECTION => __( 'Kollektionen: Zusammenstellungen für konkrete Alltagssituationen, händlerübergreifend gesammelt und kurz erklärt.', 'bid-catalog' ),
			);
			$page['kind']        = 'archive';
			$page['key']         = 'a-' . $type;
			$page['name']        = $name;
			$page['title']       = Text::title( $name, $site, $sep );
			$page['description'] = Text::description( array( $settings['archives'][ $type ] ?? '', $auto[ $type ] ?? sprintf( /* translators: 1: Bereich, 2: Marke. */ __( '%1$s bei %2$s.', 'bid-catalog' ), $name, $site ) ) );
			$link                = get_post_type_archive_link( $type );
			$page['url']         = self::paged_url( is_string( $link ) ? $link : $home, $paged, $pretty );
			$page['type']        = 'CollectionPage';
			$page['crumbs']      = array(
				$start,
				array(
					'name' => $name,
					'url'  => is_string( $link ) ? $link : '',
				),
			);
			$card['label']       = __( 'Übersicht', 'bid-catalog' );
			$card['title']       = $name;
			$card['sub']         = $page['description'];
		} elseif ( is_search() ) {
			$query        = Text::plain( get_search_query( false ) );
			$page['kind'] = 'search';
			/* translators: %s: Suchbegriff. */
			$page['name']    = '' !== $query ? sprintf( __( 'Suche nach „%s“', 'bid-catalog' ), $query ) : __( 'Suche', 'bid-catalog' );
			$page['title']   = Text::title( $page['name'], $site, $sep );
			$page['noindex'] = true;
			$page['type']    = 'SearchResultsPage';
		} elseif ( is_404() ) {
			$page['kind']    = '404';
			$page['name']    = __( 'Seite nicht gefunden', 'bid-catalog' );
			$page['title']   = Text::title( $page['name'], $site, $sep );
			$page['noindex'] = true;
		} else {
			// Datums- und Autorenarchive: kein eigener Inhalt, nicht in den Index.
			$page['noindex'] = true;
		}

		if ( $paged > 1 && '' !== $page['title'] ) {
			/* translators: %d: Seitenzahl. */
			$suffix              = sprintf( __( 'Seite %d', 'bid-catalog' ), $paged );
			$page['title']       = $page['name'] . ' – ' . $suffix . ( mb_strlen( $page['name'] . ' – ' . $suffix . ' | ' . $site ) <= Text::TITLE_MAX ? ' ' . $sep . ' ' . $site : '' );
			$page['description'] = '' !== $page['description'] ? Text::shorten( $suffix . ': ' . $page['description'], Text::DESCRIPTION_MAX ) : '';
			$card['label']       = trim( $card['label'] . ' · ' . $suffix, ' ·' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur lesen, ob Filter aktiv sind.
		if ( self::is_filtered( $_GET ) ) {
			$page['noindex'] = true;
		}
		if ( $page['noindex'] ) {
			$page['url'] = '';
		}

		if ( '' !== $page['key'] && null === $page['image'] ) {
			$card['variant'] = 'home' === $page['key'] ? 3 : ( 1 === $card['variant'] ? OgImage::variant( $page['key'] ) : $card['variant'] );
			$card['title']   = '' !== $card['title'] ? $card['title'] : $page['name'];
			$card['sub']     = Text::shorten( Text::plain( $card['sub'] ), 110 );
			$image           = $settings['cards'] ? Cards::image( $page['key'], $card ) : null;
			$page['image']   = null !== $image ? $image + array( 'alt' => self::alt( $card ) ) : null;
		}
		if ( null === $page['image'] ) {
			$page['image'] = self::default_image( $settings['default_image'], $site );
		}
		$page['card'] = $card;

		/**
		 * SEO-Daten der aktuellen Seite anpassen.
		 *
		 * @param array<string, mixed> $page Seitendaten.
		 */
		$filtered = apply_filters( 'bid_seo_context', $page );
		return is_array( $filtered ) ? $filtered : $page;
	}

	/**
	 * Einzelseiten: Beiträge, Durchblick, Kollektionen, Welten, Seiten.
	 *
	 * @param array<string, mixed>                                                                      $page  Seitendaten.
	 * @param array{label: string, title: string, sub: string, tint: int, variant: int, domain: string} $card  Karte.
	 * @param \WP_Post                                                                                  $post  Inhalt.
	 * @param string                                                                                    $site  Marke.
	 * @param string                                                                                    $sep   Trenner.
	 * @param array{name: string, url: string}                                                          $start Brotkrume Start.
	 * @return array<string, mixed>
	 */
	private static function singular( array $page, array &$card, \WP_Post $post, string $site, string $sep, array $start ): array {
		$settings = Settings::get();
		$name     = Text::plain( get_the_title( $post ) );
		$excerpt  = has_excerpt( $post ) ? (string) $post->post_excerpt : '';
		$custom_t = Text::plain( (string) get_post_meta( $post->ID, self::META_TITLE, true ) );
		$custom_d = Text::plain( (string) get_post_meta( $post->ID, self::META_DESCRIPTION, true ) );
		$is_world = Registry::WORLD === $post->post_type;
		$world    = $is_world ? null : ( function_exists( 'bid_catalog_world_of_post' ) ? bid_catalog_world_of_post( $post->ID ) : null );
		$kernsatz = function_exists( 'bid_core_kernsatz' ) && in_array( $post->post_type, Registry::CONTENT_TYPES, true ) ? (string) bid_core_kernsatz( $post->ID ) : '';
		$tagline  = $is_world ? (string) get_post_meta( $post->ID, WorldFields::TAGLINE, true ) : '';
		$content  = (string) $post->post_content;

		$page['kind']        = 'singular';
		$page['key']         = 'p' . $post->ID;
		$page['name']        = $name;
		$page['title']       = '' !== $custom_t ? $custom_t : Text::title( $name, $site, $sep );
		$page['description'] = '' !== $custom_d ? Text::shorten( $custom_d, Text::DESCRIPTION_MAX ) : Text::description( array( $excerpt, $kernsatz, $tagline, $content ) );
		$canonical           = wp_get_canonical_url( $post );
		$page['url']         = is_string( $canonical ) ? $canonical : (string) get_permalink( $post );
		$page['noindex']     = Visibility::is_noindex( '1' === (string) get_post_meta( $post->ID, Visibility::META_NOINDEX, true ), '1' === (string) get_post_meta( $post->ID, Visibility::META_THIN, true ) ) || Rollout::is_held( $post ) || 'publish' !== $post->post_status || post_password_required( $post ) || 'attachment' === $post->post_type;
		$page['published']   = self::date( $post, 'date' );
		$page['modified']    = self::date( $post, 'modified' );
		$page['faq']         = Faq::extract( $content );

		$crumbs = array( $start );
		if ( $is_world ) {
			$page['type']  = 'CollectionPage';
			$card['label'] = __( 'Produktwelt', 'bid-catalog' );
			$card['sub']   = '' !== $excerpt ? $excerpt : $tagline;
			$card['tint']  = OgImage::tint( $post->post_name );
		} elseif ( in_array( $post->post_type, Registry::CONTENT_TYPES, true ) ) {
			$page['og_type'] = 'article';
			$page['article'] = Registry::COLLECTION !== $post->post_type;
			$page['type']    = Registry::COLLECTION === $post->post_type ? 'CollectionPage' : 'WebPage';
			$page['words']   = PublishCheck::word_count( PublishCheck::plain( $content ) );
			$category        = self::first_term( $post->ID, Registry::CATEGORY );
			if ( null !== $world ) {
				$crumbs[]        = array(
					'name' => Text::plain( (string) $world['title'] ),
					'url'  => (string) $world['url'],
				);
				$page['section'] = Text::plain( (string) $world['title'] );
				$card['tint']    = OgImage::tint( (string) $world['slug'] );
			}
			if ( null !== $category ) {
				$link     = get_term_link( $category );
				$crumbs[] = array(
					'name' => Text::plain( $category->name ),
					'url'  => is_string( $link ) ? $link : '',
				);
			}
			$format        = self::first_term( $post->ID, Registry::FORMAT );
			$type_object   = get_post_type_object( $post->post_type );
			$label         = null !== $format ? Text::plain( $format->name ) : ( 'post' !== $post->post_type && null !== $type_object ? Text::plain( (string) $type_object->labels->singular_name ) : '' );
			$card['label'] = trim( ( null !== $world ? Text::plain( (string) $world['title'] ) : '' ) . ( '' !== $label ? ' · ' . $label : '' ), ' ·' );
			$card['sub']   = '' !== $kernsatz ? '„' . $kernsatz . '“' : '';
		} else {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
				$crumbs[] = array(
					'name' => Text::plain( get_the_title( $ancestor ) ),
					'url'  => (string) get_permalink( $ancestor ),
				);
			}
			$card['label'] = $site;
			$card['sub']   = $excerpt;
		}
		$crumbs[]       = array(
			'name' => $name,
			'url'  => $page['url'],
		);
		$page['crumbs'] = $crumbs;
		$card['title']  = $name;

		if ( $settings['prefer_featured'] && has_post_thumbnail( $post ) ) {
			$page['image'] = self::attachment( (int) get_post_thumbnail_id( $post ), $name );
		}
		return $page;
	}

	/**
	 * Archivseiten von Kategorien, Formaten und anderen Taxonomien.
	 *
	 * @param array<string, mixed>                                                                      $page   Seitendaten.
	 * @param array{label: string, title: string, sub: string, tint: int, variant: int, domain: string} $card   Karte.
	 * @param \WP_Term                                                                                  $term   Begriff.
	 * @param string                                                                                    $site   Marke.
	 * @param string                                                                                    $sep    Trenner.
	 * @param array{name: string, url: string}                                                          $start  Brotkrume Start.
	 * @param int                                                                                       $paged  Seitenzahl.
	 * @param bool                                                                                      $pretty Schöne Permalinks.
	 * @return array<string, mixed>
	 */
	private static function term( array $page, array &$card, \WP_Term $term, string $site, string $sep, array $start, int $paged, bool $pretty ): array {
		$name     = Text::plain( $term->name );
		$custom_t = Text::plain( (string) get_term_meta( $term->term_id, self::META_TITLE, true ) );
		$custom_d = Text::plain( (string) get_term_meta( $term->term_id, self::META_DESCRIPTION, true ) );
		$bottom   = Registry::CATEGORY === $term->taxonomy ? (string) get_term_meta( $term->term_id, WorldFields::CATEGORY_TEXT, true ) : '';
		$link     = get_term_link( $term );
		$base     = is_string( $link ) ? $link : '';
		$world    = Registry::CATEGORY === $term->taxonomy ? self::world_of_term( $term ) : null;
		$indexed  = in_array( $term->taxonomy, Visibility::sitemap_taxonomies(), true );
		$inactive = Registry::FORMAT === $term->taxonomy && '0' === (string) get_term_meta( $term->term_id, WorldFields::FORMAT_ACTIVE, true );

		$page['kind']    = 'term';
		$page['key']     = 't' . $term->term_id;
		$page['name']    = $name;
		$page['type']    = 'CollectionPage';
		$page['url']     = self::paged_url( $base, $paged, $pretty );
		$page['noindex'] = ! $indexed || $inactive || '1' === (string) get_term_meta( $term->term_id, self::TERM_NOINDEX, true );
		$page['faq']     = Faq::extract( $term->description . ' ' . $bottom );

		$title = '';
		if ( '' !== $custom_t ) {
			$title = $custom_t;
		} elseif ( null !== $world ) {
			$with  = Text::title( $name . ' – ' . Text::plain( (string) $world['title'] ), $site, $sep );
			$title = mb_strlen( $with ) <= Text::TITLE_MAX ? $with : '';
		}
		$page['title']       = '' !== $title ? $title : Text::title( $name, $site, $sep );
		$page['description'] = '' !== $custom_d ? Text::shorten( $custom_d, Text::DESCRIPTION_MAX ) : Text::description(
			array(
				$term->description,
				$bottom,
				Registry::FORMAT === $term->taxonomy ? sprintf( /* translators: 1: Format, 2: Marke. */ __( 'Alle Beiträge im Format „%1$s“ bei %2$s.', 'bid-catalog' ), $name, $site ) : '',
			)
		);

		$crumbs = array( $start );
		if ( null !== $world ) {
			$crumbs[] = array(
				'name' => Text::plain( (string) $world['title'] ),
				'url'  => (string) $world['url'],
			);
		}
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( (int) $ancestor_id, $term->taxonomy );
			if ( $ancestor instanceof \WP_Term ) {
				$ancestor_link = get_term_link( $ancestor );
				$crumbs[]      = array(
					'name' => Text::plain( $ancestor->name ),
					'url'  => is_string( $ancestor_link ) ? $ancestor_link : '',
				);
			}
		}
		$crumbs[] = array(
			'name' => $name,
			'url'  => $base,
		);

		$taxonomy       = get_taxonomy( $term->taxonomy );
		$page['crumbs'] = $crumbs;
		$card['label']  = trim( ( null !== $world ? Text::plain( (string) $world['title'] ) . ' · ' : '' ) . ( false !== $taxonomy ? Text::plain( (string) $taxonomy->labels->singular_name ) : '' ), ' ·' );
		$card['title']  = $name;
		$card['sub']    = $term->description;
		$card['tint']   = null !== $world ? OgImage::tint( (string) $world['slug'] ) : 0;
		return $page;
	}

	/**
	 * Veröffentlichte Welt einer Kategorie (Unterkategorien erben).
	 *
	 * @param \WP_Term $term Kategorie.
	 * @return array{id: int, slug: string, title: string, tagline: string, url: string, status: string}|null
	 */
	public static function world_of_term( \WP_Term $term ): ?array {
		$repository = new WorldRepository();
		foreach ( $repository->all( true ) as $world ) {
			foreach ( $repository->categories( $world['id'] ) as $category ) {
				if ( $category['id'] === $term->term_id ) {
					return $world;
				}
			}
		}
		return null;
	}

	/**
	 * Erster Begriff eines Inhalts.
	 *
	 * @param int    $post_id  Inhalt.
	 * @param string $taxonomy Taxonomie.
	 */
	private static function first_term( int $post_id, string $taxonomy ): ?\WP_Term {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return null;
		}
		$terms = get_the_terms( $post_id, $taxonomy );
		return is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof \WP_Term ? $terms[0] : null;
	}

	/**
	 * Datum im Format ISO 8601 mit Zeitzone.
	 *
	 * @param \WP_Post $post  Inhalt.
	 * @param string   $field date oder modified.
	 */
	private static function date( \WP_Post $post, string $field ): string {
		$date = get_post_datetime( $post, $field );
		return false === $date ? '' : $date->format( DATE_ATOM );
	}

	/**
	 * Bilddaten eines Anhangs.
	 *
	 * @param int    $id      Anhang.
	 * @param string $fallback_alt Ersatztext.
	 * @return array{url: string, width: int, height: int, type: string, alt: string}|null
	 */
	private static function attachment( int $id, string $fallback_alt ): ?array {
		$src = $id > 0 ? wp_get_attachment_image_src( $id, 'full' ) : false;
		if ( ! is_array( $src ) ) {
			return null;
		}
		$alt = Text::plain( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		return array(
			'url'    => (string) $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'type'   => (string) get_post_mime_type( $id ),
			'alt'    => '' !== $alt ? $alt : $fallback_alt,
		);
	}

	/**
	 * Ersatzbild: aus der Mediathek, sonst die Standardgrafik.
	 *
	 * @param int    $id   Anhang.
	 * @param string $site Marke.
	 * @return array{url: string, width: int, height: int, type: string, alt: string}
	 */
	private static function default_image( int $id, string $site ): array {
		$image = self::attachment( $id, $site );
		return null !== $image ? $image : Cards::fallback() + array( 'alt' => sprintf( /* translators: %s: Marke. */ __( 'Logo von %s', 'bid-catalog' ), $site ) );
	}

	/**
	 * Bildbeschreibung (alt) der Markengrafik: sagt, was zu sehen ist.
	 *
	 * @param array{label: string, title: string, sub: string, tint: int, variant: int, domain: string} $card Karte.
	 */
	public static function alt( array $card ): string {
		$alt = sprintf( /* translators: %s: Titel. */ __( 'Grafik von Brauch ich doch!: „%s“', 'bid-catalog' ), Text::plain( $card['title'] ) );
		if ( '' !== trim( $card['sub'] ) ) {
			$alt .= ' – ' . trim( Text::plain( $card['sub'] ), '„“' );
		}
		return Text::shorten( $alt, 420 );
	}
}
