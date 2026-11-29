<?php
/**
 * Freiwillige Interessenauswahl ohne Konto.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor;

/**
 * Die Auswahl wird nur im Browser gespeichert (localStorage) und nie an den Server gesendet.
 * Die Seite bleibt für den Seiten-Cache identisch; die Umsortierung passiert im Browser.
 */
final class Interests {

	public const STORAGE_KEY = 'bid_interests';

	/**
	 * HTML der Auswahl.
	 *
	 * @param list<array{slug: string, title: string}&array<string, mixed>> $worlds Veröffentlichte Welten.
	 */
	public static function render_picker( array $worlds ): string {
		if ( array() === $worlds ) {
			return '';
		}
		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( 'bid-interests' );
		}
		$chips = '';
		foreach ( $worlds as $world ) {
			$chips .= sprintf(
				'<button type="button" class="bid-chip" aria-pressed="false" data-bid-interest="%1$s">%2$s</button>',
				esc_attr( (string) $world['slug'] ),
				esc_html( (string) $world['title'] )
			);
		}
		return sprintf(
			'<section class="bid-interests" data-bid-storage="%1$s" aria-labelledby="bid-interests-title"><h2 id="bid-interests-title">%2$s</h2><p>%3$s</p><div class="bid-interests__chips">%4$s</div><p class="bid-interests__note">%5$s <button type="button" class="bid-interests__reset" data-bid-interest-reset>%6$s</button></p></section>',
			esc_attr( self::STORAGE_KEY ),
			esc_html__( 'Was interessiert dich?', 'bid-advisor' ),
			esc_html__( 'Wähl deine Lieblingswelten. Wir zeigen sie dir dann zuerst.', 'bid-advisor' ),
			$chips,
			esc_html__( 'Deine Auswahl bleibt nur in diesem Browser.', 'bid-advisor' ),
			esc_html__( 'Auswahl zurücksetzen', 'bid-advisor' )
		);
	}
}
