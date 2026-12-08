<?php
/**
 * Schlichte eigene Linien-Symbole für Ersatzkacheln.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Eigene, markenlose Linien-Symbole (SVG, 24 × 24) je Produktart, auf wechselnden Pastellflächen.
 * Keine Amazon-Bilder, keine Logos. Unbekannte Symbole fallen auf `tag` zurück.
 */
final class Icons {

	/**
	 * Pfade je Symbol (nur Linien, `currentColor`).
	 */
	private const PATHS = array(
		'backpack'   => 'M8 6V5a4 4 0 0 1 8 0v1M6 9a3 3 0 0 1 3-3h6a3 3 0 0 1 3 3v11H6zM9 14h6v3H9z',
		'bag'        => 'M5 8h14l-1 12H6zM9 8V6a3 3 0 0 1 6 0v2',
		'battery'    => 'M4 8h14v8H4zM18 11h2v2h-2M7 11v2M10 11v2',
		'bed'        => 'M3 18V7M3 13h18v5M21 18v-3M6 13v-2a2 2 0 0 1 2-2h3v4',
		'belt'       => 'M2 10h20v4H2zM13 9h5v6h-5zM16 12h-3',
		'bike'       => 'M5.5 17.5a3.5 3.5 0 1 0 0-.01M18.5 17.5a3.5 3.5 0 1 0 0-.01M5.5 17.5 9 10h6l3.5 7.5M12 17.5 9 10M15 10l-1-3h2',
		'board'      => 'M4 6h13a3 3 0 0 1 3 3v9H4zM20 11h2',
		'boot'       => 'M7 3h6v9l6 3a2 2 0 0 1 1 2v2H5V3zM5 17h15',
		'bottle'     => 'M10 2h4v3l2 3v13H8V8l2-3zM8 12h8',
		'box'        => 'M3 8l9-4 9 4v10l-9 4-9-4zM3 8l9 4 9-4M12 12v10',
		'brush'      => 'M14 3l7 7-6 6-7-7zM8 9l-4 4a3 3 0 0 0 0 4l3 3a3 3 0 0 0 4 0l4-4',
		'cable'      => 'M7 3v5M11 3v5M5 8h8v4a4 4 0 0 1-8 0zM9 16v2a3 3 0 0 0 6 0V9a3 3 0 0 1 6 0v12',
		'camera'     => 'M3 8h4l2-3h6l2 3h4v11H3zM12 16.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7',
		'cap'        => 'M4 15a8 8 0 0 1 16 0zM4 15h17M12 7V5',
		'car'        => 'M3 16v-4l2-5h14l2 5v4zM3 16v2h3v-2M18 16v2h3v-2M7 13h.01M17 13h.01M5 12h14',
		'chair'      => 'M6 3h12v9H6zM5 12h14v3H5zM7 15v6M17 15v6',
		'chip'       => 'M7 7h10v10H7zM10 3v4M14 3v4M10 17v4M14 17v4M3 10h4M3 14h4M17 10h4M17 14h4',
		'coffee'     => 'M5 9h11v6a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5zM16 11h2a2 2 0 0 1 0 4h-2M8 2v4M12 2v4',
		'compass'    => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM15.5 8.5l-2 5-5 2 2-5z',
		'cream'      => 'M7 9h10v11H7zM9 5h6v4H9zM10 13h4',
		'cup'        => 'M6 4h12l-1.5 16h-9zM6.5 9h11',
		'dice'       => 'M4 4h16v16H4zM8.5 8.5h.01M15.5 15.5h.01M12 12h.01M15.5 8.5h.01M8.5 15.5h.01',
		'dress'      => 'M9 2h6l-1 5 5 14H5l5-14zM9.5 7h5',
		'drill'      => 'M3 7h12v5H3zM15 9h6M8 12l-1 9h4l1-9',
		'drop'       => 'M12 3c4 5 6 8 6 11a6 6 0 0 1-12 0c0-3 2-6 6-11z',
		'dryer'      => 'M3 6h11a4 4 0 0 1 0 8H3zM8 14l-1 7h4l1-7M18 8h3M18 12h3',
		'dumbbell'   => 'M6 7v10M3 9v6M18 7v10M21 9v6M6 12h12',
		'flame'      => 'M12 3c3 4 6 6 6 11a6 6 0 0 1-12 0c0-3 2-5 3-6 0 2 1 3 2 3 0-3 0-5 1-8z',
		'gift'       => 'M4 10h16v10H4zM3 7h18v3H3zM12 7v13M12 7c-2-4-6-3-4 0M12 7c2-4 6-3 4 0',
		'glasses'    => 'M6 15a3 3 0 1 0 0-.01M18 15a3 3 0 1 0 0-.01M9 15h6M3 15l1-7h2M21 15l-1-7h-2',
		'glove'      => 'M7 21V10l-2-3V4h2l1 4V3h2v5V2h2v6V3h2v6l2-2 2 1-4 6v7z',
		'hanger'     => 'M12 7a2 2 0 1 1 2-2M12 7v2L3 16h18l-9-7',
		'headphones' => 'M4 15v-3a8 8 0 0 1 16 0v3M4 15h3v6H4zM17 15h3v6h-3z',
		'helmet'     => 'M3 16a9 9 0 0 1 18 0zM3 16h18v2H3zM12 7v4M8 9l2 2M16 9l-2 2',
		'jacket'     => 'M8 3h8l4 4v14h-5V11M8 3 4 7v14h5V11M8 3l4 4 4-4M12 7v14',
		'jar'        => 'M8 3h8v3H8zM7 6h10a1 1 0 0 1 1 1v12a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V7a1 1 0 0 1 1-1zM6 11h12',
		'jewel'      => 'M6 4h12l3 5-9 12L3 9zM3 9h18M9 4l3 5 3-5',
		'kettle'     => 'M6 9h11l1 11H5zM9 9V6h5v3M17 11l3-2v6l-3-1',
		'knife'      => 'M3 18 17 4a2 2 0 0 1 3 3L9 18zM9 18l-2 3H4l-1-3',
		'lamp'       => 'M7 3h10l3 8H4zM12 11v9M8 21h8',
		'mat'        => 'M4 6h12a4 4 0 0 1 0 8H4zM4 6v12h12M16 14v4',
		'pan'        => 'M3 12h12a6 6 0 0 1-12 0zM15 12h7',
		'phone'      => 'M7 2h10v20H7zM11 18h2',
		'pillow'     => 'M4 6c5 2 11 2 16 0-1 4-1 8 0 12-5-2-11-2-16 0 1-4 1-8 0-12z',
		'plug'       => 'M9 2v5M15 2v5M6 7h12v4a6 6 0 0 1-12 0zM12 17v5',
		'puzzle'     => 'M4 8h4a2 2 0 1 1 4 0h4v4a2 2 0 1 1 0 4v4H4v-4a2 2 0 1 0 0-4z',
		'razor'      => 'M5 4h14v4H5zM12 8v13M9 21h6',
		'sandal'     => 'M6 4a4 4 0 0 1 8 0l2 17H6zM6 10l8 0M7 15h8',
		'scissors'   => 'M6 9a3 3 0 1 0 0-.01M6 21a3 3 0 1 0 0-.01M8.5 7.5 20 18M8.5 19.5 20 6',
		'scraper'    => 'M4 5h16l-3 7H7zM12 12v9',
		'shirt'      => 'M8 3h8l5 4-3 3-2-2v13H8V8l-2 2-3-3z',
		'shoe'       => 'M3 9l4-1 5 4 8 2a2 2 0 0 1 1 2v2H3zM3 18h18',
		'snowflake'  => 'M12 2v20M3.3 7l17.4 10M3.3 17 20.7 7M9 4l3 2 3-2M9 20l3-2 3 2',
		'sock'       => 'M8 2h7v10l-4 8a3 3 0 0 1-5-3l2-5zM8 6h7',
		'speaker'    => 'M6 2h12v20H6zM12 17.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M12 6h.01',
		'sponge'     => 'M3 8h18v9H3zM7 11h.01M12 13h.01M17 11h.01M9 15h.01',
		'suitcase'   => 'M5 7h14v13H5zM9 7V4h6v3M9 11v6M15 11v6M8 20v2M16 20v2',
		'sun'        => 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5',
		'tag'        => 'M3 3h8l10 10-8 8L3 11zM7.5 7.5h.01',
		'tent'       => 'M12 3 2 20h20zM12 3v17M8 20l4-6 4 6',
		'thermo'     => 'M10 4a2 2 0 0 1 4 0v10a4 4 0 1 1-4 0zM12 9v7',
		'tool'       => 'M14 4a5 5 0 0 0 6 6l-9 9a2.5 2.5 0 0 1-4-4l9-9zM20 4l-3 3',
		'toolbox'    => 'M3 9h18v11H3zM9 9V6h6v3M3 14h18M11 13v2h2v-2',
		'towel'      => 'M6 3h12v15H6zM6 18l2 3h8l2-3M6 7h12',
		'trousers'   => 'M6 3h12l1 18h-5l-2-11-2 11H5zM6 7h12',
		'wallet'     => 'M3 7h16a2 2 0 0 1 2 2v10H3zM3 7l13-3v3M16 13h5',
		'warning'    => 'M12 3 2 21h20zM12 10v5M12 18h.01',
		'watch'      => 'M12 18a6 6 0 1 0 0-12 6 6 0 0 0 0 12M12 9v3l2 1M9 2h6l1 4M9 22h6l1-4M8 6l1-4M8 18l1 4',
		'whisk'      => 'M12 14v8M12 14c-4 0-5-5-5-8a5 5 0 0 1 10 0c0 3-1 8-5 8zM12 2v12M9.5 3.5 12 14l2.5-10.5',
	);

	/**
	 * Pastellfarben, wechselnd von Kachel zu Kachel.
	 */
	public const PASTELS = array( '#fdf1b8', '#d9f0e3', '#dbe9fb', '#fbe0d8', '#ece1f7', '#f6e7cf', '#dff3f4', '#f9dcea' );

	/**
	 * Bekannte Symbole.
	 *
	 * @return list<string>
	 */
	public static function names(): array {
		return array_keys( self::PATHS );
	}

	/**
	 * Gibt es das Symbol?
	 *
	 * @param string $name Name.
	 */
	public static function has( string $name ): bool {
		return isset( self::PATHS[ $name ] );
	}

	/**
	 * Pastellfarbe für einen Platz (wechselt von Kachel zu Kachel).
	 *
	 * @param int $index Laufende Nummer der Kachel auf der Seite.
	 */
	public static function pastel( int $index ): string {
		return self::PASTELS[ abs( $index ) % count( self::PASTELS ) ];
	}

	/**
	 * Symbol als SVG (dekorativ, `aria-hidden`).
	 *
	 * @param string $name Symbol.
	 */
	public static function svg( string $name ): string {
		$path = self::PATHS[ $name ] ?? self::PATHS['tag'];
		return '<svg class="bid-tile__icon" viewBox="0 0 24 24" width="64" height="64" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $path . '"/></svg>';
	}
}
