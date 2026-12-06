<?php
/**
 * Keine Webfonts: weder von fremden Servern noch selbst gehostet.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

/**
 * Die Website nutzt nur Systemschriften des Geräts (Entscheidung des Inhabers, 06.12.2026): auf Apple-Geräten
 * San Francisco, auf Android Roboto, sonst die Systemschrift. Das Theme liefert keine Schriftdateien mehr aus.
 *
 * Dieses Modul sorgt dafür, dass auch WordPress oder ein Plugin keine Webfonts nachlädt:
 *
 * - Schriftbibliothek von WordPress aus (keine Sammlung „Google Fonts“, kein Installieren von Schriften im
 *   Website-Editor, keine Vorschaubilder von fremden Servern im Admin).
 * - Stylesheets und Ressourcen-Hinweise (preconnect, dns-prefetch, preload) zu bekannten Schriftdiensten werden
 *   auf der Besucherseite, im Admin und auf der Anmeldeseite entfernt.
 * - `@font-face` aus theme.json, Stilvarianten oder der Schriftbibliothek (`wp_print_font_faces`) wird nicht
 *   ausgegeben, auch wenn jemand später Schriftdateien einträgt.
 *
 * Abschaltbar mit dem Filter `bid_no_webfonts` (false).
 */
final class Webfonts {

	/**
	 * Server von Schriftdiensten.
	 */
	public const HOSTS = array(
		'fonts.googleapis.com',
		'fonts.gstatic.com',
		'fonts.bunny.net',
		'use.typekit.net',
		'p.typekit.net',
		'use.fontawesome.com',
		'fast.fonts.net',
		'cloud.typography.com',
	);

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		/**
		 * Webfont-Sperre abschalten.
		 *
		 * @param bool $enabled Standard true.
		 */
		if ( ! apply_filters( 'bid_no_webfonts', true ) ) {
			return;
		}
		// WordPress meldet die Sammlung „Google Fonts“ auf init an; vorher aushängen, danach sicherheitshalber abmelden.
		remove_action( 'init', '_wp_register_default_font_collections' );
		add_action( 'init', array( self::class, 'remove_font_collections' ), 100 );
		add_filter( 'block_editor_settings_all', array( self::class, 'editor_settings' ), 100 );
		add_filter( 'wp_resource_hints', array( self::class, 'filter_resource_hints' ), 100 );
		add_filter( 'style_loader_src', array( self::class, 'filter_style_src' ), 100 );
		foreach ( array( 'wp_head', 'admin_print_styles', 'wp_footer', 'admin_print_footer_scripts' ) as $hook ) {
			remove_action( $hook, 'wp_print_font_faces', 50 );
			remove_action( $hook, 'wp_print_font_faces_from_style_variations', 50 );
		}
	}

	/**
	 * Mitgelieferte Schriftsammlungen (z. B. „Google Fonts“) abmelden.
	 */
	public static function remove_font_collections(): void {
		if ( function_exists( 'wp_unregister_font_collection' ) ) {
			foreach ( array( 'google-fonts' ) as $slug ) {
				if ( class_exists( '\WP_Font_Library' ) && null !== \WP_Font_Library::get_instance()->get_font_collection( $slug ) ) {
					wp_unregister_font_collection( $slug );
				}
			}
		}
	}

	/**
	 * Schriftbibliothek im Editor aus.
	 *
	 * @param array<string, mixed> $settings Editor-Einstellungen.
	 * @return array<string, mixed>
	 */
	public static function editor_settings( array $settings ): array {
		$settings['fontLibraryEnabled'] = false;
		return $settings;
	}

	/**
	 * Gehört eine Adresse zu einem Schriftdienst?
	 *
	 * @param string $url Adresse.
	 */
	public static function is_font_url( string $url ): bool {
		$host = wp_parse_url( str_starts_with( $url, '//' ) ? 'https:' . $url : $url, PHP_URL_HOST );
		if ( ! is_string( $host ) ) {
			return false;
		}
		$host = strtolower( $host );
		foreach ( self::HOSTS as $font_host ) {
			if ( $host === $font_host || str_ends_with( $host, '.' . $font_host ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Stylesheets von Schriftdiensten nicht laden.
	 *
	 * @param string|false $src Adresse.
	 * @return string|false
	 */
	public static function filter_style_src( $src ) {
		return is_string( $src ) && self::is_font_url( $src ) ? false : $src;
	}

	/**
	 * Ressourcen-Hinweise zu Schriftdiensten entfernen.
	 *
	 * @param array<int, mixed> $urls Hinweise (Adresse oder Array mit `href`).
	 * @return array<int, mixed>
	 */
	public static function filter_resource_hints( array $urls ): array {
		$kept = array();
		foreach ( $urls as $url ) {
			$href = is_array( $url ) ? (string) ( $url['href'] ?? '' ) : (string) $url;
			if ( self::is_font_url( $href ) ) {
				continue;
			}
			$kept[] = $url;
		}
		return $kept;
	}
}
