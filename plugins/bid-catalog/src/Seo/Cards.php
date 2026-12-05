<?php
/**
 * Ablage der Vorschaubilder im Upload-Ordner.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

use const BrauchIchDoch\Catalog\PLUGIN_FILE;

/**
 * Liefert zu einer Seite die Adresse ihrer Markengrafik. Zeichnet sie beim ersten Aufruf (rund 50 ms)
 * und danach nur, wenn sich Titel, Text oder Gestaltung ändern; ältere Fassungen derselben Seite werden gelöscht.
 */
final class Cards {

	/**
	 * Bild zu einer Karte, null wenn nicht zeichenbar.
	 *
	 * @param string                                                                                    $key  Schlüssel (z. B. p123, t45, home).
	 * @param array{label: string, title: string, sub: string, tint: int, variant: int, domain: string} $card Inhalt.
	 * @return array{url: string, width: int, height: int, type: string}|null
	 */
	public static function image( string $key, array $card ): ?array {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return null;
		}
		$name = OgImage::filename( $key, $card );
		$dir  = trailingslashit( (string) $uploads['basedir'] ) . OgImage::DIR;
		$path = $dir . '/' . $name;
		if ( ! is_file( $path ) ) {
			if ( ! ( new OgImage( self::assets() ) )->render( $card, $path ) ) {
				return null;
			}
			self::cleanup( $dir, $name );
		}
		return array(
			'url'    => trailingslashit( (string) $uploads['baseurl'] ) . OgImage::DIR . '/' . $name,
			'width'  => OgImage::WIDTH,
			'height' => OgImage::HEIGHT,
			'type'   => 'image/png',
		);
	}

	/**
	 * Standardgrafik des Plugins (falls der Server nicht zeichnen kann).
	 *
	 * @return array{url: string, width: int, height: int, type: string}
	 */
	public static function fallback(): array {
		return array(
			'url'    => plugins_url( 'assets/og/default.png', PLUGIN_FILE ),
			'width'  => OgImage::WIDTH,
			'height' => OgImage::HEIGHT,
			'type'   => 'image/png',
		);
	}

	/**
	 * Logo für Schema.org (quadratisch, 512 × 512).
	 */
	public static function logo(): string {
		return plugins_url( 'assets/og/logo-512.png', PLUGIN_FILE );
	}

	/**
	 * Alle gespeicherten Vorschaubilder löschen.
	 *
	 * @return int Anzahl.
	 */
	public static function purge(): int {
		$uploads = wp_upload_dir( null, false );
		$files   = glob( trailingslashit( (string) $uploads['basedir'] ) . OgImage::DIR . '/*.png' );
		$count   = 0;
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			if ( wp_delete_file_from_directory( $file, trailingslashit( (string) $uploads['basedir'] ) . OgImage::DIR ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Ältere Fassungen derselben Seite löschen.
	 *
	 * @param string $dir  Ordner.
	 * @param string $name Aktuelle Datei.
	 */
	private static function cleanup( string $dir, string $name ): void {
		$prefix = substr( $name, 0, (int) strrpos( $name, '-' ) + 1 );
		$files  = glob( $dir . '/' . $prefix . '*.png' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			if ( basename( $file ) !== $name && 1 === preg_match( '/^' . preg_quote( $prefix, '/' ) . '[0-9a-f]{10}\.png$/', basename( $file ) ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Ordner mit Schriften und Logo.
	 */
	private static function assets(): string {
		return dirname( PLUGIN_FILE ) . '/assets';
	}
}
