<?php
/**
 * Reine Texthilfen für Titel und Beschreibungen.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

/**
 * Bereinigt Texte für den Seitenkopf: keine Tags, keine HTML-Entities, echte UTF-8-Zeichen, kurze Fassung.
 *
 * Längen nach den Empfehlungen von Google Search Central: Titel kurz und eindeutig (Anzeige bis etwa
 * 600 Pixel, rund 60 Zeichen), Beschreibung als Zusammenfassung (Anzeige meist bis etwa 155 Zeichen).
 */
final class Text {

	public const TITLE_MAX       = 60;
	public const TITLE_MIN       = 30;
	public const DESCRIPTION_MAX = 155;
	public const DESCRIPTION_MIN = 70;
	public const HEADLINE_MAX    = 110;

	/**
	 * Reiner Text: Blöcke, Kurzcodes, Tags und Entities entfernen, Leerraum zusammenfassen.
	 *
	 * @param string $text Text oder HTML.
	 */
	public static function plain( string $text ): string {
		$text = (string) preg_replace( '/<!--.*?-->/s', ' ', $text );
		$text = (string) preg_replace( '/\[[a-z_][^\]]*\]/i', ' ', $text );
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text );
		$text = (string) preg_replace( '#</(p|div|li|h[1-6]|summary|details|br)>|<br\s*/?>#i', ' ', $text );
		$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, auch ohne WordPress testbar.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\u{00A0}", ' ', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Auf höchstens $max Zeichen kürzen, an einer Wortgrenze, mit „…“.
	 *
	 * @param string $text Reiner Text.
	 * @param int    $max  Höchstlänge.
	 */
	public static function shorten( string $text, int $max ): string {
		$text = trim( $text );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, ' ,.;:–-' ) . '…';
	}

	/**
	 * Beschreibung aus Kandidaten: der erste nicht leere, bei Bedarf um den nächsten ergänzt, gekürzt.
	 *
	 * @param string[] $candidates Texte in Reihenfolge der Priorität (HTML erlaubt).
	 */
	public static function description( array $candidates ): string {
		$parts = array();
		foreach ( $candidates as $candidate ) {
			$plain = self::plain( $candidate );
			if ( '' === $plain || in_array( $plain, $parts, true ) ) {
				continue;
			}
			$parts[] = $plain;
			if ( mb_strlen( implode( ' ', $parts ) ) >= self::DESCRIPTION_MIN ) {
				break;
			}
		}
		return self::shorten( implode( ' ', $parts ), self::DESCRIPTION_MAX );
	}

	/**
	 * Titel mit Marke, aber nur, wenn das Ganze noch in die empfohlene Länge passt.
	 *
	 * @param string $name      Name der Seite.
	 * @param string $site      Markenname.
	 * @param string $separator Trenner.
	 */
	public static function title( string $name, string $site, string $separator = '|' ): string {
		$name = self::plain( $name );
		$site = self::plain( $site );
		if ( '' === $name ) {
			return $site;
		}
		if ( '' === $site || mb_stripos( $name, $site ) !== false ) {
			return $name;
		}
		$full = $name . ' ' . trim( $separator ) . ' ' . $site;
		return mb_strlen( $full ) <= self::TITLE_MAX ? $full : $name;
	}

	/**
	 * Bewertung einer Länge für die Anzeige im Admin: „kurz“, „gut“ oder „lang“.
	 *
	 * @param string $text Text.
	 * @param int    $min  Mindestlänge.
	 * @param int    $max  Höchstlänge.
	 */
	public static function rating( string $text, int $min, int $max ): string {
		$length = mb_strlen( trim( $text ) );
		if ( $length < $min ) {
			return 'kurz';
		}
		return $length > $max ? 'lang' : 'gut';
	}
}
