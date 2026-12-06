<?php
/**
 * Benutzernamen nach außen verbergen.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

use WP_User;

/**
 * Verhindert, dass Besucher die Anmeldenamen der Website herausfinden.
 *
 * Kennt ein Angreifer den Anmeldenamen, fehlt ihm nur noch das Passwort.
 * WordPress verrät den Namen an mehreren Stellen; dieses Modul schließt sie:
 *
 * - Autorenseiten (`/author/<name>/`, `?author=1`) liefern für nicht angemeldete Besucher „nicht gefunden“,
 *   Autorenlinks zeigen auf die Startseite.
 * - Die Schnittstelle `/wp-json/wp/v2/users` ist nur für angemeldete Nutzer erreichbar (Block-Editor bleibt nutzbar).
 * - oEmbed-Antworten und Feeds nennen statt des Autors „Brauch ich doch! Redaktion“.
 * - CSS-Klassen `author-<name>` und `comment-author-<name>` entfallen.
 * - Anmeldefehler sagen nicht mehr, ob es den Benutzernamen gibt.
 * - Der Adressname (`user_nicename`) wird nicht mehr vom Anmeldenamen abgeleitet,
 *   und ein öffentlicher Name oder Spitzname, der den Anmeldenamen enthält oder leer ist, wird zu „Brauch ich doch! Redaktion“
 *   (bestehende Konten einmalig, neue Konten beim Anlegen).
 *
 * Öffentlich heißt jedes Konto „Brauch ich doch! Redaktion“ (Filter `bid_public_author_name`), nie wie der Anmeldename.
 * Die Sitemap ohne Autoren regelt bid-catalog (`Seo\Visibility`). Übernommen aus Tierstartklar.
 * Abschaltbar mit `define( 'BID_USER_PRIVACY', false );`.
 */
final class UserPrivacy {

	/**
	 * Merker der einmaligen Umstellung bestehender Konten.
	 */
	public const MIGRATION_OPTION = 'bid_user_privacy_version';

	/**
	 * Stand der Umstellung. Hochzählen, wenn die Umstellung erneut laufen soll.
	 */
	public const MIGRATION_VERSION = 1;

	/**
	 * Hängt alle Filter ein.
	 */
	public static function hooks(): void {
		if ( defined( 'BID_USER_PRIVACY' ) && false === constant( 'BID_USER_PRIVACY' ) ) {
			return;
		}

		// Autorenseiten und ?author=N (vor redirect_canonical, das sonst auf /author/<name>/ weiterleitet).
		add_action( 'template_redirect', array( self::class, 'block_author_archive' ), 0 );
		add_filter( 'author_link', array( self::class, 'author_link' ), 99 );

		// Schnittstelle.
		add_filter( 'rest_endpoints', array( self::class, 'rest_endpoints' ) );

		// oEmbed und Feeds.
		add_filter( 'oembed_response_data', array( self::class, 'oembed_data' ), 99 );
		add_filter( 'the_author', array( self::class, 'feed_author' ), 99 );

		// CSS-Klassen.
		add_filter( 'body_class', array( self::class, 'strip_classes' ), 99 );
		add_filter( 'comment_class', array( self::class, 'strip_classes' ), 99 );

		// Anmeldung.
		add_filter( 'login_errors', array( self::class, 'login_errors' ) );

		// Adressname nicht vom Anmeldenamen ableiten, bestehende Konten einmalig umstellen.
		add_filter( 'wp_pre_insert_user_data', array( self::class, 'user_data' ), 10, 4 );
		add_filter( 'insert_user_meta', array( self::class, 'user_meta' ), 10, 2 );
		add_action( 'init', array( self::class, 'maybe_migrate' ), 20 );
	}

	/**
	 * Ist der Besucher angemeldet? Angemeldete Redakteure brauchen Autorenangaben im Editor.
	 */
	private static function logged_in(): bool {
		return function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	}

	/**
	 * Autorenseiten für Besucher: Status 404 statt Weiterleitung auf den Benutzernamen.
	 */
	public static function block_author_archive(): void {
		if ( self::logged_in() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen, kein Zustandswechsel.
		$by_query = isset( $_GET['author'] ) || isset( $_GET['author_name'] );
		if ( ! $by_query && ! is_author() ) {
			return;
		}
		global $wp_query;
		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
		// Weiterleitung von ?author=N auf /author/<name>/ verhindern.
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	/**
	 * Autorenlinks führen nicht zur Autorenseite (deren Adresse den Namen enthält).
	 *
	 * @param mixed $link Link.
	 */
	public static function author_link( $link ): string {
		unset( $link );
		return (string) home_url( '/' );
	}

	/**
	 * Benutzer-Endpunkte für nicht angemeldete Besucher entfernen.
	 *
	 * @param array<string, mixed> $endpoints Endpunkte.
	 * @return array<string, mixed>
	 */
	public static function rest_endpoints( array $endpoints ): array {
		if ( self::logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( str_starts_with( (string) $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Einbettungen (oEmbed): Website statt Autor nennen.
	 *
	 * @param array<string, mixed> $data Antwort.
	 * @return array<string, mixed>
	 */
	public static function oembed_data( array $data ): array {
		if ( isset( $data['author_name'] ) || isset( $data['author_url'] ) ) {
			$data['author_name'] = self::public_name();
			$data['author_url']  = (string) home_url( '/' );
		}
		return $data;
	}

	/**
	 * Feeds: Website statt Autor nennen.
	 *
	 * @param mixed $name Angezeigter Name.
	 * @return mixed
	 */
	public static function feed_author( $name ) {
		return function_exists( 'is_feed' ) && is_feed() ? self::public_name() : $name;
	}

	/**
	 * CSS-Klassen mit Benutzernamen entfernen (`author-<name>`, `author-<id>`, `comment-author-<name>`).
	 *
	 * @param mixed $classes Klassen.
	 * @return array<int, string>
	 */
	public static function strip_classes( $classes ): array {
		$classes = is_array( $classes ) ? $classes : array();
		$kept    = array();
		foreach ( $classes as $class ) {
			$class = (string) $class;
			if ( preg_match( '/^(comment-)?author-.+/', $class ) && 'comment-author' !== $class ) {
				continue;
			}
			$kept[] = $class;
		}
		return $kept;
	}

	/**
	 * Einheitliche Fehlermeldung bei der Anmeldung (verrät nicht, ob der Benutzername existiert).
	 *
	 * @param mixed $error Meldung.
	 */
	public static function login_errors( $error ): string {
		unset( $error );
		return esc_html__( 'Die Anmeldung ist fehlgeschlagen. Bitte Benutzername und Passwort prüfen.', 'bid-core' );
	}

	/**
	 * Adressnamen, der aus dem Anmeldenamen abgeleitet ist, durch einen neutralen ersetzen.
	 *
	 * @param array<string, mixed> $data     Zu speichernde Daten.
	 * @param bool                 $update   Aktualisierung.
	 * @param int|null             $user_id  Benutzer.
	 * @param array<string, mixed> $userdata Übergebene Daten.
	 * @return array<string, mixed>
	 */
	public static function user_data( array $data, $update = false, $user_id = null, $userdata = array() ): array {
		unset( $update, $userdata );
		$login    = (string) ( $data['user_login'] ?? '' );
		$nicename = (string) ( $data['user_nicename'] ?? '' );
		if ( '' !== $login && self::derived_from_login( $nicename, $login ) ) {
			$data['user_nicename'] = self::neutral_nicename( $login, (int) $user_id );
		}
		if ( '' !== $login && array_key_exists( 'display_name', $data ) && self::reveals_login( (string) $data['display_name'], $login ) ) {
			$data['display_name'] = self::public_name();
		}
		return $data;
	}

	/**
	 * Spitzname, der den Anmeldenamen verrät, beim Speichern ersetzen.
	 *
	 * @param array<string, mixed> $meta Benutzer-Metadaten.
	 * @param \WP_User             $user Konto.
	 * @return array<string, mixed>
	 */
	public static function user_meta( array $meta, $user ): array {
		$login = $user instanceof WP_User ? (string) $user->user_login : '';
		if ( '' !== $login && array_key_exists( 'nickname', $meta ) && self::reveals_login( (string) $meta['nickname'], $login ) ) {
			$meta['nickname'] = self::public_name();
		}
		return $meta;
	}

	/**
	 * Ist der Adressname aus dem Anmeldenamen abgeleitet?
	 *
	 * WordPress bildet ihn mit `sanitize_title( sanitize_user( $login, true ) )` und hängt bei Dopplungen „-2“ usw. an.
	 *
	 * @param string $nicename Adressname.
	 * @param string $login    Anmeldename.
	 */
	public static function derived_from_login( string $nicename, string $login ): bool {
		if ( '' === $nicename ) {
			return true;
		}
		$base = self::slug( $login );
		if ( '' === $base ) {
			return false;
		}
		return $nicename === $base || 1 === preg_match( '/^' . preg_quote( $base, '/' ) . '-\d+$/', $nicename );
	}

	/**
	 * Neutraler Adressname, aus dem sich der Anmeldename nicht zurückrechnen lässt.
	 *
	 * @param string $login   Anmeldename.
	 * @param int    $user_id Benutzer (0 bei neuen Konten).
	 */
	public static function neutral_nicename( string $login, int $user_id = 0 ): string {
		$salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : '';
		return 'autor-' . substr( hash( 'sha256', $salt . '|' . $login . '|' . $user_id ), 0, 10 );
	}

	/**
	 * Name der Website als neutraler öffentlicher Name.
	 */
	public static function site_name(): string {
		$name = function_exists( 'get_bloginfo' ) ? trim( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) ) : '';
		return '' !== $name ? $name : 'Brauch ich doch!';
	}

	/**
	 * Öffentlicher Name jedes Kontos.
	 */
	public static function public_name(): string {
		/**
		 * Öffentlicher Autorenname.
		 *
		 * @param string $name Standard „<Name der Website> Redaktion“.
		 */
		$name = apply_filters( 'bid_public_author_name', self::site_name() . ' Redaktion' );
		return is_string( $name ) && '' !== trim( $name ) ? trim( $name ) : 'Redaktion';
	}

	/**
	 * Einmalige Umstellung bestehender Konten.
	 *
	 * - Adressname, der dem Anmeldenamen entspricht, wird neutral.
	 * - Spitzname und öffentlicher Name, die dem Anmeldenamen entsprechen, werden zum Namen der Website.
	 *
	 * Andere, bewusst gewählte Namen bleiben unverändert. Das Passwort wird nicht berührt.
	 */
	public static function maybe_migrate(): void {
		if ( (int) get_option( self::MIGRATION_OPTION, 0 ) >= self::MIGRATION_VERSION ) {
			return;
		}
		// Sofort merken, damit gleichzeitige Aufrufe nicht doppelt umstellen.
		update_option( self::MIGRATION_OPTION, self::MIGRATION_VERSION, true );

		$users = get_users(
			array(
				'number' => 200,
				'fields' => 'all',
			)
		);
		$name  = self::public_name();
		$log   = array();
		foreach ( $users as $user ) {
			if ( ! $user instanceof WP_User ) {
				continue;
			}
			$changes = self::migration_changes( $user->user_login, $user->user_nicename, $user->display_name, (string) get_user_meta( $user->ID, 'nickname', true ), $name, (int) $user->ID );
			if ( array() === $changes ) {
				continue;
			}
			if ( isset( $changes['nickname'] ) ) {
				update_user_meta( $user->ID, 'nickname', $changes['nickname'] );
				unset( $changes['nickname'] );
			}
			if ( array() !== $changes ) {
				$changes['ID'] = $user->ID;
				wp_update_user( $changes );
			}
			$log[] = (int) $user->ID;
		}
		update_option(
			self::MIGRATION_OPTION . '_log',
			array(
				'time'  => time(),
				'users' => $log,
			),
			false
		);
	}

	/**
	 * Welche Felder eines Kontos umgestellt werden.
	 *
	 * @param string $login        Anmeldename.
	 * @param string $nicename     Adressname.
	 * @param string $display_name Öffentlicher Name.
	 * @param string $nickname     Spitzname.
	 * @param string $public_name  Öffentlicher Name („Brauch ich doch! Redaktion“).
	 * @param int    $user_id      Benutzer.
	 * @return array<string, string>
	 */
	public static function migration_changes( string $login, string $nicename, string $display_name, string $nickname, string $public_name, int $user_id ): array {
		$changes = array();
		if ( '' === $login ) {
			return $changes;
		}
		if ( self::derived_from_login( $nicename, $login ) ) {
			$changes['user_nicename'] = self::neutral_nicename( $login, $user_id );
		}
		if ( self::reveals_login( $display_name, $login ) ) {
			$changes['display_name'] = $public_name;
		}
		if ( self::reveals_login( $nickname, $login ) ) {
			$changes['nickname'] = $public_name;
		}
		return $changes;
	}

	/**
	 * Verrät ein öffentlicher Name den Anmeldenamen oder ist er leer?
	 *
	 * @param string $name  Name.
	 * @param string $login Anmeldename.
	 */
	public static function reveals_login( string $name, string $login ): bool {
		$name  = strtolower( trim( $name ) );
		$login = strtolower( trim( $login ) );
		return '' === $name || ( '' !== $login && str_contains( $name, $login ) );
	}

	/**
	 * Adressname wie WordPress ihn aus dem Anmeldenamen bildet.
	 *
	 * @param string $login Anmeldename.
	 */
	private static function slug( string $login ): string {
		$value = function_exists( 'sanitize_user' ) ? (string) sanitize_user( $login, true ) : $login;
		if ( function_exists( 'sanitize_title' ) ) {
			return (string) sanitize_title( $value );
		}
		return trim( (string) preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( $value ) ), '-' );
	}
}
