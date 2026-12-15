<?php
/**
 * Startinhalte für die geschützte Testumgebung, auf Knopfdruck.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

use BrauchIchDoch\Core\AiImages\Target;

/**
 * Veröffentlicht Startwelten und legt redaktionelle Startbeiträge an, Welt für Welt.
 *
 * Läuft nur auf Knopfdruck unter BrauchIchDoch → Startinhalte, je Welt ein Knopf. Jeder angelegte Beitrag trägt
 * das Merkmal `bid_starter`, damit er sich mit einem Klick wieder entfernen lässt. Autor ist der
 * angemeldete Nutzer, keine erfundene Person. Keine Produktdaten, keine Preise.
 */
final class StarterContent {

	public const META = 'bid_starter';
	public const HASH = 'bid_starter_hash';
	public const SLUG = 'bid-starter';

	private const ACTION = 'bid_starter_run';
	private const REPORT = 'bid_starter_refresh_report';

	/**
	 * Höchstzahl neuer Beiträge je Klick, damit der Server nicht in die Zeitgrenze läuft.
	 */
	public const PER_RUN = 40;

	/**
	 * Vorhandene Beiträge, die ein Schritt der Seitenschleife prüft.
	 */
	public const CHECK_RUN = 150;

	/**
	 * AJAX-Aktion für die Schleife „Startbeiträge aktualisieren“.
	 */
	public const AJAX = 'bid_starter_step';

	/**
	 * Konstruktor.
	 *
	 * @param string $file Pfad zu starter-content.json.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( $this, 'ajax_step' ) );
	}

	/**
	 * Motiv-Vorschläge für KI-Bilder anbieten. Auch außerhalb des Admins, denn der Stapel läuft per WP-Cron.
	 */
	public function register_motifs(): void {
		add_filter( 'bid_ai_default_motif', array( $this, 'default_motif' ), 10, 2 );
	}

	/**
	 * Motiv-Vorschlag für KI-Bilder aus der Datei.
	 *
	 * @param mixed $motif  Bisheriger Vorschlag.
	 * @param mixed $target Ziel (Inhalt oder Kategorie).
	 */
	public function default_motif( mixed $motif, mixed $target ): string {
		$motif = is_string( $motif ) ? $motif : '';
		if ( '' !== $motif || ! $target instanceof Target ) {
			return $motif;
		}
		if ( 'term' === $target->type ) {
			$motif = self::motif_for( $this->read(), 'bid_category', $target->title );
			return '' !== $motif ? $motif : self::motif_for( $this->read(), 'bid_category', $target->slug );
		}
		$post = get_post( $target->id );
		return $post instanceof \WP_Post ? self::motif_for( $this->read(), $post->post_type, $post->post_name ) : '';
	}

	/**
	 * Motiv zu einem Inhalt aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @param string       $type Inhaltstyp oder `bid_category`.
	 * @param string       $slug Slug, bei Kategorien der Name (auch mit „&amp;“ aus der Datenbank) oder der Kategorie-Slug.
	 */
	public static function motif_for( array $data, string $type, string $slug ): string {
		if ( 'bid_world' === $type ) {
			$motifs = (array) ( $data['world_motifs'] ?? array() );
			return is_string( $motifs[ $slug ] ?? null ) ? $motifs[ $slug ] : '';
		}
		if ( 'bid_category' === $type ) {
			// WordPress speichert „&“ in Kategorienamen als „&amp;“; verglichen wird der lesbare Name oder der Slug.
			$wanted = self::category_key( $slug );
			foreach ( (array) ( $data['category_motifs'] ?? array() ) as $name => $motif ) {
				if ( is_string( $motif ) && '' !== $wanted && ( self::category_key( (string) $name ) === $wanted || self::category_slug( (string) $name ) === $wanted ) ) {
					return $motif;
				}
			}
			return '';
		}
		foreach ( (array) ( $data['posts'] ?? array() ) as $row ) {
			if ( is_array( $row ) && ( $row['slug'] ?? '' ) === $slug ) {
				return (string) ( $row['motif'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * Vergleichsschlüssel eines Kategorienamens: Entities aufgelöst, Kleinbuchstaben, Leerraum vereinheitlicht.
	 *
	 * @param string $name Name.
	 */
	private static function category_key( string $name ): string {
		$name = html_entity_decode( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $name ) ) );
	}

	/**
	 * Slug, den WordPress aus einem Kategorienamen bildet (z. B. „Hosen & Jeans“ → „hosen-jeans“).
	 *
	 * @param string $name Name.
	 */
	private static function category_slug( string $name ): string {
		return sanitize_title( self::category_key( $name ) );
	}

	/**
	 * Daten lesen.
	 *
	 * @return array<mixed>
	 */
	private function read(): array {
		static $cache = array();
		if ( ! isset( $cache[ $this->file ] ) ) {
			$cache[ $this->file ] = self::load( $this->file );
		}
		return $cache[ $this->file ];
	}

	/**
	 * Hauptdatei lesen und die Beiträge aus `posts/*.json` daneben anhängen (eine Datei je Welt).
	 *
	 * @param string $file Pfad zu starter-content.json.
	 * @return array<mixed>
	 */
	public static function load( string $file ): array {
		$data = self::json( $file );
		$more = glob( dirname( $file ) . '/posts/*.json' );
		foreach ( is_array( $more ) ? $more : array() as $extra ) {
			$rows          = self::json( $extra );
			$data['posts'] = array_merge( (array) ( $data['posts'] ?? array() ), array_values( (array) ( $rows['posts'] ?? array() ) ) );
		}
		return $data;
	}

	/**
	 * Eine JSON-Datei des Plugins lesen.
	 *
	 * @param string $file Pfad.
	 * @return array<mixed>
	 */
	private static function json( string $file ): array {
		$raw  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei des Plugins.
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Gültige Beiträge aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return list<array{slug: string, world: string, type: string, title: string, excerpt: string, kernsatz: string, related: list<string>, category: string, format: string, tags: string[], content: string, previous: string[], seo_title: string}>
	 */
	public static function posts( array $data ): array {
		$posts = array();
		foreach ( (array) ( $data['posts'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$slug  = (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) ( $row['slug'] ?? '' ) ) );
			$title = trim( (string) ( $row['title'] ?? '' ) );
			$type  = (string) ( $row['type'] ?? 'post' );
			if ( '' === $slug || '' === $title || ! in_array( $type, array( 'post', 'bid_guide', 'bid_collection' ), true ) ) {
				continue;
			}
			$posts[] = array(
				'slug'      => $slug,
				'world'     => sanitize_title( (string) ( $row['world'] ?? '' ) ),
				'type'      => $type,
				'title'     => $title,
				'excerpt'   => trim( (string) ( $row['excerpt'] ?? '' ) ),
				'kernsatz'  => Kernsatz::clean( (string) ( $row['kernsatz'] ?? '' ) ),
				'related'   => array_values( array_filter( array_map( static fn( $slug ): string => (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $slug ) ), (array) ( $row['related'] ?? array() ) ) ) ),
				'category'  => trim( (string) ( $row['category'] ?? '' ) ),
				'format'    => (string) preg_replace( '/[^a-z0-9\-]/', '', (string) ( $row['format'] ?? '' ) ),
				'tags'      => array_values( array_filter( array_map( 'strval', (array) ( $row['tags'] ?? array() ) ) ) ),
				'content'   => self::blocks( array_map( 'strval', (array) ( $row['paragraphs'] ?? array() ) ) ) . self::faq_blocks( self::faq( $row['faq'] ?? array() ) ),
				'previous'  => array_values( array_filter( array_map( 'strval', (array) ( $row['previous'] ?? array() ) ), static fn( string $hash ): bool => 1 === preg_match( '/^[a-f0-9]{32}$/', $hash ) ) ),
				'seo_title' => trim( (string) ( $row['seo_title'] ?? '' ) ),
			);
		}
		return $posts;
	}

	/**
	 * Gültige Welten aus den Daten.
	 *
	 * @param array<mixed> $data Inhalt der Datei.
	 * @return string[]
	 */
	public static function worlds( array $data ): array {
		return array_values( array_filter( array_map( static fn( $slug ): string => sanitize_title( (string) $slug ), (array) ( $data['worlds'] ?? array() ) ) ) );
	}

	/**
	 * Absätze, Zwischenüberschriften („h2:“) und Tabellen („table:“, Zeilen per Zeilenumbruch, Zellen per „|“,
	 * erste Zeile = Kopf) als Blöcke.
	 *
	 * @param string[] $paragraphs Absätze.
	 */
	public static function blocks( array $paragraphs ): string {
		$html = array();
		foreach ( $paragraphs as $paragraph ) {
			$paragraph = trim( $paragraph );
			if ( '' === $paragraph ) {
				continue;
			}
			if ( str_starts_with( $paragraph, 'table:' ) ) {
				$table = self::table( substr( $paragraph, 6 ) );
				if ( '' !== $table ) {
					$html[] = $table;
				}
			} elseif ( str_starts_with( $paragraph, 'h2:' ) ) {
				$html[] = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( trim( substr( $paragraph, 3 ) ) ) . "</h2>\n<!-- /wp:heading -->";
			} else {
				$html[] = "<!-- wp:paragraph -->\n<p>" . Links::markup( esc_html( $paragraph ) ) . "</p>\n<!-- /wp:paragraph -->";
			}
		}
		return implode( "\n\n", $html );
	}

	/**
	 * Tabellen-Block aus „Kopf A|Kopf B\nZelle|Zelle“. Leer, wenn es keinen Kopf und mindestens eine Zeile gibt.
	 *
	 * @param string $spec Tabelle als Text.
	 */
	public static function table( string $spec ): string {
		$rows = array();
		foreach ( (array) preg_split( '/\R/u', trim( $spec ) ) as $line ) {
			$cells = array_map( 'trim', explode( '|', (string) $line ) );
			if ( count( $cells ) > 1 ) {
				$rows[] = $cells;
			}
		}
		if ( count( $rows ) < 2 ) {
			return '';
		}
		$head  = array_shift( $rows );
		$cols  = count( $head );
		$cell  = static fn( string $tag, string $text ): string => '<' . $tag . '>' . esc_html( $text ) . '</' . $tag . '>';
		$html  = "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><thead><tr>";
		$html .= implode( '', array_map( static fn( string $text ): string => $cell( 'th', $text ), $head ) ) . '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$row   = array_slice( array_pad( $row, $cols, '' ), 0, $cols );
			$html .= '<tr>' . implode( '', array_map( static fn( string $text ): string => $cell( 'td', $text ), $row ) ) . '</tr>';
		}
		return $html . "</tbody></table></figure>\n<!-- /wp:table -->";
	}

	/**
	 * Gültige Fragen und Antworten aus den Daten (ohne WordPress testbar).
	 *
	 * @param mixed $rows Liste aus {"q": Frage, "a": Antwort}.
	 * @return list<array{q: string, a: string}>
	 */
	public static function faq( mixed $rows ): array {
		$list = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$q = is_array( $row ) ? trim( (string) ( $row['q'] ?? '' ) ) : '';
			$a = is_array( $row ) ? trim( (string) ( $row['a'] ?? '' ) ) : '';
			if ( '' !== $q && '' !== $a ) {
				$list[] = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
		return $list;
	}

	/**
	 * „Häufige Fragen“ als Überschrift und Details-Blöcke (eine Frage je Block). Das FAQ-Schema
	 * erkennt diese Blöcke automatisch (bid-catalog).
	 *
	 * @param list<array{q: string, a: string}> $faq Fragen und Antworten.
	 */
	public static function faq_blocks( array $faq ): string {
		if ( array() === $faq ) {
			return '';
		}
		$html = array( "\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html__( 'Häufige Fragen', 'bid-core' ) . "</h2>\n<!-- /wp:heading -->" );
		foreach ( $faq as $row ) {
			$html[] = "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>" . esc_html( $row['q'] ) . "</summary><!-- wp:paragraph -->\n<p>" . Links::markup( esc_html( $row['a'] ) ) . "</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details -->";
		}
		return implode( "\n\n", $html );
	}

	/**
	 * „Häufige Fragen“ als schlichtes HTML (für Felder ohne Blöcke, z. B. Text unten in Kategorien).
	 *
	 * @param list<array{q: string, a: string}> $faq Fragen und Antworten.
	 */
	public static function faq_html( array $faq ): string {
		if ( array() === $faq ) {
			return '';
		}
		$html = "\n<h2>" . esc_html__( 'Häufige Fragen', 'bid-core' ) . '</h2>';
		foreach ( $faq as $row ) {
			$html .= "\n" . '<details class="wp-block-details"><summary>' . esc_html( $row['q'] ) . '</summary><p>' . esc_html( $row['a'] ) . '</p></details>';
		}
		return $html;
	}

	/**
	 * Fingerabdruck eines Inhalts: nur der sichtbare Text, unabhängig von Markup und Leerraum.
	 *
	 * @param string $content Inhalt.
	 */
	public static function fingerprint( string $content ): string {
		$text = html_entity_decode( strip_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Funktion, auch ohne WordPress testbar.
		return md5( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ) );
	}

	/**
	 * SEO-Titel aus der Datei setzen, aber nur in ein leeres Feld (bid-catalog, Meta `bid_seo_title`).
	 * Für Beiträge, deren Überschrift mit dem Formatnamen beginnt: Bei Google zählt der Suchbegriff vorn.
	 *
	 * @param int    $id    Beitrag.
	 * @param string $title SEO-Titel aus der Datei (oder leer).
	 */
	private static function seo_title( int $id, string $title ): void {
		$title = sanitize_text_field( $title );
		if ( '' !== $title && '' === (string) get_post_meta( $id, PageSeeder::SEO_META['seo_title'], true ) ) {
			update_post_meta( $id, PageSeeder::SEO_META['seo_title'], $title );
		}
	}

	/**
	 * Was soll mit einem vorhandenen Startbeitrag passieren?
	 *
	 * „current“: schon auf dem neuen Stand. „update“: unverändert seit dem Anlegen, darf ersetzt werden.
	 * „skip“: von Hand bearbeitet, bleibt unberührt.
	 *
	 * @param string   $current  Fingerabdruck des Inhalts auf der Website.
	 * @param string   $stored   Gemerkter Fingerabdruck beim Anlegen oder letzten Aktualisieren (oder leer).
	 * @param string[] $previous Fingerabdrücke früherer Fassungen aus der Datei.
	 * @param string   $next     Fingerabdruck der neuen Fassung.
	 */
	public static function refresh_action( string $current, string $stored, array $previous, string $next ): string {
		if ( hash_equals( $next, $current ) ) {
			return 'current';
		}
		if ( ( '' !== $stored && hash_equals( $stored, $current ) ) || in_array( $current, $previous, true ) ) {
			return 'update';
		}
		return 'skip';
	}

	/**
	 * Untermenü.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'Startinhalte', 'bid-core' ), __( 'Startinhalte', 'bid-core' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$data   = $this->read();
		$posts  = self::posts( $data );
		$exists = self::starter_ids();
		echo '<div class="wrap"><h1>' . esc_html__( 'Startinhalte', 'bid-core' ) . '</h1>';
		echo '<p>' . esc_html__( 'Für die geschützte Testseite, Welt für Welt: ein Knopf veröffentlicht genau eine Welt und legt nur deren redaktionelle Beiträge an. Keine Produktdaten, keine Preise. Autor bist du. Alles lässt sich hier wieder entfernen.', 'bid-core' ) . '</p>';
		/* translators: 1: Anzahl in der Datei, 2: Anzahl bereits angelegt. */
		echo '<p>' . esc_html( sprintf( __( '%1$d Startinhalte vorbereitet, %2$d davon angelegt.', 'bid-core' ), count( $posts ), count( $exists ) ) ) . '</p>';
		echo '<table class="widefat striped" style="max-width:720px"><tbody>';
		foreach ( self::worlds( $data ) as $slug ) {
			$world = get_page_by_path( $slug, OBJECT, 'bid_world' );
			$name  = $world instanceof \WP_Post ? $world->post_title : $slug;
			$count = count( array_filter( $posts, static fn( array $post ): bool => $post['world'] === $slug ) );
			$live  = $world instanceof \WP_Post && 'publish' === $world->post_status;
			echo '<tr><td><strong>' . esc_html( $name ) . '</strong><br />';
			/* translators: %d: Anzahl Beiträge. */
			echo esc_html( sprintf( _n( '%d Beitrag', '%d Beiträge', $count, 'bid-core' ), $count ) ) . ' · ' . esc_html( $live ? __( 'veröffentlicht', 'bid-core' ) : __( 'Entwurf', 'bid-core' ) ) . '</td><td>';
			self::button( 'create', $slug, __( 'Anlegen', 'bid-core' ), 'primary' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<h2>' . esc_html__( 'Startbeiträge aktualisieren', 'bid-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Bringt Startbeiträge auf den Stand der Datei (Titel, Auszug, Text) und legt neue Startbeiträge in bereits veröffentlichten Welten an. Beiträge, die jemand von Hand bearbeitet hat, bleiben unberührt.', 'bid-core' ) . '</p>';
		$report = get_transient( self::REPORT );
		if ( is_array( $report ) ) {
			delete_transient( self::REPORT );
			/* translators: 1: aktualisiert, 2: neu angelegt, 3: übersprungen, 4: schon aktuell. */
			echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( '%1$d aktualisiert, %2$d neu angelegt, %3$d übersprungen (von Hand bearbeitet), %4$d waren schon aktuell.', 'bid-core' ), (int) ( $report['update'] ?? 0 ), (int) ( $report['new'] ?? 0 ), (int) ( $report['skip'] ?? 0 ), (int) ( $report['current'] ?? 0 ) ) ) . '</p>';
			if ( (int) ( $report['new'] ?? 0 ) >= self::PER_RUN && empty( $report['loop'] ) ) {
				/* translators: %d: Höchstzahl je Klick. */
				echo '<p><strong>' . esc_html( sprintf( __( 'Ohne JavaScript werden je Klick höchstens %d Beiträge angelegt. Bitte noch einmal klicken, bis „0 neu angelegt“ erscheint.', 'bid-core' ), self::PER_RUN ) ) . '</strong></p>';
			}
			if ( ! empty( $report['skipped'] ) && is_array( $report['skipped'] ) ) {
				echo '<p>' . esc_html__( 'Übersprungen:', 'bid-core' ) . ' ' . esc_html( implode( ', ', array_map( 'strval', $report['skipped'] ) ) ) . '</p>';
			}
			echo '</div>';
		}
		// Ein <div>, kein <p>: Ein <form> in einem <p> schließt der Browser vorher, dann fände das Skript das Formular nicht.
		echo '<div data-bid-starter-refresh>';
		self::button( 'refresh', '', __( 'Startbeiträge aktualisieren', 'bid-core' ), 'secondary' );
		echo ' <span data-bid-starter-status aria-live="polite"></span></div><p class="description">' . esc_html__( 'Ein Klick reicht: Die Seite arbeitet alle Beiträge in kleinen Schritten ab. Lass sie offen, bis die Meldung erscheint.', 'bid-core' ) . '</p><p>';
		self::button( 'remove', '', __( 'Startinhalte entfernen', 'bid-core' ), 'secondary' );
		echo '</p>';
		/**
		 * Weitere Abschnitte auf der Seite „Startinhalte“ (z. B. Seitenentwürfe aktualisieren).
		 */
		do_action( 'bid_core_starter_page' );
		echo '</div>';
		self::render_step_script();
	}

	/**
	 * Fängt den Knopf „Startbeiträge aktualisieren“ ab und ruft die Schritte nacheinander auf, bis alles
	 * angelegt ist. Ohne JavaScript bleibt das Formular (ein Schritt je Klick).
	 */
	private static function render_step_script(): void {
		$config = array(
			'url'    => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( self::AJAX ),
			'action' => self::AJAX,
			'done'   => admin_url( 'admin.php?page=' . self::SLUG . '&updated=1' ),
			'start'  => __( 'Läuft …', 'bid-core' ),
			'error'  => __( 'Kurze Pause, der Server antwortet nicht. Neuer Versuch in 15 Sekunden …', 'bid-core' ),
			'failed' => __( 'Abgebrochen, der Server hat 20-mal nicht geantwortet. Bitte später noch einmal klicken.', 'bid-core' ),
		);
		$js     = '(function(c){var box=document.querySelector("[data-bid-starter-refresh]");if(!box){return;}var form=box.querySelector("form"),el=box.querySelector("[data-bid-starter-status]"),fails=0;form.addEventListener("submit",function(e){e.preventDefault();var btn=form.querySelector("[type=submit]");btn.disabled=true;el.textContent=c.start;step(0);});function step(o){var b=new FormData();b.append("action",c.action);b.append("_ajax_nonce",c.nonce);b.append("offset",String(o));fetch(c.url,{method:"POST",body:b,credentials:"same-origin"}).then(function(r){if(!r.ok){throw new Error("HTTP "+r.status);}return r.json();}).then(function(r){if(!r||!r.success){throw new Error("Antwort ohne Erfolg");}fails=0;el.textContent=r.data.text;if(r.data.more){step(r.data.offset);}else{location.href=c.done;}}).catch(function(err){if(++fails>20){form.querySelector("[type=submit]").disabled=false;el.textContent=c.failed;return;}el.textContent=c.error+" ("+(err&&err.message?err.message:"?")+")";setTimeout(function(){step(o);},15000);});}})(' . wp_json_encode( $config ) . ');';
		wp_print_inline_script_tag( $js );
	}

	/**
	 * Ein Schritt der Seitenschleife: erst vorhandene Beiträge in Portionen prüfen, dann neue anlegen.
	 */
	public function ajax_step(): void {
		check_ajax_referer( self::AJAX );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$key    = self::REPORT . '_run_' . get_current_user_id();
		$stored = get_transient( $key );
		$report = self::empty_report();
		if ( $offset > 0 && is_array( $stored ) ) {
			foreach ( array( 'update', 'new', 'skip', 'current' ) as $field ) {
				$report[ $field ] = (int) ( $stored[ $field ] ?? 0 );
			}
			$report['skipped'] = array_map( 'strval', (array) ( $stored['skipped'] ?? array() ) );
		}
		$posts = self::posts( $this->read() );
		$total = count( $posts );
		$more  = true;
		if ( $offset < $total ) {
			$this->update_existing( array_slice( $posts, $offset, self::CHECK_RUN ), $report );
			$offset = min( $total, $offset + self::CHECK_RUN );
		} else {
			$new            = $this->create_missing( self::PER_RUN );
			$report['new'] += $new;
			$more           = $new >= self::PER_RUN;
		}
		set_transient( $key, $report, HOUR_IN_SECONDS );
		if ( ! $more ) {
			delete_transient( $key );
			set_transient( self::REPORT, $report + array( 'loop' => 1 ), 10 * MINUTE_IN_SECONDS );
		}
		$text = $offset < $total || 0 === $report['new']
			/* translators: 1: geprüft, 2: gesamt. */
			? sprintf( __( '%1$d von %2$d Startbeiträgen geprüft …', 'bid-core' ), $offset, $total )
			/* translators: %d: neu angelegt. */
			: sprintf( __( '%d Beiträge neu angelegt …', 'bid-core' ), $report['new'] );
		wp_send_json_success(
			array(
				'offset' => $offset,
				'more'   => $more,
				'text'   => $text,
			)
		);
	}

	/**
	 * Leerer Bericht.
	 *
	 * @return array{update: int, new: int, skip: int, current: int, skipped: string[]}
	 */
	private static function empty_report(): array {
		return array(
			'update'  => 0,
			'new'     => 0,
			'skip'    => 0,
			'current' => 0,
			'skipped' => array(),
		);
	}

	/**
	 * Ein Formular mit einem Knopf.
	 *
	 * @param string $task  Aufgabe.
	 * @param string $world Welt-Slug oder leer.
	 * @param string $label Beschriftung.
	 * @param string $kind  Knopfart.
	 */
	private static function button( string $task, string $world, string $label, string $kind ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="' . esc_attr( $task ) . '" /><input type="hidden" name="bid_world" value="' . esc_attr( $world ) . '" />';
		submit_button( $label, $kind, 'submit', false );
		echo '</form>';
	}

	/**
	 * IDs der bereits angelegten Startinhalte.
	 *
	 * @return int[]
	 */
	private static function starter_ids(): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => array( 'post', 'bid_guide', 'bid_collection' ),
					'post_status' => 'any',
					'numberposts' => 3000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- nur IDs, selten, nur im Admin.
					'fields'      => 'ids',
					'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- selten, nur im Admin.
				)
			)
		);
	}

	/**
	 * Knöpfe verarbeiten.
	 */
	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$task  = isset( $_POST['bid_task'] ) ? sanitize_key( wp_unslash( $_POST['bid_task'] ) ) : '';
		$world = isset( $_POST['bid_world'] ) ? sanitize_title( wp_unslash( $_POST['bid_world'] ) ) : '';
		if ( 'create' === $task && '' !== $world ) {
			$this->create( $world );
		} elseif ( 'refresh' === $task ) {
			set_transient( self::REPORT, $this->refresh(), 10 * MINUTE_IN_SECONDS );
		} elseif ( 'remove' === $task ) {
			foreach ( self::starter_ids() as $id ) {
				wp_delete_post( $id, true );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&updated=1' ) );
		exit;
	}

	/**
	 * Eine Welt veröffentlichen und nur ihre Beiträge anlegen; vorhandene werden übersprungen.
	 *
	 * @param string $slug  Welt-Slug aus der Datei.
	 * @param int    $limit Höchstzahl neuer Beiträge in diesem Durchlauf.
	 * @return int Anzahl neu angelegter Beiträge.
	 */
	private function create( string $slug, int $limit = self::PER_RUN ): int {
		$data    = $this->read();
		$created = 0;
		if ( ! in_array( $slug, self::worlds( $data ), true ) ) {
			return 0;
		}
		$world = get_page_by_path( $slug, OBJECT, 'bid_world' );
		if ( $world instanceof \WP_Post && 'publish' !== $world->post_status ) {
			wp_update_post(
				array(
					'ID'          => $world->ID,
					'post_status' => 'publish',
				)
			);
		}
		foreach ( self::posts( $data ) as $post ) {
			if ( $created >= $limit ) {
				break;
			}
			if ( $post['world'] !== $slug || ! post_type_exists( $post['type'] ) || get_page_by_path( $post['slug'], OBJECT, $post['type'] ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => $post['type'],
					'post_status'  => 'publish',
					'post_title'   => $post['title'],
					'post_name'    => $post['slug'],
					'post_excerpt' => $post['excerpt'],
					'post_content' => $post['content'],
					'post_author'  => get_current_user_id(),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, self::META, '1' );
			update_post_meta( $id, self::HASH, self::fingerprint( $post['content'] ) );
			self::seo_title( $id, $post['seo_title'] );
			if ( '' !== $post['kernsatz'] ) {
				update_post_meta( $id, Kernsatz::META, $post['kernsatz'] );
			}
			if ( array() !== $post['related'] ) {
				update_post_meta( $id, Links::META, $post['related'] );
			}
			++$created;
			$term = '' !== $post['category'] && taxonomy_exists( 'bid_category' ) ? get_term_by( 'name', $post['category'], 'bid_category' ) : false;
			if ( $term instanceof \WP_Term ) {
				wp_set_object_terms( $id, array( $term->term_id ), 'bid_category' );
			}
			if ( '' !== $post['format'] && taxonomy_exists( 'bid_format' ) ) {
				wp_set_object_terms( $id, array( $post['format'] ), 'bid_format' );
			}
			if ( array() !== $post['tags'] ) {
				wp_set_object_terms( $id, $post['tags'], 'post_tag' );
			}
			// Kategorien setzen nach dem Einfügen: Merkmal „dünn“ und Entdecken-Zwischenspeicher neu berechnen.
			wp_update_post( array( 'ID' => $id ) );
		}
		return $created;
	}

	/**
	 * Vorhandene, unbearbeitete Startbeiträge auf den Stand der Datei bringen und in veröffentlichten
	 * Welten fehlende Startbeiträge anlegen.
	 *
	 * @return array{update: int, new: int, skip: int, current: int, skipped: string[]}
	 */
	private function refresh(): array {
		$report = self::empty_report();
		$this->update_existing( self::posts( $this->read() ), $report );
		$report['new'] += $this->create_missing( self::PER_RUN );
		return $report;
	}

	/**
	 * Vorhandene, unbearbeitete Startbeiträge auf den Stand der Datei bringen.
	 *
	 * @param list<array{slug: string, world: string, type: string, title: string, excerpt: string, kernsatz: string, related: list<string>, category: string, format: string, tags: string[], content: string, previous: string[], seo_title: string}> $posts  Beiträge aus der Datei.
	 * @param array{update: int, new: int, skip: int, current: int, skipped: string[]}                                                                                                                                                                  $report Bericht, wird fortgeschrieben.
	 */
	private function update_existing( array $posts, array &$report ): void {
		foreach ( $posts as $post ) {
			$existing = post_type_exists( $post['type'] ) ? get_page_by_path( $post['slug'], OBJECT, $post['type'] ) : null;
			if ( ! $existing instanceof \WP_Post || '1' !== (string) get_post_meta( $existing->ID, self::META, true ) ) {
				continue;
			}
			if ( array() !== $post['related'] ) {
				update_post_meta( $existing->ID, Links::META, $post['related'] );
			}
			// Kernsatz nur in leere Felder, ein von Hand gepflegter bleibt.
			if ( '' !== $post['kernsatz'] && '' === (string) get_post_meta( $existing->ID, Kernsatz::META, true ) ) {
				update_post_meta( $existing->ID, Kernsatz::META, $post['kernsatz'] );
			}
			// SEO-Titel ebenso nur in leere Felder (auch bei von Hand bearbeitetem Text).
			self::seo_title( $existing->ID, $post['seo_title'] );
			$next   = self::fingerprint( $post['content'] );
			$action = self::refresh_action( self::fingerprint( $existing->post_content ), (string) get_post_meta( $existing->ID, self::HASH, true ), $post['previous'], $next );
			if ( 'update' === $action ) {
				$result = wp_update_post(
					array(
						'ID'           => $existing->ID,
						'post_title'   => $post['title'],
						'post_excerpt' => $post['excerpt'],
						'post_content' => $post['content'],
					),
					true
				);
				if ( is_wp_error( $result ) ) {
					$action = 'skip';
				} else {
					update_post_meta( $existing->ID, self::HASH, $next );
				}
			}
			if ( 'update' === $action ) {
				++$report['update'];
			} elseif ( 'current' === $action ) {
				++$report['current'];
			} else {
				++$report['skip'];
				$report['skipped'][] = $existing->post_title;
			}
		}
	}

	/**
	 * In veröffentlichten Welten fehlende Startbeiträge anlegen.
	 *
	 * @param int $limit Höchstzahl neuer Beiträge.
	 * @return int Anzahl neu angelegter Beiträge.
	 */
	private function create_missing( int $limit ): int {
		$new = 0;
		foreach ( self::worlds( $this->read() ) as $slug ) {
			$world = get_page_by_path( $slug, OBJECT, 'bid_world' );
			if ( $world instanceof \WP_Post && 'publish' === $world->post_status && $new < $limit ) {
				$new += $this->create( $slug, $limit - $new );
			}
		}
		return $new;
	}
}
