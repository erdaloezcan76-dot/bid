<?php
/**
 * Häufige Fragen aus Inhalten lesen (für FAQPage).
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

/**
 * Erkennt Fragen und Antworten im gespeicherten Inhalt, ohne Datenbank.
 *
 * Format 1 (bevorzugt): je Frage ein Block „Details“ (core/details), Frage im summary, Antwort darunter.
 * Format 2 (Rückfall): Überschrift H2 mit „Fragen“ oder „FAQ“, darunter H3-Überschriften, die mit „?“ enden,
 * und die folgenden Absätze bis zur nächsten Überschrift als Antwort.
 *
 * Nur sichtbarer Redaktionstext kommt ins Schema, nie Produkt- oder Partnerdaten (ADR-0003).
 */
final class Faq {

	public const MAX = 20;

	/**
	 * Fragen und Antworten aus HTML.
	 *
	 * @param string $html Inhalt.
	 * @return list<array{q: string, a: string}>
	 */
	public static function extract( string $html ): array {
		$items = self::from_details( $html );
		if ( array() === $items ) {
			$items = self::from_headings( $html );
		}
		$seen   = array();
		$result = array();
		foreach ( $items as $item ) {
			$key = mb_strtolower( $item['q'] );
			if ( '' === $item['q'] || '' === $item['a'] || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$result[]     = $item;
			if ( count( $result ) >= self::MAX ) {
				break;
			}
		}
		return $result;
	}

	/**
	 * Format 1: details/summary.
	 *
	 * @param string $html Inhalt.
	 * @return list<array{q: string, a: string}>
	 */
	private static function from_details( string $html ): array {
		if ( ! preg_match_all( '#<details\b[^>]*>\s*<summary\b[^>]*>(.*?)</summary>(.*?)</details>#is', $html, $matches, PREG_SET_ORDER ) ) {
			return array();
		}
		$items = array();
		foreach ( $matches as $match ) {
			$items[] = array(
				'q' => Text::plain( $match[1] ),
				'a' => Text::plain( $match[2] ),
			);
		}
		return $items;
	}

	/**
	 * Format 2: Überschriften.
	 *
	 * @param string $html Inhalt.
	 * @return list<array{q: string, a: string}>
	 */
	private static function from_headings( string $html ): array {
		$parts = preg_split( '#(<h[2-3]\b[^>]*>.*?</h[2-3]>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$items    = array();
		$in_faq   = false;
		$question = '';
		$answer   = '';
		foreach ( $parts as $part ) {
			if ( preg_match( '#^<h([23])\b[^>]*>(.*?)</h[23]>$#is', $part, $head ) ) {
				if ( '' !== $question ) {
					$items[] = array(
						'q' => $question,
						'a' => Text::plain( $answer ),
					);
				}
				$question = '';
				$answer   = '';
				$text     = Text::plain( $head[2] );
				if ( '2' === $head[1] ) {
					$in_faq = 1 === preg_match( '/fragen|faq/iu', $text );
				} elseif ( $in_faq && str_ends_with( $text, '?' ) ) {
					$question = $text;
				}
				continue;
			}
			if ( '' !== $question ) {
				$answer .= ' ' . $part;
			}
		}
		if ( '' !== $question ) {
			$items[] = array(
				'q' => $question,
				'a' => Text::plain( $answer ),
			);
		}
		return $items;
	}
}
