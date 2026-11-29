<?php
/**
 * Zugriff auf die Amazon Creators API.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Holt ein Zugangstoken, Artikel (getItems) und Suchergebnisse (searchItems).
 *
 * Ohne vollständige Zugangsdaten wird Amazon gar nicht aufgerufen; die Vorlagen zeigen dann die
 * Ersatzdarstellung oder blenden die Box aus. Zugangsdaten und Token erscheinen nie in Meldungen.
 * Jede Anfrage zählt gegen das Tageskontingent (Option `bid_amazon_daily_limit`, Standard 8.640).
 */
final class Client {

	public const TOKEN_URL  = 'https://api.amazon.co.uk/auth/o2/token';
	public const ITEMS_URL  = 'https://creatorsapi.amazon/catalog/v1/getItems';
	public const SEARCH_URL = 'https://creatorsapi.amazon/catalog/v1/searchItems';

	public const TOKEN_TRANSIENT = 'bid_amazon_token';
	public const PAUSE_TRANSIENT = 'bid_amazon_pause';
	public const LIMIT_OPTION    = 'bid_amazon_daily_limit';
	public const DEFAULT_LIMIT   = 8640;

	/**
	 * Artikel zu bis zu zehn ASINs.
	 *
	 * @param string[] $asins ASINs.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string}
	 */
	public static function get_items( array $asins ): array {
		if ( array() === $asins ) {
			return self::result( true );
		}
		return self::request( self::ITEMS_URL, Request::items( $asins, Credentials::get( Credentials::TAG ) ) );
	}

	/**
	 * Suchergebnisse in der Reihenfolge von Amazon.
	 *
	 * @param array{keywords?: string, browse_node?: string, search_index?: string, sort?: string, count?: int} $query Suche.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string}
	 */
	public static function search_items( array $query ): array {
		if ( '' === trim( $query['keywords'] ?? '' ) && '' === trim( $query['browse_node'] ?? '' ) ) {
			return self::result( false, __( 'Suchbegriff oder Browse Node fehlt.', 'bid-sources' ) );
		}
		return self::request( self::SEARCH_URL, Request::search( $query, Credentials::get( Credentials::TAG ) ) );
	}

	/**
	 * Ist der Zugriff nach einer Drosselung pausiert?
	 */
	public static function paused(): bool {
		return false !== get_transient( self::PAUSE_TRANSIENT );
	}

	/**
	 * Heutiger Zählerstand.
	 */
	public static function usage(): Usage {
		return Usage::from_stored( get_option( Usage::OPTION ), gmdate( 'Y-m-d' ) );
	}

	/**
	 * Tageskontingent aus den Einstellungen.
	 */
	public static function daily_limit(): int {
		$limit = get_option( self::LIMIT_OPTION, self::DEFAULT_LIMIT );
		return is_numeric( $limit ) ? max( 0, (int) $limit ) : self::DEFAULT_LIMIT;
	}

	/**
	 * Anfrage senden.
	 *
	 * @param string               $url  Adresse.
	 * @param array<string, mixed> $body Body.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string}
	 */
	private static function request( string $url, array $body ): array {
		if ( ! Credentials::configured() ) {
			return self::result( false, __( 'Amazon-Zugangsdaten fehlen in wp-config.php.', 'bid-sources' ) );
		}
		if ( self::paused() ) {
			return self::result( false, __( 'Amazon drosselt gerade die Abfragen.', 'bid-sources' ) );
		}
		$usage = self::usage();
		if ( ! $usage->allows( self::daily_limit() ) ) {
			return self::result( false, __( 'Tageskontingent für Amazon-Anfragen erreicht.', 'bid-sources' ) );
		}
		$token = self::token();
		if ( '' === $token ) {
			return self::result( false, __( 'Anmeldung bei Amazon fehlgeschlagen. Bitte Zugangsdaten prüfen.', 'bid-sources' ) );
		}

		update_option( Usage::OPTION, $usage->increment()->to_array(), false );
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
					'x-marketplace' => Request::MARKETPLACE,
				),
				'body'    => (string) wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::result( false, __( 'Amazon ist nicht erreichbar.', 'bid-sources' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			set_transient( self::PAUSE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );
			return self::result( false, __( 'Amazon drosselt gerade die Abfragen.', 'bid-sources' ) );
		}
		if ( 401 === $code || 403 === $code ) {
			delete_transient( self::TOKEN_TRANSIENT );
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		$json = is_array( $json ) ? $json : array();
		if ( $code >= 300 && ! isset( $json['itemsResult'] ) && ! isset( $json['itemResults'] ) && ! isset( $json['searchResult'] ) ) {
			/* translators: %d: HTTP-Statuscode. */
			return self::result( false, sprintf( __( 'Amazon antwortet mit Fehler %d.', 'bid-sources' ), $code ) );
		}
		return array(
			'ok'      => true,
			'items'   => Parser::items( $json ),
			'failed'  => Parser::failed( $json ),
			'message' => '',
		);
	}

	/**
	 * Zugangstoken, zwischengespeichert. Leer bei Fehler.
	 */
	private static function token(): string {
		$cached = get_transient( self::TOKEN_TRANSIENT );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => (string) wp_json_encode(
					array(
						'grant_type'    => 'client_credentials',
						'client_id'     => Credentials::get( Credentials::ID ),
						'client_secret' => Credentials::get( Credentials::SECRET ),
						'scope'         => 'creatorsapi::default',
					)
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$json  = json_decode( wp_remote_retrieve_body( $response ), true );
		$json  = is_array( $json ) ? $json : array();
		$token = is_string( $json['access_token'] ?? null ) ? $json['access_token'] : '';
		if ( '' !== $token ) {
			$ttl = is_numeric( $json['expires_in'] ?? null ) ? (int) $json['expires_in'] : HOUR_IN_SECONDS;
			set_transient( self::TOKEN_TRANSIENT, $token, max( 60, $ttl - 120 ) );
		}
		return $token;
	}

	/**
	 * Leeres Ergebnis.
	 *
	 * @param bool   $ok      Erfolg.
	 * @param string $message Meldung.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string}
	 */
	private static function result( bool $ok, string $message = '' ): array {
		return array(
			'ok'      => $ok,
			'items'   => array(),
			'failed'  => array(),
			'message' => $message,
		);
	}
}
