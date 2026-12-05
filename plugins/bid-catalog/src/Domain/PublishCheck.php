<?php
/**
 * Veröffentlichungsprüfung für redaktionelle Inhalte.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Domain;

/**
 * Reine Prüflogik ohne Datenbank. Fehler verhindern die Veröffentlichung, Hinweise nicht.
 *
 * Fehler: Preisangabe im selben Abschnitt wie ein Amazon-Produkt (ADR-0003, Amazon-Preise nie).
 * Hinweise: keine oder unveröffentlichte Welt, kein Auszug, wenig Text, unbelegte Superlative.
 */
final class PublishCheck {

	public const OPTION = 'bid_publish_check';

	/**
	 * Startwerte der Einstellungen.
	 *
	 * @return array{min_words: array<string, int>, claims: string[]}
	 */
	public static function defaults(): array {
		return array(
			'min_words' => array(
				'post'           => 150,
				'bid_guide'      => 400,
				'bid_collection' => 60,
			),
			'claims'    => array(
				'Bestseller',
				'meistverkauft',
				'Testsieger',
				'Nr. 1',
				'beliebteste',
				'am beliebtesten',
				'unschlagbar',
				'garantiert',
				'getestet',
				'im Test',
				'Testurteil',
				'Vergleichssieger',
				'Preis-Leistungs-Sieger',
				'Kundenliebling',
				'haben wir ausprobiert',
				'unsere Erfahrung',
				'bewiesen',
				'klinisch',
				'zertifiziert',
				'100 %',
				'Kaufberatung',
				'Kaufberatungen',
				'Kaufempfehlung',
				'Kaufempfehlungen',
				'wir empfehlen',
				'unsere Empfehlung',
				'Empfehlung der Redaktion',
				'jetzt kaufen',
				'sofort zuschlagen',
			),
		);
	}

	/**
	 * Einstellungen bereinigen.
	 *
	 * @param array<mixed> $raw Eingabe.
	 * @return array{min_words: array<string, int>, claims: string[]}
	 */
	public static function settings( array $raw ): array {
		$defaults  = self::defaults();
		$min_words = array();
		foreach ( $defaults['min_words'] as $type => $value ) {
			$given              = is_array( $raw['min_words'] ?? null ) ? ( $raw['min_words'][ $type ] ?? $value ) : $value;
			$min_words[ $type ] = max( 0, min( 5000, (int) $given ) );
		}
		$claims = array();
		foreach ( (array) ( $raw['claims'] ?? $defaults['claims'] ) as $claim ) {
			$claim = trim( (string) $claim );
			if ( '' !== $claim && ! in_array( $claim, $claims, true ) ) {
				$claims[] = mb_substr( $claim, 0, 60 );
			}
		}
		return array(
			'min_words' => $min_words,
			'claims'    => $claims,
		);
	}

	/**
	 * Inhalt prüfen.
	 *
	 * @param array<string, mixed> $post     type, content, excerpt, has_world, world_public.
	 * @param array<mixed>         $settings Einstellungen (siehe settings()).
	 * @return list<array{code: string, level: string, message: string}>
	 */
	public static function run( array $post, array $settings = array() ): array {
		$settings = self::settings( $settings );
		$type     = (string) ( $post['type'] ?? 'post' );
		$content  = (string) ( $post['content'] ?? '' );
		$text     = self::plain( $content );
		$findings = array();

		foreach ( self::sections( $content ) as $section ) {
			if ( self::mentions_amazon( $section ) && self::mentions_money( self::plain( $section ) ) ) {
				// Amazon-Preise nie anzeigen, auch keine Spannen (ADR-0003).
				$findings[] = self::finding( 'amazon_money', 'error', __( 'Im selben Abschnitt wie ein Amazon-Produkt steht ein Eurobetrag. Bei Amazon-Produkten werden nie Beträge oder Spannen genannt. Bitte den Betrag entfernen oder in einen eigenen Abschnitt ohne Amazon-Bezug setzen.', 'bid-catalog' ) );
				break;
			}
		}
		if ( empty( $post['has_world'] ) ) {
			$findings[] = self::finding( 'no_world', 'warning', __( 'Keine Kategorie mit Produktwelt gewählt. Der Inhalt erscheint dann in keiner Welt und nicht in Entdecken nach Interessen.', 'bid-catalog' ) );
		} elseif ( empty( $post['world_public'] ) ) {
			$findings[] = self::finding( 'world_hidden', 'warning', __( 'Die zugeordnete Produktwelt ist noch nicht veröffentlicht. Der Inhalt erscheint bis dahin nicht in Entdecken.', 'bid-catalog' ) );
		}
		if ( '' === trim( (string) ( $post['excerpt'] ?? '' ) ) ) {
			$findings[] = self::finding( 'no_excerpt', 'warning', __( 'Kein Auszug. Karten und Suchergebnisse nehmen dann den Textanfang.', 'bid-catalog' ) );
		}
		$minimum = $settings['min_words'][ $type ] ?? 0;
		$words   = self::word_count( $text );
		if ( $minimum > 0 && $words < $minimum ) {
			/* translators: 1: Wörter im Text, 2: Mindestzahl. */
			$findings[] = self::finding( 'thin', 'warning', sprintf( __( 'Mit %1$d Wörtern ist der Text kürzer als die eingestellten %2$d. Dünne Seiten bekommen später noindex.', 'bid-catalog' ), $words, $minimum ) );
		}
		$claims = array_values( array_filter( $settings['claims'], static fn( string $claim ): bool => self::contains_claim( $text, $claim ) ) );
		if ( array() !== $claims ) {
			/* translators: %s: gefundene Begriffe. */
			$findings[] = self::finding( 'claims', 'warning', sprintf( __( 'Begriffe prüfen: %s. Aussagen wie „Testsieger“ oder „Bestseller“ nur, wenn eine Quelle oder Messung sie belegt. Kauf- und Empfehlungswörter wie „Kaufberatung“ oder „wir empfehlen“ locker umschreiben: Wir zeigen und erklären, entscheiden tut der Leser.', 'bid-catalog' ), implode( ', ', $claims ) ) );
		}
		return $findings;
	}

	/**
	 * Gibt es Fehler, die die Veröffentlichung verhindern?
	 *
	 * @param array<int, array<string, string>> $findings Ergebnis von run().
	 */
	public static function blocks( array $findings ): bool {
		foreach ( $findings as $finding ) {
			if ( 'error' === ( $finding['level'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Abschnitte: Blöcke oder Absätze.
	 *
	 * @param string $content Inhalt.
	 * @return string[]
	 */
	public static function sections( string $content ): array {
		$parts = preg_split( '/<!--\s*\/?wp:[^>]*-->|<\/p>|<\/li>|\R\s*\R/u', $content );
		return array_values( array_filter( false === $parts ? array( $content ) : $parts, static fn( string $part ): bool => '' !== trim( $part ) ) );
	}

	/**
	 * Verweist der Abschnitt auf ein Amazon-Produkt (Box, Link, Kurzlink)?
	 *
	 * @param string $section Abschnitt.
	 */
	public static function mentions_amazon( string $section ): bool {
		return 1 === preg_match( '/\[bid_amazon\b|amazon\.[a-z.]{2,6}\/|amzn\.(to|eu)\//i', $section );
	}

	/**
	 * Enthält der Text einen Eurobetrag?
	 *
	 * @param string $text Klartext.
	 */
	public static function mentions_money( string $text ): bool {
		return 1 === preg_match( '/\d[\d.,]*\s*(€|eur\b|euro\b)|€\s*\d/iu', $text );
	}

	/**
	 * Klartext ohne Tags und Kurzcodes.
	 *
	 * @param string $content Inhalt.
	 */
	public static function plain( string $content ): string {
		$text = (string) preg_replace( '/\[[^\]]*\]|<!--.*?-->/su', ' ', $content );
		$text = html_entity_decode( (string) preg_replace( '/<[^>]+>/', ' ', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Wörter zählen (auch mit Umlauten).
	 *
	 * @param string $text Klartext.
	 */
	public static function word_count( string $text ): int {
		return (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', $text );
	}

	/**
	 * Begriff als eigenes Wort im Text?
	 *
	 * @param string $text  Klartext.
	 * @param string $claim Begriff.
	 */
	public static function contains_claim( string $text, string $claim ): bool {
		return 1 === preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $claim, '/' ) . '(?![\p{L}\p{N}])/iu', $text );
	}

	/**
	 * Ein Befund.
	 *
	 * @param string $code    Schlüssel.
	 * @param string $level   error oder warning.
	 * @param string $message Text.
	 * @return array{code: string, level: string, message: string}
	 */
	private static function finding( string $code, string $level, string $message ): array {
		return array(
			'code'    => $code,
			'level'   => $level,
			'message' => $message,
		);
	}
}
