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
 * Statt eines externen Bildes steht zunächst ein Platzhalter. Hat der Besucher im Einwilligungs-Banner
 * „Externe Medien“ erlaubt (Stufe `media`, wie bei Tierstartklar und Kauf bei Jack), lädt das Skript alle Bilder sofort. Ohne Einwilligung lädt
 * ein Klick auf „Bild laden“ nur dieses eine Bild. Die Wahl speichert nur der Browser (localStorage),
 * der Server erfährt davon nichts, und die Seite bleibt zwischenspeicherbar.
 */
final class ExternalMedia {

	public const HANDLE    = 'bid-external-media';
	public const SHORTCODE = 'bid_bilder_einwilligung';
	public const CATEGORY  = 'media';

	/**
	 * Wurde schon ein Platzhalter ausgegeben, bevor das Skript angemeldet war?
	 *
	 * Block-Themes rendern die Vorlage vor `wp_head`, also vor `wp_enqueue_scripts`.
	 * Ohne diese Merkhilfe würde das Skript dort nie geladen, und die Bilder blieben Platzhalter.
	 *
	 * @var bool
	 */
	private static bool $needed = false;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
		add_filter( 'bid_consent_categories', array( self::class, 'consent_category' ), 5 );
		add_shortcode( self::SHORTCODE, array( self::class, 'settings_html' ) );
	}

	/**
	 * Stufe „Externe Medien“ (Amazon-Produktbilder) im Einwilligungs-Banner (vor „Statistik“).
	 *
	 * @param mixed $categories Bisher angemeldete Stufen.
	 * @return array<mixed>
	 */
	public static function consent_category( mixed $categories ): array {
		$categories = is_array( $categories ) ? $categories : array();
		return array(
			self::CATEGORY => array(
				'label' => __( 'Externe Medien', 'bid-core' ),
				'text'  => __( 'Produktbilder von Amazon und anderen Partnern, direkt von deren Servern geladen. Dabei geht deine IP-Adresse dorthin. Ohne Einwilligung siehst du einen Platzhalter.', 'bid-core' ),
			),
		) + $categories;
	}

	/**
	 * Skript registrieren; geladen wird es nur auf Seiten mit Platzhalter.
	 */
	public static function register_assets(): void {
		wp_register_script(
			self::HANDLE,
			plugins_url( 'assets/external-media.js', PLUGIN_FILE ),
			Consent::active() ? array( Consent::HANDLE ) : array(),
			VERSION . '.' . (string) filemtime( dirname( PLUGIN_FILE ) . '/assets/external-media.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		if ( self::$needed ) {
			wp_enqueue_script( self::HANDLE );
		}
	}

	/**
	 * Ob ein Platzhalter das Skript braucht (für Tests).
	 */
	public static function needed(): bool {
		return self::$needed;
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
		self::$needed = true;
		if ( function_exists( 'wp_enqueue_script' ) && function_exists( 'did_action' ) && did_action( 'wp_enqueue_scripts' ) ) {
			wp_enqueue_script( self::HANDLE );
		}
		/* translators: %s: Anbieter. */
		$load = sprintf( __( 'Bild von %s laden', 'bid-core' ), $provider );
		/* translators: %s: Anbieter. */
		$note = sprintf( __( 'Beim Laden geht deine IP-Adresse an %s.', 'bid-core' ), $provider );
		return sprintf(
			'<span class="bid-ext-media" data-bid-ext-src="%1$s" data-bid-ext-alt="%2$s"><button type="button" class="bid-ext-media__load" data-bid-ext-load>%3$s</button><button type="button" class="bid-ext-media__always" data-bid-consent-open>%4$s</button><small class="bid-ext-media__note">%5$s</small></span>',
			esc_url( $url ),
			esc_attr( $alt ),
			esc_html( $load ),
			esc_html__( 'Bilder anzeigen (Cookie-Einstellungen)', 'bid-core' ),
			esc_html( $note )
		);
	}

	/**
	 * Früher eigene Einstellung „Bilder immer laden“. Heute regelt das der Einwilligungs-Banner
	 * (`[bid_einwilligung]`), der Kurzcode bleibt für bestehende Seiten und gibt nichts mehr aus.
	 */
	public static function settings_html(): string {
		return '';
	}
}
