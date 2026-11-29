<?php
/**
 * Partner-Produktbox.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Feeds;

/**
 * Shortcode `[bid_partner partner="awin-beispielshop" id="12345"]`. Eigene Vorlage, getrennt von Amazon.
 *
 * Nichts wird ausgegeben, wenn der Partner aus ist, der Artikel fehlt, abgelaufen oder nicht lieferbar ist.
 * Der Tracking-Link bleibt unverändert. Ein Preis erscheint nur, wenn der Partner Preise freigeschaltet hat
 * (Einstellung je Partner, standardmäßig aus), und immer mit Datum.
 * Bilder kommen direkt nur, wenn der Filter `bid_external_images_allowed` es erlaubt; sonst lädt ein Platzhalter sie nach Klick.
 */
final class Box {

	public const SHORTCODE = 'bid_partner';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Shortcode ausgeben.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts    = shortcode_atts(
			array(
				'partner' => '',
				'id'      => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		$partner = Source::partner( sanitize_key( (string) $atts['partner'] ) );
		if ( null === $partner || ! $partner['enabled'] ) {
			return '';
		}
		// Freigabe der Produktwelt und Schalter der Seite (bid-affiliate).
		if ( function_exists( 'bid_affiliate_partner_active' ) && ! bid_affiliate_partner_active( $partner['slug'], (int) get_the_ID() ) ) {
			return '';
		}
		$row = Store::get( $partner['slug'], sanitize_text_field( (string) $atts['id'] ) );
		if ( null === $row ) {
			return '';
		}
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		return self::html( $row, $partner, $images );
	}

	/**
	 * Preis als Text („49,99 €“), leer ohne Preis.
	 *
	 * @param int|null $cents    Betrag in Cent.
	 * @param string   $currency Währung.
	 */
	public static function price_text( ?int $cents, string $currency ): string {
		if ( null === $cents || $cents <= 0 ) {
			return '';
		}
		$amount = number_format( $cents / 100, 2, ',', '.' );
		return 'EUR' === $currency ? $amount . ' €' : $amount . ' ' . $currency;
	}

	/**
	 * Hinweis unter dem Preis, mit Datum des Preisstands.
	 *
	 * @param string $imported_at Zeitpunkt des Imports (UTC, `Y-m-d H:i:s`).
	 */
	public static function price_note( string $imported_at ): string {
		$stamp = strtotime( substr( $imported_at, 0, 10 ) . ' UTC' );
		if ( '' === $imported_at || false === $stamp ) {
			return __( 'inkl. MwSt., ggf. zzgl. Versand. Der Preis kann sich geändert haben.', 'bid-sources' );
		}
		/* translators: %s: Datum des Preisstands. */
		return sprintf( __( 'inkl. MwSt., ggf. zzgl. Versand. Preis vom %s, kann sich geändert haben.', 'bid-sources' ), gmdate( 'd.m.Y', $stamp ) );
	}

	/**
	 * HTML der Box.
	 *
	 * @param array<string, mixed> $row     Gültige Zeile.
	 * @param array<string, mixed> $partner Partner (slug, name, network, show_prices).
	 * @param bool                 $images  Bild per Link zeigen.
	 */
	public static function html( array $row, array $partner, bool $images = false ): string {
		$url = (string) ( $row['tracking_url'] ?? '' );
		if ( ! Source::is_https( $url ) || empty( $row['in_stock'] ) ) {
			return '';
		}
		$title = (string) ( $row['title'] ?? '' );
		$image = $images && Source::is_https( (string) ( $row['image_url'] ?? '' ) ) ? (string) $row['image_url'] : '';
		$slug  = (string) ( $partner['slug'] ?? '' );
		$link  = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="%s" data-bid-no-label', esc_url( $url ), esc_attr( $slug ) );
		$feed  = in_array( (string) ( $partner['network'] ?? '' ), Source::NETWORKS_WITH_FEED, true );
		$price = $feed && ! empty( $partner['show_prices'] )
			? self::price_text( isset( $row['price_cents'] ) ? (int) $row['price_cents'] : null, (string) ( $row['currency'] ?? 'EUR' ) )
			: '';

		$html  = '<div class="bid-partner-box" data-bid-source="feed">';
		$html .= '<span class="bid-box__ad">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>';
		if ( '' !== $image ) {
			$html .= '<a class="bid-partner-box__image"' . $link . '><img src="' . esc_url( $image ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" /></a>';
		} elseif ( function_exists( 'bid_core_external_image' ) ) {
			// Ohne Einwilligung ein Platzhalter, der das Bild erst nach Klick lädt (bid-core).
			$holder = bid_core_external_image( (string) ( $row['image_url'] ?? '' ), $title, (string) ( $partner['name'] ?? $slug ) );
			$html  .= '' === $holder ? '' : '<div class="bid-partner-box__image">' . $holder . '</div>';
		}
		$html .= '<p class="bid-partner-box__title"><a' . $link . '>' . esc_html( $title ) . '</a></p>';
		if ( '' !== (string) ( $row['brand'] ?? '' ) ) {
			$html .= '<p class="bid-partner-box__brand">' . esc_html( (string) $row['brand'] ) . '</p>';
		}
		if ( '' !== $price ) {
			$html .= '<p class="bid-partner-box__price">' . esc_html( $price ) . '</p>';
			$html .= '<p class="bid-partner-box__note">' . esc_html( self::price_note( (string) ( $row['imported_at'] ?? '' ) ) ) . '</p>';
		}
		/* translators: %s: Name des Partners. */
		$html .= '<a class="bid-partner-box__button"' . $link . '>' . esc_html( sprintf( __( 'Bei %s ansehen', 'bid-sources' ), (string) ( $partner['name'] ?? $slug ) ) ) . '</a>';
		$html .= '</div>';
		return $html;
	}
}
