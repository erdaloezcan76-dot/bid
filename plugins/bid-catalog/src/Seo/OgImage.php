<?php
/**
 * Vorschaubilder für soziale Netzwerke (Open Graph), je Seite als Markengrafik.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

/**
 * Zeichnet eine Markengrafik 1200 × 630 als PNG mit GD: Weltfarbe, Punkteraster, gelber Akzent in vier
 * wechselnden Varianten (wie die Textkacheln), Sticker „Brauch ich nicht doch!“, Titel, Kernsatz und Logo.
 *
 * Keine KI-Bilder, keine externen Dienste, keine Produktbilder (ADR-0003). Die Dateien liegen im
 * Upload-Ordner unter bid-og/ und werden nur neu gezeichnet, wenn sich Titel, Text oder Gestaltung ändern.
 */
final class OgImage {

	public const WIDTH   = 1200;
	public const HEIGHT  = 630;
	public const VERSION = '1';
	public const DIR     = 'bid-og';

	private const FOOTER = 96;
	private const PAD    = 64;

	/**
	 * Flächenfarben je Weltton (wie --bid-tint-* im Theme), 0 = neutral.
	 */
	private const TINTS = array( 0xEFEBE3, 0xEAE3DA, 0xE3E8DE, 0xDEE6EA, 0xEFE2DF, 0xE8E2EC, 0xF1EAD2 );

	private const INK    = 0x121212;
	private const MUTED  = 0x5C5A55;
	private const SIGNAL = 0xFFD400;
	private const PAPER  = 0xFFFFFF;

	/**
	 * Konstruktor.
	 *
	 * @param string $assets Ordner mit fonts/ und og/.
	 */
	public function __construct( private readonly string $assets ) {}

	/**
	 * Kann dieser Server Bilder zeichnen?
	 */
	public static function available(): bool {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) && function_exists( 'imagepng' );
	}

	/**
	 * Gestaltungsvariante 1–4 fest aus einem Schlüssel, damit Bilder nebeneinander nicht gleich aussehen.
	 *
	 * @param string $key Schlüssel, z. B. „p123“.
	 */
	public static function variant( string $key ): int {
		return 1 + (int) ( crc32( $key ) % 4 );
	}

	/**
	 * Weltton 1–6 aus dem Slug der Welt (gleiche Formel wie brauchichdoch_tint im Theme), 0 ohne Welt.
	 *
	 * @param string $world_slug Slug der Welt.
	 */
	public static function tint( string $world_slug ): int {
		return '' === $world_slug ? 0 : 1 + (int) ( crc32( $world_slug ) % 6 );
	}

	/**
	 * Dateiname aus Schlüssel und Inhalt; ändert sich, sobald sich etwas Sichtbares ändert.
	 *
	 * @param string                                                                                    $key  Schlüssel.
	 * @param array{label: string, title: string, sub: string, tint: int, variant: int, domain: string} $card Inhalt.
	 */
	public static function filename( string $key, array $card ): string {
		$safe = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $key ) );
		return ( '' === $safe ? 'x' : $safe ) . '-' . substr( md5( self::VERSION . '|' . implode( '|', array_map( 'strval', $card ) ) ), 0, 10 ) . '.png';
	}

	/**
	 * Text auf Zeilen umbrechen, die nicht breiter als $width sind. Zu viele Zeilen enden mit „…“.
	 *
	 * @param string   $text    Text.
	 * @param callable $measure Breite eines Textstücks in Pixeln.
	 * @param int      $width   Höchstbreite.
	 * @param int      $max     Höchstzahl Zeilen.
	 * @return list<string>
	 */
	public static function wrap( string $text, callable $measure, int $width, int $max ): array {
		$words = preg_split( '/\s+/u', trim( $text ) );
		$words = is_array( $words ) ? array_values( array_filter( $words, static fn( string $w ): bool => '' !== $w ) ) : array();
		$lines = array();
		$line  = '';
		foreach ( $words as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			if ( '' === $line || (int) $measure( $try ) <= $width ) {
				$line = $try;
				continue;
			}
			$lines[] = $line;
			$line    = $word;
		}
		if ( '' !== $line ) {
			$lines[] = $line;
		}
		if ( count( $lines ) <= $max ) {
			return $lines;
		}
		$lines = array_slice( $lines, 0, $max );
		$last  = $lines[ $max - 1 ];
		while ( '' !== $last && (int) $measure( $last . '…' ) > $width ) {
			$cut  = mb_strrpos( $last, ' ' );
			$last = false === $cut ? mb_substr( $last, 0, -1 ) : mb_substr( $last, 0, $cut );
		}
		$lines[ $max - 1 ] = rtrim( $last, ' ,.;:–-' ) . '…';
		return $lines;
	}

	/**
	 * Bild zeichnen und speichern.
	 *
	 * @param array{label: string, title: string, sub: string, tint: int, variant: int, domain: string} $card Inhalt.
	 * @param string                                                                                    $path Zieldatei.
	 */
	public function render( array $card, string $path ): bool {
		if ( ! self::available() ) {
			return false;
		}
		$display = $this->assets . '/fonts/archivo-800.ttf';
		$body    = $this->assets . '/fonts/inter-500.ttf';
		$bold    = $this->assets . '/fonts/inter-700.ttf';
		if ( ! is_readable( $display ) || ! is_readable( $body ) || ! is_readable( $bold ) ) {
			return false;
		}

		$image = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		if ( false === $image ) {
			return false;
		}
		imagealphablending( $image, true );
		imagesavealpha( $image, true );

		$variant = max( 1, min( 4, $card['variant'] ) );
		$ground  = self::TINTS[ max( 0, min( 6, $card['tint'] ) ) ];
		$area_h  = self::HEIGHT - self::FOOTER;
		imagefilledrectangle( $image, 0, 0, self::WIDTH, $area_h, $this->color( $image, $ground ) );

		// Punkteraster wie auf der Markenfläche.
		$dot = $this->color( $image, self::INK, 112 );
		for ( $y = 18; $y < $area_h; $y += 26 ) {
			for ( $x = 18; $x < self::WIDTH; $x += 26 ) {
				imagefilledellipse( $image, $x, $y, 3, 3, $dot );
			}
		}

		$signal  = $this->color( $image, self::SIGNAL );
		$sticker = false;
		switch ( $variant ) {
			case 1: // Schräger Balken oben rechts.
				imagefilledpolygon( $image, array( 1010, -10, 1210, -10, 1210, 40, 860, 290, 830, 250 ), $signal );
				break;
			case 2: // Viertelkreis oben rechts, darin der Sticker.
				imagefilledellipse( $image, 1200, 0, 520, 520, $this->color( $image, self::SIGNAL, 40 ) );
				$sticker = true;
				break;
			case 3: // Große helle Scheibe unten rechts plus Sticker.
				imagefilledellipse( $image, 1110, 560, 760, 760, $this->color( $image, self::SIGNAL, 75 ) );
				$sticker = true;
				break;
			default: // Punkt und Balken.
				imagefilledellipse( $image, 1110, 430, 64, 64, $signal );
				imagefilledrectangle( $image, 1010, 110, 1140, 124, $signal );
				break;
		}
		if ( $sticker ) {
			$this->sticker( $image, 1035, 150, $display, $bold );
		}

		// Kennzeichnung oben links: gelber Strich plus Art der Seite.
		$label = trim( $card['label'] );
		imagefilledrectangle( $image, self::PAD, 66, self::PAD + 46, 74, $signal );
		if ( '' !== $label ) {
			imagettftext( $image, 18, 0, self::PAD, 118, $this->color( $image, self::MUTED ), $bold, mb_strtoupper( $label ) );
		}

		// Titel und Kernsatz, unten bündig über dem Fuß (wie die Textkacheln).
		$max_w = $sticker || 1 === $variant ? 860 : 1000;
		$sub   = trim( $card['sub'] );
		$sub_l = array();
		if ( '' !== $sub ) {
			$sub_l = self::wrap( $sub, fn( string $t ): int => $this->width( $t, 26, $body ), $max_w, 2 );
		}
		$size  = 72;
		$lines = array();
		$limit = array() === $sub_l ? 4 : 3;
		for ( ; $size >= 44; $size -= 4 ) {
			$lines = self::wrap( $card['title'], fn( string $t ): int => $this->width( $t, $size, $display ), $max_w, 99 );
			if ( count( $lines ) <= $limit ) {
				break;
			}
		}
		if ( count( $lines ) > $limit ) {
			$lines = self::wrap( $card['title'], fn( string $t ): int => $this->width( $t, $size, $display ), $max_w, $limit );
		}
		$size   = max( 44, $size );
		$line_h = (int) round( $size * 1.12 );
		$sub_h  = array() === $sub_l ? 0 : 22 + count( $sub_l ) * 38;
		$y      = $area_h - 56 - $sub_h - ( count( $lines ) - 1 ) * $line_h;
		$ink    = $this->color( $image, self::INK );
		foreach ( $lines as $line ) {
			imagettftext( $image, $size, 0, self::PAD, $y, $ink, $display, $line );
			$y += $line_h;
		}
		if ( array() !== $sub_l ) {
			$y   += 26 - $line_h + 38;
			$grey = $this->color( $image, 0x3A3833 );
			foreach ( $sub_l as $line ) {
				imagettftext( $image, 26, 0, self::PAD, $y, $grey, $body, $line );
				$y += 38;
			}
		}

		// Fuß: weiß, Logo links, Adresse rechts.
		imagefilledrectangle( $image, 0, $area_h, self::WIDTH, self::HEIGHT, $this->color( $image, self::PAPER ) );
		imagefilledrectangle( $image, 0, $area_h, self::WIDTH, $area_h + 5, $signal );
		$this->logo( $image, self::PAD, $area_h + 28, 44 );
		$domain = $card['domain'];
		if ( '' !== $domain ) {
			$w = $this->width( $domain, 20, $bold );
			imagettftext( $image, 20, 0, self::WIDTH - self::PAD - $w, $area_h + 60, $this->color( $image, self::MUTED ), $bold, $domain );
		}

		$dir = dirname( $path );
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- eigener Upload-Unterordner.
			imagedestroy( $image );
			return false;
		}
		$tmp = $path . '.' . (string) getmypid() . '.tmp';
		$ok  = imagepng( $image, $tmp, 8 );
		imagedestroy( $image );
		return $ok && rename( $tmp, $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomar ersetzen.
	}

	/**
	 * Gelber Sticker „Brauch ich ~~nicht~~ doch!“ wie auf der Markenfläche.
	 *
	 * @param \GdImage $image   Bild.
	 * @param int      $cx      Mitte x.
	 * @param int      $cy      Mitte y.
	 * @param string   $display Schrift Titel.
	 * @param string   $bold    Schrift fett.
	 */
	private function sticker( \GdImage $image, int $cx, int $cy, string $display, string $bold ): void {
		imagefilledellipse( $image, $cx + 4, $cy + 8, 236, 236, $this->color( $image, self::INK, 110 ) );
		imagefilledellipse( $image, $cx, $cy, 236, 236, $this->color( $image, self::SIGNAL ) );
		$ink   = $this->color( $image, self::INK );
		$parts = array(
			array( 'Brauch ich', 22, $bold, -38 ),
			array( 'nicht', 18, $bold, -8 ),
			array( 'doch!', 46, $display, 44 ),
		);
		foreach ( $parts as $part ) {
			$w = $this->width( $part[0], $part[1], $part[2] );
			$x = (int) ( $cx - $w / 2 );
			imagettftext( $image, $part[1], -6, $x, $cy + $part[3], 'nicht' === $part[0] ? $this->color( $image, self::INK, 50 ) : $ink, $part[2], $part[0] );
			if ( 'nicht' === $part[0] ) {
				imagesetthickness( $image, 3 );
				imageline( $image, $x - 2, $cy + $part[3] - 10, $x + $w + 2, $cy + $part[3] - 4, $ink );
				imagesetthickness( $image, 1 );
			}
		}
	}

	/**
	 * Logo einsetzen (PNG mit Transparenz), auf Höhe $height skaliert.
	 *
	 * @param \GdImage $image  Bild.
	 * @param int      $x      Links.
	 * @param int      $y      Oben.
	 * @param int      $height Höhe.
	 */
	private function logo( \GdImage $image, int $x, int $y, int $height ): void {
		$file = $this->assets . '/og/logo.png';
		$logo = is_readable( $file ) ? imagecreatefrompng( $file ) : false;
		if ( false === $logo ) {
			return;
		}
		$w = imagesx( $logo );
		$h = imagesy( $logo );
		imagecopyresampled( $image, $logo, $x, $y, 0, 0, (int) round( $w * $height / $h ), $height, $w, $h );
		imagedestroy( $logo );
	}

	/**
	 * Textbreite in Pixeln.
	 *
	 * @param string $text Text.
	 * @param int    $size Größe in Punkt.
	 * @param string $font Schriftdatei.
	 */
	private function width( string $text, int $size, string $font ): int {
		$box = imagettfbbox( $size, 0, $font, $text );
		return false === $box ? 0 : (int) abs( $box[2] - $box[0] );
	}

	/**
	 * Farbe mit Transparenz (0 deckend … 127 durchsichtig).
	 *
	 * @param \GdImage $image Bild.
	 * @param int      $rgb   Farbe.
	 * @param int      $alpha Transparenz.
	 */
	private function color( \GdImage $image, int $rgb, int $alpha = 0 ): int {
		$color = imagecolorallocatealpha( $image, ( $rgb >> 16 ) & 0xFF, ( $rgb >> 8 ) & 0xFF, $rgb & 0xFF, $alpha );
		return false === $color ? 0 : $color;
	}
}
