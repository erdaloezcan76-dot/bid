<?php
/**
 * Eigene Wortliste mit Produktarten je Thema (für Ersatzkacheln).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Liest `data/product-types.json`: Themen mit Erkennungswörtern, verwandten Themen und je 10 bis 25
 * Produktarten (ohne Marken), jede mit Symbol und Erkennungswörtern. Über den Filter
 * `bid_amazon_product_types` ergänzbar. Es werden nie Amazon-Texte gespeichert, nur das eigene Wort.
 */
final class ProductTypes {

	/**
	 * Geladene Themen.
	 *
	 * @var array<string, array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}>|null
	 */
	private static ?array $themes = null;

	/**
	 * Themen aus Rohdaten bereinigen (ohne WordPress testbar).
	 *
	 * @param mixed $data Inhalt der Datei.
	 * @return array<string, array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}>
	 */
	public static function parse( mixed $data ): array {
		$themes = array();
		$raw    = is_array( $data ) && is_array( $data['themes'] ?? null ) ? $data['themes'] : array();
		foreach ( $raw as $key => $theme ) {
			if ( ! is_array( $theme ) || ! is_array( $theme['types'] ?? null ) ) {
				continue;
			}
			$types = array();
			foreach ( $theme['types'] as $type ) {
				$name = is_array( $type ) && is_string( $type[0] ?? null ) ? trim( $type[0] ) : '';
				if ( '' === $name ) {
					continue;
				}
				$types[] = array(
					'name'  => $name,
					'icon'  => is_string( $type[1] ?? null ) ? $type[1] : 'tag',
					'match' => self::words( array_merge( array( $name ), is_array( $type[2] ?? null ) ? $type[2] : array() ) ),
				);
			}
			if ( array() === $types ) {
				continue;
			}
			$themes[ (string) $key ] = array(
				'label'   => is_string( $theme['label'] ?? null ) ? $theme['label'] : (string) $key,
				'match'   => self::words( is_array( $theme['match'] ?? null ) ? $theme['match'] : array() ),
				'related' => array_values( array_filter( is_array( $theme['related'] ?? null ) ? $theme['related'] : array(), 'is_string' ) ),
				'types'   => $types,
			);
		}
		return $themes;
	}

	/**
	 * Bereinigte Erkennungswörter.
	 *
	 * @param array<mixed> $words Wörter.
	 * @return list<string>
	 */
	private static function words( array $words ): array {
		$list = array();
		foreach ( $words as $word ) {
			$word = is_string( $word ) ? trim( self::normalize( $word ) ) : '';
			if ( '' !== $word ) {
				$list[ $word ] = $word;
			}
		}
		return array_values( $list );
	}

	/**
	 * Themen (Datei plus Filter).
	 *
	 * @return array<string, array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}>
	 */
	public static function themes(): array {
		if ( null === self::$themes ) {
			$file = dirname( __DIR__, 2 ) . '/data/product-types.json';
			$raw  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
			$data = json_decode( $raw, true );
			if ( function_exists( 'apply_filters' ) ) {
				$data = apply_filters( 'bid_amazon_product_types', $data );
			}
			self::$themes = self::parse( $data );
		}
		return self::$themes;
	}

	/**
	 * Themen für Tests setzen oder zurücksetzen.
	 *
	 * @param array<string, array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}>|null $themes Themen.
	 */
	public static function set( ?array $themes ): void {
		self::$themes = $themes;
	}

	/**
	 * Text für den Vergleich: klein, Satzzeichen zu Leerzeichen, mit Rand-Leerzeichen.
	 *
	 * @param string $text Text.
	 */
	public static function normalize( string $text ): string {
		$text = mb_strtolower( $text );
		$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		return ' ' . trim( $text ) . ' ';
	}

	/**
	 * Kommt das Wort im Text vor? Kurze Wörter (bis vier Zeichen) nur als ganzes Wort, längere auch in
	 * zusammengesetzten Wörtern („Skihandschuhe Damen“ enthält „skihandschuh“).
	 *
	 * @param string $word Normalisiertes Wort.
	 * @param string $text Normalisierter Text.
	 */
	public static function contains( string $word, string $text ): bool {
		$word = trim( $word );
		if ( '' === $word ) {
			return false;
		}
		if ( mb_strlen( $word ) <= 4 ) {
			return str_contains( $text, ' ' . $word . ' ' );
		}
		return str_contains( $text, $word );
	}

	/**
	 * Längstes passendes Erkennungswort einer Produktart im Text, 0 ohne Treffer.
	 *
	 * @param array{name: string, icon: string, match: list<string>} $type Produktart.
	 * @param string                                                 $text Normalisierter Text.
	 */
	private static function score( array $type, string $text ): int {
		$best = 0;
		foreach ( $type['match'] as $word ) {
			if ( self::contains( $word, $text ) ) {
				$best = max( $best, mb_strlen( trim( $word ) ) );
			}
		}
		return $best;
	}

	/**
	 * Thema zu Suchbegriff und Überschrift. Spezielles geht vor Allgemeinem: längere und mehr Treffer zählen mehr.
	 *
	 * @param string $text Suchbegriff und Überschrift.
	 * @return string Schlüssel des Themas oder leer.
	 */
	public static function theme_for( string $text ): string {
		$text = self::normalize( $text );
		$best = '';
		$max  = 0;
		foreach ( self::themes() as $key => $theme ) {
			$score = 0;
			foreach ( $theme['match'] as $word ) {
				if ( self::contains( $word, $text ) ) {
					$score += 2 * mb_strlen( trim( $word ) );
				}
			}
			foreach ( $theme['types'] as $type ) {
				$score += self::score( $type, $text );
			}
			if ( $score > $max ) {
				$max  = $score;
				$best = $key;
			}
		}
		return $best;
	}

	/**
	 * Eigene Produktart zu einem Produkttitel (längstes passendes Erkennungswort über alle Themen), leer ohne Treffer.
	 * Gespeichert wird nur dieses eigene Wort, nie der Amazon-Titel.
	 *
	 * @param string $title Titel.
	 * @param string $theme Bevorzugtes Thema (bei Gleichstand), optional.
	 */
	public static function classify( string $title, string $theme = '' ): string {
		$text   = self::normalize( $title );
		$best   = '';
		$max    = 0;
		$themes = self::themes();
		if ( '' !== $theme && isset( $themes[ $theme ] ) ) {
			$themes = array( $theme => $themes[ $theme ] ) + $themes;
		}
		foreach ( $themes as $data ) {
			foreach ( $data['types'] as $type ) {
				$score = self::score( $type, $text );
				if ( $score > $max ) {
					$max  = $score;
					$best = $type['name'];
				}
			}
		}
		return $best;
	}

	/**
	 * Symbol einer Produktart, `tag` wenn unbekannt.
	 *
	 * @param string $name Produktart.
	 */
	public static function icon( string $name ): string {
		foreach ( self::themes() as $theme ) {
			foreach ( $theme['types'] as $type ) {
				if ( $type['name'] === $name ) {
					return $type['icon'];
				}
			}
		}
		return 'tag';
	}
}
