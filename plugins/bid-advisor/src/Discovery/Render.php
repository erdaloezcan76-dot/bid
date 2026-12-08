<?php
/**
 * HTML der Entdeckungsbereiche.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor\Discovery;

/**
 * Ein Abschnitt je Bereich. Karten tragen `data-bid-world`, damit die lokale Interessenauswahl
 * sie im Browser nach vorn sortiert, ohne dass der Server etwas über den Besuch erfährt.
 */
final class Render {

	/**
	 * Alle aktiven Bereiche mit genug Treffern.
	 *
	 * @param array<int, array<string, mixed>> $areas   Bereiche in Reihenfolge.
	 * @param callable                         $resolve Liefert je Bereich `label` und `items`.
	 */
	public static function all( array $areas, callable $resolve ): string {
		$html = '';
		foreach ( $areas as $area ) {
			/**
			 * Bereich an dieser Stelle zeigen? Das Theme blendet z. B. „Neu bei uns“ auf der Startseite aus,
			 * weil dort schon „Frisch erschienen“ steht.
			 *
			 * @param bool   $active Aktiv laut Einstellung.
			 * @param string $slug   Schlüssel des Bereichs.
			 */
			if ( ! apply_filters( 'bid_advisor_area_active', ! empty( $area['active'] ), (string) ( $area['slug'] ?? '' ) ) ) {
				continue;
			}
			$result = $resolve( $area );
			$items  = is_array( $result ) && is_array( $result['items'] ?? null ) ? array_values( $result['items'] ) : array();
			if ( count( $items ) < (int) $area['min'] ) {
				continue; // Zu wenig belegte Treffer: Bereich erscheint nicht.
			}
			if ( ! in_array( $area['criterion'] ?? '', array( 'latest', 'clicks' ), true ) ) {
				$items = self::by_popularity( $items );
			}
			// Nur die ersten Treffer (Einstellung „Zeigen“), der Rest bleibt über das Format oder die Liste erreichbar.
			$items = array_slice( $items, 0, max( 1, (int) ( $area['show'] ?? Areas::SHOW ) ) );
			$html .= self::area( (string) $area['slug'], (string) ( $result['label'] ?? $area['label'] ), $items );
		}
		return $html;
	}

	/**
	 * Treffer nach Beliebtheit ordnen, wenn bid-affiliate das anbietet (Filter `bid_popularity_order`, ADR-0015).
	 * „Neu“ bleibt nach Datum und „Häufig geklickt“ nach Klicks geordnet; ohne Daten bleibt alles, wie es ist.
	 *
	 * @param list<array<string, mixed>> $items Treffer.
	 * @return list<array<string, mixed>>
	 */
	public static function by_popularity( array $items ): array {
		$keys = array();
		foreach ( $items as $index => $item ) {
			$id             = (int) ( $item['id'] ?? 0 );
			$keys[ $index ] = $id > 0 ? 'p' . $id : '';
		}
		/**
		 * Schlüssel nach Beliebtheit ordnen.
		 *
		 * @param string[] $keys    Schlüssel (p + Inhalts-ID) in redaktioneller Reihenfolge.
		 * @param string   $context Stelle.
		 */
		$known = array_values( array_filter( $keys ) );
		$order = apply_filters( 'bid_popularity_order', $known, 'discover' );
		if ( ! is_array( $order ) || array_values( $order ) === $known ) {
			return $items;
		}
		$by_key = array();
		$rest   = array();
		foreach ( $items as $index => $item ) {
			if ( '' === $keys[ $index ] || isset( $by_key[ $keys[ $index ] ] ) ) {
				$rest[] = $item;
			} else {
				$by_key[ $keys[ $index ] ] = $item;
			}
		}
		$sorted = array();
		foreach ( $order as $key ) {
			if ( is_string( $key ) && isset( $by_key[ $key ] ) ) {
				$sorted[] = $by_key[ $key ];
				unset( $by_key[ $key ] );
			}
		}
		return array_merge( $sorted, array_values( $by_key ), $rest );
	}

	/**
	 * Ein Bereich.
	 *
	 * @param string                     $slug  Schlüssel.
	 * @param string                     $label Überschrift.
	 * @param list<array<string, mixed>> $items Treffer.
	 */
	public static function area( string $slug, string $label, array $items ): string {
		$id = 'bid-discover-' . $slug;

		/**
		 * Überschriftenebene der Bereiche (h2 oder h3). Das Theme setzt h3, wenn es eine eigene H2 darüber stellt.
		 *
		 * @param string $tag Standard h2.
		 */
		$tag   = 'h3' === apply_filters( 'bid_advisor_area_heading', 'h2' ) ? 'h3' : 'h2';
		$html  = sprintf( '<section class="bid-discover" data-bid-area="%1$s" data-bid-box="discover-%1$s" aria-labelledby="%2$s"><%4$s class="bid-discover__title" id="%2$s">%3$s</%4$s><ul class="bid-discover__list" data-bid-world-list>', esc_attr( $slug ), esc_attr( $id ), esc_html( $label ), $tag );
		$cards = array_map( array( self::class, 'card' ), $items );

		/**
		 * Karten eines Bereichs vor der Ausgabe, z. B. um gekennzeichnete Produktkarten einzustreuen.
		 * Jeder Eintrag ist ein fertiges, escaptes li-Element.
		 *
		 * @param string[] $cards Karten.
		 * @param string   $slug  Schlüssel des Bereichs.
		 */
		$filtered = apply_filters( 'bid_advisor_area_cards', $cards, $slug );
		if ( is_array( $filtered ) ) {
			$cards = array_values( array_filter( $filtered, 'is_string' ) );
		}
		return $html . implode( '', $cards ) . '</ul></section>';
	}

	/**
	 * Eine Karte.
	 *
	 * @param array<string, mixed> $item Treffer.
	 */
	public static function card( array $item ): string {
		/**
		 * Eigene Darstellung einer Karte (z. B. vom Theme). Leer lässt die Standardkarte stehen.
		 *
		 * @param string               $html Karte oder leer.
		 * @param array<string, mixed> $item Eintrag.
		 */
		$custom = apply_filters( 'bid_advisor_card', '', $item );
		if ( is_string( $custom ) && '' !== $custom ) {
			return $custom;
		}
		$format  = (string) ( $item['format'] ?? '' );
		$excerpt = (string) ( $item['excerpt'] ?? '' );
		return sprintf(
			'<li class="bid-card" data-bid-world="%1$s"%7$s><a href="%2$s">%6$s%3$s<strong class="bid-card__title">%4$s</strong>%5$s</a></li>',
			esc_attr( (string) ( $item['world'] ?? '' ) ),
			esc_url( (string) ( $item['url'] ?? '' ) ),
			'' === $format ? '' : '<span class="bid-card__format">' . esc_html( $format ) . '</span>',
			esc_html( (string) ( $item['title'] ?? '' ) ),
			'' === $excerpt ? '' : '<span class="bid-card__excerpt">' . esc_html( $excerpt ) . '</span>',
			self::media( (int) ( $item['id'] ?? 0 ) ),
			(int) ( $item['id'] ?? 0 ) > 0 ? ' data-bid-item="p' . (int) $item['id'] . '"' : ''
		);
	}

	/**
	 * Beitragsbild einer Karte; ohne Bild eine ruhige Fläche.
	 *
	 * @param int $post_id Inhalt.
	 */
	public static function media( int $post_id ): string {
		$image = $post_id > 0 && function_exists( 'get_the_post_thumbnail' ) ? (string) get_the_post_thumbnail( $post_id, 'medium_large', array( 'loading' => 'lazy' ) ) : '';
		if ( '' === $image ) {
			return '<span class="bid-card__media bid-card__media--empty" aria-hidden="true"></span>';
		}
		return '<span class="bid-card__media">' . wp_kses_post( $image ) . '</span>';
	}
}
