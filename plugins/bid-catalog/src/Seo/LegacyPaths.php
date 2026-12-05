<?php
/**
 * Weiterleitungen von alten Pfaden.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

/**
 * Leitet alte Adressen dauerhaft (301) auf die neuen um, damit Lesezeichen und Links weiter funktionieren.
 *
 * Seit 05.12.2026 heißt der Bereich „Kaufberatung“ „Durchblick“ (docs/redaktion/TEXTREGELN.md):
 * /kaufberatung/ → /durchblick/, /kaufberatung/<name>/ → /durchblick/<name>/.
 * Greift nur, wenn WordPress unter der alten Adresse nichts findet (404).
 */
final class LegacyPaths {

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_redirect' ), 1 );
	}

	/**
	 * Alte Pfadanfänge und ihre neuen Gegenstücke.
	 *
	 * @return array<string, string>
	 */
	public static function map(): array {
		/**
		 * Alte Pfadanfänge (ohne Schrägstriche) und ihre neuen Gegenstücke.
		 *
		 * @param array<string, string> $map Standard: kaufberatung → durchblick.
		 */
		$map   = (array) apply_filters( 'bid_legacy_paths', array( 'kaufberatung' => 'durchblick' ) );
		$clean = array();
		foreach ( $map as $old => $new ) {
			$old = trim( (string) $old, '/' );
			$new = trim( (string) $new, '/' );
			if ( '' !== $old && '' !== $new && $old !== $new ) {
				$clean[ $old ] = $new;
			}
		}
		return $clean;
	}

	/**
	 * Neuer Pfad für einen alten, sonst null.
	 *
	 * @param string                $path Angefragter Pfad ohne Domain, etwa „/kaufberatung/wanderschuhe-kaufen/“.
	 * @param array<string, string> $map  Alte und neue Pfadanfänge.
	 */
	public static function target( string $path, array $map ): ?string {
		$path = (string) strtok( $path, '?#' );
		$trim = trim( $path, '/' );
		foreach ( $map as $old => $new ) {
			if ( $trim === $old || str_starts_with( $trim, $old . '/' ) ) {
				$rest = substr( $trim, strlen( $old ) );
				return '/' . $new . $rest . '/';
			}
		}
		return null;
	}

	/**
	 * Bei 404 unter einer alten Adresse weiterleiten.
	 */
	public static function maybe_redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		global $wp;
		// Angefragter Pfad relativ zur Startseite, von WordPress bereits zerlegt (ohne Domain und Parameter).
		$request = $wp instanceof \WP ? (string) $wp->request : '';
		$target  = self::target( '/' . $request . '/', self::map() );
		if ( null !== $target ) {
			wp_safe_redirect( home_url( $target ), 301 );
			exit;
		}
	}
}
