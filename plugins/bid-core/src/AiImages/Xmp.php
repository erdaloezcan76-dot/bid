<?php
/**
 * Schreibt die Kennzeichnung „KI-erzeugt“ (IPTC) als XMP in WebP-Dateien.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

/**
 * Fügt einer WebP-Datei ein XMP-Paket mit dem IPTC-Wert
 * „Digital Source Type: trainedAlgorithmicMedia“ hinzu.
 *
 * Suchmaschinen und Bildprogramme erkennen daran, dass das Bild mit KI erzeugt wurde.
 * Reine Byte-Verarbeitung ohne Bildbibliothek; die Bilddaten bleiben unverändert.
 */
final class Xmp {

	/**
	 * IPTC-Wert für KI-erzeugte Bilder.
	 */
	public const SOURCE_TYPE = 'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia';

	/**
	 * XMP-Paket mit der Kennzeichnung.
	 */
	public static function packet(): string {
		return '<?xpacket begin="' . "\u{FEFF}" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>'
			. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/" xmlns:dc="http://purl.org/dc/elements/1.1/">'
			. '<Iptc4xmpExt:DigitalSourceType>' . self::SOURCE_TYPE . '</Iptc4xmpExt:DigitalSourceType>'
			. '<dc:description><rdf:Alt><rdf:li xml:lang="x-default">KI-erzeugtes Bild</rdf:li></rdf:Alt></dc:description>'
			. '</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="r"?>';
	}

	/**
	 * Zerlegt eine WebP-Datei in ihre Abschnitte.
	 *
	 * @param string $data Dateiinhalt.
	 * @return list<array{0: string, 1: string}>|null Liste aus Kennung und Inhalt, null bei ungültiger Datei.
	 */
	public static function chunks( string $data ): ?array {
		if ( strlen( $data ) < 20 || 'RIFF' !== substr( $data, 0, 4 ) || 'WEBP' !== substr( $data, 8, 4 ) ) {
			return null;
		}
		$chunks = array();
		$pos    = 12;
		$len    = strlen( $data );
		while ( $pos + 8 <= $len ) {
			$id   = substr( $data, $pos, 4 );
			$size = unpack( 'V', substr( $data, $pos + 4, 4 ) );
			$size = is_array( $size ) ? (int) $size[1] : -1;
			if ( $size < 0 || $pos + 8 + $size > $len ) {
				return null;
			}
			$chunks[] = array( $id, substr( $data, $pos + 8, $size ) );
			$pos     += 8 + $size + ( $size % 2 );
		}
		return $chunks;
	}

	/**
	 * Ob die Datei schon Herkunftsdaten (C2PA) oder XMP enthält.
	 *
	 * @param string $data Dateiinhalt.
	 * @param string $id   Kennung, z. B. `C2PA` oder `XMP `.
	 */
	public static function has_chunk( string $data, string $id ): bool {
		foreach ( self::chunks( $data ) ?? array() as $chunk ) {
			if ( $id === $chunk[0] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Breite, Höhe und Transparenz aus dem Bildabschnitt lesen.
	 *
	 * @param string $id      Kennung `VP8 ` oder `VP8L`.
	 * @param string $payload Inhalt.
	 * @return array{0: int, 1: int, 2: bool}|null
	 */
	private static function dimensions( string $id, string $payload ): ?array {
		if ( 'VP8 ' === $id && strlen( $payload ) >= 10 ) {
			$w = unpack( 'v', substr( $payload, 6, 2 ) );
			$h = unpack( 'v', substr( $payload, 8, 2 ) );
			if ( is_array( $w ) && is_array( $h ) ) {
				return array( (int) $w[1] & 0x3FFF, (int) $h[1] & 0x3FFF, false );
			}
		}
		if ( 'VP8L' === $id && strlen( $payload ) >= 5 && "\x2F" === $payload[0] ) {
			$bits = unpack( 'V', substr( $payload, 1, 4 ) );
			if ( is_array( $bits ) ) {
				$b = (int) $bits[1];
				return array( ( $b & 0x3FFF ) + 1, ( ( $b >> 14 ) & 0x3FFF ) + 1, (bool) ( ( $b >> 28 ) & 1 ) );
			}
		}
		return null;
	}

	/**
	 * Zahl als 24 Bit (little endian).
	 *
	 * @param int $value Wert.
	 */
	private static function uint24( int $value ): string {
		return chr( $value & 0xFF ) . chr( ( $value >> 8 ) & 0xFF ) . chr( ( $value >> 16 ) & 0xFF );
	}

	/**
	 * Fügt das XMP-Paket ein. Unverändert zurück, wenn die Datei kein WebP ist,
	 * schon XMP enthält oder nicht sicher verarbeitet werden kann.
	 *
	 * @param string $data Dateiinhalt.
	 */
	public static function add( string $data ): string {
		$chunks = self::chunks( $data );
		if ( null === $chunks ) {
			return $data;
		}
		$ids = array_map( static fn( array $c ): string => $c[0], $chunks );
		if ( in_array( 'XMP ', $ids, true ) ) {
			return $data;
		}

		if ( 'VP8X' === $ids[0] ) {
			$head         = $chunks[0][1];
			$head[0]      = chr( ord( $head[0] ) | 0x04 );
			$chunks[0][1] = $head;
		} else {
			$size = self::dimensions( $ids[0], $chunks[0][1] );
			if ( null === $size || $size[0] < 1 || $size[1] < 1 ) {
				return $data;
			}
			$flags = 0x04 | ( $size[2] ? 0x10 : 0 );
			array_unshift( $chunks, array( 'VP8X', chr( $flags ) . "\0\0\0" . self::uint24( $size[0] - 1 ) . self::uint24( $size[1] - 1 ) ) );
		}
		$chunks[] = array( 'XMP ', self::packet() );

		$body = 'WEBP';
		foreach ( $chunks as $chunk ) {
			$len   = strlen( $chunk[1] );
			$body .= $chunk[0] . pack( 'V', $len ) . $chunk[1] . ( $len % 2 ? "\0" : '' );
		}
		return 'RIFF' . pack( 'V', strlen( $body ) ) . $body;
	}

	/**
	 * Markiert eine Datei auf dem Server. Liefert true bei Erfolg.
	 *
	 * @param string $path Pfad zur WebP-Datei.
	 */
	public static function mark_file( string $path ): bool {
		if ( ! is_readable( $path ) || ! wp_is_writable( $path ) ) {
			return false;
		}
		$data = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei.
		if ( self::has_chunk( $data, 'C2PA' ) ) {
			// Signierte Herkunftsdaten nicht verändern, sie kennzeichnen das Bild bereits.
			return true;
		}
		$marked = self::add( $data );
		if ( $marked === $data ) {
			return self::has_chunk( $data, 'XMP ' );
		}
		return false !== file_put_contents( $path, $marked ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- eigene Upload-Datei.
	}
}
