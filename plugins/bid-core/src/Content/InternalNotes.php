<?php
/**
 * Interne Notizen nie öffentlich zeigen.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

/**
 * Entfernt Arbeitsnotizen wie `[OFFEN: …]`, `[PLATZHALTER: …]` und `[ANNAHME: …]` aus allem, was Besucher sehen.
 *
 * Solche Notizen gehören in die Redaktion, nicht auf die Website (E, 06.12.2026). Sie können aus den Seitenentwürfen,
 * aus dem Rechtstexte-Generator oder von Hand in eine Seite geraten. Im Editor bleiben sie sichtbar, damit sie
 * abgearbeitet werden. Ein Absatz, der nur aus einer Notiz besteht, verschwindet ganz.
 */
final class InternalNotes {

	/**
	 * Muster einer Notiz.
	 */
	public const PATTERN = '/\[(?:OFFEN|PLATZHALTER|ANNAHME|TODO)\b[^\[\]]*\]/u';

	/**
	 * Hooks registrieren. Spät, damit auch Kurzcodes und Blöcke schon ausgegeben sind.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			return;
		}
		add_filter( 'the_content', array( self::class, 'strip' ), 99 );
		add_filter( 'render_block', array( self::class, 'strip' ), 99 );
		add_filter( 'term_description', array( self::class, 'strip' ), 99 );
		add_filter( 'get_the_excerpt', array( self::class, 'strip' ), 99 );
	}

	/**
	 * Notizen und dadurch leere Absätze entfernen.
	 *
	 * @param mixed $html HTML.
	 */
	public static function strip( mixed $html ): string {
		$html = (string) $html;
		if ( ! str_contains( $html, '[' ) || 1 !== preg_match( self::PATTERN, $html ) ) {
			return $html;
		}
		$html = (string) preg_replace( self::PATTERN, '', $html );
		$html = (string) preg_replace( '#<p\b[^>]*>(?:\s|&nbsp;|<br\s*/?>)*</p>\s*#iu', '', $html );
		return (string) preg_replace( '#<li\b[^>]*>\s*</li>\s*#iu', '', $html );
	}

	/**
	 * Notizen aus einem Text herauslösen (für Importe): gibt den bereinigten Text und die Notizen zurück.
	 *
	 * @param string $html HTML.
	 * @return array{content: string, notes: list<string>}
	 */
	public static function extract( string $html ): array {
		preg_match_all( self::PATTERN, $html, $m );
		$notes   = array_values( array_unique( array_map( static fn( string $n ): string => trim( $n, '[] ' ), $m[0] ) ) );
		$content = (string) preg_replace( '#<!-- wp:paragraph -->\s*<p>\s*(?:\[(?:OFFEN|PLATZHALTER|ANNAHME|TODO)\b[^\[\]]*\]\s*)+</p>\s*<!-- /wp:paragraph -->\s*#u', '', $html );
		return array(
			'content' => trim( self::strip( $content ) ),
			'notes'   => $notes,
		);
	}
}
