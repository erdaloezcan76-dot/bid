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
 *
 * Weitere Härtungen in eigenen Modulen: Kommentare und Avatare (`Discussion`), Webfonts (`Webfonts`),
 * Anmeldenamen, Autorenseiten, Benutzer-Schnittstelle, Feed- und oEmbed-Autor (`UserPrivacy`).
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
}
