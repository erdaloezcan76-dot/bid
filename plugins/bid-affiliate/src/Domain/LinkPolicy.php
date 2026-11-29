<?php
/**
 * Regeln für ausgehende Partnerlinks.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Domain;

/**
 * Amazon direkt, ohne Weiterleitung; Partner-Tracking unverändert (ADR-0003).
 */
final class LinkPolicy {

	public const REL = 'sponsored nofollow noopener';

	/**
	 * Erlaubte Amazon-Hosts.
	 *
	 * @var list<string>
	 */
	private const AMAZON_HOSTS = array( 'amazon.de', 'www.amazon.de', 'amzn.to', 'amzn.eu' );

	/**
	 * Zielverweis für den Link oder null, wenn er nicht ausgegeben werden darf.
	 *
	 * Der Link wird nie umgeschrieben und nie über eine eigene Adresse geleitet.
	 *
	 * @param Partner $partner Partner.
	 * @param string  $url     Link aus API oder Feed.
	 */
	public static function href( Partner $partner, string $url ): ?string {
		$url = trim( $url );
		if ( ! preg_match( '#^https://#i', $url ) ) {
			return null;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return null;
		}
		if ( $partner->is_amazon() ) {
			return in_array( $host, self::AMAZON_HOSTS, true ) ? $url : null;
		}
		return in_array( $host, self::AMAZON_HOSTS, true ) ? null : $url;
	}

	/**
	 * HTML-Attribute für einen Partnerlink.
	 *
	 * @param Partner $partner Partner.
	 * @return array<string, string>
	 */
	public static function attributes( Partner $partner ): array {
		return array(
			'rel'              => self::REL,
			'target'           => '_blank',
			'data-bid-partner' => $partner->slug,
		);
	}
}
