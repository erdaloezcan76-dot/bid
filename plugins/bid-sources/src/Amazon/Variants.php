<?php
/**
 * „Gibt's auch in …“: Farben und Größen aus den Amazon-Varianten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Zeigt am Produkt-Highlight und im Steckbrief-Vergleich, in wie vielen Farben und Größen es ein
 * Produkt bei Amazon gibt. Die Daten kommen aus getVariations (eine Anfrage je Elternprodukt), liegen
 * höchstens 23 Stunden im Zwischenspeicher und werden nur für Produkte geholt, die wirklich angezeigt
 * werden: Beim Anzeigen ohne Daten kommt das Elternprodukt in eine Warteschlange, der stündliche Lauf
 * holt höchstens vier davon über die Drossel. Ohne Daten erscheint einfach nichts.
 */
final class Variants {

	public const HOOK      = 'bid_amazon_variants';
	public const QUEUE     = 'bid_amazon_variant_queue';
	public const TRANSIENT = 'bid_amz_var_';
	public const PER_RUN   = 4;
	public const MAX_QUEUE = 40;
	public const LIFETIME  = 82800;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, RunLog::wrap( self::HOOK, array( self::class, 'run' ) ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Stündlichen Lauf einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 1200, 'hourly', self::HOOK );
		}
	}

	/**
	 * Lauf entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Kurzfassung zu einer Produktzeile („7 Farben und 5 Größen“) oder leer. Fehlen Daten, wird das Elternprodukt vorgemerkt.
	 *
	 * @param array<string, mixed> $row Zeile aus dem Speicher.
	 */
	public static function line( array $row ): string {
		$parent_asin = Parser::asin( $row['parent_asin'] ?? '' );
		if ( '' === $parent_asin || ! Formats::on( 'variants' ) ) {
			return '';
		}
		$data = get_transient( self::TRANSIENT . $parent_asin );
		if ( false === $data ) {
			self::enqueue( $parent_asin );
			return '';
		}
		return is_array( $data ) ? self::summary( $data ) : '';
	}

	/**
	 * Elternprodukt vormerken (höchstens 40 in der Schlange).
	 *
	 * @param string|int $parent_asin Eltern-ASIN.
	 */
	public static function enqueue( string|int $parent_asin ): void {
		$parent_asin = Parser::asin( $parent_asin );
		if ( '' === $parent_asin ) {
			return;
		}
		$queue = Shelf::asin_list( get_option( self::QUEUE, array() ) );
		if ( in_array( $parent_asin, $queue, true ) || count( $queue ) >= self::MAX_QUEUE ) {
			return;
		}
		$queue[] = $parent_asin;
		update_option( self::QUEUE, $queue, false );
	}

	/**
	 * Stündlicher Lauf: bis zu vier Elternprodukte abfragen.
	 */
	public static function run(): void {
		if ( ! Credentials::configured() || ! Formats::on( 'variants' ) ) {
			return;
		}
		$queue = Shelf::asin_list( get_option( self::QUEUE, array() ) );
		$done  = array();
		foreach ( array_slice( $queue, 0, self::PER_RUN ) as $parent_asin ) {
			if ( Client::paused() ) {
				break;
			}
			$result = Client::get_variations( $parent_asin );
			if ( ! $result['ok'] && Client::paused() ) {
				break;
			}
			// Auch ein leeres Ergebnis wird gemerkt, damit dasselbe Produkt nicht stündlich neu fragt.
			set_transient( self::TRANSIENT . $parent_asin, $result['ok'] ? ( $result['variations'] ?? array() ) : array(), self::LIFETIME );
			$done[] = $parent_asin;
		}
		if ( array() !== $done ) {
			update_option( self::QUEUE, array_values( array_diff( $queue, $done ) ), false );
			Shelf::changed();
		}
	}

	/**
	 * Satz für die Anzeige: „Gibt’s bei Amazon in 7 Farben und 5 Größen“.
	 *
	 * @param string $summary Kurzfassung aus line() oder summary().
	 */
	public static function sentence( string $summary ): string {
		/* translators: %s: z. B. „7 Farben und 5 Größen“. */
		return '' === $summary ? '' : sprintf( __( 'Gibt’s bei Amazon in %s', 'bid-sources' ), $summary );
	}

	/**
	 * „7 Farben und 5 Größen“ (ohne WordPress testbar bis auf die Übersetzung).
	 * Nur Dimensionen mit mindestens zwei Werten; Unbekanntes wird als Varianten gezählt.
	 *
	 * @param array<mixed> $data Ergebnis aus Parser::variations().
	 */
	public static function summary( array $data ): string {
		$parts = array();
		$known = false;
		foreach ( is_array( $data['dimensions'] ?? null ) ? $data['dimensions'] : array() as $dim ) {
			$count = is_array( $dim ) && is_array( $dim['values'] ?? null ) ? count( $dim['values'] ) : 0;
			$name  = is_array( $dim ) ? (string) ( $dim['name'] ?? '' ) : '';
			if ( $count < 2 ) {
				continue;
			}
			$label = self::label( $name, $count );
			if ( '' !== $label ) {
				$parts[] = $label;
				$known   = true;
			}
		}
		$total = is_numeric( $data['count'] ?? null ) ? (int) $data['count'] : 0;
		if ( ! $known && $total >= 2 ) {
			/* translators: %d: Anzahl der Varianten. */
			$parts[] = sprintf( _n( '%d Variante', '%d Varianten', $total, 'bid-sources' ), $total );
		}
		if ( array() === $parts ) {
			return '';
		}
		$last = (string) array_pop( $parts );
		return array() === $parts ? $last : implode( ', ', $parts ) . ' ' . __( 'und', 'bid-sources' ) . ' ' . $last;
	}

	/**
	 * Bezeichnung einer bekannten Dimension mit Anzahl, sonst leer.
	 *
	 * @param string $name  Name (z. B. color_name).
	 * @param int    $count Anzahl der Werte.
	 */
	private static function label( string $name, int $count ): string {
		switch ( $name ) {
			case 'color_name':
			case 'color':
				/* translators: %d: Anzahl. */
				return sprintf( _n( '%d Farbe', '%d Farben', $count, 'bid-sources' ), $count );
			case 'size_name':
			case 'size':
				/* translators: %d: Anzahl. */
				return sprintf( _n( '%d Größe', '%d Größen', $count, 'bid-sources' ), $count );
			case 'style_name':
			case 'style':
				/* translators: %d: Anzahl. */
				return sprintf( _n( '%d Ausführung', '%d Ausführungen', $count, 'bid-sources' ), $count );
			case 'pattern_name':
				/* translators: %d: Anzahl. */
				return sprintf( _n( '%d Muster', '%d Muster', $count, 'bid-sources' ), $count );
			default:
				return '';
		}
	}
}
