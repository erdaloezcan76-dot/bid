<?php
/**
 * Strukturierte Daten (schema.org, JSON-LD) aus dem Seitenkontext.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

/**
 * Baut einen @graph mit Organization, WebSite, WebPage (bzw. CollectionPage, SearchResultsPage),
 * BreadcrumbList, Article und FAQPage. Reine Funktion, ohne WordPress testbar.
 *
 * Grenzen (ADR-0003, ADR-0011): keine Produkte, keine Angebote, keine Preise, keine Bewertungen, keine
 * Amazon- oder Partnerdaten. Autor ist die Redaktion als Organisation, keine Personennamen.
 */
final class Schema {

	/**
	 * Graph als Array.
	 *
	 * @param array<string, mixed> $page Seitenkontext (siehe Context::current()).
	 * @return array<string, mixed>
	 */
	public static function graph( array $page ): array {
		$home    = (string) $page['home'];
		$url     = (string) ( $page['url'] ?? '' );
		$org_id  = $home . '#organization';
		$site_id = $home . '#website';
		$org     = (array) ( $page['org'] ?? array() );

		$organization = array(
			'@type' => 'Organization',
			'@id'   => $org_id,
			'name'  => (string) ( $org['name'] ?? $page['site'] ),
			'url'   => $home,
		);
		if ( ! empty( $org['logo'] ) ) {
			$organization['logo']  = array(
				'@type'      => 'ImageObject',
				'@id'        => $home . '#logo',
				'url'        => (string) $org['logo'],
				'contentUrl' => (string) $org['logo'],
				'width'      => (int) ( $org['logo_width'] ?? 512 ),
				'height'     => (int) ( $org['logo_height'] ?? 512 ),
				'caption'    => (string) ( $org['name'] ?? $page['site'] ),
			);
			$organization['image'] = array( '@id' => $home . '#logo' );
		}
		$same_as = array_values( array_filter( array_map( 'strval', (array) ( $org['same_as'] ?? array() ) ) ) );
		if ( array() !== $same_as ) {
			$organization['sameAs'] = $same_as;
		}

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => $site_id,
			'url'        => $home,
			'name'       => (string) $page['site'],
			'inLanguage' => 'de-DE',
			'publisher'  => array( '@id' => $org_id ),
		);
		if ( '' !== (string) ( $page['tagline'] ?? '' ) ) {
			$website['description'] = (string) $page['tagline'];
		}
		if ( ! empty( $page['search'] ) ) {
			$website['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => $home . '?s={search_term_string}',
				),
				'query-input' => 'required name=search_term_string',
			);
		}

		$graph = array( $organization, $website );
		if ( '' === $url ) {
			return self::wrap( $graph );
		}

		$faq   = (array) ( $page['faq'] ?? array() );
		$type  = (string) ( $page['type'] ?? 'WebPage' );
		$types = array() === $faq ? $type : array( $type, 'FAQPage' );

		$webpage = array(
			'@type'      => $types,
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => (string) ( $page['name'] ?? '' ),
			'isPartOf'   => array( '@id' => $site_id ),
			'inLanguage' => 'de-DE',
		);
		if ( '' !== (string) ( $page['description'] ?? '' ) ) {
			$webpage['description'] = (string) $page['description'];
		}
		$image = is_array( $page['image'] ?? null ) ? $page['image'] : null;
		if ( null !== $image ) {
			$webpage['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
			$graph[]                       = array(
				'@type'      => 'ImageObject',
				'@id'        => $url . '#primaryimage',
				'url'        => (string) $image['url'],
				'contentUrl' => (string) $image['url'],
				'width'      => (int) $image['width'],
				'height'     => (int) $image['height'],
				'caption'    => (string) ( $image['alt'] ?? '' ),
				'inLanguage' => 'de-DE',
			);
		}
		foreach ( array(
			'published' => 'datePublished',
			'modified'  => 'dateModified',
		) as $key => $prop ) {
			if ( '' !== (string) ( $page[ $key ] ?? '' ) ) {
				$webpage[ $prop ] = (string) $page[ $key ];
			}
		}

		$crumbs = (array) ( $page['crumbs'] ?? array() );
		if ( count( $crumbs ) >= 2 ) {
			$webpage['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
			$list                  = array();
			foreach ( array_values( $crumbs ) as $index => $crumb ) {
				$item = array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => (string) $crumb['name'],
				);
				if ( '' !== (string) ( $crumb['url'] ?? '' ) ) {
					$item['item'] = (string) $crumb['url'];
				}
				$list[] = $item;
			}
			$breadcrumb = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $list,
			);
		}

		if ( array() !== $faq ) {
			$questions = array();
			foreach ( $faq as $entry ) {
				$questions[] = array(
					'@type'          => 'Question',
					'name'           => (string) $entry['q'],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => (string) $entry['a'],
					),
				);
			}
			$webpage['mainEntity'] = $questions;
		}

		$graph[] = $webpage;
		if ( isset( $breadcrumb ) ) {
			$graph[] = $breadcrumb;
		}

		if ( ! empty( $page['article'] ) ) {
			$article = array(
				'@type'            => 'Article',
				'@id'              => $url . '#article',
				'headline'         => Text::shorten( (string) ( $page['headline'] ?? $page['name'] ?? '' ), Text::HEADLINE_MAX ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'isPartOf'         => array( '@id' => $url . '#webpage' ),
				'author'           => array( '@id' => $org_id ),
				'publisher'        => array( '@id' => $org_id ),
				'inLanguage'       => 'de-DE',
			);
			if ( '' !== (string) ( $page['description'] ?? '' ) ) {
				$article['description'] = (string) $page['description'];
			}
			if ( null !== $image ) {
				$article['image'] = array( '@id' => $url . '#primaryimage' );
			}
			foreach ( array(
				'published' => 'datePublished',
				'modified'  => 'dateModified',
			) as $key => $prop ) {
				if ( '' !== (string) ( $page[ $key ] ?? '' ) ) {
					$article[ $prop ] = (string) $page[ $key ];
				}
			}
			if ( '' !== (string) ( $page['section'] ?? '' ) ) {
				$article['articleSection'] = (string) $page['section'];
			}
			if ( (int) ( $page['words'] ?? 0 ) > 0 ) {
				$article['wordCount'] = (int) $page['words'];
			}
			$graph[] = $article;
		}

		return self::wrap( $graph );
	}

	/**
	 * Als JSON mit echten UTF-8-Zeichen, ohne HTML-Entities; „<“ wird maskiert, damit nichts aus dem Script-Tag ausbricht.
	 *
	 * @param array<string, mixed> $graph Graph.
	 */
	public static function json( array $graph ): string {
		$json = json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- reine Funktion; Optionen wie wp_json_encode, ohne WordPress testbar.
		return false === $json ? '' : $json;
	}

	/**
	 * Hülle mit @context.
	 *
	 * @param list<array<string, mixed>> $graph Knoten.
	 * @return array<string, mixed>
	 */
	private static function wrap( array $graph ): array {
		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}
}
