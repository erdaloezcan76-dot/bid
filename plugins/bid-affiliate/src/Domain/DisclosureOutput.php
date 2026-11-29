<?php
/**
 * Werbekennzeichnung in WordPress.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Domain;

/**
 * Hängt die Kennzeichnung ein: „Anzeige“ an Partnerlinks im Inhalt und der Hinweis am
 * Seitenende, falls das Theme ihn nicht selbst zeigt (`add_theme_support( 'bid-disclosure' )`).
 */
final class DisclosureOutput {

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		// Vor do_shortcode (11): Boxen aus Shortcodes tragen ihre eigene Kennzeichnung.
		add_filter( 'the_content', array( self::class, 'content' ), 10 );
		add_filter( 'widget_block_content', array( self::class, 'content' ), 10 );
		add_action( 'wp_footer', array( self::class, 'footer' ), 20 );
	}

	/**
	 * Partnerlinks im Inhalt kennzeichnen.
	 *
	 * @param mixed $content Inhalt.
	 */
	public static function content( mixed $content ): string {
		$content = is_string( $content ) ? $content : '';
		if ( is_admin() || '' === $content ) {
			return $content;
		}
		$hosts = apply_filters( 'bid_affiliate_link_hosts', Disclosure::HOSTS );
		$hosts = is_array( $hosts ) ? array_values( array_filter( $hosts, 'is_string' ) ) : Disclosure::HOSTS;
		return Disclosure::label_links( $content, $hosts );
	}

	/**
	 * Ist Amazon als Partner eingeschaltet?
	 */
	public static function amazon_enabled(): bool {
		foreach ( ( new PartnerStore() )->all() as $partner ) {
			if ( $partner->is_amazon() && $partner->enabled ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ist irgendein Partner eingeschaltet?
	 */
	public static function any_enabled(): bool {
		foreach ( ( new PartnerStore() )->all() as $partner ) {
			if ( $partner->enabled ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hinweis am Seitenende, wenn das Theme keinen eigenen zeigt (z. B. Standard-Theme).
	 */
	public static function footer(): void {
		if ( current_theme_supports( 'bid-disclosure' ) || ! self::any_enabled() ) {
			return;
		}
		echo '<p class="bid-disclosure bid-disclosure--plugin">' . esc_html( Disclosure::footer_text( self::amazon_enabled() ) ) . '</p>';
	}
}
