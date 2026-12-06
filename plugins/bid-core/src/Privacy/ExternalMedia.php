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
		// Einbettungen (YouTube, Karten, Social Media, eigenes HTML) erst nach Einwilligung.
		foreach ( array( 'embed_oembed_html', 'the_content', 'render_block_core/html', 'render_block_core/embed', 'widget_text_content', 'widget_block_content' ) as $hook ) {
			add_filter( $hook, array( self::class, 'gate_html' ), 99 );
		}
	}

	/**
	 * Fremde Frames durch Platzhalter ersetzen und fremde Skripte entfernen.
	 *
	 * Ein `<iframe>` von einem fremden Server lädt erst nach Einwilligung „Externe Medien“ oder
	 * nach Klick. `<script src>` von fremden Servern (z. B. Einbett-Skripte sozialer Netzwerke)
	 * fällt weg; der verlinkte Inhalt bleibt als Link stehen.
	 *
	 * @param mixed $html HTML.
	 * @return mixed
	 */
	public static function gate_html( mixed $html ): mixed {
		if ( ! is_string( $html ) || ( false === stripos( $html, '<iframe' ) && false === stripos( $html, '<script' ) ) ) {
			return $html;
		}
		$own = function_exists( 'home_url' ) ? (string) parse_url( home_url( '/' ), PHP_URL_HOST ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- nur Host.
		return self::gate( $html, $own );
	}

	/**
	 * Ersetzung ohne WordPress-Abhängigkeit (für Tests).
	 *
	 * @param string $html HTML.
	 * @param string $own  Eigener Host.
	 */
	public static function gate( string $html, string $own ): string {
		$foreign = static function ( string $url ) use ( $own ): bool {
			$url  = str_starts_with( $url, '//' ) ? 'https:' . $url : $url;
			$host = parse_url( html_entity_decode( $url, ENT_QUOTES ), PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- nur Host.
			if ( ! is_string( $host ) || '' === $host ) {
				return false;
			}
			$bare = static fn( string $h ): string => (string) preg_replace( '/^www\./', '', strtolower( $h ) );
			return $bare( $host ) !== $bare( $own );
		};

		$html = (string) preg_replace_callback(
			'#<iframe\b([^>]*)>.*?</iframe>#is',
			static function ( array $m ) use ( $foreign ): string {
				if ( 1 !== preg_match( '#\ssrc\s*=\s*(["\'])(.*?)\1#is', $m[1], $src ) || ! $foreign( $src[2] ) ) {
					return $m[0];
				}
				$title = 1 === preg_match( '#\stitle\s*=\s*(["\'])(.*?)\1#is', $m[1], $t ) ? html_entity_decode( $t[2], ENT_QUOTES ) : '';
				return self::frame( html_entity_decode( $src[2], ENT_QUOTES ), $title );
			},
			$html
		);
		return (string) preg_replace_callback(
			'#<script\b([^>]*)>\s*</script>#is',
			static function ( array $m ) use ( $foreign ): string {
				return 1 === preg_match( '#\ssrc\s*=\s*(["\'])(.*?)\1#is', $m[1], $src ) && $foreign( $src[2] ) ? '' : $m[0];
			},
			$html
		);
	}

	/**
	 * Platzhalter für einen eingebetteten Inhalt (iframe) von einem fremden Server.
	 *
	 * @param string $url   Adresse (https).
	 * @param string $title Titel des Frames.
	 */
	public static function frame( string $url, string $title ): string {
		$url = str_starts_with( $url, '//' ) ? 'https:' . $url : $url;
		if ( 1 !== preg_match( '#^https://[^\s"\'<>]+$#i', $url ) ) {
			return '';
		}
		self::$needed = true;
		if ( function_exists( 'wp_enqueue_script' ) && function_exists( 'did_action' ) && did_action( 'wp_enqueue_scripts' ) ) {
			wp_enqueue_script( self::HANDLE );
		}
		$host = (string) parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- nur Host.
		/* translators: %s: Anbieter (Domain). */
		$load = sprintf( __( 'Inhalt von %s laden', 'bid-core' ), $host );
		/* translators: %s: Anbieter (Domain). */
		$note = sprintf( __( 'Beim Laden geht deine IP-Adresse an %s, der Anbieter kann Cookies setzen.', 'bid-core' ), $host );
		return sprintf(
			'<span class="bid-ext-media bid-ext-media--frame" data-bid-ext-frame="%1$s" data-bid-ext-alt="%2$s"><button type="button" class="bid-ext-media__load" data-bid-ext-load>%3$s</button><button type="button" class="bid-ext-media__always" data-bid-consent-open>%4$s</button><small class="bid-ext-media__note">%5$s</small> <a href="%1$s" target="_blank" rel="noopener">%6$s</a></span>',
			esc_url( $url ),
			esc_attr( $title ),
			esc_html( $load ),
			esc_html__( 'Externe Medien erlauben (Cookie-Einstellungen)', 'bid-core' ),
			esc_html( $note ),
			esc_html__( 'direkt beim Anbieter öffnen', 'bid-core' )
		);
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
				'text'  => __( 'Produktbilder von Amazon und anderen Partnern sowie eingebettete Inhalte (etwa Videos), direkt von deren Servern geladen. Dabei geht deine IP-Adresse dorthin, die Anbieter können eigene Cookies setzen. Ohne Einwilligung siehst du einen Platzhalter.', 'bid-core' ),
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
