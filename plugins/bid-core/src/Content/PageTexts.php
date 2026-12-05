<?php
/**
 * Starttexte oben und unten für Produktwelten und Kategorien.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

/**
 * Setzt die Texte aus data/page-texts.json in leere oder seitdem unveränderte Felder.
 *
 * Felder (Entwurf 2, docs/design/ENTWURF-2.md):
 * - Produktwelt: Auszug (Text oben) und Inhalt im Editor (Text unten).
 * - Kategorie: Beschreibung (Text oben) und Feld „Text unten auf der Seite“.
 *
 * Läuft einmal automatisch im Admin (füllt nur leere Felder) und danach auf Knopfdruck unter
 * BrauchIchDoch → Startinhalte. Was jemand von Hand geschrieben oder geändert hat, bleibt unberührt.
 */
final class PageTexts {

	public const OPTION      = 'bid_core_page_texts_seeded';
	public const META        = 'bid_text_seed';
	public const TERM_BOTTOM = 'bid_text_bottom';

	private const ACTION   = 'bid_page_texts_run';
	private const REPORT   = 'bid_page_texts_report';
	private const WORLD    = 'bid_world';
	private const CATEGORY = 'bid_category';

	/**
	 * Konstruktor.
	 *
	 * @param string $file Pfad zu page-texts.json.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_run' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'bid_core_starter_page', array( $this, 'render' ), 5 );
	}

	/**
	 * Einmal automatisch: nur leere Felder füllen.
	 */
	public function maybe_run(): void {
		if ( get_option( self::OPTION ) || ! current_user_can( 'manage_options' ) || ! post_type_exists( self::WORLD ) || ! taxonomy_exists( self::CATEGORY ) ) {
			return;
		}
		$this->apply();
		update_option( self::OPTION, gmdate( 'c' ), false );
	}

	/**
	 * Gültige Welttexte aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return array<string, array{top: string, bottom: string[], faq: list<array{q: string, a: string}>}>
	 */
	public static function worlds( array $data ): array {
		$list = array();
		foreach ( (array) ( $data['worlds'] ?? array() ) as $slug => $row ) {
			$slug = (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $slug ) );
			if ( '' !== $slug && is_array( $row ) ) {
				$list[ $slug ] = self::row( (string) ( $row['intro'] ?? '' ), (array) ( $row['bottom'] ?? array() ), $row['faq'] ?? array() );
			}
		}
		return $list;
	}

	/**
	 * Gültige Kategorietexte aus den Daten, Schlüssel ist der Name der Kategorie.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return array<string, array{top: string, bottom: string[], faq: list<array{q: string, a: string}>}>
	 */
	public static function categories( array $data ): array {
		$list = array();
		foreach ( (array) ( $data['categories'] ?? array() ) as $name => $row ) {
			$name = trim( (string) $name );
			if ( '' !== $name && is_array( $row ) ) {
				$list[ $name ] = self::row( (string) ( $row['top'] ?? '' ), (array) ( $row['bottom'] ?? array() ), $row['faq'] ?? array() );
			}
		}
		return $list;
	}

	/**
	 * Eine Zeile bereinigen.
	 *
	 * @param string       $top    Text oben.
	 * @param array<mixed> $bottom Absätze unten.
	 * @param mixed        $faq    Häufige Fragen.
	 * @return array{top: string, bottom: string[], faq: list<array{q: string, a: string}>}
	 */
	private static function row( string $top, array $bottom, mixed $faq = array() ): array {
		return array(
			'top'    => trim( $top ),
			'bottom' => array_values( array_filter( array_map( static fn( $p ): string => trim( (string) $p ), $bottom ), static fn( string $p ): bool => '' !== $p ) ),
			'faq'    => StarterContent::faq( $faq ),
		);
	}

	/**
	 * Absätze und Zwischenüberschriften („h2:“) als schlichtes HTML (für das Kategoriefeld).
	 *
	 * @param string[] $paragraphs Absätze.
	 */
	public static function html( array $paragraphs ): string {
		$html = array();
		foreach ( $paragraphs as $paragraph ) {
			$html[] = str_starts_with( $paragraph, 'h2:' )
				? '<h2>' . esc_html( trim( substr( $paragraph, 3 ) ) ) . '</h2>'
				: '<p>' . Links::markup( esc_html( $paragraph ) ) . '</p>';
		}
		return implode( "\n", $html );
	}

	/**
	 * Darf ein Feld neu geschrieben werden?
	 *
	 * „current“: schon auf dem neuen Stand. „update“: leer oder seit dem Einsetzen unverändert.
	 * „skip“: von Hand geschrieben oder geändert, bleibt unberührt.
	 *
	 * @param string $current Inhalt auf der Website.
	 * @param string $stored  Gemerkter Fingerabdruck beim letzten Einsetzen (oder leer).
	 * @param string $next    Neuer Inhalt.
	 */
	public static function action( string $current, string $stored, string $next ): string {
		$now = StarterContent::fingerprint( $current );
		if ( hash_equals( StarterContent::fingerprint( $next ), $now ) ) {
			return 'current';
		}
		if ( hash_equals( StarterContent::fingerprint( '' ), $now ) || ( '' !== $stored && hash_equals( $stored, $now ) ) ) {
			return 'update';
		}
		return 'skip';
	}

	/**
	 * Texte einsetzen.
	 *
	 * @return array{update: int, current: int, skip: int, missing: int, skipped: string[]}
	 */
	public function apply(): array {
		$data   = $this->read();
		$report = array(
			'update'  => 0,
			'current' => 0,
			'skip'    => 0,
			'missing' => 0,
			'skipped' => array(),
		);
		foreach ( self::worlds( $data ) as $slug => $row ) {
			$world = get_page_by_path( $slug, OBJECT, self::WORLD );
			if ( ! $world instanceof \WP_Post ) {
				++$report['missing'];
				continue;
			}
			$seed = self::seed( get_post_meta( $world->ID, self::META, true ) );

			$sets = array(
				'top'    => array( 'post_excerpt', $world->post_excerpt, $row['top'] ),
				'bottom' => array( 'post_content', $world->post_content, StarterContent::blocks( $row['bottom'] ) . StarterContent::faq_blocks( $row['faq'] ) ),
			);

			$update = array();
			foreach ( $sets as $key => list( $field, $current, $next ) ) {
				if ( '' === $next ) {
					continue;
				}
				$action = self::action( (string) $current, $seed[ $key ], $next );
				self::tally( $report, $action, $world->post_title );
				if ( 'update' === $action ) {
					$update[ $field ] = $next;
					$seed[ $key ]     = StarterContent::fingerprint( $next );
				}
			}
			if ( array() !== $update ) {
				$update['ID'] = $world->ID;
				if ( ! is_wp_error( wp_update_post( wp_slash( $update ), true ) ) ) {
					update_post_meta( $world->ID, self::META, $seed );
				}
			}
		}
		foreach ( self::categories( $data ) as $name => $row ) {
			$term = self::term( $name );
			if ( null === $term ) {
				++$report['missing'];
				continue;
			}
			$seed = self::seed( get_term_meta( $term->term_id, self::META, true ) );
			if ( '' !== $row['top'] ) {
				$action = self::action( $term->description, $seed['top'], $row['top'] );
				self::tally( $report, $action, $term->name );
				if ( 'update' === $action && ! is_wp_error( wp_update_term( $term->term_id, self::CATEGORY, array( 'description' => wp_slash( $row['top'] ) ) ) ) ) {
					$seed['top'] = StarterContent::fingerprint( $row['top'] );
				}
			}
			if ( array() !== $row['bottom'] ) {
				$next   = self::html( $row['bottom'] ) . StarterContent::faq_html( $row['faq'] );
				$action = self::action( (string) get_term_meta( $term->term_id, self::TERM_BOTTOM, true ), $seed['bottom'], $next );
				self::tally( $report, $action, $term->name );
				if ( 'update' === $action ) {
					update_term_meta( $term->term_id, self::TERM_BOTTOM, wp_kses_post( $next ) );
					$seed['bottom'] = StarterContent::fingerprint( $next );
				}
			}
			update_term_meta( $term->term_id, self::META, $seed );
		}
		return $report;
	}

	/**
	 * Zählen.
	 *
	 * @param array{update: int, current: int, skip: int, missing: int, skipped: string[]} $report Bericht.
	 * @param string                                                                       $action Ergebnis.
	 * @param string                                                                       $title  Name.
	 */
	private static function tally( array &$report, string $action, string $title ): void {
		if ( 'update' === $action ) {
			++$report['update'];
		} elseif ( 'current' === $action ) {
			++$report['current'];
		} else {
			++$report['skip'];
			$report['skipped'][ $title ] = $title;
		}
	}

	/**
	 * Gemerkte Fingerabdrücke.
	 *
	 * @param mixed $value Gespeicherter Wert.
	 * @return array{top: string, bottom: string}
	 */
	private static function seed( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();
		return array(
			'top'    => is_string( $value['top'] ?? null ) ? $value['top'] : '',
			'bottom' => is_string( $value['bottom'] ?? null ) ? $value['bottom'] : '',
		);
	}

	/**
	 * Kategorie über ihren Namen finden (auch mit „&“ im Namen).
	 *
	 * @param string $name Name.
	 */
	private static function term( string $name ): ?\WP_Term {
		foreach ( array( array( 'name', $name ), array( 'name', esc_html( $name ) ), array( 'slug', sanitize_title( $name ) ) ) as list( $field, $value ) ) {
			$term = get_term_by( $field, $value, self::CATEGORY );
			if ( $term instanceof \WP_Term ) {
				return $term;
			}
		}
		return null;
	}

	/**
	 * Abschnitt auf der Seite „Startinhalte“.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$data = $this->read();
		echo '<h2>' . esc_html__( 'Seitentexte für Welten und Kategorien', 'bid-core' ) . '</h2>';
		/* translators: 1: Anzahl Welten, 2: Anzahl Kategorien. */
		echo '<p>' . esc_html( sprintf( __( 'Text oben und unten für %1$d Produktwelten und %2$d Kategorien. Eingesetzt wird nur in leere Felder oder in Felder, die seit dem letzten Einsetzen niemand geändert hat. Selbst geschriebene Texte bleiben, wie sie sind.', 'bid-core' ), count( self::worlds( $data ) ), count( self::categories( $data ) ) ) ) . '</p>';
		$report = get_transient( self::REPORT );
		if ( is_array( $report ) ) {
			delete_transient( self::REPORT );
			/* translators: 1: eingesetzt, 2: schon aktuell, 3: übersprungen, 4: nicht gefunden. */
			echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( '%1$d Texte eingesetzt, %2$d waren schon aktuell, %3$d übersprungen (von Hand geschrieben), %4$d Welten oder Kategorien nicht gefunden.', 'bid-core' ), (int) ( $report['update'] ?? 0 ), (int) ( $report['current'] ?? 0 ), (int) ( $report['skip'] ?? 0 ), (int) ( $report['missing'] ?? 0 ) ) ) . '</p>';
			if ( ! empty( $report['skipped'] ) && is_array( $report['skipped'] ) ) {
				echo '<p>' . esc_html__( 'Übersprungen:', 'bid-core' ) . ' ' . esc_html( implode( ', ', array_map( 'strval', $report['skipped'] ) ) ) . '</p>';
			}
			echo '</div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		submit_button( __( 'Seitentexte einsetzen', 'bid-core' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Knopf verarbeiten.
	 */
	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), 403 );
		}
		check_admin_referer( self::ACTION );
		set_transient( self::REPORT, $this->apply(), 10 * MINUTE_IN_SECONDS );
		update_option( self::OPTION, gmdate( 'c' ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=' . StarterContent::SLUG ) );
		exit;
	}

	/**
	 * Datei lesen.
	 *
	 * @return array<mixed>
	 */
	private function read(): array {
		$raw  = is_readable( $this->file ) ? (string) file_get_contents( $this->file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}
}
