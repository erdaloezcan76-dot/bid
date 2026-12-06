<?php
/**
 * Amazon-Produktbox.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Shortcode `[bid_amazon asin="B0…"]`. Eigene Vorlage nur für Amazon, ohne Preis, Link direkt zu Amazon.
 *
 * Ohne gültige Daten oder wenn Amazon als Partner abgeschaltet ist, wird nichts ausgegeben.
 * Bilder kommen direkt nur, wenn der Filter `bid_external_images_allowed` es erlaubt; sonst lädt ein Platzhalter sie nach Klick.
 */
final class Box {

	public const SHORTCODE    = 'bid_amazon';
	public const MAX_FEATURES = 3;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( 'save_post', array( self::class, 'track_from_post' ), 10, 2 );
	}

	/**
	 * Shortcode ausgeben.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts = shortcode_atts( array( 'asin' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		if ( ! self::amazon_enabled() ) {
			return '';
		}
		$row = Store::get( (string) $atts['asin'] );
		if ( null === $row ) {
			return '';
		}
		// Externe Bilder erst nach Einwilligung (Filter `bid_external_images_allowed`).
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		do_action( 'bid_amazon_rendered' );
		return self::html( $row, $images );
	}

	/**
	 * Ist Amazon als Partner eingeschaltet, in der Welt freigegeben und auf der Seite nicht aus? Ohne bid-affiliate: nein (sicherer Standard).
	 */
	public static function amazon_enabled(): bool {
		if ( ! function_exists( 'bid_affiliate_partners' ) ) {
			return false;
		}
		foreach ( bid_affiliate_partners() as $partner ) {
			if ( 'amazon' !== ( $partner['network'] ?? '' ) || empty( $partner['enabled'] ) ) {
				continue;
			}
			// Freigabe der Produktwelt und Schalter der Seite (bid-affiliate).
			if ( ! function_exists( 'bid_affiliate_partner_active' ) || bid_affiliate_partner_active( (string) $partner['slug'], (int) get_the_ID() ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * HTML der Box.
	 *
	 * @param array<string, mixed> $row    Gültige Zeile aus dem Speicher.
	 * @param bool                 $images Bild per Link zeigen.
	 */
	public static function html( array $row, bool $images = false ): string {
		$url = Parser::https_url( $row['detail_url'] ?? '' );
		if ( '' === $url ) {
			return '';
		}
		$title    = (string) ( $row['title'] ?? '' );
		$features = json_decode( (string) ( $row['features'] ?? '[]' ), true );
		$features = is_array( $features ) ? array_slice( array_filter( $features, 'is_string' ), 0, self::MAX_FEATURES ) : array();
		$image    = $images ? Parser::https_url( $row['image_url'] ?? '' ) : '';
		$link     = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon" data-bid-no-label', esc_url( $url ) );

		$html  = '<div class="bid-amazon-box" data-bid-source="amazon" data-bid-box="amazon-box" data-bid-item="' . esc_attr( Popular::key( $row ) ) . '">';
		$html .= '<span class="bid-box__ad">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>';
		if ( '' !== $image ) {
			$html .= '<a class="bid-amazon-box__image"' . $link . '><img src="' . esc_url( $image ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" /></a>';
		} elseif ( function_exists( 'bid_core_external_image' ) ) {
			// Ohne Einwilligung ein Platzhalter, der das Bild erst nach Klick lädt (bid-core).
			$holder = bid_core_external_image( Parser::https_url( $row['image_url'] ?? '' ), $title, 'Amazon' );
			$html  .= '' === $holder ? '' : '<div class="bid-amazon-box__image">' . $holder . '</div>';
		}
		$html .= '<p class="bid-amazon-box__title"><a' . $link . '>' . esc_html( $title ) . '</a></p>';
		if ( '' !== (string) ( $row['brand'] ?? '' ) ) {
			$html .= '<p class="bid-amazon-box__brand">' . esc_html( (string) $row['brand'] ) . '</p>';
		}
		if ( array() !== $features ) {
			$html .= '<ul class="bid-amazon-box__features">';
			foreach ( $features as $feature ) {
				$html .= '<li>' . esc_html( $feature ) . '</li>';
			}
			$html .= '</ul>';
		}
		$html .= '<a class="bid-amazon-box__button"' . $link . '>' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '<sup class="bid-amazon-box__mark" aria-hidden="true">*</sup></a>';
		$html .= '<p class="bid-amazon-box__disclosure"><span aria-hidden="true">* </span>' . esc_html__( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', 'bid-sources' ) . ' ' . esc_html__( 'Produktbilder und -angaben stammen von Amazon und können sich ändern.', 'bid-sources' ) . '</p>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * ASINs aus Shortcodes eines Beitrags zur Pflege vormerken.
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
	 * ASINs in Shortcodes eines Textes.
	 *
	 * @param string $content Inhalt.
	 * @return list<string>
	 */
	public static function asins_in( string $content ): array {
		preg_match_all( '/\[' . self::SHORTCODE . '\b[^\]]*\basin=["\']?([A-Za-z0-9]{10})/', $content, $matches );
		$asins = array_filter( array_map( array( Parser::class, 'asin' ), $matches[1] ) );
		return array_values( array_unique( $asins ) );
	}
}
