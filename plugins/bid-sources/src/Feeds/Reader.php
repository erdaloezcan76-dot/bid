<?php
/**
 * Liest Feed-Dateien in Abschnitten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Feeds;

/**
 * CSV und XML, auch gzip-komprimiert, Abschnitt für Abschnitt (aus Tierstartklar übernommen, nur Code).
 *
 * So bleibt der Speicherbedarf klein, auch bei Feeds mit 100.000 Zeilen und mehr.
 * Jeder Abschnitt liefert Werte je Feld (siehe Mapping) und die Stelle, an der der
 * nächste Abschnitt weiterliest.
 */
final class Reader {

	/**
	 * Elementnamen, die in XML-Feeds einen Artikel umschließen.
	 */
	public const XML_ITEMS = array( 'product', 'item', 'offer', 'entry', 'produkt', 'artikel' );

	/**
	 * Erkennt das Format am Dateianfang.
	 *
	 * @param string $file Pfad.
	 * @return string `csv` oder `xml`.
	 */
	public static function format( string $file ): string {
		$handle = fopen( self::path( $file ), 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Datei im Temp-Ordner, Lesen in Abschnitten.
		$start  = false === $handle ? '' : (string) fread( $handle, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false !== $handle ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		return str_starts_with( ltrim( $start, "\u{FEFF} \t\r\n" ), '<' ) ? 'xml' : 'csv';
	}

	/**
	 * Pfad mit gzip-Wrapper, falls die Datei komprimiert ist.
	 *
	 * @param string $file Pfad.
	 */
	public static function path( string $file ): string {
		$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$magic  = false === $handle ? '' : (string) fread( $handle, 2 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false !== $handle ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		return "\x1f\x8b" === $magic ? 'compress.zlib://' . $file : $file;
	}

	/**
	 * Liest einen Abschnitt.
	 *
	 * @param string $file   Pfad.
	 * @param int    $offset Bei CSV die Byte-Position, bei XML die Zahl gelesener Artikel (0 = Anfang).
	 * @param int    $limit  Höchstzahl Artikel.
	 * @return array{rows: list<array<string, string>>, offset: int, done: bool, missing: list<string>}
	 */
	public static function read( string $file, int $offset, int $limit ): array {
		return 'xml' === self::format( $file ) ? self::read_xml( $file, $offset, $limit ) : self::read_csv( $file, $offset, $limit );
	}

	/**
	 * CSV-Abschnitt.
	 *
	 * @param string $file   Pfad.
	 * @param int    $offset Byte-Position (0 = nach der Kopfzeile beginnen).
	 * @param int    $limit  Höchstzahl Zeilen.
	 * @return array{rows: list<array<string, string>>, offset: int, done: bool, missing: list<string>}
	 */
	public static function read_csv( string $file, int $offset, int $limit ): array {
		$result = array(
			'rows'    => array(),
			'offset'  => $offset,
			'done'    => true,
			'missing' => array(),
		);
		$handle = fopen( self::path( $file ), 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return $result;
		}
		$first     = (string) fgets( $handle );
		$delimiter = Mapping::delimiter( $first );
		$columns   = Mapping::columns( str_getcsv( $first, $delimiter, '"', '' ) );

		$result['missing'] = Mapping::missing( $columns );
		if ( array() !== $result['missing'] ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $result;
		}
		if ( $offset > 0 ) {
			fseek( $handle, $offset );
		}

		$count = 0;
		while ( $count < $limit ) {
			$cells = fgetcsv( $handle, null, $delimiter, '"', '' );
			if ( false === $cells ) {
				break;
			}
			if ( array( null ) === $cells ) {
				continue;
			}
			$row = array();
			foreach ( $columns as $field => $index ) {
				$row[ $field ] = (string) ( $cells[ $index ] ?? '' );
			}
			$result['rows'][] = $row;
			++$count;
		}
		$result['offset'] = (int) ftell( $handle );
		$result['done']   = feof( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $result;
	}

	/**
	 * XML-Abschnitt.
	 *
	 * @param string $file   Pfad.
	 * @param int    $offset Zahl bereits gelesener Artikel.
	 * @param int    $limit  Höchstzahl Artikel.
	 * @return array{rows: list<array<string, string>>, offset: int, done: bool, missing: list<string>}
	 */
	public static function read_xml( string $file, int $offset, int $limit ): array {
		$result = array(
			'rows'    => array(),
			'offset'  => $offset,
			'done'    => true,
			'missing' => array(),
		);
		$reader = new \XMLReader();
		if ( ! @$reader->open( self::path( $file ), null, LIBXML_NONET | LIBXML_COMPACT ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- ungültige Dateien führen zu einem Abbruch ohne Warnung.
			return $result;
		}

		$index = 0;
		$seen  = false;
		$moved = @$reader->read(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- fehlerhaftes XML beendet den Abschnitt.
		while ( $moved ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Eigenschaften von XMLReader.
			if ( \XMLReader::ELEMENT !== $reader->nodeType || ! in_array( strtolower( $reader->localName ), self::XML_ITEMS, true ) ) {
				$moved = @$reader->read(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				continue;
			}
			$seen = true;
			if ( $index < $offset ) {
				++$index;
				$moved = @$reader->next(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				continue;
			}
			if ( count( $result['rows'] ) >= $limit ) {
				$result['done'] = false;
				break;
			}
			++$index;
			$node = $reader->expand();
			if ( $node instanceof \DOMElement ) {
				$result['rows'][] = self::xml_row( $node );
			}
			$moved = @$reader->next(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$reader->close();

		$result['offset'] = $index;
		if ( ! $seen ) {
			$result['missing'] = array( 'product' );
		}
		return $result;
	}

	/**
	 * Werte je Feld aus einem XML-Artikel.
	 *
	 * @param \DOMElement $node Artikel.
	 * @return array<string, string>
	 */
	private static function xml_row( \DOMElement $node ): array {
		$values = array();
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Eigenschaften von DOMElement.
		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof \DOMElement ) {
				$values[ strtolower( $child->nodeName ) ] = trim( $child->textContent );
			}
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$keys = array_keys( $values );
		$row  = array();
		foreach ( Mapping::columns( $keys ) as $field => $position ) {
			$row[ $field ] = $values[ $keys[ $position ] ];
		}
		return $row;
	}
}
