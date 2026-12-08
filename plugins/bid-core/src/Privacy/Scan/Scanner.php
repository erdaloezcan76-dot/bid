<?php
/**
 * Automatischer Datenschutz-Scan der eigenen Seiten.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy\Scan;

use BrauchIchDoch\Core\Privacy\Consent;

/**
 * Ruft regelmäßig und nach jeder Plugin- oder Theme-Änderung einige eigene Seiten wie ein
 * Besucher ohne Einwilligung ab (ohne Cookies) und meldet, was dabei gespeichert oder von
 * fremden Servern geladen würde. Unbekanntes erscheint als Warnung im Admin und auf Wunsch per E-Mail.
 *
 * Abschaltbar unter BrauchIchDoch → Datenschutz-Scan. Die Testumgebung lässt den Scan über einen
 * Einmal-Schlüssel (10 Minuten gültig, Kopfzeile `X-Bid-Privacy-Scan`) durch die Anmeldesperre,
 * diese Aufrufe werden nie zwischengespeichert.
 */
final class Scanner {

	public const SETTINGS = 'bid_privacy_scan_settings';
	public const RESULT   = 'bid_privacy_scan_result';
	public const KNOWN    = 'bid_privacy_known';
	public const NOTIFIED = 'bid_privacy_scan_notified';
	public const TOKEN    = 'bid_privacy_scan_token';
	public const HOOK     = 'bid_privacy_scan_run';
	public const SOON     = 'bid_privacy_scan_soon';
	public const HEADER   = 'X-Bid-Privacy-Scan';

	private const MAX_PAGES  = 14;
	private const MAX_ASSETS = 40;
	private const MAX_WHERE  = 5;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run_cron' ) );
		add_action( self::SOON, array( self::class, 'run_cron' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_filter( 'bid_staging_gate_pass', array( self::class, 'gate_pass' ) );
		add_action( 'template_redirect', array( self::class, 'mark_scan_request' ), -1 );
		add_filter( 'bid_legal_facts', array( self::class, 'legal_facts' ) );
		foreach ( array( 'activated_plugin', 'deactivated_plugin', 'switch_theme', 'upgrader_process_complete' ) as $hook ) {
			add_action( $hook, array( self::class, 'soon' ) );
		}
	}

	/**
	 * Einstellungen.
	 *
	 * @return array{enabled: bool, interval: string, mail: bool, urls: string[]}
	 */
	public static function settings(): array {
		$raw = get_option( self::SETTINGS, array() );
		return self::sanitize_settings( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Einstellungen bereinigen.
	 *
	 * @param array<string, mixed> $raw Eingabe.
	 * @return array{enabled: bool, interval: string, mail: bool, urls: string[]}
	 */
	public static function sanitize_settings( array $raw ): array {
		$urls = $raw['urls'] ?? array();
		if ( is_string( $urls ) ) {
			$urls = preg_split( '/\R/', $urls );
			$urls = false === $urls ? array() : $urls;
		}
		$clean = array();
		foreach ( is_array( $urls ) ? $urls : array() as $url ) {
			$url = trim( (string) $url );
			if ( 1 === preg_match( '#^https?://[^\s<>"\']+$#i', $url ) ) {
				$clean[] = $url;
			}
		}
		return array(
			'enabled'  => ! array_key_exists( 'enabled', $raw ) || (bool) $raw['enabled'],
			'interval' => in_array( $raw['interval'] ?? '', array( 'daily', 'weekly' ), true ) ? (string) $raw['interval'] : 'daily',
			'mail'     => ! array_key_exists( 'mail', $raw ) || (bool) $raw['mail'],
			'urls'     => array_slice( array_values( array_unique( $clean ) ), 0, 10 ),
		);
	}

	/**
	 * Regelmäßigen Lauf planen oder bei abgeschaltetem Scan entfernen.
	 */
	public static function schedule(): void {
		$settings = self::settings();
		$next     = wp_get_scheduled_event( self::HOOK );
		if ( ! $settings['enabled'] ) {
			if ( false !== $next ) {
				wp_clear_scheduled_hook( self::HOOK );
			}
			return;
		}
		if ( false !== $next && $next->schedule !== $settings['interval'] ) {
			wp_clear_scheduled_hook( self::HOOK );
			$next = false;
		}
		if ( false === $next ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, $settings['interval'], self::HOOK );
		}
	}

	/**
	 * Nach Plugin-, Theme- oder Listenänderung in zwei Minuten prüfen.
	 */
	public static function soon(): void {
		if ( self::settings()['enabled'] && ! wp_next_scheduled( self::SOON ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::SOON );
		}
	}

	/**
	 * Lauf aus dem Cron.
	 */
	public static function run_cron(): void {
		if ( self::settings()['enabled'] ) {
			self::run();
		}
	}

	/**
	 * Ist dieser Aufruf ein Scan mit gültigem Einmal-Schlüssel?
	 */
	public static function is_scan_request(): bool {
		$sent = isset( $_SERVER['HTTP_X_BID_PRIVACY_SCAN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_BID_PRIVACY_SCAN'] ) ) : '';
		if ( '' === $sent ) {
			return false;
		}
		$hash = get_transient( self::TOKEN );
		return is_string( $hash ) && '' !== $hash && hash_equals( $hash, hash( 'sha256', $sent ) );
	}

	/**
	 * Anmeldesperre der Testumgebung für den Scan öffnen (Filter aus bid-staging-gate).
	 *
	 * @param mixed $pass Bisheriger Wert.
	 */
	public static function gate_pass( mixed $pass ): bool {
		return (bool) $pass || self::is_scan_request();
	}

	/**
	 * Scan-Aufrufe nie zwischenspeichern, damit sie keine gesperrte Testseite in den Cache legen.
	 */
	public static function mark_scan_request(): void {
		if ( self::is_scan_request() ) {
			nocache_headers();
			do_action( 'litespeed_control_set_nocache', 'bid privacy scan' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook von LiteSpeed Cache.
		}
	}

	/**
	 * Eigene Hosts (Startseite und WordPress-Adresse).
	 *
	 * @return string[]
	 */
	public static function own_hosts(): array {
		$hosts = array();
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $url ) {
			$host = Analyzer::host( $url );
			if ( '' !== $host ) {
				$hosts[] = $host;
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Seiten, die geprüft werden: Startseite, Rechtstexte, je eine Seite jeder öffentlichen Art,
	 * eine Welt, eine Kategorie, eine nicht vorhandene Seite (404) und eigene Adressen.
	 *
	 * @return string[]
	 */
	public static function urls(): array {
		$urls = array( home_url( '/' ) );
		foreach ( array( 'datenschutz', 'cookies', 'impressum' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
				$urls[] = (string) get_permalink( $page );
			}
		}
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 'post' === $type ? 2 : 1,
					'fields'         => 'ids',
					'orderby'        => 'post' === $type ? 'rand' : 'date',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$urls[] = (string) get_permalink( (int) $id );
			}
		}
		foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
			if ( in_array( $taxonomy, array( 'post_tag', 'post_format' ), true ) ) {
				continue;
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'number'     => 1,
					'hide_empty' => true,
				)
			);
			if ( is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof \WP_Term ) {
				$link = get_term_link( $terms[0] );
				if ( is_string( $link ) ) {
					$urls[] = $link;
				}
			}
		}
		$urls[] = home_url( '/bid-datenschutz-scan-' . wp_generate_password( 6, false ) . '/' );
		$urls   = array_merge( $urls, self::settings()['urls'] );
		return array_slice( array_values( array_unique( array_filter( $urls ) ) ), 0, self::MAX_PAGES );
	}

	/**
	 * Eine Adresse wie ein Besucher ohne Cookies abrufen.
	 *
	 * @param string $url   Adresse.
	 * @param string $token Einmal-Schlüssel.
	 * @return array{code: int, body: string, cookies: string[], location: string, error: string}
	 */
	private static function fetch( string $url, string $token ): array {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'user-agent'  => 'BrauchIchDoch-Datenschutz-Scan/1.0',
				'headers'     => array(
					self::HEADER    => $token,
					'Cache-Control' => 'no-cache',
				),
				'cookies'     => array(),
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', true ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress-Filter.
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'code'     => 0,
				'body'     => '',
				'cookies'  => array(),
				'location' => '',
				'error'    => $response->get_error_message(),
			);
		}
		$cookies = wp_remote_retrieve_header( $response, 'set-cookie' );
		return array(
			'code'     => (int) wp_remote_retrieve_response_code( $response ),
			'body'     => (string) wp_remote_retrieve_body( $response ),
			'cookies'  => Analyzer::cookie_names( is_array( $cookies ) ? $cookies : (string) $cookies ),
			'location' => (string) wp_remote_retrieve_header( $response, 'location' ),
			'error'    => '',
		);
	}

	/**
	 * Kurzprüfung einer Antwort: Titel, Zahl der Skripte und ob es nach der eigenen WordPress-Seite aussieht.
	 *
	 * @param string $body HTML.
	 * @return array{title: string, scripts: int, site: bool}
	 */
	public static function page_check( string $body ): array {
		$title = 1 === preg_match( '#<title[^>]*>(.*?)</title>#is', $body, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES ) ) : '';
		return array(
			'title'   => mb_substr( $title, 0, 120 ),
			'scripts' => (int) preg_match_all( '#<script\b#i', $body ),
			'site'    => ! self::is_holding_page( $title ) && ( str_contains( $body, 'id="bid-consent"' ) || str_contains( $body, 'wp-site-blocks' ) ),
		);
	}

	/**
	 * Titel typischer Wartungs- und Baustellenseiten (Hostinger „Demnächst verfügbar“, Coming soon, Maintenance).
	 *
	 * @param string $title Titel der Antwort.
	 */
	public static function is_holding_page( string $title ): bool {
		return 1 === preg_match( '/demn(ä|ae)chst verf(ü|ue)gbar|coming soon|under construction|maintenance mode|wartungsmodus|wartungsarbeiten/iu', $title );
	}

	/**
	 * Scan ausführen und Ergebnis speichern.
	 *
	 * @param string $trigger Anlass (cron, manual, change).
	 * @return array<string, mixed> Ergebnis.
	 */
	public static function run( string $trigger = 'cron' ): array {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Scan mehrerer Seiten.
		}
		$token = wp_generate_password( 40, false );
		set_transient( self::TOKEN, hash( 'sha256', $token ), 10 * MINUTE_IN_SECONDS );

		$own      = self::own_hosts();
		$findings = array();
		$pages    = array();
		$assets   = array();
		$add      = static function ( string $type, string $key, string $url, string $detail ) use ( &$findings ): void {
			$id = Inventory::id( $type, $key );
			if ( ! isset( $findings[ $id ] ) ) {
				$findings[ $id ] = array(
					'type'   => $type,
					'key'    => $key,
					'detail' => $detail,
					'where'  => array(),
				);
			}
			if ( count( $findings[ $id ]['where'] ) < self::MAX_WHERE && ! in_array( $url, $findings[ $id ]['where'], true ) ) {
				$findings[ $id ]['where'][] = $url;
			}
		};

		foreach ( self::urls() as $url ) {
			$got  = self::fetch( $url, $token );
			$note = $got['error'];
			if ( '' === $note && $got['code'] >= 300 && $got['code'] < 400 ) {
				$note = str_contains( $got['location'], 'wp-login.php' )
					? __( 'Gesperrt: Die Seite leitet zur Anmeldung um (Testumgebung). Prüfe, ob bid-staging-gate aktuell ist.', 'bid-core' )
					/* translators: %s: Zieladresse. */
					: sprintf( __( 'Weiterleitung nach %s', 'bid-core' ), $got['location'] );
			} elseif ( '' === $note && 503 === $got['code'] ) {
				$note = __( 'Gesperrt: Wartungsmodus (503). Die Seite lässt sich erst ohne Wartungsmodus vollständig prüfen.', 'bid-core' );
			}
			$check = self::page_check( $got['body'] );
			if ( '' === $note && 200 === $got['code'] && ! $check['site'] ) {
				$note = __( 'Wartungs- oder Sperrseite statt der Website (z. B. Hostinger-Wartungsmodus). Zählt nicht als geprüft; der Scan versucht es stündlich neu, bis die echte Seite antwortet.', 'bid-core' );
			}
			$pages[] = array(
				'url'     => $url,
				'code'    => $got['code'],
				'note'    => $note,
				'title'   => $check['title'],
				'bytes'   => strlen( $got['body'] ),
				'scripts' => $check['scripts'],
				'site'    => $check['site'],
			);
			foreach ( $got['cookies'] as $name ) {
				$add( 'cookie', $name, $url, __( 'Set-Cookie vom Server', 'bid-core' ) );
			}
			if ( '' === $got['body'] || ( $got['code'] >= 300 && $got['code'] < 400 ) ) {
				continue;
			}
			$found = Analyzer::html( $got['body'], $own );
			foreach ( $found['loaded'] as $host => $where ) {
				$add( 'host', $host, $url, $where );
			}
			foreach ( $found['consent'] as $host => $where ) {
				$add( 'consent-host', $host, $url, $where );
			}
			foreach ( $found['keys'] as $key ) {
				$add( 'storage', $key, $url, __( 'Inline-Skript', 'bid-core' ) );
			}
			foreach ( $found['cookies'] as $name ) {
				$add( 'cookie', $name, $url, __( 'per Skript gesetzt (Inline)', 'bid-core' ) );
			}
			foreach ( $found['assets'] as $asset ) {
				$assets[ $asset ] = $url;
			}
		}

		foreach ( array_slice( $assets, 0, self::MAX_ASSETS, true ) as $asset => $page ) {
			$asset = str_starts_with( $asset, '//' ) ? 'https:' . $asset : $asset;
			if ( 1 !== preg_match( '#^https?://#i', $asset ) ) {
				$asset = home_url( $asset );
			}
			$got = self::fetch( $asset, $token );
			if ( 200 !== $got['code'] || strlen( $got['body'] ) > 3 * MB_IN_BYTES ) {
				continue;
			}
			$path = Analyzer::asset_path( $asset );
			foreach ( $got['cookies'] as $name ) {
				$add( 'cookie', $name, $page, __( 'Set-Cookie beim Laden einer Datei', 'bid-core' ) );
			}
			if ( str_ends_with( strtolower( $path ), '.css' ) ) {
				foreach ( Analyzer::css_hosts( $got['body'], $own ) as $host ) {
					/* translators: %s: Pfad der CSS-Datei. */
					$add( 'host', $host, $page, sprintf( __( 'aus %s', 'bid-core' ), $path ) );
				}
				continue;
			}
			$script = Analyzer::script( $got['body'] );
			foreach ( $script['keys'] as $key ) {
				/* translators: %s: Pfad des Skripts. */
				$add( 'storage', $key, $page, sprintf( __( 'aus %s', 'bid-core' ), $path ) );
			}
			foreach ( $script['cookies'] as $name ) {
				/* translators: %s: Pfad des Skripts. */
				$add( 'cookie', $name, $page, sprintf( __( 'per Skript gesetzt aus %s', 'bid-core' ), $path ) );
			}
			if ( $script['storage'] ) {
				$add( 'script', $path, $page, $script['opaque'] ? __( 'nutzt Browser-Speicher, Schlüssel nicht ablesbar', 'bid-core' ) : __( 'nutzt Browser-Speicher', 'bid-core' ) );
			}
		}
		delete_transient( self::TOKEN );

		$before = get_option( self::RESULT, array() );
		$first  = is_array( $before ) && is_array( $before['first'] ?? null ) ? $before['first'] : array();
		$now    = time();
		foreach ( array_keys( $findings ) as $id ) {
			$first[ $id ]                  = (int) ( $first[ $id ] ?? $now );
			$findings[ $id ]['first_seen'] = $first[ $id ];
		}
		$checked = count( array_filter( $pages, static fn( array $p ): bool => ( 200 === $p['code'] || 404 === $p['code'] ) && $p['site'] ) );
		$result  = array(
			'dom'      => class_exists( \DOMDocument::class ),
			'time'     => $now,
			'trigger'  => $trigger,
			'pages'    => $pages,
			'checked'  => $checked,
			'findings' => $findings,
			'first'    => $first,
		);
		update_option( self::RESULT, $result, false );
		self::notify( $result );
		// Nur Wartungs- oder Sperrseiten bekommen: stündlich neu versuchen, damit der erste echte Scan direkt nach dem Livegang läuft.
		if ( 0 === $checked && array() !== $pages && self::settings()['enabled'] && ! wp_next_scheduled( self::SOON ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::SOON );
		}
		return $result;
	}

	/**
	 * Bekannte Einträge: eingebaut, aus Plugins (Filter) und vom Inhaber bestätigt.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function known(): array {
		$confirmed = get_option( self::KNOWN, array() );
		$extra     = apply_filters( 'bid_privacy_inventory', array() );
		return array_merge(
			Inventory::builtin(),
			is_array( $extra ) ? $extra : array(),
			is_array( $confirmed ) ? $confirmed : array()
		);
	}

	/**
	 * Letztes Ergebnis, geteilt in bekannt und unbekannt.
	 *
	 * @return array{dom: bool, time: int, checked: int, pages: array<int, array<string, mixed>>, known: array<string, array<string, mixed>>, unknown: array<string, array<string, mixed>>}
	 */
	public static function last(): array {
		$result   = get_option( self::RESULT, array() );
		$result   = is_array( $result ) ? $result : array();
		$findings = is_array( $result['findings'] ?? null ) ? $result['findings'] : array();
		$split    = Inventory::split( $findings, self::known() );
		return array(
			'dom'     => (bool) ( $result['dom'] ?? true ),
			'time'    => (int) ( $result['time'] ?? 0 ),
			'checked' => (int) ( $result['checked'] ?? 0 ),
			'pages'   => is_array( $result['pages'] ?? null ) ? $result['pages'] : array(),
			'known'   => $split['known'],
			'unknown' => $split['unknown'],
		);
	}

	/**
	 * Einwilligungsstufen für die Zuordnung (notwendig plus angemeldete Stufen).
	 *
	 * @return array<string, string> Schlüssel => Name.
	 */
	public static function categories(): array {
		$out = array( 'necessary' => __( 'Notwendig', 'bid-core' ) );
		foreach ( Consent::categories() as $key => $row ) {
			$out[ $key ] = $row['label'];
		}
		return $out;
	}

	/**
	 * Neue unbekannte Funde per E-Mail an die Admin-Adresse melden (einmal je Fund).
	 *
	 * @param array<string, mixed> $result Ergebnis.
	 */
	private static function notify( array $result ): void {
		$findings = is_array( $result['findings'] ?? null ) ? $result['findings'] : array();
		$unknown  = Inventory::split( $findings, self::known() )['unknown'];
		$told     = get_option( self::NOTIFIED, array() );
		$told     = is_array( $told ) ? $told : array();
		$new      = array_diff( array_keys( $unknown ), $told );
		update_option( self::NOTIFIED, array_values( array_intersect( array_merge( $told, $new ), array_keys( $unknown ) ) ), false );
		if ( array() === $new || ! self::settings()['mail'] ) {
			return;
		}
		$lines = array();
		foreach ( $new as $id ) {
			$row     = $unknown[ $id ];
			$lines[] = '- ' . self::type_label( (string) $row['type'] ) . ': ' . (string) $row['key'] . ' (' . (string) $row['detail'] . ', ' . implode( ', ', array_map( 'strval', (array) $row['where'] ) ) . ')';
		}
		$body = __( 'Der Datenschutz-Scan hat auf deiner Website etwas Neues gefunden, das noch in keiner Liste steht:', 'bid-core' ) . "\n\n" . implode( "\n", $lines ) . "\n\n"
			. __( 'Bitte prüfen: Woher kommt es, braucht es eine Einwilligung, und gehört es auf die Cookie-Seite und in die Datenschutzerklärung?', 'bid-core' ) . "\n"
			. admin_url( 'admin.php?page=bid-privacy-scan' ) . "\n";
		wp_mail(
			(string) get_option( 'admin_email' ),
			/* translators: %d: Anzahl. */
			sprintf( _n( 'Datenschutz-Scan: %d neuer Fund', 'Datenschutz-Scan: %d neue Funde', count( $new ), 'bid-core' ), count( $new ) ),
			$body
		);
	}

	/**
	 * Fakten für den Rechtstexte-Generator aus Liste und letztem Scan.
	 *
	 * @param mixed $facts Bisherige Fakten.
	 * @return array<int, string>
	 */
	public static function legal_facts( mixed $facts ): array {
		$facts = is_array( $facts ) ? array_values( array_map( 'strval', $facts ) ) : array();
		foreach ( Inventory::builtin() as $entry ) {
			if ( 'storage' === $entry['type'] && 'visitors' === $entry['audience'] ) {
				/* translators: 1: Schlüssel, 2: Zweck, 3: Dauer. */
				$facts[] = sprintf( __( 'localStorage-Eintrag „%1$s“ (nur im Browser, wird nie an den Server gesendet, Wert ist nur eine Auswahl, keine Kennung): %2$s Dauer: %3$s.', 'bid-core' ), $entry['key'], $entry['purpose'], $entry['duration'] );
			}
		}
		$facts[] = __( 'Cookies setzt die Website für Besucher keine. WordPress-Cookies entstehen nur bei der Anmeldung der Redaktion.', 'bid-core' );
		$facts[] = __( 'Einwilligungsbanner: „Alle akzeptieren“ und „Nur notwendige“ sind gleich große, gleich gestaltete Knöpfe auf der ersten Ebene. Einzelne Stufen sind nie vorangekreuzt. Ohne Auswahl gilt nur das Notwendige. Widerruf jederzeit über „Cookie-Einstellungen“ im Seitenfuß und auf Datenschutz- und Cookie-Seite; nach einem Widerruf lädt die Seite neu, bereits geladene externe Inhalte verschwinden. Die erste Ebene zeigt nur diese zwei Knöpfe und „Einstellungen“; die einzelnen Stufen erscheinen erst nach Klick darauf. Die Auswahl speichert nur der Browser (localStorage bid_consent mit Abdruck je Stufe und Zeitpunkt), der Server erhält keinen Nachweis. Ändert sich eine Stufe oder ihre Beschreibung, fragt der Banner zu dieser Stufe neu; Einwilligungen für unveränderte Stufen gelten weiter.', 'bid-core' );
		$facts[] = __( 'Externe Produktbilder und Einbettungen (Videos, Karten) stehen als Platzhalter im HTML (Adresse nur als data-Attribut). Vor der Einwilligung baut der Browser keine Verbindung zu fremden Servern auf, auch kein Preconnect, Prefetch oder DNS-Prefetch. Ein Klick auf „Bild laden“ lädt nur dieses eine Bild, der Hinweis darunter nennt den Anbieter und dass die IP-Adresse dorthin geht.', 'bid-core' );
		$facts[] = __( 'Eigene Statistik (nur mit Einwilligung „Statistik“, kein Fremddienst, ADR-0015): Tabellen nur mit Tagessummen. Seitenaufrufe je Tag, Seite, Herkunftsart (direkt, Suchmaschine, KI-Assistent, soziales Netzwerk, andere Website, Kampagne, intern) und Geräteklasse aus der Fensterbreite (Handy unter 600 px, Tablet bis 1023 px, Computer). Getrennt davon Tagessummen je Merkmal: Name der Suchmaschine, des KI-Assistenten oder Netzwerks, Domain der vorherigen Website (nur Hostname, nie Pfad oder Suchbegriff, der Browser kürzt vor dem Senden), utm_source und utm_campaign, Stufe der Bildschirmbreite (5 Stufen). Dazu je Tag, Bereich und Eintrag (Inhalts-ID oder Amazon-ASIN), wie oft er zur Hälfte zu sehen war und angeklickt wurde. Keine IP-Adresse, keine Uhrzeit, keine Kennung, kein Cookie, kein localStorage, keine Verknüpfung von Aufrufen. Manche Listen (Startseite, Entdecken, Produktregale ohne Rangnummern) ordnen sich für alle Besucher gleich nach diesen Zahlen, kein Profiling. Löschung nach 400 Tagen täglich automatisch.', 'bid-core' );
		$facts[] = __( 'Klickzählung (nur mit Einwilligung „Statistik“): Tabelle mit Tag, Inhalts-ID, Partner und Anzahl. Keine IP-Adresse, keine Besucherkennung, keine Uhrzeit, kein Cookie, kein localStorage. Vor jedem Senden prüft das Skript die Einwilligung erneut. Löschung nach 400 Tagen täglich automatisch. Der Aufruf des Zähl-Endpunkts erscheint wie jeder Aufruf im Server-Protokoll des Hosters.', 'bid-core' );
		$facts[] = __( 'Kommentarfunktion, Pingbacks, Avatare (Gravatar) und WordPress-Emojis (s.w.org) sind vollständig abgeschaltet, ebenso oEmbed als Anbieter (keine Einbett-Links, kein Skript wp-embed, keine oEmbed-Schnittstelle). Ressourcen-Hinweise (dns-prefetch, preconnect) zu fremden Servern werden entfernt. Keine Webfonts: nur Systemschriften des Geräts, keine Schriftdateien von Google Fonts oder vom eigenen Server.', 'bid-core' );
		$facts[] = __( 'Die Seite „Cookies“ (/cookies/) listet alle Cookies, localStorage-Einträge und fremden Server automatisch über den Kurzcode [bid_cookie_liste]. Ein Datenschutz-Scan prüft die eigenen Seiten regelmäßig und nach jeder Plugin-Änderung.', 'bid-core' );

		$last = self::last();
		if ( $last['time'] > 0 ) {
			$hosts = array();
			$early = array();
			foreach ( array_merge( $last['known'], $last['unknown'] ) as $row ) {
				if ( 'consent-host' === $row['type'] ) {
					$hosts[] = (string) $row['key'];
				} elseif ( 'host' === $row['type'] ) {
					$early[] = (string) $row['key'];
				}
			}
			/* translators: 1: Datum, 2: Anzahl Seiten. */
			$fact  = sprintf( __( 'Letzter Datenschutz-Scan am %1$s über %2$d Seiten.', 'bid-core' ), wp_date( 'd.m.Y', $last['time'] ), $last['checked'] );
			$fact .= ' ' . ( array() === $early
				? __( 'Ohne Einwilligung lud keine Seite etwas von fremden Servern.', 'bid-core' )
				/* translators: %s: Hosts. */
				: sprintf( __( 'Ohne Einwilligung geladene fremde Server: %s.', 'bid-core' ), implode( ', ', $early ) ) );
			if ( array() !== $hosts ) {
				/* translators: %s: Hosts. */
				$fact .= ' ' . sprintf( __( 'Server hinter Platzhaltern (laden erst nach Einwilligung oder Klick): %s.', 'bid-core' ), implode( ', ', $hosts ) );
			}
			$facts[] = $fact;
		}
		return $facts;
	}

	/**
	 * Name einer Fundart.
	 *
	 * @param string $type Art.
	 */
	public static function type_label( string $type ): string {
		return match ( $type ) {
			'cookie'       => __( 'Cookie', 'bid-core' ),
			'storage'      => __( 'Browser-Speicher', 'bid-core' ),
			'host'         => __( 'Fremder Server, lädt ohne Einwilligung', 'bid-core' ),
			'consent-host' => __( 'Fremder Server, lädt erst nach Einwilligung', 'bid-core' ),
			'script'       => __( 'Skript mit Speicherzugriff', 'bid-core' ),
			default        => $type,
		};
	}
}
