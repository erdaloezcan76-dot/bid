<?php
/**
 * Feed-Quellen der Partner.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Feeds;

/**
 * Welche Partner einen Feed haben, wo die Feed-Adresse steht und welche Link-Domains erlaubt sind.
 *
 * Die Feed-Adresse enthält bei Awin den persönlichen API-Schlüssel. Sie steht deshalb nur als
 * Konstante in wp-config.php oder als Umgebungsvariable, nie in der Datenbank, im Admin oder im
 * Repository (CLAUDE.md, Abschnitt Sicherheit). Name: `BID_FEED_URL_<SCHLÜSSEL>`, z. B.
 * `BID_FEED_URL_AWIN_BEISPIELSHOP` für den Partner `awin-beispielshop`.
 */
final class Source {

	public const OPTION_INTERVAL    = 'bid_feed_interval_hours';
	public const DEFAULT_INTERVAL   = 24;
	public const NETWORKS_WITH_FEED = array( 'awin', 'adcell', 'direct', 'other' );

	/**
	 * Erlaubte Link-Domains je Netzwerk. Tracking-Links bleiben unverändert (ADR-0003),
	 * deshalb wird nur geprüft, ob sie zum Netzwerk gehören.
	 */
	public const NETWORK_HOSTS = array(
		'awin'   => array( 'awin1.com', 'awin.com' ),
		'adcell' => array( 'adcell.de', 'adcell.com' ),
	);

	/**
	 * Name der Konstante für einen Partner.
	 *
	 * @param string $slug Partnerschlüssel.
	 */
	public static function constant_name( string $slug ): string {
		return 'BID_FEED_URL_' . strtoupper( (string) preg_replace( '/[^A-Za-z0-9]+/', '_', $slug ) );
	}

	/**
	 * Feed-Adresse eines Partners, leer wenn nicht gesetzt oder nicht HTTPS. Wird nie ausgegeben.
	 *
	 * @param string $slug Partnerschlüssel.
	 */
	public static function url( string $slug ): string {
		$name  = self::constant_name( $slug );
		$value = defined( $name ) ? constant( $name ) : getenv( $name );
		$value = is_string( $value ) ? trim( $value ) : '';
		return self::is_https( $value ) ? $value : '';
	}

	/**
	 * Ist das eine HTTPS-Adresse mit Host?
	 *
	 * @param string $url Adresse.
	 */
	public static function is_https( string $url ): bool {
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Funktion, ohne WordPress testbar.
		return is_array( $parts ) && 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) ) && '' !== (string) ( $parts['host'] ?? '' );
	}

	/**
	 * Gehört die Adresse zu einer der Domains (auch Subdomains)?
	 *
	 * @param string   $url   Adresse.
	 * @param string[] $hosts Erlaubte Domains; leer = jede HTTPS-Adresse.
	 */
	public static function url_matches_hosts( string $url, array $hosts ): bool {
		if ( ! self::is_https( $url ) ) {
			return false;
		}
		if ( array() === $hosts ) {
			return true;
		}
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		foreach ( $hosts as $allowed ) {
			$allowed = strtolower( trim( $allowed ) );
			if ( '' !== $allowed && ( $host === $allowed || str_ends_with( $host, '.' . $allowed ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Erlaubte Link-Domains eines Partners.
	 *
	 * @param string $slug    Partnerschlüssel.
	 * @param string $network Netzwerk.
	 * @return string[]
	 */
	public static function hosts( string $slug, string $network ): array {
		$hosts = self::NETWORK_HOSTS[ $network ] ?? array();
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Erlaubte Link-Domains eines Partner-Feeds.
			 *
			 * @param string[] $hosts   Domains.
			 * @param string   $slug    Partnerschlüssel.
			 * @param string   $network Netzwerk.
			 */
			$filtered = apply_filters( 'bid_feed_hosts', $hosts, $slug, $network );
			$hosts    = is_array( $filtered ) ? array_values( array_filter( $filtered, 'is_string' ) ) : $hosts;
		}
		return $hosts;
	}

	/**
	 * Partner mit Feed: eingeschaltet, nicht Amazon. Ohne bid-affiliate: keine.
	 *
	 * @param bool $only_enabled Nur eingeschaltete Partner.
	 * @return list<array{slug: string, name: string, network: string, enabled: bool, show_prices: bool}>
	 */
	public static function partners( bool $only_enabled = true ): array {
		if ( ! function_exists( 'bid_affiliate_partners' ) ) {
			return array();
		}
		$partners = array();
		foreach ( bid_affiliate_partners() as $row ) {
			$network = (string) ( $row['network'] ?? '' );
			if ( ! in_array( $network, self::NETWORKS_WITH_FEED, true ) ) {
				continue;
			}
			if ( $only_enabled && empty( $row['enabled'] ) ) {
				continue;
			}
			$partners[] = array(
				'slug'        => (string) ( $row['slug'] ?? '' ),
				'name'        => (string) ( $row['name'] ?? '' ),
				'network'     => $network,
				'enabled'     => ! empty( $row['enabled'] ),
				'show_prices' => ! empty( $row['show_prices'] ),
			);
		}
		return $partners;
	}

	/**
	 * Ein Partner mit Feed (auch ausgeschaltet).
	 *
	 * @param string $slug Partnerschlüssel.
	 * @return array{slug: string, name: string, network: string, enabled: bool, show_prices: bool}|null
	 */
	public static function partner( string $slug ): ?array {
		foreach ( self::partners( false ) as $partner ) {
			if ( $partner['slug'] === $slug ) {
				return $partner;
			}
		}
		return null;
	}

	/**
	 * Abstand zwischen zwei Importen in Stunden (Einstellung, 1 bis 168).
	 */
	public static function interval_hours(): int {
		$value = function_exists( 'get_option' ) ? (int) get_option( self::OPTION_INTERVAL, self::DEFAULT_INTERVAL ) : self::DEFAULT_INTERVAL;
		return max( 1, min( 168, $value ) );
	}
}
