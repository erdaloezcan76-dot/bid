<?php
/**
 * Liest aus HTML, CSS, Skripten und Kopfzeilen, was eine Seite im Browser speichert oder nachlädt.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy\Scan;

/**
 * Reine Auswertung ohne WordPress, damit sie sich ohne Server testen lässt.
 *
 * Gefunden werden:
 * - Cookies aus `Set-Cookie`-Kopfzeilen (nur der Name),
 * - fremde Server, die der Browser beim Seitenaufruf ohne Klick anspricht
 *   (Skripte, Stile, Schriften, Bilder, Frames, Medien, Preconnect, DNS-Prefetch, Preload, Prefetch),
 * - fremde Server hinter einem Einwilligungs-Platzhalter (`data-bid-ext-src`, `data-bid-ext-frame`),
 * - Schlüssel für localStorage, sessionStorage und per Skript gesetzte Cookies,
 * - eigene Skripte mit Speicherzugriff, deren Schlüssel sich nicht ablesen lässt.
 *
 * Links (`<a href>`) zählen nicht: Sie laden erst nach einem Klick.
 */
final class Analyzer {

	/**
	 * Link-Arten, bei denen der Browser sofort eine Verbindung aufbaut oder etwas lädt.
	 */
	private const LOADING_RELS = array( 'stylesheet', 'preconnect', 'dns-prefetch', 'preload', 'prefetch', 'modulepreload', 'prerender', 'icon', 'shortcut', 'apple-touch-icon', 'manifest', 'mask-icon' );

	/**
	 * Elemente und Attribute, die der Browser sofort lädt.
	 */
	private const LOADING_ATTRS = array(
		'script' => array( 'src' ),
		'img'    => array( 'src', 'srcset' ),
		'iframe' => array( 'src' ),
		'frame'  => array( 'src' ),
		'source' => array( 'src', 'srcset' ),
		'video'  => array( 'src', 'poster' ),
		'audio'  => array( 'src' ),
		'track'  => array( 'src' ),
		'embed'  => array( 'src' ),
		'object' => array( 'data' ),
		'input'  => array( 'src' ),
		'image'  => array( 'href', 'xlink:href' ),
		'use'    => array( 'href', 'xlink:href' ),
	);

	/**
	 * Hostname einer Adresse, klein geschrieben; protokollrelative Adressen zählen mit.
	 *
	 * @param string $url Adresse.
	 */
	public static function host( string $url ): string {
		$url = trim( html_entity_decode( $url, ENT_QUOTES ) );
		if ( str_starts_with( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( 1 !== preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		$host = parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Funktion ohne WordPress.
		return is_string( $host ) ? strtolower( rtrim( $host, '.' ) ) : '';
	}

	/**
	 * Ist der Host fremd (nicht die eigene Domain und nicht deren Subdomain „www“)?
	 *
	 * @param string   $host Host.
	 * @param string[] $own  Eigene Hosts.
	 */
	public static function is_foreign( string $host, array $own ): bool {
		if ( '' === $host ) {
			return false;
		}
		$bare = static fn( string $h ): string => preg_replace( '/^www\./', '', strtolower( $h ) ) ?? $h;
		foreach ( $own as $mine ) {
			if ( '' !== $mine && $bare( $host ) === $bare( $mine ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Cookie-Namen aus `Set-Cookie`-Kopfzeilen.
	 *
	 * @param string|string[] $headers Eine oder mehrere Kopfzeilen.
	 * @return string[]
	 */
	public static function cookie_names( string|array $headers ): array {
		$names = array();
		foreach ( (array) $headers as $line ) {
			$line = trim( (string) $line );
			if ( 1 === preg_match( '/^([^=;\s]{1,128})=/', $line, $m ) ) {
				$names[] = $m[1];
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Seite auswerten.
	 *
	 * @param string   $html HTML der Seite.
	 * @param string[] $own  Eigene Hosts.
	 * @return array{loaded: array<string, string>, consent: array<string, string>, assets: string[], keys: string[], cookies: string[]}
	 *         loaded: fremder Host => Fundstelle; consent: Host hinter Platzhalter => Fundstelle;
	 *         assets: eigene Skript- und Stildateien zum Nachprüfen; keys: Speicherschlüssel; cookies: per Skript gesetzte Cookies.
	 */
	public static function html( string $html, array $own ): array {
		$result = array(
			'loaded'  => array(),
			'consent' => array(),
			'assets'  => array(),
			'keys'    => array(),
			'cookies' => array(),
		);
		if ( '' === trim( $html ) || ! class_exists( \DOMDocument::class ) ) {
			return $result;
		}
		$doc  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$note = static function ( array &$bucket, string $url, string $where ) use ( $own ): void {
			$host = self::host( $url );
			if ( self::is_foreign( $host, $own ) && ! isset( $bucket[ $host ] ) ) {
				$bucket[ $host ] = $where;
			}
		};

		foreach ( self::LOADING_ATTRS as $tag => $attrs ) {
			foreach ( $doc->getElementsByTagName( $tag ) as $el ) {
				foreach ( $attrs as $attr ) {
					$value = $el->getAttribute( $attr );
					if ( '' === $value ) {
						continue;
					}
					foreach ( 'srcset' === $attr ? self::srcset_urls( $value ) : array( $value ) as $url ) {
						$note( $result['loaded'], $url, '<' . $tag . ' ' . $attr . '>' );
						if ( 'script' === $tag && ! self::is_foreign( self::host( $url ), $own ) ) {
							$result['assets'][] = $url;
						}
					}
				}
			}
		}

		foreach ( $doc->getElementsByTagName( 'link' ) as $el ) {
			$rels = preg_split( '/\s+/', strtolower( trim( $el->getAttribute( 'rel' ) ) ) );
			$rels = false === $rels ? array() : $rels;
			$href = $el->getAttribute( 'href' );
			if ( '' === $href || array() === array_intersect( $rels, self::LOADING_RELS ) ) {
				continue;
			}
			$note( $result['loaded'], $href, '<link rel="' . implode( ' ', $rels ) . '">' );
			if ( in_array( 'stylesheet', $rels, true ) && ! self::is_foreign( self::host( $href ), $own ) ) {
				$result['assets'][] = $href;
			}
		}

		foreach ( $doc->getElementsByTagName( 'meta' ) as $el ) {
			if ( 'refresh' === strtolower( $el->getAttribute( 'http-equiv' ) ) && 1 === preg_match( '/url=(\S+)/i', $el->getAttribute( 'content' ), $m ) ) {
				$note( $result['loaded'], $m[1], '<meta refresh>' );
			}
		}

		// Inline-Stile und <style>: url(…) und @import.
		$styles = array();
		foreach ( $doc->getElementsByTagName( 'style' ) as $el ) {
			$styles[] = (string) $el->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM-Eigenschaft.
		}
		$xpath = new \DOMXPath( $doc );
		$nodes = $xpath->query( '//*[@style]' );
		foreach ( false === $nodes ? array() : $nodes as $el ) {
			if ( $el instanceof \DOMElement ) {
				$styles[] = $el->getAttribute( 'style' );
			}
		}
		foreach ( self::css_urls( implode( "\n", $styles ) ) as $url ) {
			$note( $result['loaded'], $url, 'CSS url()' );
		}

		// Platzhalter: lädt erst nach Einwilligung oder Klick.
		$holders = $xpath->query( '//*[@data-bid-ext-src or @data-bid-ext-frame]' );
		foreach ( false === $holders ? array() : $holders as $el ) {
			if ( $el instanceof \DOMElement ) {
				$url = $el->getAttribute( 'data-bid-ext-src' ) . $el->getAttribute( 'data-bid-ext-frame' );
				$note( $result['consent'], $url, $el->hasAttribute( 'data-bid-ext-frame' ) ? __( 'Einbettung nach Einwilligung', 'bid-core' ) : __( 'Bild nach Einwilligung', 'bid-core' ) );
			}
		}

		// Inline-Skripte: Speicherschlüssel und Cookies.
		foreach ( $doc->getElementsByTagName( 'script' ) as $el ) {
			if ( '' !== $el->getAttribute( 'src' ) ) {
				continue;
			}
			$found             = self::script( (string) $el->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM-Eigenschaft.
			$result['keys']    = array_merge( $result['keys'], $found['keys'] );
			$result['cookies'] = array_merge( $result['cookies'], $found['cookies'] );
		}

		$result['assets']  = array_values( array_unique( $result['assets'] ) );
		$result['keys']    = array_values( array_unique( $result['keys'] ) );
		$result['cookies'] = array_values( array_unique( $result['cookies'] ) );
		return $result;
	}

	/**
	 * Adressen aus einem srcset.
	 *
	 * @param string $srcset Wert.
	 * @return string[]
	 */
	public static function srcset_urls( string $srcset ): array {
		$urls = array();
		foreach ( explode( ',', $srcset ) as $part ) {
			$url = strtok( trim( $part ), " \t\n" );
			if ( false !== $url ) {
				$urls[] = $url;
			}
		}
		return $urls;
	}

	/**
	 * Adressen aus CSS (url() und @import).
	 *
	 * @param string $css CSS.
	 * @return string[]
	 */
	public static function css_urls( string $css ): array {
		$urls = array();
		if ( preg_match_all( '/url\(\s*([\'"]?)([^\'")\s]+)\1\s*\)/i', $css, $m ) ) {
			$urls = array_merge( $urls, $m[2] );
		}
		if ( preg_match_all( '/@import\s+([\'"])([^\'"]+)\1/i', $css, $m ) ) {
			$urls = array_merge( $urls, $m[2] );
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Fremde Hosts in einer eigenen CSS-Datei (Schriften, Hintergrundbilder, @import).
	 *
	 * @param string   $css CSS.
	 * @param string[] $own Eigene Hosts.
	 * @return string[]
	 */
	public static function css_hosts( string $css, array $own ): array {
		$hosts = array();
		foreach ( self::css_urls( $css ) as $url ) {
			$host = self::host( $url );
			if ( self::is_foreign( $host, $own ) ) {
				$hosts[] = $host;
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Skript auswerten: Speicherschlüssel, per Skript gesetzte Cookies, Speicherzugriff überhaupt.
	 *
	 * Schlüssel werden nur erkannt, wenn sie als Zeichenkette dastehen, direkt im Aufruf
	 * (`localStorage.setItem( 'x', … )`) oder als Rückfallwert/Konstante (`|| 'x'`, `KEY = 'x'`)
	 * in einem Skript, das Speicher nutzt. Findet sich nichts, meldet `opaque` den Zugriff trotzdem.
	 *
	 * @param string $js Skript.
	 * @return array{keys: string[], cookies: string[], storage: bool, opaque: bool}
	 */
	public static function script( string $js ): array {
		$storage = 1 === preg_match( '/\b(?:localStorage|sessionStorage|indexedDB)\b/', $js );
		$cookie  = 1 === preg_match( '/document\s*\.\s*cookie\s*=(?!=)/', $js );
		$keys    = array();
		$cookies = array();
		if ( preg_match_all( '/(?:localStorage|sessionStorage)\s*\.\s*(?:getItem|setItem|removeItem)\s*\(\s*([\'"`])([A-Za-z0-9_.:\-]{2,80})\1/', $js, $m ) ) {
			$keys = $m[2];
		}
		if ( $storage && array() === $keys && preg_match_all( '/(?:\|\||\?\?|\bkey\s*[=:]|\bKEY\s*=|legacyKey\s*=)\s*([\'"])([a-z][a-z0-9]*[_\-][a-z0-9_\-]{1,60})\1/', $js, $m ) ) {
			$keys = $m[2];
		}
		if ( $cookie && preg_match_all( '/document\s*\.\s*cookie\s*=\s*([\'"`])([A-Za-z0-9_\-]{1,80})=/', $js, $m ) ) {
			$cookies = $m[2];
		}
		return array(
			'keys'    => array_values( array_unique( $keys ) ),
			'cookies' => array_values( array_unique( $cookies ) ),
			'storage' => $storage || $cookie,
			'opaque'  => ( $storage && array() === $keys ) || ( $cookie && array() === $cookies ),
		);
	}

	/**
	 * Pfad einer eigenen Datei ohne Domain und Versionsangabe, als Schlüssel für die Liste.
	 *
	 * @param string $url Adresse.
	 */
	public static function asset_path( string $url ): string {
		$path = parse_url( html_entity_decode( $url, ENT_QUOTES ), PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Funktion ohne WordPress.
		return is_string( $path ) && '' !== $path ? $path : $url;
	}
}
