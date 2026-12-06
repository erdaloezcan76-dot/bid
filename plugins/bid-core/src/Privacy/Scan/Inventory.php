<?php
/**
 * Bekannte Cookies, Speicherschlüssel, Skripte und fremde Server.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy\Scan;

/**
 * Was die eigenen Plugins und das Theme selbst einsetzen, mit Zweck, Stufe und Dauer.
 *
 * Funde des Scans, die hier nicht stehen und die der Inhaber noch nicht im Admin bestätigt hat,
 * gelten als unbekannt und lösen eine Warnung aus. Plugins können über den Filter
 * `bid_privacy_inventory` eigene Einträge ergänzen.
 *
 * Felder je Eintrag:
 * - type: cookie, storage (localStorage/sessionStorage), host (fremder Server), script (eigene Datei mit Speicherzugriff)
 * - key: Name; endet er auf `*`, gilt er als Präfix
 * - category: necessary oder eine Einwilligungsstufe (media, statistics, …)
 * - audience: visitors (alle Besucher) oder editors (nur angemeldete Redakteure)
 * - provider, purpose, duration: Text für die Cookie-Seite
 */
final class Inventory {

	public const TYPES = array( 'cookie', 'storage', 'host', 'script' );

	/**
	 * Eingebaute Einträge.
	 *
	 * @return array<string, array{type: string, key: string, category: string, audience: string, provider: string, purpose: string, duration: string}>
	 */
	public static function builtin(): array {
		$site  = __( 'Brauch ich doch! (nur in deinem Browser)', 'bid-core' );
		$until = __( 'bis du ihn löschst', 'bid-core' );
		$rows  = array(
			array( 'storage', 'bid_consent', 'necessary', 'visitors', $site, __( 'Merkt sich deine Auswahl im Cookie-Banner, damit er nicht bei jedem Aufruf neu erscheint (§ 25 Abs. 2 Nr. 2 TDDDG).', 'bid-core' ), $until ),
			array( 'storage', 'bid_color_scheme', 'necessary', 'visitors', $site, __( 'Hell oder Dunkel, nur wenn du das Farbschema selbst umstellst.', 'bid-core' ), $until ),
			array( 'storage', 'bid_interests', 'necessary', 'visitors', $site, __( 'Deine Lieblingswelten, nur wenn du sie auf der Startseite selbst auswählst.', 'bid-core' ), $until ),
			array( 'storage', 'bid_external_media', 'necessary', 'visitors', $site, __( 'Alter Merker „Bilder immer laden“. Wird nicht mehr gesetzt und beim nächsten Besuch gelöscht.', 'bid-core' ), __( 'wird beim nächsten Besuch gelöscht', 'bid-core' ) ),
			array( 'cookie', 'wordpress_test_cookie', 'necessary', 'editors', 'WordPress', __( 'Prüft bei der Anmeldung, ob der Browser Cookies annimmt.', 'bid-core' ), __( 'Sitzung', 'bid-core' ) ),
			array( 'cookie', 'wordpress_logged_in_*', 'necessary', 'editors', 'WordPress', __( 'Anmeldung der Redaktion.', 'bid-core' ), __( 'Sitzung oder 14 Tage', 'bid-core' ) ),
			array( 'cookie', 'wordpress_*', 'necessary', 'editors', 'WordPress', __( 'Anmeldung der Redaktion im Admin-Bereich.', 'bid-core' ), __( 'Sitzung oder 14 Tage', 'bid-core' ) ),
			array( 'cookie', 'wp-settings-*', 'necessary', 'editors', 'WordPress', __( 'Ansicht des Admin-Bereichs für die Redaktion.', 'bid-core' ), __( '1 Jahr', 'bid-core' ) ),
			array( 'cookie', 'wp-postpass_*', 'necessary', 'visitors', 'WordPress', __( 'Nur bei passwortgeschützten Seiten: merkt sich das eingegebene Passwort.', 'bid-core' ), __( '10 Tage', 'bid-core' ) ),
			array( 'cookie', '_lscache_vary', 'necessary', 'editors', 'LiteSpeed Cache', __( 'Sorgt dafür, dass angemeldete Redakteure keine zwischengespeicherten Seiten sehen.', 'bid-core' ), __( 'Sitzung', 'bid-core' ) ),
			array( 'script', '*/bid-core/assets/consent.js', 'necessary', 'visitors', $site, __( 'Cookie-Banner (schreibt bid_consent).', 'bid-core' ), '' ),
			array( 'script', '*/bid-core/assets/external-media.js', 'necessary', 'visitors', $site, __( 'Lädt Produktbilder erst nach Einwilligung (löscht bid_external_media).', 'bid-core' ), '' ),
			array( 'script', '*/bid-advisor/assets/interests.js', 'necessary', 'visitors', $site, __( 'Lieblingswelten (schreibt bid_interests).', 'bid-core' ), '' ),
			array( 'script', '*/assets/js/header.js', 'necessary', 'visitors', $site, __( 'Farbschema (schreibt bid_color_scheme).', 'bid-core' ), '' ),
		);

		$out = array();
		foreach ( $rows as $row ) {
			$out[ self::id( $row[0], $row[1] ) ] = array(
				'type'     => $row[0],
				'key'      => $row[1],
				'category' => $row[2],
				'audience' => $row[3],
				'provider' => $row[4],
				'purpose'  => $row[5],
				'duration' => $row[6],
			);
		}
		return $out;
	}

	/**
	 * Schlüssel eines Fundes.
	 *
	 * @param string $type Art.
	 * @param string $key  Name.
	 */
	public static function id( string $type, string $key ): string {
		return $type . ':' . $key;
	}

	/**
	 * Passt ein Name auf einen Eintrag (genau oder per `*`)?
	 *
	 * @param string $pattern Name aus der Liste.
	 * @param string $key     Gefundener Name.
	 */
	public static function matches( string $pattern, string $key ): bool {
		if ( ! str_contains( $pattern, '*' ) ) {
			return $pattern === $key;
		}
		$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/';
		return 1 === preg_match( $regex, $key );
	}

	/**
	 * Eintrag zu einem Fund aus eingebauter Liste und bestätigten Einträgen.
	 *
	 * @param string                              $type  Art.
	 * @param string                              $key   Name.
	 * @param array<string, array<string, mixed>> $known Bekannte Einträge (eingebaut plus bestätigt).
	 * @return array<string, mixed>|null
	 */
	public static function lookup( string $type, string $key, array $known ): ?array {
		$exact = $known[ self::id( $type, $key ) ] ?? null;
		if ( is_array( $exact ) ) {
			return $exact;
		}
		foreach ( $known as $entry ) {
			if ( ( $entry['type'] ?? '' ) === $type && self::matches( (string) ( $entry['key'] ?? '' ), $key ) ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * Eingabe eines bestätigten Eintrags aus dem Admin bereinigen.
	 *
	 * @param array<string, mixed> $raw        Eingabe.
	 * @param string[]             $categories Erlaubte Stufen (necessary plus Einwilligungsstufen).
	 * @return array{type: string, key: string, category: string, audience: string, provider: string, purpose: string, duration: string}|null
	 */
	public static function sanitize_entry( array $raw, array $categories ): ?array {
		$type = (string) ( $raw['type'] ?? '' );
		$key  = trim( (string) ( $raw['key'] ?? '' ) );
		if ( ! in_array( $type, self::TYPES, true ) || '' === $key || strlen( $key ) > 200 || 1 === preg_match( '/[\s<>"\']/', $key ) ) {
			return null;
		}
		$category = (string) ( $raw['category'] ?? '' );
		if ( ! in_array( $category, $categories, true ) ) {
			return null;
		}
		$text = static fn( string $field, int $max ): string => mb_substr( trim( wp_strip_all_tags( (string) ( $raw[ $field ] ?? '' ) ) ), 0, $max );
		return array(
			'type'     => $type,
			'key'      => $key,
			'category' => $category,
			'audience' => 'editors' === ( $raw['audience'] ?? '' ) ? 'editors' : 'visitors',
			'provider' => $text( 'provider', 120 ),
			'purpose'  => $text( 'purpose', 300 ),
			'duration' => $text( 'duration', 80 ),
		);
	}

	/**
	 * Funde in bekannt und unbekannt teilen.
	 *
	 * @param array<string, array<string, mixed>> $findings Funde (id => type, key, …).
	 * @param array<string, array<string, mixed>> $known    Bekannte Einträge.
	 * @return array{known: array<string, array<string, mixed>>, unknown: array<string, array<string, mixed>>}
	 */
	public static function split( array $findings, array $known ): array {
		$out = array(
			'known'   => array(),
			'unknown' => array(),
		);
		foreach ( $findings as $id => $finding ) {
			$type = (string) ( $finding['type'] ?? '' );
			// Server hinter dem Platzhalter laden erst nach Einwilligung: Stufe „Externe Medien“.
			if ( 'consent-host' === $type ) {
				$out['known'][ $id ] = $finding + array( 'entry' => null );
				continue;
			}
			$entry = self::lookup( $type, (string) ( $finding['key'] ?? '' ), $known );
			if ( null === $entry ) {
				$out['unknown'][ $id ] = $finding;
			} else {
				$out['known'][ $id ] = $finding + array( 'entry' => $entry );
			}
		}
		return $out;
	}
}
