<?php
/**
 * Passt ein Amazon-Produkt zum Thema der Box?
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Amazon liefert zu „grill holzkohle“ auch Anzünder, Abdeckhauben und Grillbürsten. Nach dem Verkaufsrang geordnet
 * stehen dann nur noch die billigen Zubehörteile oben, weil sie öfter verkauft werden als ein Grill. Diese Klasse
 * prüft darum, ob der Produktname zu den Suchbegriffen der Box passt (ohne WordPress testbar, ADR-0020).
 *
 * Regeln (nur der Anfang des Titels zählt, bis zum ersten „|“, „,“, „:“, „ - “, „(“ oder „für“, damit
 * „Abdeckhaube für Kugelgrill“ kein Kugelgrill ist):
 * - Ein Wort passt, wenn es gleich einem Suchwort ist oder darauf endet („Holzkohlegrill“ endet auf „grill“).
 *   Im Deutschen steht das Grundwort am Ende: „Grillanzünder“ ist ein Anzünder, kein Grill.
 * - Ein Wort passt auch, wenn das Suchwort darauf endet („Grill“ zu „Kugelgrill“) oder beide dasselbe Grundwort
 *   mit mindestens fünf Buchstaben haben („Holzkohlegrill“ und „Kugelgrill“).
 * - Einfache Mehrzahl-Endungen zählen nicht („Pfannen“ = „Pfanne“).
 * - Material-, Farb- und Hauttyp-Wörter („Baumwolle“, „schwarz“, „fettige Haut“) zählen nur, wenn die Suchbegriffe
 *   sonst nichts enthalten. Sonst wären bei „Handtuch Baumwolle“ auch Geschirrtücher aus Baumwolle passend.
 *
 * Nur ein Hilfsmittel für Reihenfolge und Auswahl. Es bewertet keine Produkte.
 */
final class Relevance {

	/**
	 * Wörter, die nichts über die Produktart sagen.
	 */
	private const STOP = array( 'damen', 'herren', 'kinder', 'unisex', 'set', 'sets', 'stück', 'groß', 'klein', 'mini', 'extra', 'super', 'neue', 'neuer', 'neues', 'oder', 'ohne', 'für', 'fuer', 'mit', 'und', 'aus', 'von', 'zum', 'zur', 'der', 'die', 'das', 'auto', 'haushalt', 'küche', 'kueche', 'elektrisch', 'leicht', 'wasserdicht', 'einsteiger', 'anfänger' );

	/**
	 * Wörter für Eigenschaften statt Produktarten: Material, Farbe, Hauttyp. Sie zählen nur, wenn sonst kein Suchwort bleibt.
	 */
	private const ATTRIBUTES = array( 'baumwolle', 'bio', 'wolle', 'merino', 'merinowolle', 'leinen', 'seide', 'satin', 'leder', 'kunstleder', 'wildleder', 'fleece', 'daunen', 'edelstahl', 'gusseisen', 'aluminium', 'metall', 'holz', 'bambus', 'silikon', 'glas', 'keramik', 'porzellan', 'kunststoff', 'plastik', 'schwarz', 'weiss', 'weiß', 'grau', 'blau', 'rot', 'grün', 'gruen', 'beige', 'braun', 'rosa', 'haut', 'fettige', 'trockene', 'sensible', 'empfindliche' );

	/**
	 * Endungen, die bei gleichem Ende nichts über das Grundwort sagen.
	 */
	private const WEAK_ENDINGS = array( 'ung', 'ungen', 'keit', 'heit', 'tion', 'isch', 'lich', 'schaft' );

	/**
	 * Suchwörter aus den Suchbegriffen (klein, ohne Füllwörter, mindestens vier Zeichen).
	 *
	 * @param string $keywords Suchbegriffe.
	 * @return list<string>
	 */
	public static function tokens( string $keywords ): array {
		$out = array();
		foreach ( self::words( $keywords ) as $word ) {
			if ( mb_strlen( $word ) >= 3 && ! in_array( $word, self::STOP, true ) && ! preg_match( '/^\d/u', $word ) && ( mb_strlen( $word ) >= 4 || in_array( $word, self::ATTRIBUTES, true ) ) ) {
				$out[] = $word;
			}
		}
		$out  = array_values( array_unique( $out ) );
		$kind = array_values( array_filter( $out, static fn( string $word ): bool => ! in_array( $word, self::ATTRIBUTES, true ) ) );
		return array() !== $kind ? $kind : $out;
	}

	/**
	 * Wie viele Suchwörter passen zum Titelanfang? 0 = passt nicht.
	 *
	 * @param string   $title  Produktname.
	 * @param string[] $tokens Suchwörter.
	 */
	public static function score( string $title, array $tokens ): int {
		$words = self::words( self::head( $title ) );
		$score = 0;
		foreach ( $tokens as $token ) {
			foreach ( $words as $word ) {
				if ( self::match( $word, $token ) ) {
					++$score;
					break;
				}
			}
		}
		return $score;
	}

	/**
	 * Nur passende Zeilen, Reihenfolge bleibt. Ohne Suchwörter bleiben alle.
	 *
	 * @param list<array<string, mixed>> $rows     Zeilen mit `title`.
	 * @param string                     $keywords Suchbegriffe.
	 * @return list<array<string, mixed>>
	 */
	public static function filter( array $rows, string $keywords ): array {
		$tokens = self::tokens( $keywords );
		if ( array() === $tokens ) {
			return array_values( $rows );
		}
		return array_values( array_filter( $rows, static fn( array $row ): bool => self::score( (string) ( $row['title'] ?? '' ), $tokens ) > 0 ) );
	}

	/**
	 * Nur passende Zeilen, wenn es davon genug gibt, sonst passende zuerst (Rückfall wie `prefer`).
	 * Für „Passende Produkte“: Lieber nur Handtücher als Handtücher und Geschirrtücher gemischt.
	 *
	 * @param list<array<string, mixed>> $rows     Zeilen mit `title`.
	 * @param string                     $keywords Suchbegriffe.
	 * @param int                        $min      Mindestzahl passender Zeilen.
	 * @return list<array<string, mixed>>
	 */
	public static function narrow( array $rows, string $keywords, int $min ): array {
		$matching = self::filter( $rows, $keywords );
		return count( $matching ) >= $min ? $matching : self::prefer( $rows, $keywords );
	}

	/**
	 * Passende Zeilen zuerst (mehr Treffer vor weniger), sonst stabile Reihenfolge.
	 *
	 * @param list<array<string, mixed>> $rows     Zeilen mit `title`.
	 * @param string                     $keywords Suchbegriffe.
	 * @return list<array<string, mixed>>
	 */
	public static function prefer( array $rows, string $keywords ): array {
		$tokens = self::tokens( $keywords );
		if ( array() === $tokens ) {
			return array_values( $rows );
		}
		$list = array();
		foreach ( array_values( $rows ) as $index => $row ) {
			$list[] = array( -self::score( (string) ( $row['title'] ?? '' ), $tokens ), $index, $row );
		}
		usort( $list, static fn( array $a, array $b ): int => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
		return array_map( static fn( array $item ): array => $item[2], $list );
	}

	/**
	 * Anfang des Titels: bis zum ersten Trenner, höchstens zwölf Wörter.
	 *
	 * @param string $title Produktname.
	 */
	public static function head( string $title ): string {
		$parts = preg_split( '/\s*(?:\||,|;|:|\(|\s[-–—]\s|\s(?:für|for|passend)\s)\s*/iu', $title );
		$head  = is_array( $parts ) ? (string) ( $parts[0] ?? '' ) : $title;
		$words = preg_split( '/\s+/u', trim( $head ) );
		return implode( ' ', array_slice( is_array( $words ) ? $words : array(), 0, 12 ) );
	}

	/**
	 * Passt ein Titelwort zu einem Suchwort?
	 *
	 * @param string $word  Titelwort (klein).
	 * @param string $token Suchwort (klein).
	 */
	public static function match( string $word, string $token ): bool {
		$word  = self::stem( $word );
		$token = self::stem( $token );
		if ( mb_strlen( $word ) < 3 ) {
			return false;
		}
		if ( $word === $token || str_ends_with( $word, $token ) ) {
			return true;
		}
		if ( mb_strlen( $word ) >= 5 && str_ends_with( $token, $word ) ) {
			return true;
		}
		$common = self::common_suffix( $word, $token );
		if ( mb_strlen( $common ) < 5 ) {
			return false;
		}
		foreach ( self::WEAK_ENDINGS as $ending ) {
			if ( str_ends_with( $common, $ending ) && mb_strlen( $common ) < 7 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Wörter eines Textes, klein geschrieben.
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	private static function words( string $text ): array {
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * Einfache Mehrzahl-Endung abschneiden (nur bei längeren Wörtern).
	 *
	 * @param string $word Wort.
	 */
	private static function stem( string $word ): string {
		if ( mb_strlen( $word ) > 5 ) {
			return (string) preg_replace( '/(?:en|n|s|e)$/u', '', $word );
		}
		return $word;
	}

	/**
	 * Gemeinsames Ende zweier Wörter.
	 *
	 * @param string $a Wort.
	 * @param string $b Wort.
	 */
	private static function common_suffix( string $a, string $b ): string {
		$a   = mb_str_split( $a );
		$b   = mb_str_split( $b );
		$out = array();
		$len = min( count( $a ), count( $b ) );
		$na  = count( $a );
		$nb  = count( $b );
		for ( $i = 1; $i <= $len; $i++ ) {
			if ( $a[ $na - $i ] !== $b[ $nb - $i ] ) {
				break;
			}
			array_unshift( $out, $a[ $na - $i ] );
		}
		return implode( '', $out );
	}
}
