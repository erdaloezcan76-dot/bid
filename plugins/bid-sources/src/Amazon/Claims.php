<?php
/**
 * Werbeversprechen in Amazon-Titeln erkennen (ohne WordPress testbar).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Produkte, deren Titel oder Merkmale mit Testsiegen, Rangplätzen oder Garantien werben, blenden wir aus.
 *
 * Amazon-Texte dürfen wir nicht umschreiben (ADR-0003). Ein Titel wie „Testsieger 2026“ würde bei uns
 * aber den Eindruck eines Tests erwecken, den es nicht gab (docs/redaktion/TEXTREGELN.md). Deshalb
 * erscheint so ein Produkt gar nicht. Die Begriffe pflegt E unter BrauchIchDoch → Produkte.
 */
final class Claims {

	/**
	 * Option mit den Begriffen (eine Zeile je Begriff). Fehlt sie, gelten die Standardbegriffe.
	 */
	public const OPTION = 'bid_amazon_claim_terms';

	/**
	 * Standardbegriffe, Groß- und Kleinschreibung egal.
	 *
	 * @var list<string>
	 */
	public const DEFAULTS = array(
		'Testsieger',
		'Test-Sieger',
		'Testurteil',
		'Testnote',
		'im Test',
		'Warentest',
		'Öko-Test',
		'Ökotest',
		'Oekotest',
		'Vergleichssieger',
		'Preis-Leistungs-Sieger',
		'Nr. 1',
		'Nummer 1',
		'#1',
		'Platz 1',
		'Bestseller',
		'meistverkauft',
		'Kundenliebling',
		'risikofrei',
		'klinisch bewiesen',
	);

	/**
	 * Merker, ob der Seiten-Cache nach dem Einspielen dieser Prüfung schon geleert wurde.
	 */
	public const APPLIED = 'bid_amazon_claims_applied';

	/**
	 * Stand der Prüfung. Erhöhen, wenn sich die Standardliste ändert.
	 */
	public const VERSION = '1';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'apply_once' ), 20 );
	}

	/**
	 * Nach einem Datei-Upload einmal alle Amazon-Seiten im Cache verwerfen, damit die Prüfung sofort greift.
	 */
	public static function apply_once(): void {
		if ( self::VERSION === get_option( self::APPLIED ) ) {
			return;
		}
		update_option( self::APPLIED, self::VERSION, false );
		Shelf::changed();
	}

	/**
	 * Gespeicherte Begriffe oder die Standardliste.
	 *
	 * @return list<string>
	 */
	public static function terms(): array {
		$raw = get_option( self::OPTION, null );
		return null === $raw || false === $raw ? self::DEFAULTS : self::from( $raw );
	}

	/**
	 * Begriffe aus Text oder Liste bereinigen.
	 *
	 * @param mixed $raw Zeilen als Text oder Liste.
	 * @return list<string>
	 */
	public static function from( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/\R/', $raw );
		}
		$terms = array();
		foreach ( is_array( $raw ) ? $raw : array() as $term ) {
			$term = trim( preg_replace( '/\s+/u', ' ', (string) $term ) ?? '' );
			if ( '' !== $term && mb_strlen( $term ) <= 60 && ! in_array( $term, $terms, true ) ) {
				$terms[] = $term;
			}
		}
		return array_slice( $terms, 0, 100 );
	}

	/**
	 * Erster gefundener Begriff im Text, sonst leer.
	 *
	 * Leerzeichen und Punkte im Begriff sind flexibel („Nr. 1“ findet auch „Nr.1“), eine Zahl am Ende
	 * nicht Teil einer längeren Zahl („Nr. 1“ findet nicht „Nr. 10“), ein kurzer Begriff nur als eigenes
	 * Wort („im Test“ findet nicht „Schwimm Test“).
	 *
	 * @param string       $text  Titel, Merkmale.
	 * @param list<string> $terms Begriffe.
	 */
	public static function match( string $text, array $terms ): string {
		if ( '' === trim( $text ) ) {
			return '';
		}
		foreach ( $terms as $term ) {
			if ( 1 === preg_match( self::pattern( $term ), $text ) ) {
				return $term;
			}
		}
		return '';
	}

	/**
	 * Enthält eine gespeicherte Amazon-Zeile ein Werbeversprechen?
	 *
	 * @param array<string, mixed> $row Zeile aus `bid_amazon_items`.
	 */
	public static function blocked( array $row ): bool {
		$text = (string) ( $row['title'] ?? '' ) . "\n" . (string) ( $row['features'] ?? '' );
		return '' !== self::match( $text, self::terms() );
	}

	/**
	 * Regulärer Ausdruck für einen Begriff.
	 *
	 * @param string $term Begriff.
	 */
	private static function pattern( string $term ): string {
		$parts = preg_split( '/[\s.]+/u', $term, -1, PREG_SPLIT_NO_EMPTY );
		$parts = array_map( static fn( string $part ): string => preg_quote( $part, '/' ), false === $parts ? array() : $parts );
		$body  = implode( '[\s.]*', $parts );
		// Kurze Begriffe nur als eigenes Wort, lange auch in Zusammensetzungen („Amazon-Bestseller“).
		$start = 1 === preg_match( '/^[\p{L}\p{N}]/u', $term ) && mb_strlen( $term ) <= 8 ? '(?<![\p{L}\p{N}])' : '';
		$end   = 1 === preg_match( '/\d$/u', $term ) ? '(?![\p{N}])' : '';
		return '/' . $start . $body . $end . '/iu';
	}
}
