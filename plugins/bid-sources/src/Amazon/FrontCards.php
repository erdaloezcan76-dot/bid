<?php
/**
 * Produktkarten für die Startseite („Frisch erschienen“), im Kartenformat der Beiträge.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Wenige Amazon-Produkte zwischen den Beitragskarten der Startseite, ohne Preise (ADR-0003).
 *
 * Quelle sind die Top-Listen „Bei Amazon häufig gekauft“ veröffentlichter Welten, in denen Amazon
 * freigeschaltet ist (gleiche Prüfung wie das Welt-Regal). Reihum je Welt ein Produkt; die erste Welt
 * wechselt täglich, damit die Startseite nicht immer gleich aussieht. Ohne Daten: leere Liste.
 */
final class FrontCards {

	/**
	 * Fertige Karten (HTML, escaped).
	 *
	 * @param int $count Höchstzahl (1–6).
	 * @return list<string>
	 */
	public static function cards( int $count = 3 ): array {
		$count  = max( 1, min( 6, $count ) );
		$worlds = function_exists( 'bid_catalog_worlds' ) && function_exists( 'bid_catalog_categories' ) ? bid_catalog_worlds() : array();
		$lists  = array();
		foreach ( $worlds as $world ) {
			$categories = bid_catalog_categories( (int) $world['id'] );
			if ( array() === $categories || ! Shelf::enabled( (int) $categories[0]['id'], (int) $world['id'] ) ) {
				continue;
			}
			$rows = Extras::top_rows( array_map( static fn( array $c ): int => (int) $c['id'], $categories ) );
			if ( array() !== $rows ) {
				$lists[] = array(
					'name' => (string) $world['title'],
					'rows' => $rows,
				);
			}
		}
		$picked = self::pick( $lists, $count, (int) gmdate( 'z' ), Extras::used() );
		if ( array() === $picked ) {
			return array();
		}
		Extras::mark( array_map( static fn( array $p ): string => (string) $p['row']['asin'], $picked ) );
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		return array_map( static fn( array $p ): string => self::card( $p['row'], $p['name'], $images ), $picked );
	}

	/**
	 * Reihum je Welt das nächste noch nicht gezeigte Produkt (ohne WordPress testbar).
	 *
	 * @param list<array{name: string, rows: list<array<string, mixed>>}> $lists Welten mit Zeilen in Rangfolge.
	 * @param int                                                         $count Höchstzahl.
	 * @param int                                                         $start Versatz für die erste Welt (z. B. Tag des Jahres).
	 * @param string[]                                                    $skip  Schon gezeigte ASINs.
	 * @return list<array{name: string, row: array<string, mixed>}>
	 */
	public static function pick( array $lists, int $count, int $start, array $skip ): array {
		$total = count( $lists );
		if ( 0 === $total ) {
			return array();
		}
		$picked = array();
		$seen   = array_flip( $skip );
		$pos    = array_fill( 0, $total, 0 );
		$found  = 0;
		for ( $round = 0; $round < 10 && $found < $count; $round++ ) {
			for ( $i = 0; $i < $total && $found < $count; $i++ ) {
				$w    = ( $start + $i ) % $total;
				$rows = $lists[ $w ]['rows'];
				while ( isset( $rows[ $pos[ $w ] ] ) ) {
					$row = $rows[ $pos[ $w ] ];
					++$pos[ $w ];
					$asin = (string) ( $row['asin'] ?? '' );
					if ( '' !== $asin && ! isset( $seen[ $asin ] ) ) {
						$seen[ $asin ] = true;
						$picked[]      = array(
							'name' => $lists[ $w ]['name'],
							'row'  => $row,
						);
						++$found;
						break;
					}
				}
			}
		}
		return $picked;
	}

	/**
	 * Eine Karte im Format der Beitragskarten. Kein Link um die ganze Karte (Platzhalter enthält Buttons).
	 *
	 * @param array<string, mixed> $row    Zeile.
	 * @param string               $world  Name der Welt.
	 * @param bool                 $images Bild direkt zeigen.
	 */
	public static function card( array $row, string $world, bool $images ): string {
		$url   = Parser::https_url( $row['detail_url'] ?? '' );
		$brand = (string) ( $row['brand'] ?? '' );
		$attrs = ' href="' . esc_url( $url ) . '" rel="sponsored nofollow noopener" target="_blank"';
		$meta  = __( 'Bei Amazon häufig gekauft', 'bid-sources' ) . ( '' !== $world ? ' · ' . $world : '' );
		$media = Shelf::media( $row, $images, 'bid-product__image', 'span' );
		$html  = '<li class="bid-card bid-card--product" data-bid-partner="amazon"><div class="bid-card__inner">';
		$html .= '<span class="bid-card__media bid-tile bid-tile--product"><span class="bid-tile__format">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>' . $media . '</span>';
		$html .= '<span class="bid-card__body">';
		$html .= '' !== $brand ? '<span class="bid-card__brand">' . esc_html( $brand ) . '</span>' : '';
		$html .= '<a class="bid-card__title"' . $attrs . '>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</a>';
		$html .= '<span class="bid-card__meta">' . esc_html( $meta ) . '</span>';
		$html .= '<a class="bid-card__cta"' . $attrs . ' tabindex="-1" aria-hidden="true">' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '<sup class="bid-shelf__mark">*</sup></a>';
		return $html . '</span></div></li>';
	}
}
