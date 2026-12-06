<?php
/**
 * Einwilligungs-Banner (Produktbilder, Statistik).
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

use const BrauchIchDoch\Core\PLUGIN_FILE;
use const BrauchIchDoch\Core\VERSION;

/**
 * Kleiner Banner, der nur erscheint, wenn ein Plugin eine einwilligungspflichtige Stufe anmeldet
 * (Filter `bid_consent_categories`, z. B. „Externe Medien“ aus bid-core, „Statistik“ aus bid-affiliate).
 *
 * Die Auswahl speichert nur der Browser (localStorage `bid_consent`), der Server erfährt sie nicht,
 * und die Seite bleibt zwischenspeicherbar. Skripte fragen vor jeder Übertragung
 * `window.bidConsent.granted( 'statistics' )`. „Nur notwendige“ ist gleichwertig zu „Alle erlauben“,
 * jede Stufe lässt sich auch einzeln wählen. Kommt eine Stufe dazu, fragt der Banner alle neu.
 * Widerruf über `[bid_einwilligung]` (Datenschutzseite) oder jedes Element mit `data-bid-consent-open`.
 */
final class Consent {

	public const HANDLE    = 'bid-consent';
	public const SHORTCODE = 'bid_einwilligung';
	public const OPTION    = 'bid_consent_version';
	public const STORAGE   = 'bid_consent';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'banner' ), 30 );
		add_shortcode( self::SHORTCODE, array( self::class, 'settings_html' ) );
	}

	/**
	 * Angemeldete Stufen, bereinigt.
	 *
	 * @param mixed $raw Rückgabe des Filters.
	 * @return array<string, array{label: string, text: string}>
	 */
	public static function sanitize_categories( mixed $raw ): array {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key => $row ) {
			if ( ! is_string( $key ) || 1 !== preg_match( '/^[a-z]{3,20}$/', $key ) || 'necessary' === $key || ! is_array( $row ) ) {
				continue;
			}
			$label = trim( (string) ( $row['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$clean[ $key ] = array(
				'label' => $label,
				'text'  => trim( (string) ( $row['text'] ?? '' ) ),
			);
		}
		return $clean;
	}

	/**
	 * Stufen, für die eine Einwilligung nötig ist.
	 *
	 * @return array<string, array{label: string, text: string}>
	 */
	public static function categories(): array {
		return self::sanitize_categories( apply_filters( 'bid_consent_categories', array() ) );
	}

	/**
	 * Gibt es überhaupt etwas, das eine Einwilligung braucht?
	 */
	public static function active(): bool {
		return array() !== self::categories();
	}

	/**
	 * Version der Einwilligungstexte. Eine neue Version fragt alle Besucher neu.
	 */
	public static function version(): string {
		$version = (string) get_option( self::OPTION, '1' );
		return '' === $version ? '1' : $version;
	}

	/**
	 * Version, die der Browser speichert: Textversion plus Stufen. Eine neue Stufe fragt alle Besucher neu.
	 *
	 * @param string   $version Textversion.
	 * @param string[] $keys    Angemeldete Stufen.
	 */
	public static function storage_version( string $version, array $keys ): string {
		sort( $keys );
		// „b4“: Statistik umfasst jetzt Aufrufe, Herkunft, Geräteklasse und Bereiche (06.12.2026, ADR-0015), alle Besucher einmal neu fragen.
		return $version . '.' . substr( md5( 'b4|' . implode( ',', $keys ) ), 0, 8 );
	}

	/**
	 * Fingerabdruck je Stufe aus Textversion, Schlüssel, Name und Beschreibung. Der Browser merkt sich die
	 * Entscheidung je Stufe mit diesem Abdruck: Ändert sich eine Stufe (etwa „Statistik“), fragt der Banner
	 * nur dazu neu, eine schon erteilte Einwilligung für eine unveränderte Stufe („Externe Medien“) gilt weiter.
	 *
	 * @param string                                            $version    Textversion.
	 * @param array<string, array{label: string, text: string}> $categories Stufen.
	 * @return array<string, string>
	 */
	public static function category_hashes( string $version, array $categories ): array {
		$out = array();
		foreach ( $categories as $key => $row ) {
			$out[ $key ] = substr( md5( 'c1|' . $version . '|' . $key . '|' . $row['label'] . '|' . $row['text'] ), 0, 10 );
		}
		return $out;
	}

	/**
	 * Skript und Stil laden, nur wenn eine Stufe angemeldet ist.
	 */
	public static function enqueue(): void {
		if ( ! self::active() ) {
			return;
		}
		$dir = dirname( PLUGIN_FILE ) . '/assets/';
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/consent.css', PLUGIN_FILE ), array(), VERSION . '.' . (string) filemtime( $dir . 'consent.css' ) );
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/consent.js', PLUGIN_FILE ),
			array(),
			VERSION . '.' . (string) filemtime( $dir . 'consent.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.bidConsentConfig = ' . wp_json_encode(
				array(
					'key'        => self::STORAGE,
					'version'    => self::storage_version( self::version(), array_keys( self::categories() ) ),
					'labels'     => array_map( static fn( array $row ): string => $row['label'], self::categories() ),
					'categories' => array_keys( self::categories() ),
					'hashes'     => self::category_hashes( self::version(), self::categories() ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Adresse einer veröffentlichten Seite oder leer.
	 *
	 * @param string $slug Pfad der Seite.
	 */
	private static function page_url( string $slug ): string {
		$page = get_page_by_path( $slug );
		return $page instanceof \WP_Post && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	/**
	 * Banner ausgeben. Er ist zunächst versteckt; das Skript zeigt ihn, solange keine Auswahl gespeichert ist.
	 */
	public static function banner(): void {
		$categories = self::categories();
		if ( array() === $categories ) {
			return;
		}
		echo self::banner_html( $categories, self::page_url( 'datenschutz' ), self::page_url( 'impressum' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in banner_html escapt.
	}

	/**
	 * HTML des Banners: kurzer Text und nur drei Knöpfe, „Alle akzeptieren“ und „Nur notwendige“ gleichwertig,
	 * dazu „Einstellungen“. Erst dieser Knopf klappt die einzelnen Stufen auf (nie vorangekreuzt, § 25 TDDDG,
	 * EuGH Planet49), auch wenn der Banner über „Cookie-Einstellungen“ geöffnet wird (Wunsch E, 06.12.2026).
	 *
	 * @param array<string, array{label: string, text: string}> $categories Stufen.
	 * @param string                                            $privacy    Adresse der Datenschutzseite.
	 * @param string                                            $imprint    Adresse des Impressums.
	 */
	public static function banner_html( array $categories, string $privacy, string $imprint = '' ): string {
		$labels = array_values( array_map( static fn( array $row ): string => $row['label'], $categories ) );
		$last   = array_pop( $labels );
		$list   = array() === $labels ? (string) $last : implode( ', ', $labels ) . ' ' . __( 'und', 'bid-core' ) . ' ' . $last;

		$html  = '<div class="bid-consent" id="bid-consent" role="dialog" aria-modal="false" aria-labelledby="bid-consent-title" hidden>';
		$html .= '<p class="bid-consent__title" id="bid-consent-title" tabindex="-1">' . esc_html__( 'Cookies und Datenschutz', 'bid-core' ) . '</p>';
		/* translators: %s: Stufen, z. B. „Produktbilder und Statistik“. */
		$html .= '<p class="bid-consent__text">' . esc_html( sprintf( __( 'Brauch ich doch! nutzt nur technisch Notwendiges. Mit deiner Einwilligung kommen %s dazu. Die Auswahl lässt sich jederzeit über „Cookie-Einstellungen“ am Seitenende ändern oder widerrufen.', 'bid-core' ), $list ) ) . '</p>';
		$html .= '<div class="bid-consent__actions">';
		$html .= '<button type="button" class="bid-consent__button" data-bid-consent="accept">' . esc_html__( 'Alle akzeptieren', 'bid-core' ) . '</button>';
		$html .= '<button type="button" class="bid-consent__button" data-bid-consent="reject">' . esc_html__( 'Nur notwendige', 'bid-core' ) . '</button>';
		$html .= '<button type="button" class="bid-consent__button bid-consent__button--ghost" data-bid-consent-details aria-expanded="false" aria-controls="bid-consent-details">' . esc_html__( 'Einstellungen', 'bid-core' ) . '</button>';
		$html .= '</div>';
		$html .= '<div class="bid-consent__details" id="bid-consent-details" hidden><ul class="bid-consent__list">';
		$html .= '<li><label class="bid-consent__choice"><input type="checkbox" checked disabled /> <strong>' . esc_html__( 'Notwendig', 'bid-core' ) . '</strong></label>: ' . esc_html__( 'Damit die Seite läuft und sich deine Auswahl merkt. Immer an.', 'bid-core' ) . '</li>';
		foreach ( $categories as $key => $row ) {
			$html .= '<li><label class="bid-consent__choice"><input type="checkbox" autocomplete="off" data-bid-consent-choice="' . esc_attr( $key ) . '" /> <strong>' . esc_html( $row['label'] ) . '</strong></label>';
			$html .= '' !== $row['text'] ? ': ' . esc_html( $row['text'] ) : '';
			$html .= '</li>';
		}
		$html .= '</ul><button type="button" class="bid-consent__button bid-consent__button--ghost" data-bid-consent="save">' . esc_html__( 'Auswahl speichern', 'bid-core' ) . '</button></div>';
		$links = array();
		if ( '' !== $privacy ) {
			$links[] = '<a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Datenschutzerklärung', 'bid-core' ) . '</a>';
		}
		if ( '' !== $imprint ) {
			$links[] = '<a href="' . esc_url( $imprint ) . '">' . esc_html__( 'Impressum', 'bid-core' ) . '</a>';
		}
		if ( array() !== $links ) {
			$html .= '<p class="bid-consent__links">' . implode( ' ', $links ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * Einstellung für die Datenschutzseite: Stand anzeigen, ändern und widerrufen.
	 */
	public static function settings_html(): string {
		if ( ! self::active() ) {
			return '<p class="bid-consent-settings">' . esc_html__( 'Zurzeit läuft auf dieser Seite nichts, wofür eine Einwilligung nötig wäre.', 'bid-core' ) . '</p>';
		}
		return '<p class="bid-consent-settings" data-bid-consent-settings><span data-bid-consent-summary>' . esc_html__( 'Erlaubt ist nur das Notwendige, bis du mehr erlaubst.', 'bid-core' ) . '</span> <button type="button" data-bid-consent-open>' . esc_html__( 'Cookie-Einstellungen öffnen', 'bid-core' ) . '</button></p>';
	}
}
