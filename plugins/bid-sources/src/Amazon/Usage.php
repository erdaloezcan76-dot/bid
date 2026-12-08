<?php
/**
 * Tageszähler für Amazon-Anfragen.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Zählt Anfragen je Tag (UTC) und sperrt, sobald das Tageskontingent erreicht ist.
 *
 * Der Zähler ist pure Logik über einem Zustand `{day, count}`; das Speichern übernimmt der Client.
 */
final class Usage {

	public const OPTION = 'bid_amazon_usage';

	/**
	 * Konstruktor.
	 *
	 * @param string $day   Tag im Format Y-m-d.
	 * @param int    $count Bisherige Anfragen an diesem Tag.
	 * @param int    $errors Davon fehlgeschlagen.
	 */
	public function __construct(
		public readonly string $day,
		public readonly int $count = 0,
		public readonly int $errors = 0,
	) {}

	/**
	 * Aus gespeichertem Zustand laden; an einem neuen Tag beginnt der Zähler bei null.
	 *
	 * @param mixed  $stored Gespeicherter Wert.
	 * @param string $today  Heutiger Tag (Y-m-d).
	 */
	public static function from_stored( mixed $stored, string $today ): self {
		if ( is_array( $stored ) && ( $stored['day'] ?? '' ) === $today && is_numeric( $stored['count'] ?? null ) ) {
			return new self( $today, max( 0, (int) $stored['count'] ), is_numeric( $stored['errors'] ?? null ) ? max( 0, (int) $stored['errors'] ) : 0 );
		}
		return new self( $today, 0 );
	}

	/**
	 * Ist noch Platz für eine Anfrage?
	 *
	 * @param int $daily_limit Tageskontingent.
	 */
	public function allows( int $daily_limit ): bool {
		return $this->count < max( 0, $daily_limit );
	}

	/**
	 * Nach einer Anfrage.
	 */
	public function increment(): self {
		return new self( $this->day, $this->count + 1, $this->errors );
	}

	/**
	 * Nach einer fehlgeschlagenen Anfrage (zählt bei „davon Fehler“).
	 */
	public function fail(): self {
		return new self( $this->day, $this->count, $this->errors + 1 );
	}

	/**
	 * Zum Speichern.
	 *
	 * @return array{day: string, count: int, errors: int}
	 */
	public function to_array(): array {
		return array(
			'day'    => $this->day,
			'count'  => $this->count,
			'errors' => $this->errors,
		);
	}
}
