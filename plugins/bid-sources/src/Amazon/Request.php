<?php
/**
 * Anfragen an die Amazon Creators API (ohne WordPress testbar).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Baut die Request-Bodies für getItems und searchItems.
 *
 * Preise werden nie abgefragt, auch nicht über Filter (ADR-0003). Suchindex, Suchbegriffe und
 * Browse Nodes kommen aus den Einstellungen der jeweiligen Welt, nicht aus dem Code.
 */
final class Request {

	public const MARKETPLACE = 'www.amazon.de';

	public const MAX_ITEMS = 10;

	/**
	 * Erlaubte Sortierungen von searchItems.
	 */
	public const SORTS = array( 'Relevance', 'Featured', 'NewestArrivals', 'AvgCustomerReviews' );

	/**
	 * Standardmäßig abgefragte Daten.
	 */
	public const RESOURCES = array(
		'itemInfo.title',
		'itemInfo.byLineInfo',
		'itemInfo.features',
		'images.primary.medium',
		'images.primary.large',
		'offersV2.listings.availability',
		'browseNodeInfo.websiteSalesRank',
		// Steckbrief-Vergleich (06.12.2026): Farbe, Größe, Maße, Modell, Garantie, Energieeffizienz. Kostet keine Anfrage mehr.
		'itemInfo.productInfo',
		'itemInfo.manufactureInfo',
		'itemInfo.technicalInfo',
	);

	/**
	 * Daten für getVariations („Gibt's auch in …“). [ANNAHME] Namen wie in der PA-API 5, in camelCase.
	 */
	public const VARIATION_RESOURCES = array(
		'variationSummary.variationDimension',
		'itemInfo.title',
	);

	/**
	 * Abgefragte Daten. Der Filter `bid_amazon_resources` hilft, falls Amazon Felder umbenennt.
	 * Alles mit Preisbezug wird danach immer entfernt.
	 *
	 * @return list<string>
	 */
	public static function resources(): array {
		$list = function_exists( 'apply_filters' ) ? apply_filters( 'bid_amazon_resources', self::RESOURCES ) : self::RESOURCES;
		$list = array_filter( is_array( $list ) ? $list : self::RESOURCES, 'is_string' );
		return array_values( array_filter( $list, static fn( string $r ): bool => 1 !== preg_match( '/price|saving|amount/i', $r ) ) );
	}

	/**
	 * Body für getItems.
	 *
	 * @param string[] $asins ASINs (höchstens zehn werden genutzt).
	 * @param string   $tag   Partner-Tag.
	 * @return array<string, mixed>
	 */
	public static function items( array $asins, string $tag ): array {
		return array(
			// ASINs aus Ziffern (ISBN) immer als Text senden, nie als JSON-Zahl.
			'itemIds'               => array_slice( array_map( 'strval', array_values( $asins ) ), 0, self::MAX_ITEMS ),
			'itemIdType'            => 'ASIN',
			'partnerTag'            => $tag,
			'marketplace'           => self::MARKETPLACE,
			'languagesOfPreference' => array( 'de_DE' ),
			'resources'             => array_merge( self::resources(), array( 'parentASIN' ) ),
		);
	}

	/**
	 * Body für getVariations: Varianten (Farben, Größen) eines Elternprodukts, erste Seite mit zehn Varianten.
	 *
	 * @param string $parent_asin Eltern-ASIN.
	 * @param string $tag         Partner-Tag.
	 * @return array<string, mixed>
	 */
	public static function variations( string $parent_asin, string $tag ): array {
		return array(
			'asin'                  => $parent_asin,
			'partnerTag'            => $tag,
			'marketplace'           => self::MARKETPLACE,
			'languagesOfPreference' => array( 'de_DE' ),
			'variationCount'        => self::MAX_ITEMS,
			'variationPage'         => 1,
			'resources'             => self::VARIATION_RESOURCES,
		);
	}

	/**
	 * Body für searchItems. Ohne Preisfilter.
	 *
	 * @param array{keywords?: string, browse_node?: string, search_index?: string, sort?: string, count?: int, min_rating?: int} $query Suche.
	 * @param string                                                                                                              $tag   Partner-Tag.
	 * @return array<string, mixed>
	 */
	public static function search( array $query, string $tag ): array {
		$index    = (string) preg_replace( '/[^A-Za-z]/', '', $query['search_index'] ?? '' );
		$body     = array(
			'searchIndex'           => '' !== $index ? $index : 'All',
			'itemCount'             => max( 1, min( self::MAX_ITEMS, (int) ( $query['count'] ?? self::MAX_ITEMS ) ) ),
			'partnerTag'            => $tag,
			'marketplace'           => self::MARKETPLACE,
			'languagesOfPreference' => array( 'de_DE' ),
			'resources'             => self::resources(),
		);
		$keywords = trim( $query['keywords'] ?? '' );
		if ( '' !== $keywords ) {
			$body['keywords'] = $keywords;
		}
		$node = (string) preg_replace( '/\D/', '', $query['browse_node'] ?? '' );
		if ( '' !== $node ) {
			$body['browseNodeId'] = $node;
		}
		$sort = $query['sort'] ?? '';
		if ( in_array( $sort, self::SORTS, true ) ) {
			$body['sortBy'] = $sort;
		}
		$rating = (int) ( $query['min_rating'] ?? 0 );
		if ( $rating >= 1 && $rating <= 4 ) {
			$body['minReviewsRating'] = $rating;
		}
		return $body;
	}
}
