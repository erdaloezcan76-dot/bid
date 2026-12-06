<?php
/**
 * Steckbrief-Vergleich von 2 bis 3 Amazon-Produkten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Kurzcode `[bid_amazon_vergleich asins="B0…,B0…,B0…" titel="…"]`: Tabelle mit den Angaben, die Amazon
 * zu den Produkten liefert (Marke, Modell, Farbe, Größe, Maße, Gewicht, Stückzahl, Energieeffizienz,
 * Garantie, Varianten, Merkmale). Nur echte Felder: Eine Zeile erscheint nur, wenn mindestens ein Produkt
 * dafür einen Wert hat. Kein Preis, keine Sterne, kein Sieger, keine Wertung (ADR-0003, Lizenz 2(c)(v)).
 * Mit weniger als zwei gültigen Produkten erscheint nichts.
 */
final class Compare {

	public const SHORTCODE = 'bid_amazon_vergleich';
	public const MAX       = 3;
	public const MIN       = 2;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( 'save_post', array( self::class, 'track_from_post' ), 10, 2 );
	}

	/**
	 * Kurzcode ausgeben.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'asins' => '',
				'titel' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		if ( ! Formats::on( 'compare' ) || ! Box::amazon_enabled() ) {
			return '';
		}
		$rows = array_slice( Shelf::valid_rows( self::asins( (string) $atts['asins'] ) ), 0, self::MAX );
		if ( count( $rows ) < self::MIN ) {
			return '';
		}
		$variants = array();
		foreach ( $rows as $row ) {
			$variants[ (string) $row['asin'] ] = Variants::line( $row );
		}
		Extras::mark( array_column( $rows, 'asin' ) );
		do_action( 'bid_amazon_rendered' );
		return self::html( $rows, sanitize_text_field( (string) $atts['titel'] ), (bool) apply_filters( 'bid_external_images_allowed', false ), $variants );
	}

	/**
	 * ASINs aus dem Attribut (Komma oder Leerzeichen), höchstens drei.
	 *
	 * @param string $value Attribut.
	 * @return list<string>
	 */
	public static function asins( string $value ): array {
		return array_slice( Shelf::asin_list( (array) preg_split( '/[\s,;]+/', $value ) ), 0, self::MAX );
	}

	/**
	 * Alle ASINs aus Vergleichen im Inhalt (für die stündliche Aktualisierung).
	 *
	 * @param string $content Inhalt.
	 * @return list<string>
	 */
	public static function asins_in( string $content ): array {
		preg_match_all( '/\[' . self::SHORTCODE . '\b[^\]]*\basins=["\']?([A-Za-z0-9,;\s]+)/', $content, $matches );
		$list = array();
		foreach ( $matches[1] as $value ) {
			$list = array_merge( $list, self::asins( (string) $value ) );
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * ASINs beim Speichern in die Pflege nehmen.
	 *
	 * @param int      $post_id Beitrag.
	 * @param \WP_Post $post    Beitrag.
	 */
	public static function track_from_post( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		foreach ( self::asins_in( (string) $post->post_content ) as $asin ) {
			Store::track( $asin );
		}
	}

	/**
	 * Tabellenzeilen: Bezeichnung und je Produkt ein Wert (leer = keine Angabe). Zeilen, die bei allen
	 * Produkten leer sind, fallen weg (ohne WordPress testbar bis auf die Übersetzung).
	 *
	 * @param list<array<string, mixed>> $rows     Produkte.
	 * @param array<string, string>      $variants „Gibt's auch in …“ je ASIN.
	 * @return list<array{key: string, label: string, values: list<string|list<string>>}>
	 */
	public static function table( array $rows, array $variants = array() ): array {
		$labels = array(
			'brand'        => __( 'Marke', 'bid-sources' ),
			'model'        => __( 'Modell', 'bid-sources' ),
			'color'        => __( 'Farbe', 'bid-sources' ),
			'size'         => __( 'Größe', 'bid-sources' ),
			'dimensions'   => __( 'Maße (L × B × H)', 'bid-sources' ),
			'weight'       => __( 'Gewicht', 'bid-sources' ),
			'unit_count'   => __( 'Stück im Paket', 'bid-sources' ),
			'energy_class' => __( 'Energieeffizienzklasse', 'bid-sources' ),
			'warranty'     => __( 'Garantie laut Hersteller', 'bid-sources' ),
			'variants'     => __( 'Gibt’s bei Amazon in', 'bid-sources' ),
			'features'     => __( 'Merkmale laut Amazon', 'bid-sources' ),
		);
		$table  = array();
		foreach ( $labels as $key => $label ) {
			$values = array();
			$filled = false;
			foreach ( $rows as $row ) {
				$value    = self::value( $row, $key, $variants );
				$filled   = $filled || ( is_array( $value ) ? array() !== $value : '' !== $value );
				$values[] = $value;
			}
			if ( $filled ) {
				$table[] = array(
					'key'    => $key,
					'label'  => $label,
					'values' => $values,
				);
			}
		}
		return $table;
	}

	/**
	 * Ein Wert einer Produktzeile.
	 *
	 * @param array<string, mixed>  $row      Produkt.
	 * @param string                $key      Feld.
	 * @param array<string, string> $variants „Gibt's auch in …“ je ASIN.
	 * @return string|list<string>
	 */
	private static function value( array $row, string $key, array $variants ): string|array {
		if ( 'brand' === $key ) {
			return trim( (string) ( $row['brand'] ?? '' ) );
		}
		if ( 'variants' === $key ) {
			return (string) ( $variants[ (string) ( $row['asin'] ?? '' ) ] ?? '' );
		}
		if ( 'features' === $key ) {
			$list = json_decode( (string) ( $row['features'] ?? '[]' ), true );
			return is_array( $list ) ? array_values( array_slice( array_filter( $list, static fn( $item ): bool => is_string( $item ) && '' !== $item ), 0, 3 ) ) : array();
		}
		$specs = json_decode( (string) ( $row['specs'] ?? '{}' ), true );
		return is_array( $specs ) && is_string( $specs[ $key ] ?? null ) ? trim( $specs[ $key ] ) : '';
	}

	/**
	 * Tabelle als HTML.
	 *
	 * @param list<array<string, mixed>> $rows     Produkte.
	 * @param string                     $title    Überschrift (leer = Standard).
	 * @param bool                       $images   Bilder direkt zeigen.
	 * @param array<string, string>      $variants „Gibt's auch in …“ je ASIN.
	 */
	public static function html( array $rows, string $title, bool $images, array $variants = array() ): string {
		$id    = 'bid-compare-' . substr( md5( implode( ',', array_column( $rows, 'asin' ) ) ), 0, 8 );
		$title = '' !== $title ? $title : __( 'Steckbriefe nebeneinander', 'bid-sources' );
		$html  = '<section class="bid-compare" data-bid-source="amazon" aria-labelledby="' . esc_attr( $id ) . '">';
		$html .= '<div class="bid-compare__head"><span class="bid-shelf__ad">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>';
		$html .= '<h3 class="bid-compare__title" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h3>';
		$html .= '<p class="bid-compare__note">' . esc_html__( 'Alle Angaben stammen so von Amazon, wir prüfen und bewerten sie nicht. Kein Test, kein Sieger. Fehlt eine Angabe, liefert Amazon sie nicht. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ) . '</p>';
		$html .= Shelf::consent_hint( $images ) . '</div>';
		$html .= '<div class="bid-compare__scroll" role="region" tabindex="0" aria-label="' . esc_attr( $title ) . '"><table class="bid-compare__table"><thead><tr><td></td>';
		foreach ( $rows as $row ) {
			$link  = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon"', esc_url( Parser::https_url( $row['detail_url'] ?? '' ) ) );
			$html .= '<th scope="col">' . Shelf::media( $row, $images, 'bid-compare__image' ) . '<a class="bid-compare__name"' . $link . '>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</a></th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( self::table( $rows, $variants ) as $line ) {
			$html .= '<tr class="bid-compare__row bid-compare__row--' . esc_attr( $line['key'] ) . '"><th scope="row">' . esc_html( $line['label'] ) . '</th>';
			foreach ( $line['values'] as $value ) {
				if ( is_array( $value ) ) {
					$html .= '<td>' . ( array() === $value ? self::empty_cell() : '<ul>' . implode( '', array_map( static fn( string $item ): string => '<li>' . esc_html( $item ) . '</li>', $value ) ) . '</ul>' ) . '</td>';
				} else {
					$html .= '<td>' . ( '' === $value ? self::empty_cell() : esc_html( $value ) ) . '</td>';
				}
			}
			$html .= '</tr>';
		}
		$html .= '<tr class="bid-compare__row bid-compare__row--link"><td></td>';
		foreach ( $rows as $row ) {
			$link  = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon"', esc_url( Parser::https_url( $row['detail_url'] ?? '' ) ) );
			$html .= '<td><a class="bid-shelf__button"' . $link . '>' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '<sup class="bid-shelf__mark">*</sup></a></td>';
		}
		$html .= '</tr></tbody></table></div>';
		return $html . Shelf::disclosure( Shelf::ad_page_url() ) . '</section>';
	}

	/**
	 * Zelle ohne Angabe.
	 */
	private static function empty_cell(): string {
		return '<span class="bid-compare__none" aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__( 'keine Angabe', 'bid-sources' ) . '</span>';
	}
}
