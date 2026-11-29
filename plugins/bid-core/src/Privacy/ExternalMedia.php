<?php
/**
 * Externe Bilder erst nach Einwilligung.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

use const BrauchIchDoch\Core\PLUGIN_FILE;
use const BrauchIchDoch\Core\VERSION;

/**
 * Statt eines externen Bildes steht ein Platzhalter mit Knopf. Erst der Klick lädt das Bild
 * vom fremden Server. „Immer laden“ merkt sich der Browser lokal (localStorage), der Server
 * erfährt davon nichts, und die Seite bleibt zwischenspeicherbar.
 */
final class ExternalMedia {

	public const HANDLE    = 'bid-external-media';
	public const SHORTCODE = 'bid_bilder_einwilligung';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
		add_shortcode( self::SHORTCODE, array( self::class, 'settings_html' ) );
	}

	/**
	 * Skript registrieren; geladen wird es nur auf Seiten mit Platzhalter.
	 */
	public static function register_assets(): void {
		wp_register_script(
			self::HANDLE,
			plugins_url( 'assets/external-media.js', PLUGIN_FILE ),
			array(),
			VERSION . '.' . (string) filemtime( dirname( PLUGIN_FILE ) . '/assets/external-media.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Platzhalter für ein externes Bild; ohne sichere Adresse leer.
	 *
	 * @param string $url      Bildadresse (https).
	 * @param string $alt      Alternativtext.
	 * @param string $provider Anbieter, z. B. „Amazon“.
	 */
	public static function placeholder( string $url, string $alt, string $provider ): string {
		if ( 1 !== preg_match( '#^https://[^\s"\'<>]+$#i', $url ) ) {
			return '';
		}
		if ( function_exists( 'wp_enqueue_script' ) && function_exists( 'did_action' ) && did_action( 'wp_enqueue_scripts' ) ) {
			wp_enqueue_script( self::HANDLE );
		}
		/* translators: %s: Anbieter. */
		$load = sprintf( __( 'Bild von %s laden', 'bid-core' ), $provider );
		/* translators: %s: Anbieter. */
		$note = sprintf( __( 'Beim Laden geht deine IP-Adresse an %s.', 'bid-core' ), $provider );
		return sprintf(
			'<span class="bid-ext-media" data-bid-ext-src="%1$s" data-bid-ext-alt="%2$s"><button type="button" class="bid-ext-media__load" data-bid-ext-load>%3$s</button><button type="button" class="bid-ext-media__always" data-bid-ext-always>%4$s</button><small class="bid-ext-media__note">%5$s</small></span>',
			esc_url( $url ),
			esc_attr( $alt ),
			esc_html( $load ),
			esc_html__( 'Bilder immer laden', 'bid-core' ),
			esc_html( $note )
		);
	}

	/**
	 * Einstellung für die Datenschutzseite: Stand anzeigen und widerrufen.
	 */
	public static function settings_html(): string {
		wp_enqueue_script( self::HANDLE );
		return '<p class="bid-ext-settings" data-bid-ext-settings><span data-bid-ext-state>' . esc_html__( 'Externe Produktbilder werden erst nach deinem Klick geladen.', 'bid-core' ) . '</span> <button type="button" data-bid-ext-revoke hidden>' . esc_html__( 'Nicht mehr automatisch laden', 'bid-core' ) . '</button></p>';
	}
}
