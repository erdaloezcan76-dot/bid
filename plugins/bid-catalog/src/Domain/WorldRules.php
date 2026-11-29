<?php
/**
 * Regeln, mit denen Produkte einer Produktwelt zugeordnet werden.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Domain;

/**
 * Feed-Regeln, Ausschlüsse, Amazon-Suchbegriffe und Browse Nodes je Welt.
 *
 * Alles ist Datensatz im Admin, nichts ist Code (CLAUDE.md, Abschnitt Architektur).
 * Eine Feed-Regel ist ein Text, der in der Kategorie eines Partnerartikels vorkommt.
 * Mit dem Vorsatz `titel:` wird stattdessen der Produkttitel geprüft.
 * Ausschlüsse gelten für Kategorie und Titel und haben Vorrang.
 */
final class WorldRules {

	public const MAX_LINES  = 200;
	public const MAX_LENGTH = 100;
	public const TITLE      = 'titel:';

	/**
	 * Textfeld mit einer Angabe je Zeile in eine bereinigte Liste umwandeln.
	 *
	 * @param string|array<mixed> $raw Text oder Liste.
	 * @return list<string>
	 */
	public static function lines( string|array $raw ): array {
		$items = is_array( $raw ) ? $raw : preg_split( '/\r\n|\r|\n|;/', $raw );
		$clean = array();
		foreach ( (array) $items as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $item ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, ohne WordPress testbar.
			$item = mb_substr( $item, 0, self::MAX_LENGTH );
			if ( '' !== $item && ! in_array( mb_strtolower( $item ), array_map( 'mb_strtolower', $clean ), true ) ) {
				$clean[] = $item;
			}
			if ( count( $clean ) >= self::MAX_LINES ) {
				break;
			}
		}
		return $clean;
	}

	/**
	 * Browse Nodes: nur Ziffernfolgen (Amazon-Kategorie-IDs).
	 *
	 * @param string|array<mixed> $raw Text oder Liste.
	 * @return list<string>
	 */
	public static function nodes( string|array $raw ): array {
		return array_values( array_filter( self::lines( $raw ), static fn( string $node ): bool => 1 === preg_match( '/^\d{1,20}$/', $node ) ) );
	}

	/**
	 * Passt ein Artikel zu den Regeln einer Welt?
	 *
	 * @param list<string> $rules    Feed-Regeln.
	 * @param list<string> $exclude  Ausschlüsse.
	 * @param string       $category Kategorie aus dem Feed.
	 * @param string       $title    Produkttitel.
	 */
	public static function matches( array $rules, array $exclude, string $category, string $title ): bool {
		$category = mb_strtolower( $category );
		$title    = mb_strtolower( $title );
		foreach ( $exclude as $word ) {
			$word = mb_strtolower( trim( $word ) );
			if ( '' !== $word && ( str_contains( $category, $word ) || str_contains( $title, $word ) ) ) {
				return false;
			}
		}
		foreach ( $rules as $rule ) {
			$rule = mb_strtolower( trim( $rule ) );
			if ( str_starts_with( $rule, self::TITLE ) ) {
				$needle = trim( substr( $rule, strlen( self::TITLE ) ) );
				if ( '' !== $needle && str_contains( $title, $needle ) ) {
					return true;
				}
				continue;
			}
			if ( '' !== $rule && str_contains( $category, $rule ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Erste passende Welt in der Reihenfolge der Liste.
	 *
	 * @param list<array{slug: string, feed_rules: list<string>, exclude: list<string>}&array<string, mixed>> $worlds   Welten in Menüreihenfolge.
	 * @param string                                                                                         $category Kategorie aus dem Feed.
	 * @param string                                                                                         $title    Produkttitel.
	 */
	public static function assign( array $worlds, string $category, string $title ): ?string {
		foreach ( $worlds as $world ) {
			if ( self::matches( $world['feed_rules'], $world['exclude'], $category, $title ) ) {
				return $world['slug'];
			}
		}
		return null;
	}
}
