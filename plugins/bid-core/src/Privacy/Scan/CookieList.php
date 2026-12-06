<?php
/**
 * Kurzcode [bid_cookie_liste] für die Cookie-Seite.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy\Scan;

use BrauchIchDoch\Core\Privacy\Consent;

/**
 * Listet je Stufe alle Cookies, Browser-Speicher-Einträge und fremden Server: eingebaute Einträge,
 * vom Inhaber bestätigte Funde und die Bildserver, die der letzte Scan hinter Platzhaltern gefunden hat.
 * Unbestätigte Funde erscheinen nicht öffentlich, sondern als Warnung im Admin.
 */
final class CookieList {

	public const SHORTCODE = 'bid_cookie_liste';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Ausgabe des Kurzcodes.
	 */
	public static function shortcode(): string {
		$result = get_option( Scanner::RESULT, array() );
		$result = is_array( $result ) ? $result : array();
		$hosts  = array();
		foreach ( is_array( $result['findings'] ?? null ) ? $result['findings'] : array() as $finding ) {
			if ( 'consent-host' === ( $finding['type'] ?? '' ) ) {
				$hosts[] = (string) $finding['key'];
			}
		}
		$labels = array( 'necessary' => __( 'Notwendig', 'bid-core' ) );
		foreach ( Consent::categories() as $key => $row ) {
			$labels[ $key ] = $row['label'];
		}
		return self::html( self::rows( Scanner::known(), $hosts, array_keys( $labels ) ), $labels, (int) ( $result['time'] ?? 0 ) );
	}

	/**
	 * Zeilen je Stufe und Zielgruppe.
	 *
	 * @param array<string, array<string, mixed>> $known      Bekannte Einträge.
	 * @param string[]                            $hosts      Bildserver hinter Platzhaltern.
	 * @param string[]                            $categories Aktive Stufen.
	 * @return array<string, array<int, array{name: string, kind: string, provider: string, purpose: string, duration: string, audience: string}>>
	 */
	public static function rows( array $known, array $hosts, array $categories ): array {
		$out = array_fill_keys( $categories, array() );
		foreach ( $known as $entry ) {
			$type     = (string) ( $entry['type'] ?? '' );
			$category = (string) ( $entry['category'] ?? '' );
			if ( 'script' === $type || ! isset( $out[ $category ] ) ) {
				continue;
			}
			$out[ $category ][] = array(
				'name'     => (string) ( $entry['key'] ?? '' ),
				'kind'     => self::kind( $type ),
				'provider' => (string) ( $entry['provider'] ?? '' ),
				'purpose'  => (string) ( $entry['purpose'] ?? '' ),
				'duration' => (string) ( $entry['duration'] ?? '' ),
				'audience' => 'editors' === ( $entry['audience'] ?? '' ) ? 'editors' : 'visitors',
			);
		}
		if ( isset( $out['media'] ) ) {
			sort( $hosts );
			foreach ( array_unique( $hosts ) as $host ) {
				$out['media'][] = array(
					'name'     => $host,
					'kind'     => self::kind( 'host' ),
					'provider' => str_contains( $host, 'amazon' ) ? 'Amazon' : $host,
					'purpose'  => __( 'Produktbilder. Der Server erfährt deine IP-Adresse und Browserangaben und kann eigene Cookies setzen. Lädt erst nach Einwilligung oder Klick auf „Bild laden“.', 'bid-core' ),
					'duration' => __( 'beim Laden', 'bid-core' ),
					'audience' => 'visitors',
				);
			}
			if ( array() === $hosts ) {
				$out['media'][] = array(
					'name'     => __( 'Bildserver von Amazon und Partnern', 'bid-core' ),
					'kind'     => self::kind( 'host' ),
					'provider' => __( 'Amazon, Partner', 'bid-core' ),
					'purpose'  => __( 'Produktbilder. Der Server erfährt deine IP-Adresse und Browserangaben und kann eigene Cookies setzen. Lädt erst nach Einwilligung oder Klick auf „Bild laden“.', 'bid-core' ),
					'duration' => __( 'beim Laden', 'bid-core' ),
					'audience' => 'visitors',
				);
			}
		}
		if ( isset( $out['statistics'] ) ) {
			$out['statistics'][] = array(
				'name'     => __( 'Eigene Statistik', 'bid-core' ),
				'kind'     => __( 'kein Cookie, kein Speicher', 'bid-core' ),
				'provider' => __( 'Brauch ich doch! (eigener Server)', 'bid-core' ),
				'purpose'  => __( 'Zählt als Tagessummen: aufgerufene Seite, Herkunft (Art und Name der Suchmaschine oder Domain der vorherigen Website, Kampagne), grobe Geräte- und Bildschirmklasse, gesehene und angeklickte Bereiche und Produkte, Klicks auf Partnerlinks. Ohne IP-Adresse, Uhrzeit oder Kennung. Manche Listen ordnen sich danach.', 'bid-core' ),
				'duration' => __( '400 Tage', 'bid-core' ),
				'audience' => 'visitors',
			);
		}
		return $out;
	}

	/**
	 * Bezeichnung einer Art für Besucher.
	 *
	 * @param string $type Art.
	 */
	private static function kind( string $type ): string {
		return match ( $type ) {
			'cookie'  => __( 'Cookie', 'bid-core' ),
			'storage' => __( 'Browser-Speicher (localStorage)', 'bid-core' ),
			'host'    => __( 'Externer Server', 'bid-core' ),
			default   => $type,
		};
	}

	/**
	 * HTML der Liste.
	 *
	 * @param array<string, array<int, array<string, string>>> $rows   Zeilen je Stufe.
	 * @param array<string, string>                            $labels Namen der Stufen.
	 * @param int                                              $time   Zeitpunkt des letzten Scans.
	 */
	public static function html( array $rows, array $labels, int $time ): string {
		$html    = '<div class="bid-cookie-list">';
		$editors = array();
		foreach ( $rows as $category => $items ) {
			$visible = array_filter( $items, static fn( array $r ): bool => 'visitors' === $r['audience'] );
			$editors = array_merge( $editors, array_filter( $items, static fn( array $r ): bool => 'editors' === $r['audience'] ) );
			if ( array() === $visible ) {
				continue;
			}
			$html .= '<h3>' . esc_html( $labels[ $category ] ?? $category ) . '</h3>';
			$html .= 'necessary' === $category
				? self::note( __( 'Immer aktiv', 'bid-core' ), __( 'Ohne geht die Seite nicht, oder du hast die Funktion selbst gewählt.', 'bid-core' ) )
				: self::note( __( 'Nur mit Einwilligung', 'bid-core' ), __( 'Standardmäßig aus. Du schaltest es im Cookie-Banner ein oder aus.', 'bid-core' ) );
			$html .= self::table( $visible );
		}
		if ( array() !== $editors ) {
			$html .= '<h3>' . esc_html__( 'Nur für die Redaktion', 'bid-core' ) . '</h3>' . self::note( __( 'Nie bei deinem Besuch', 'bid-core' ), __( 'Diese Cookies entstehen nur bei der Anmeldung im Redaktionsbereich.', 'bid-core' ) );
			$html .= self::table( $editors );
		}
		if ( $time > 0 ) {
			/* translators: %s: Datum. */
			$html .= '<p class="bid-cookie-list__checked"><small>' . esc_html( sprintf( __( 'Zuletzt automatisch geprüft: %s', 'bid-core' ), wp_date( 'd.m.Y', $time ) ) ) . '</small></p>';
		}
		return $html . '</div>';
	}

	/**
	 * Hinweis unter der Überschrift einer Stufe, mit Etikett.
	 *
	 * @param string $badge Etikett.
	 * @param string $text  Text.
	 */
	private static function note( string $badge, string $text ): string {
		return '<p class="bid-cookie-list__note"><span class="bid-cookie-list__badge">' . esc_html( $badge ) . '</span> ' . esc_html( $text ) . '</p>';
	}

	/**
	 * Tabelle: Name (mit Art), Zweck (mit Anbieter), Dauer. Auf dem Handy stapeln sich die Zeilen als Karten.
	 *
	 * @param array<int|string, array<string, string>> $items Zeilen.
	 */
	private static function table( array $items ): string {
		$name    = __( 'Name', 'bid-core' );
		$purpose = __( 'Zweck', 'bid-core' );
		$expires = __( 'Dauer', 'bid-core' );
		$html    = '<div class="bid-cookie-table"><table><thead><tr><th scope="col">' . esc_html( $name ) . '</th><th scope="col">' . esc_html( $purpose ) . '</th><th scope="col">' . esc_html( $expires ) . '</th></tr></thead><tbody>';
		foreach ( $items as $row ) {
			$html .= '<tr>';
			$html .= '<th scope="row" data-label="' . esc_attr( $name ) . '"><code class="bid-cookie-table__name">' . esc_html( $row['name'] ) . '</code><span class="bid-cookie-table__kind">' . esc_html( $row['kind'] ) . '</span></th>';
			$html .= '<td data-label="' . esc_attr( $purpose ) . '">' . esc_html( $row['purpose'] );
			if ( '' !== $row['provider'] ) {
				/* translators: %s: Anbieter. */
				$html .= '<span class="bid-cookie-table__provider">' . esc_html( sprintf( __( 'Anbieter: %s', 'bid-core' ), $row['provider'] ) ) . '</span>';
			}
			$html .= '</td>';
			$html .= '<td data-label="' . esc_attr( $expires ) . '" class="bid-cookie-table__duration">' . esc_html( $row['duration'] ) . '</td>';
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div>';
	}
}
