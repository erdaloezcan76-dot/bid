<?php
/**
 * Kleine Datenschutz-Härtungen für den öffentlichen Start.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

/**
 * Schaltet WordPress-Standards ab, die mit dem Projekt nicht zusammenpassen:
 *
 * - Emoji-Skript: lädt in Browsern ohne Emoji-Unterstützung Grafiken von einem fremden Server (s.w.org).
 *   Das widerspricht „keine externen Ressourcen ohne Einwilligung“.
 * - Autorenseiten und die Benutzerliste der REST-API für nicht angemeldete Aufrufe: verraten den Anmeldenamen der
 *   Redaktion. Es gibt keine Personenprofile auf der Seite, daher leiten Autorenseiten zur Startseite.
 * - Kommentare, Pingbacks und Gravatar-Bilder: Das Theme zeigt keine Kommentare. Offene Kommentare
 *   würden Kommentar-Cookies und Bilder von gravatar.com (fremder Server) ermöglichen.
 *
 * Abschaltbar mit dem Filter `bid_privacy_hardening` (false).
 */
final class Hardening {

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
		add_action( 'template_redirect', array( self::class, 'redirect_author_archive' ) );
		add_filter( 'rest_endpoints', array( self::class, 'filter_rest_endpoints' ) );
		// Keine Kommentare und Pingbacks: Das Theme zeigt keine, also auch keine Kommentar-Cookies oder Gravatar-Bilder.
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );
		add_filter( 'pre_option_show_avatars', '__return_zero' );
	}

	/**
	 * Emoji-Skript und -Stile entfernen.
	 */
	public static function remove_emoji(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * Autorenseiten dauerhaft zur Startseite umleiten.
	 */
	public static function redirect_author_archive(): void {
		if ( is_author() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Benutzer-Endpunkte nur für angemeldete Personen (der Block-Editor braucht sie für die Autorenauswahl).
	 *
	 * @param array<string, mixed> $endpoints Endpunkte.
	 * @return array<string, mixed>
	 */
	public static function filter_rest_endpoints( array $endpoints ): array {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		return self::without_user_routes( $endpoints );
	}

	/**
	 * Routen /wp/v2/users entfernen.
	 *
	 * @param array<string, mixed> $endpoints Endpunkte.
	 * @return array<string, mixed>
	 */
	public static function without_user_routes( array $endpoints ): array {
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( str_starts_with( (string) $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}
}
