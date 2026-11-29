<?php
/**
 * Referrer-Policy für alle öffentlichen Seiten.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

/**
 * Fremde Seiten (Shops, Partnernetzwerke, Bildserver) sehen beim Klick nur die Domain,
 * nicht die volle Adresse mit Suchbegriffen oder Parametern (Abmahn-Checkliste, Punkt 2).
 * Gesetzt als HTTP-Kopfzeile und zusätzlich als Meta-Tag, falls ein Seitencache Kopfzeilen verliert.
 */
final class ReferrerPolicy {

	public const POLICY = 'strict-origin-when-cross-origin';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'send_headers', array( self::class, 'header' ) );
		add_action( 'wp_head', array( self::class, 'meta' ), 1 );
	}

	/**
	 * Kopfzeile senden.
	 */
	public static function header(): void {
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: ' . self::POLICY );
		}
	}

	/**
	 * Meta-Tag ausgeben.
	 */
	public static function meta(): void {
		echo '<meta name="referrer" content="' . esc_attr( self::POLICY ) . '" />' . "\n";
	}
}
