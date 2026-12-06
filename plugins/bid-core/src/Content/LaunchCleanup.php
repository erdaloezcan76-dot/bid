<?php
/**
 * Einmalige Aufräumarbeiten nach dem Livegang (06.12.2026).
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

use BrauchIchDoch\Core\Privacy\Scan\Scanner;

/**
 * Läuft einmal nach dem Einspielen, ohne Anmeldung (E hat das am 06.12.2026 freigegeben):
 *
 * 1. Die englische WordPress-Standardseite „Privacy Policy“ endgültig löschen, aber nur, solange sie
 *    noch den unveränderten Mustertext enthält. Verweist WordPress auf sie, zeigt der Verweis danach
 *    auf /datenschutz/.
 * 2. Auf „So arbeiten wir“ den Platzhalter unter „Wer hier schreibt“ durch den Redaktionstext ersetzen,
 *    nur wenn der Platzhalter noch unverändert dasteht.
 * 3. Den Datenschutz-Scan in zwei Minuten starten.
 *
 * Jeder Schritt prüft seinen Ausgangszustand, ein zweiter Lauf ändert nichts.
 */
final class LaunchCleanup {

	/**
	 * Merker, dass der Lauf erledigt ist.
	 */
	public const OPTION = 'bid_launch_cleanup';

	/**
	 * Stand des Laufs.
	 */
	public const VERSION = '2026-12-06';

	/**
	 * Erkennungszeichen des WordPress-Mustertexts.
	 */
	public const WP_SAMPLE = 'Suggested text:';

	/**
	 * Platzhalter aus der ersten Fassung von pages.json.
	 */
	public const PLACEHOLDER = '<!-- wp:paragraph -->' . "\n" . '<p>[PLATZHALTER: Wer hinter den Inhalten steht, ergänzt der Inhaber vor der Veröffentlichung. Keine erfundenen Personen.]</p>' . "\n" . '<!-- /wp:paragraph -->';

	/**
	 * Ersatz: ehrlich, ohne erfundene Personen, Tests oder Qualifikationen (TEXTREGELN.md).
	 */
	public const WHO = '<!-- wp:paragraph -->' . "\n" . '<p>Hinter Brauch ich doch! steckt kein Verlag und kein Konzern, sondern ein kleines, unabhängiges Projekt. Unsere Beiträge erscheinen unter dem Namen „Brauch ich doch! Redaktion“. Wer dafür verantwortlich ist, steht mit Namen und Anschrift im <a href="/impressum/">Impressum</a>.</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:paragraph -->' . "\n" . '<p>Beim Recherchieren und Formulieren helfen uns auch KI-Werkzeuge. Was hier steht, verantworten trotzdem wir. Grundlage sind Herstellerangaben, Materialwissen und öffentlich verfügbare Informationen. Erfundene Tests, Fachleute oder Erfahrungsberichte gibt es bei uns nicht.</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:paragraph -->' . "\n" . '<p>Hast du einen Fehler entdeckt? Schreib uns, wir korrigieren ihn.</p>' . "\n" . '<!-- /wp:paragraph -->';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'maybe_run' ), 30 );
	}

	/**
	 * Einmal ausführen.
	 */
	public static function maybe_run(): void {
		if ( self::VERSION === get_option( self::OPTION ) ) {
			return;
		}
		update_option( self::OPTION, self::VERSION, false );
		self::remove_sample_privacy_page();
		self::fill_who();
		Scanner::soon();
	}

	/**
	 * Unveränderte WordPress-Seite „Privacy Policy“ endgültig löschen.
	 */
	public static function remove_sample_privacy_page(): void {
		$page = get_page_by_path( 'privacy-policy', OBJECT, 'page' );
		if ( ! $page instanceof \WP_Post || ! str_contains( $page->post_content, self::WP_SAMPLE ) ) {
			return;
		}
		if ( (int) get_option( 'wp_page_for_privacy_policy' ) === $page->ID ) {
			$own = get_page_by_path( 'datenschutz', OBJECT, 'page' );
			update_option( 'wp_page_for_privacy_policy', $own instanceof \WP_Post && 'publish' === $own->post_status ? $own->ID : 0 );
		}
		wp_delete_post( $page->ID, true );
	}

	/**
	 * Platzhalter „Wer hier schreibt“ ersetzen.
	 */
	public static function fill_who(): void {
		$page = get_page_by_path( 'so-arbeiten-wir', OBJECT, 'page' );
		if ( ! $page instanceof \WP_Post ) {
			return;
		}
		$content = self::replace_placeholder( $page->post_content );
		if ( $content === $page->post_content ) {
			return;
		}
		$stored   = (string) get_post_meta( $page->ID, PageSeeder::META, true );
		$pristine = '' !== $stored && hash_equals( $stored, md5( $page->post_content ) );
		wp_update_post(
			array(
				'ID'           => $page->ID,
				'post_content' => wp_slash( $content ),
			)
		);
		if ( $pristine ) {
			// Seite gilt weiter als unbearbeitet, damit „Seitenentwürfe aktualisieren“ sie später nachzieht.
			$fresh = get_post( $page->ID );
			update_post_meta( $page->ID, PageSeeder::META, md5( $fresh instanceof \WP_Post ? $fresh->post_content : $content ) );
		}
	}

	/**
	 * Platzhalter im Inhalt ersetzen (reine Funktion).
	 *
	 * @param string $content Seiteninhalt.
	 */
	public static function replace_placeholder( string $content ): string {
		$normalized = str_replace( "\r\n", "\n", $content );
		if ( ! str_contains( $normalized, self::PLACEHOLDER ) ) {
			return $content;
		}
		return str_replace( self::PLACEHOLDER, self::WHO, $normalized );
	}
}
