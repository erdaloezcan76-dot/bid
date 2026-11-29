<?php
/**
 * Zugangsdaten der Amazon Creators API.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Liest die Zugangsdaten nur aus Konstanten in wp-config.php oder aus Umgebungsvariablen.
 *
 * Es gibt bewusst kein Eingabefeld im Admin: Zugangsdaten landen so nie in der Datenbank,
 * in Exporten oder im Repository (CLAUDE.md, Abschnitt Sicherheit). Werte werden nie ausgegeben.
 */
final class Credentials {

	public const ID     = 'BID_AMAZON_CREDENTIAL_ID';
	public const SECRET = 'BID_AMAZON_CREDENTIAL_SECRET';
	public const TAG    = 'BID_AMAZON_PARTNER_TAG';

	/**
	 * Wert einer Zugangsangabe, leer wenn nicht gesetzt.
	 *
	 * @param string $name Name der Konstante bzw. Umgebungsvariable.
	 */
	public static function get( string $name ): string {
		if ( ! in_array( $name, array( self::ID, self::SECRET, self::TAG ), true ) ) {
			return '';
		}
		if ( defined( $name ) ) {
			$value = constant( $name );
			return is_string( $value ) ? trim( $value ) : '';
		}
		$env = getenv( $name );
		return is_string( $env ) ? trim( $env ) : '';
	}

	/**
	 * Sind alle drei Angaben vorhanden?
	 */
	public static function configured(): bool {
		return '' !== self::get( self::ID ) && '' !== self::get( self::SECRET ) && '' !== self::get( self::TAG );
	}

	/**
	 * Welche Angaben fehlen (nur Namen, nie Werte).
	 *
	 * @return list<string>
	 */
	public static function missing(): array {
		return array_values(
			array_filter(
				array( self::ID, self::SECRET, self::TAG ),
				static fn( string $name ): bool => '' === self::get( $name )
			)
		);
	}
}
