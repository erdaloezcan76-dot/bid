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

	public const TOKEN_URL      = 'https://api.amazon.co.uk/auth/o2/token';
	public const ITEMS_URL      = 'https://creatorsapi.amazon/catalog/v1/getItems';
	public const SEARCH_URL     = 'https://creatorsapi.amazon/catalog/v1/searchItems';
	public const VARIATIONS_URL = 'https://creatorsapi.amazon/catalog/v1/getVariations';

	public const TOKEN_TRANSIENT = 'bid_amazon_token';
	public const PAUSE_TRANSIENT = 'bid_amazon_pause';
	public const LIMIT_OPTION    = 'bid_amazon_daily_limit';
	public const DEFAULT_LIMIT   = 8640;

	public const TOKEN_URL_CONSTANT = 'BID_AMAZON_TOKEN_URL';
	public const LAST_ERROR         = 'bid_amazon_last_error';
	public const LAST_OK            = 'bid_amazon_last_ok';

	/**
	 * Artikel zu bis zu zehn ASINs.
	 *
	 * @param string[] $asins ASINs.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string, variations?: array{count: int, dimensions: list<array{name: string, label: string, values: list<string>}>}}
	 */
	public static function get_items( array $asins ): array {
		if ( array() === $asins ) {
			return self::result( true );
		}
		return self::request( self::ITEMS_URL, Request::items( $asins, Credentials::get( Credentials::TAG ) ) );
	}

	/**
	 * Varianten eines Elternprodukts (Farben, Größen), erste Seite. Ergebnis unter `variations`.
	 *
	 * @param string|int $parent_asin Eltern-ASIN.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string, variations?: array{count: int, dimensions: list<array{name: string, label: string, values: list<string>}>}}
	 */
	public static function get_variations( string|int $parent_asin ): array {
		$parent_asin = Parser::asin( $parent_asin );
		if ( '' === $parent_asin ) {
			return self::result( false, __( 'Eltern-ASIN fehlt.', 'bid-sources' ) );
		}
		return self::request( self::VARIATIONS_URL, Request::variations( $parent_asin, Credentials::get( Credentials::TAG ) ) );
	}

	/**
	 * Suchergebnisse in der Reihenfolge von Amazon.
	 *
	 * @param array{keywords?: string, browse_node?: string, search_index?: string, sort?: string, count?: int} $query Suche.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string, variations?: array{count: int, dimensions: list<array{name: string, label: string, values: list<string>}>}}
	 */
	public static function search_items( array $query ): array {
		if ( '' === trim( $query['keywords'] ?? '' ) && '' === trim( $query['browse_node'] ?? '' ) ) {
			return self::result( false, __( 'Suchbegriff oder Browse Node fehlt.', 'bid-sources' ) );
		}
		return self::request( self::SEARCH_URL, Request::search( $query, Credentials::get( Credentials::TAG ) ) );
	}

	/**
	 * Ist der Zugriff nach einer Drosselung pausiert?
	 *
	 * @phpstan-impure
	 */
	public static function paused(): bool {
		return false !== get_transient( self::PAUSE_TRANSIENT ) || Backoff::paused() || Throttle::full() || RunGuard::exhausted();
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
		$limit = is_numeric( $limit ) ? max( 0, (int) $limit ) : self::DEFAULT_LIMIT;
		// Mehrere Seiten teilen sich den Partnerzugang: diese Seite nutzt höchstens ihr eigenes Tagesbudget (Pace).
		return Pace::effective_limit( $limit, Pace::site_budget() );
	}

	/**
	 * Anfrage senden.
	 *
	 * @param string               $url  Adresse.
	 * @param array<string, mixed> $body Body.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string, variations?: array{count: int, dimensions: list<array{name: string, label: string, values: list<string>}>}}
	 */
	private static function request( string $url, array $body ): array {
		if ( ! Credentials::configured() ) {
			return self::result( false, __( 'Amazon-Zugangsdaten fehlen in wp-config.php.', 'bid-sources' ) );
		}
		if ( ! RunGuard::allows() ) {
			// Besucherseiten fragen nie selbst ab, und es läuft immer nur ein Hintergrundlauf mit festem Budget.
			return self::result( false, __( 'Amazon wird nur im Hintergrund abgefragt. Es geht im nächsten Lauf weiter.', 'bid-sources' ) );
		}
		if ( false !== get_transient( self::PAUSE_TRANSIENT ) || Backoff::paused() ) {
			return self::result( false, __( 'Amazon-Abfragen pausieren nach einer Störung. Es geht automatisch weiter.', 'bid-sources' ) );
		}
		$usage = self::usage();
		if ( ! $usage->allows( self::daily_limit() ) ) {
			return self::result( false, __( 'Tagesbudget dieser Seite für Amazon-Anfragen erreicht. Es geht morgen weiter.', 'bid-sources' ) );
		}
		$token = self::token();
		if ( '' === $token ) {
			return self::result( false, __( 'Anmeldung bei Amazon fehlgeschlagen. Bitte Zugangsdaten prüfen.', 'bid-sources' ) );
		}

		if ( ! Throttle::take() ) {
			return self::result( false, __( 'Für die nächsten Minuten sind genug Amazon-Anfragen gelaufen. Es geht automatisch weiter.', 'bid-sources' ) );
		}
		RunGuard::count();
		update_option( Usage::OPTION, $usage->increment()->to_array(), false );
		RunLog::progress();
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
			self::record_error( 'request', 0, $response->get_error_message() );
			self::failed( Backoff::SERVER );
			return self::result( false, __( 'Amazon ist nicht erreichbar.', 'bid-sources' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			self::record_error( 'request', 429, '' );
			self::failed( Backoff::THROTTLE, Backoff::retry_after( wp_remote_retrieve_header( $response, 'retry-after' ), time() ) );
			return self::result( false, __( 'Amazon drosselt gerade die Abfragen.', 'bid-sources' ) );
		}
		if ( 401 === $code || 403 === $code ) {
			delete_transient( self::TOKEN_TRANSIENT );
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		$json = is_array( $json ) ? $json : array();
		if ( $code >= 300 && ! isset( $json['itemsResult'] ) && ! isset( $json['itemResults'] ) && ! isset( $json['searchResult'] ) && ! isset( $json['variationsResult'] ) ) {
			$detail = self::api_message( $json );
			self::record_error( 'request', $code, $detail );
			self::failed( Backoff::kind( $code, $detail ) );
			/* translators: %d: HTTP-Statuscode. */
			$message = sprintf( __( 'Amazon antwortet mit Fehler %d.', 'bid-sources' ), $code );
			return self::result( false, '' !== $detail ? $message . ' ' . $detail : $message );
		}
		update_option( self::LAST_OK, gmdate( 'c' ), false );
		Backoff::success();
		return array(
			'ok'         => true,
			'items'      => Parser::items( $json ),
			'failed'     => Parser::failed( $json ),
			'message'    => '',
			'variations' => Parser::variations( $json ),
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
			self::token_url(),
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
		if ( is_wp_error( $response ) ) {
			self::record_error( 'token', 0, $response->get_error_message() );
			self::failed( Backoff::SERVER );
			return '';
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		$json = is_array( $json ) ? $json : array();
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$detail = self::api_message( $json );
			self::record_error( 'token', $code, $detail );
			// Abgelehnte Anmeldung zählt als Zugangsfehler (30 Minuten Pause, wachsend bis 6 Stunden).
			self::failed( in_array( $code, array( 400, 401, 403 ), true ) ? Backoff::AUTH : Backoff::kind( $code, $detail ) );
			return '';
		}
		$token = is_string( $json['access_token'] ?? null ) ? $json['access_token'] : '';
		if ( '' !== $token ) {
			$ttl = is_numeric( $json['expires_in'] ?? null ) ? (int) $json['expires_in'] : HOUR_IN_SECONDS;
			set_transient( self::TOKEN_TRANSIENT, $token, max( 60, $ttl - 120 ) );
		}
		return $token;
	}

	/**
	 * Adresse für das Zugangstoken. Standard: Europa (Zugangsdaten Version 3.2, gilt für amazon.de).
	 * Mit der Konstante `BID_AMAZON_TOKEN_URL` in wp-config.php änderbar, falls Amazon eine andere nennt.
	 */
	public static function token_url(): string {
		$url = defined( self::TOKEN_URL_CONSTANT ) ? constant( self::TOKEN_URL_CONSTANT ) : '';
		return is_string( $url ) && str_starts_with( $url, 'https://' ) ? $url : self::TOKEN_URL;
	}

	/**
	 * Lesbare Fehlermeldung aus einer Antwort von Amazon (ohne Zugangsdaten, höchstens 300 Zeichen).
	 *
	 * @param array<mixed> $json Antwort.
	 */
	public static function api_message( array $json ): string {
		$parts = array();
		foreach ( array( 'error', 'error_description', 'code', 'message', 'Message', 'reason' ) as $key ) {
			if ( isset( $json[ $key ] ) && is_scalar( $json[ $key ] ) ) {
				$parts[] = (string) $json[ $key ];
			}
		}
		$errors = $json['errors'] ?? ( $json['Errors'] ?? array() );
		foreach ( is_array( $errors ) ? array_slice( $errors, 0, 2 ) : array() as $error ) {
			if ( is_array( $error ) ) {
				foreach ( array( 'code', 'Code', 'message', 'Message' ) as $key ) {
					if ( isset( $error[ $key ] ) && is_scalar( $error[ $key ] ) ) {
						$parts[] = (string) $error[ $key ];
					}
				}
			}
		}
		$text = trim( (string) preg_replace( '/\s+/', ' ', strip_tags( implode( ' – ', array_unique( $parts ) ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, ohne WordPress testbar.
		return mb_substr( $text, 0, 300 );
	}

	/**
	 * Fehler zählen (Anfragen heute, davon Fehler) und je nach Art eine Pause setzen.
	 *
	 * @param string $kind        Fehlerart (leer = keine Pause).
	 * @param int    $retry_after Sekunden aus `Retry-After`.
	 */
	private static function failed( string $kind, int $retry_after = 0 ): void {
		update_option( Usage::OPTION, self::usage()->fail()->to_array(), false );
		Backoff::fail( $kind, $retry_after );
	}

	/**
	 * Letzten Fehler merken (für die Diagnose unter BrauchIchDoch → Produkte).
	 *
	 * @param string $step    token oder request.
	 * @param int    $code    HTTP-Status, 0 ohne Antwort.
	 * @param string $message Meldung von Amazon oder vom Server.
	 */
	private static function record_error( string $step, int $code, string $message ): void {
		update_option(
			self::LAST_ERROR,
			array(
				'time'    => gmdate( 'c' ),
				'step'    => $step,
				'code'    => $code,
				'message' => mb_substr( sanitize_text_field( $message ), 0, 300 ),
			),
			false
		);
	}

	/**
	 * Verbindung jetzt testen: frisches Token und eine kleine Suche (zählt als eine Anfrage).
	 *
	 * @return array{ok: bool, step: string, message: string, count: int}
	 */
	public static function test(): array {
		delete_transient( self::TOKEN_TRANSIENT );
		delete_transient( self::PAUSE_TRANSIENT );
		// Ausdrücklicher Test im Admin: Pause aufheben, eine erfolgreiche Antwort setzt alles zurück.
		Backoff::success();
		if ( ! Credentials::configured() ) {
			return array(
				'ok'      => false,
				'step'    => 'config',
				/* translators: %s: Namen der fehlenden Konstanten. */
				'message' => sprintf( __( 'In wp-config.php fehlt: %s. Achte auf die genaue Schreibweise und darauf, dass die Zeilen über „That’s all, stop editing!“ stehen.', 'bid-sources' ), implode( ', ', Credentials::missing() ) ),
				'count'   => 0,
			);
		}
		if ( '' === self::token() ) {
			$last = get_option( self::LAST_ERROR );
			$last = is_array( $last ) ? $last : array();
			return array(
				'ok'      => false,
				'step'    => 'token',
				/* translators: 1: HTTP-Status, 2: Meldung von Amazon. */
				'message' => sprintf( __( 'Amazon lehnt die Anmeldung ab (Status %1$d): %2$s', 'bid-sources' ), (int) ( $last['code'] ?? 0 ), (string) ( $last['message'] ?? '' ) ),
				'count'   => 0,
			);
		}
		$result = self::search_items(
			array(
				'keywords' => 'Socken',
				'count'    => 1,
			)
		);
		return array(
			'ok'      => $result['ok'] && array() !== $result['items'],
			'step'    => 'search',
			'message' => $result['ok']
				? ( array() !== $result['items'] ? __( 'Verbindung klappt: Amazon hat ein Produkt geliefert.', 'bid-sources' ) : __( 'Anmeldung klappt, aber die Suche lieferte kein Produkt.', 'bid-sources' ) )
				: $result['message'],
			'count'   => count( $result['items'] ),
		);
	}

	/**
	 * Leeres Ergebnis.
	 *
	 * @param bool   $ok      Erfolg.
	 * @param string $message Meldung.
	 * @return array{ok: bool, items: array<string, array<string, mixed>>, failed: list<string>, message: string, variations?: array{count: int, dimensions: list<array{name: string, label: string, values: list<string>}>}}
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
