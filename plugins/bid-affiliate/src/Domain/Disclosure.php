<?php
/**
 * Werbekennzeichnung für Partnerlinks.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Domain;

/**
 * Reine Logik: erkennt Partnerlinks im Fließtext, ergänzt rel="sponsored" und setzt
 * direkt hinter jeden Link sichtbar „Anzeige“ (Abmahn-Checkliste, Punkt 1).
 *
 * Erkannt wird ein Link an rel="sponsored", am Attribut `data-bid-partner` oder an der
 * Zieladresse (bekannte Partner- und Tracking-Domains, Filter `bid_affiliate_link_hosts`).
 */
final class Disclosure {

	public const LABEL_CLASS = 'bid-ad-label';

	/**
	 * Hosts, die sicher Partner- oder Tracking-Links sind (inklusive Subdomains).
	 *
	 * @var list<string>
	 */
	public const HOSTS = array(
		'amazon.de',
		'amzn.to',
		'amzn.eu',
		'awin1.com',
		'adcell.de',
		'adcell.com',
		'anrdoezrs.net',
		'dpbolvw.net',
		'jdoqocy.com',
		'kqzyfj.com',
		'tkqlhce.com',
		'tradetracker.net',
		'tradedoubler.com',
	);

	/**
	 * Wortlaut des Amazon-Pflichthinweises (Betriebsvereinbarung §5).
	 */
	public static function amazon_sentence(): string {
		return __( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', 'bid-affiliate' );
	}

	/**
	 * Hinweis am Seitenende. Ergänzt, nicht ersetzt die Kennzeichnung direkt am Link.
	 *
	 * @param bool $amazon Amazon ist als Partner eingeschaltet.
	 */
	public static function footer_text( bool $amazon ): string {
		$text = __( 'Mit „Anzeige“ gekennzeichnete Links und Boxen sind Partnerlinks. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'bid-affiliate' );
		return $amazon ? $text . ' ' . self::amazon_sentence() : $text;
	}

	/**
	 * Ist die Adresse ein bekannter Partner- oder Tracking-Link?
	 *
	 * @param string   $url   Adresse.
	 * @param string[] $hosts Bekannte Hosts.
	 */
	public static function is_partner_url( string $url, array $hosts ): bool {
		$host = strtolower( (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		foreach ( $hosts as $known ) {
			$known = strtolower( trim( $known ) );
			if ( '' !== $known && ( $host === $known || str_ends_with( $host, '.' . $known ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Kennzeichnet alle Partnerlinks eines HTML-Abschnitts.
	 *
	 * Links, hinter denen schon ein Hinweis steht, und Links mit `data-bid-no-label`
	 * (z. B. in Boxen, die selbst „Anzeige“ tragen) bekommen keinen zweiten Hinweis.
	 *
	 * @param string   $html  HTML.
	 * @param string[] $hosts Bekannte Hosts.
	 */
	public static function label_links( string $html, array $hosts = self::HOSTS ): string {
		if ( ! str_contains( $html, '<a' ) ) {
			return $html;
		}
		$label = '<span class="' . self::LABEL_CLASS . '">' . esc_html__( 'Anzeige', 'bid-affiliate' ) . '</span>';
		$out   = preg_replace_callback(
			'#(<a\b[^>]*>)(.*?</a>)(\s*<span class="' . self::LABEL_CLASS . '")?#is',
			static function ( array $m ) use ( $hosts, $label ): string {
				$open    = $m[1];
				$href    = preg_match( '#\bhref\s*=\s*(["\'])(.*?)\1#is', $open, $h ) ? $h[2] : '';
				$rel     = preg_match( '#\brel\s*=\s*(["\'])(.*?)\1#is', $open, $r ) ? strtolower( $r[2] ) : '';
				$partner = str_contains( $open, 'data-bid-partner' )
					|| 1 === preg_match( '/\bsponsored\b/', $rel )
					|| ( '' !== $href && self::is_partner_url( $href, $hosts ) );
				if ( ! $partner ) {
					return $m[0];
				}
				// Schon gekennzeichnet oder Box mit eigener Kennzeichnung: nur rel ergänzen.
				if ( isset( $m[3] ) || str_contains( $open, 'data-bid-no-label' ) ) {
					return self::with_rel( $open ) . $m[2] . ( $m[3] ?? '' );
				}
				return self::with_rel( $open ) . $m[2] . ' ' . $label;
			},
			$html
		);
		return null === $out ? $html : $out;
	}

	/**
	 * Ergänzt im öffnenden Tag rel um sponsored, nofollow und noopener.
	 *
	 * @param string $open Öffnendes a-Tag.
	 */
	public static function with_rel( string $open ): string {
		$need = array( 'sponsored', 'nofollow', 'noopener' );
		if ( preg_match( '#\brel\s*=\s*(["\'])(.*?)\1#is', $open, $r ) ) {
			$have = preg_split( '/\s+/', strtolower( trim( $r[2] ) ) );
			$have = is_array( $have ) ? array_filter( $have ) : array();
			$all  = implode( ' ', array_unique( array_merge( $have, $need ) ) );
			return str_replace( $r[0], 'rel="' . esc_attr( $all ) . '"', $open );
		}
		return (string) preg_replace( '#^<a\b#i', '<a rel="' . implode( ' ', $need ) . '"', $open );
	}
}
