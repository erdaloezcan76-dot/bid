<?php
/**
 * Hält jede ausgelieferte Bilddatei klein (WebP, höchstens etwa 100 KB).
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

/**
 * Verkleinert WebP-Dateien schrittweise über die Qualität, bis sie unter dem Ziel liegen.
 *
 * Gilt für KI-Bilder (Original und alle Größen) und für alle hochgeladenen Bilder,
 * deren Größen als WebP gespeichert werden. Abmessungen bleiben unverändert.
 */
final class Optimizer {

	/**
	 * Zielgröße je Datei in Byte (100 KB, mit Reserve für die KI-Kennzeichnung).
	 */
	public const MAX_BYTES = 100000;

	/**
	 * Qualitätsstufen, die nacheinander versucht werden.
	 *
	 * @var list<int>
	 */
	public const QUALITIES = array( 80, 74, 68, 62, 56, 50, 44, 38 );

	/**
	 * Standardqualität für neue WebP-Größen in WordPress.
	 */
	public const DEFAULT_QUALITY = 78;

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_filter( 'wp_editor_set_quality', array( self::class, 'quality' ), 10, 2 );
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'shrink_sizes' ), 15, 2 );
	}

	/**
	 * Etwas niedrigere Standardqualität für WebP (sieht gleich aus, spart Daten).
	 *
	 * @param mixed $quality   Bisherige Qualität.
	 * @param mixed $mime_type Bildformat.
	 */
	public static function quality( mixed $quality, mixed $mime_type = '' ): int {
		if ( 'image/webp' === $mime_type ) {
			return self::DEFAULT_QUALITY;
		}
		return (int) $quality;
	}

	/**
	 * Verkleinert Bilddaten auf höchstens MAX_BYTES als WebP.
	 *
	 * WebP unter dem Ziel bleibt unverändert. Wird das Ziel auch mit der niedrigsten
	 * Stufe nicht erreicht, wird die kleinste Fassung geliefert.
	 *
	 * @param string $data Bilddaten (WebP, PNG oder JPEG).
	 * @param int    $max  Zielgröße in Byte.
	 */
	public static function shrink_bytes( string $data, int $max = self::MAX_BYTES ): string {
		$is_webp = 'RIFF' === substr( $data, 0, 4 ) && 'WEBP' === substr( $data, 8, 4 );
		if ( $is_webp && strlen( $data ) <= $max ) {
			return $data;
		}
		if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagewebp' ) ) {
			return $data;
		}
		$image = @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- ungültige Daten bleiben unverändert.
		if ( false === $image ) {
			return $data;
		}
		imagepalettetotruecolor( $image );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		$best = $is_webp ? $data : '';
		foreach ( self::QUALITIES as $quality ) {
			ob_start();
			imagewebp( $image, null, $quality );
			$out = (string) ob_get_clean();
			if ( '' === $out ) {
				continue;
			}
			if ( '' === $best || strlen( $out ) < strlen( $best ) ) {
				$best = $out;
			}
			if ( strlen( $out ) <= $max ) {
				break;
			}
		}
		imagedestroy( $image );
		return '' !== $best ? $best : $data;
	}

	/**
	 * Verkleinert eine WebP-Datei auf dem Server, falls sie zu groß ist.
	 *
	 * @param string $path Pfad.
	 * @return int|null Neue Dateigröße oder null, wenn nichts geändert wurde.
	 */
	public static function shrink_file( string $path ): ?int {
		if ( ! is_readable( $path ) || 'webp' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
			return null;
		}
		$size = (int) filesize( $path );
		if ( $size <= self::MAX_BYTES ) {
			return null;
		}
		$data  = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei.
		$small = self::shrink_bytes( $data );
		if ( strlen( $small ) >= $size ) {
			return null;
		}
		return false !== file_put_contents( $path, $small ) ? strlen( $small ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- eigene Upload-Datei.
	}

	/**
	 * Prüft nach dem Hochladen alle WebP-Größen und das Original.
	 *
	 * @param mixed $metadata      Metadaten des Anhangs.
	 * @param mixed $attachment_id Anhang.
	 * @return mixed
	 */
	public static function shrink_sizes( mixed $metadata, mixed $attachment_id ): mixed {
		if ( ! is_array( $metadata ) ) {
			return $metadata;
		}
		$file = get_attached_file( (int) $attachment_id );
		if ( ! is_string( $file ) || '' === $file ) {
			return $metadata;
		}
		$new = self::shrink_file( $file );
		if ( null !== $new ) {
			$metadata['filesize'] = $new;
		}
		$dir = dirname( $file );
		foreach ( (array) ( $metadata['sizes'] ?? array() ) as $name => $size ) {
			if ( ! is_array( $size ) || ! isset( $size['file'] ) ) {
				continue;
			}
			$new = self::shrink_file( $dir . '/' . basename( (string) $size['file'] ) );
			if ( null !== $new ) {
				$metadata['sizes'][ $name ]['filesize'] = $new;
			}
		}
		return $metadata;
	}
}
