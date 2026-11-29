<?php
/**
 * Schützt alle Umgebungen außer der Produktion vor Indexierung (ADR-0004).
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Environment;

/**
 * Setzt noindex und robots.txt-Regeln abhängig von der Umgebung.
 *
 * Der Passwortschutz der Testumgebung liegt beim Hosting. Dieses Modul ist die zweite Sicherung.
 */
final class Indexing {

	/**
	 * Konstruktor.
	 *
	 * @param string $environment Ergebnis von wp_get_environment_type().
	 */
	public function __construct( private readonly string $environment ) {}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 99 );
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 99, 2 );
		add_filter( 'wp_sitemaps_enabled', array( $this, 'filter_sitemaps_enabled' ), 99 );
	}

	/**
	 * Sitemaps nur in der Produktion.
	 *
	 * @param bool $enabled Bisheriger Wert.
	 */
	public function filter_sitemaps_enabled( bool $enabled ): bool {
		return $enabled && ! $this->is_protected();
	}

	/**
	 * Ist diese Umgebung vor Suchmaschinen geschützt?
	 */
	public function is_protected(): bool {
		return 'production' !== $this->environment;
	}

	/**
	 * Meta-Robots außerhalb der Produktion auf noindex, nofollow setzen.
	 *
	 * @param array<string, bool|string> $robots Bisherige Direktiven.
	 * @return array<string, bool|string>
	 */
	public function filter_robots( array $robots ): array {
		if ( ! $this->is_protected() ) {
			return $robots;
		}
		unset( $robots['index'], $robots['follow'], $robots['max-image-preview'] );
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		return $robots;
	}

	/**
	 * Regeln für robots.txt.
	 *
	 * Außerhalb der Produktion: alles sperren. In der Produktion: nur Adressen sperren,
	 * die nie gecrawlt werden sollen (Filterparameter, interne Suche). Seiten mit noindex
	 * werden hier bewusst nicht gesperrt, sonst sähe Google das noindex nie.
	 *
	 * @param string $output    Bisheriger Inhalt.
	 * @param bool   $is_public Einstellung „Suchmaschinen erlauben“.
	 */
	public function filter_robots_txt( string $output, bool $is_public = true ): string {
		if ( $this->is_protected() ) {
			return "User-agent: *\nDisallow: /\n";
		}
		if ( ! $is_public ) {
			return $output;
		}
		$lines = array();
		foreach ( $this->crawl_blocked_patterns() as $pattern ) {
			$lines[] = 'Disallow: ' . $pattern;
		}
		if ( array() === $lines ) {
			return $output;
		}
		return rtrim( $output ) . "\n\n# BrauchIchDoch: nie crawlen (ADR-0004)\nUser-agent: *\n" . implode( "\n", $lines ) . "\n";
	}

	/**
	 * Muster, die nie gecrawlt werden sollen.
	 *
	 * @return list<string>
	 */
	public function crawl_blocked_patterns(): array {
		$defaults = array( '/*?*bidf_', '/*?s=', '/search/' );

		/**
		 * Muster für robots.txt-Sperren erweitern (z. B. neue Filterparameter).
		 *
		 * @param list<string> $defaults Standardmuster.
		 */
		$patterns = apply_filters( 'bid_robots_disallow', $defaults );

		return array_values( array_unique( array_filter( array_map( 'strval', (array) $patterns ) ) ) );
	}
}
