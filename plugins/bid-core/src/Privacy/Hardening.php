<?php
/**
 * Kleine Datenschutz-Härtungen für den öffentlichen Start.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

/**
 * Schaltet WordPress-Standards ab, die mit dem Projekt nicht zusammenpassen, damit beim Seitenaufruf keine
 * Verbindung zu fremden Servern entsteht (ADR-0016, Nachtrag 08.12.2026):
 *
 * - Emoji: kein Erkennungsskript, keine Emoji-Stile, keine Emoji-Grafiken von s.w.org, auch nicht im Admin,
 *   im klassischen Editor, in Feeds oder E-Mails. Emojis zeigt das Gerät selbst an.
 * - Ressourcen-Hinweise: `dns-prefetch`, `preconnect`, `prefetch` und `prerender` zu fremden Servern (z. B. der
 *   DNS-Vorabruf für s.w.org) werden entfernt. Hinweise zum eigenen Server bleiben.
 * - oEmbed als Anbieter: keine Erkennungslinks im Kopf, kein Einbett-Skript `wp-embed`, keine Schnittstelle
 *   `/wp-json/oembed/1.0`, Einbett-Ansichten (`/embed/`) leiten auf die normale Seite. Unsere Seiten lassen sich
 *   also nicht als Karte auf fremden Websites einbetten.
 * - oEmbed als Nutzer: nur noch bei den bekannten Anbietern aus WordPress, keine Erkennung bei beliebigen Adressen.
 *   Eingebettete Videos oder Karten zeigt `ExternalMedia` erst nach Einwilligung.
 * - Kopf ohne RSD-, Windows-Live-Writer- und Generator-Angabe (WordPress-Version).
 *
 * Weitere Härtungen in eigenen Modulen: Kommentare und Avatare (`Discussion`), Webfonts (`Webfonts`),
 * Anmeldenamen, Autorenseiten, Benutzer-Schnittstelle, Feed- und oEmbed-Autor (`UserPrivacy`),
 * externe Bilder und Einbettungen nur nach Einwilligung (`ExternalMedia`).
 *
 * Abschaltbar mit dem Filter `bid_privacy_hardening` (false).
 */
final class Hardening {

	/**
	 * Arten von Ressourcen-Hinweisen, die eine Verbindung aufbauen.
	 */
	public const HINT_TYPES = array( 'dns-prefetch', 'preconnect', 'prefetch', 'prerender' );

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		/**
		 * Härtungen abschalten.
		 *
		 * @param bool $enabled Standard true.
		 */
		if ( ! apply_filters( 'bid_privacy_hardening', true ) ) {
			return;
		}
		add_action( 'init', array( self::class, 'remove_emoji' ) );
		add_action( 'init', array( self::class, 'remove_oembed' ) );
		add_action( 'init', array( self::class, 'clean_head' ) );
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter( 'tiny_mce_plugins', array( self::class, 'tiny_mce_plugins' ) );
		add_filter( 'wp_resource_hints', array( self::class, 'filter_resource_hints' ), 99, 2 );
		add_filter( 'embed_oembed_discover', '__return_false' );
		add_action( 'template_redirect', array( self::class, 'redirect_embed' ), 0 );
	}

	/**
	 * Emoji-Skript und -Stile entfernen (Besucherseite, Admin, Feeds, E-Mails).
	 */
	public static function remove_emoji(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	}

	/**
	 * Emoji-Erweiterung des klassischen Editors entfernen.
	 *
	 * @param mixed $plugins Liste der TinyMCE-Erweiterungen.
	 * @return array<int, string>
	 */
	public static function tiny_mce_plugins( mixed $plugins ): array {
		$kept = array();
		foreach ( is_array( $plugins ) ? $plugins : array() as $plugin ) {
			if ( is_string( $plugin ) && 'wpemoji' !== $plugin ) {
				$kept[] = $plugin;
			}
		}
		return $kept;
	}

	/**
	 * Anbieterseite von oEmbed abschalten: Erkennungslinks, Einbett-Skript, Schnittstelle.
	 */
	public static function remove_oembed(): void {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		remove_action( 'wp_head', 'wp_maybe_enqueue_oembed_host_js' );
		remove_action( 'rest_api_init', 'wp_oembed_register_route' );
		remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result' );
	}

	/**
	 * Kopf ohne RSD, Windows Live Writer und WordPress-Version.
	 */
	public static function clean_head(): void {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}

	/**
	 * Einbett-Ansicht (`/embed/`, `?embed=true`) auf die normale Seite umleiten.
	 */
	public static function redirect_embed(): void {
		if ( ! function_exists( 'is_embed' ) || ! is_embed() ) {
			return;
		}
		$url = is_singular() ? get_permalink() : home_url( '/' );
		wp_safe_redirect( is_string( $url ) && '' !== $url ? $url : home_url( '/' ), 301 );
		exit;
	}

	/**
	 * Ist die Adresse ein fremder Server (nicht die eigene Website)? Relative Adressen sind eigene.
	 *
	 * @param string $url       Adresse.
	 * @param string $home_host Host der eigenen Website.
	 */
	public static function is_foreign( string $url, string $home_host ): bool {
		$url = trim( $url );
		if ( '' === $url ) {
			return false;
		}
		if ( str_starts_with( $url, '//' ) ) {
			$url = 'https:' . $url;
		} elseif ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) {
			// Ressourcen-Hinweise nennen oft nur den Host („s.w.org“). Pfade wie „/wp-content/…“ sind eigene.
			if ( str_starts_with( $url, '/' ) || str_starts_with( $url, '.' ) ) {
				return false;
			}
			$url = 'https://' . $url;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}
		$host      = strtolower( $host );
		$home_host = strtolower( $home_host );
		if ( '' === $home_host ) {
			return true;
		}
		$strip = static fn( string $h ): string => str_starts_with( $h, 'www.' ) ? substr( $h, 4 ) : $h;
		return $strip( $host ) !== $strip( $home_host );
	}

	/**
	 * Ressourcen-Hinweise zu fremden Servern entfernen (z. B. DNS-Vorabruf für s.w.org).
	 *
	 * @param array<int, mixed> $urls          Hinweise (Adresse oder Array mit `href`).
	 * @param string            $relation_type Art des Hinweises.
	 * @return array<int, mixed>
	 */
	public static function filter_resource_hints( array $urls, string $relation_type = '' ): array {
		if ( ! in_array( $relation_type, self::HINT_TYPES, true ) ) {
			return $urls;
		}
		$home_host = wp_parse_url( (string) home_url( '/' ), PHP_URL_HOST );
		$home_host = is_string( $home_host ) ? $home_host : '';
		$kept      = array();
		foreach ( $urls as $url ) {
			$href = is_array( $url ) ? (string) ( $url['href'] ?? '' ) : (string) $url;
			if ( self::is_foreign( $href, $home_host ) ) {
				continue;
			}
			$kept[] = $url;
		}
		return $kept;
	}
}
