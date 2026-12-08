<?php
/**
 * Rechtstexte-Generator: Prompt ohne persönliche Daten kopieren, JSON aus der KI einsetzen.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Legal;

use BrauchIchDoch\Core\Content\InternalNotes;

use BrauchIchDoch\Core\Plugin;
use BrauchIchDoch\Core\Privacy\Consent;

/**
 * Seite „BrauchIchDoch → Rechtstexte“.
 *
 * 1. Der Inhaber kopiert einen fertigen Prompt. Er beschreibt, was die Website technisch tut
 *    (Fakten aus den Plugins über den Filter `bid_legal_facts`) und enthält die aktuellen Texte
 *    von Impressum und Datenschutz. Persönliche Angaben aus „BrauchIchDoch → Impressum“ werden
 *    vorher durch Kurzcodes ersetzt; übrige E-Mail-Adressen und Telefonnummern durch Platzhalter.
 * 2. Die KI antwortet mit JSON `{"impressum": "…", "datenschutz": "…"}`.
 * 3. Der Inhaber fügt das JSON ein. Die Seiten werden ersetzt (alte Fassung in den Revisionen),
 *    der Veröffentlichungsstatus bleibt. Fehlen die Kurzcodes für die Pflichtangaben, wird nichts gespeichert.
 *
 * Es wird nichts automatisch an eine KI geschickt; das macht der Inhaber selbst.
 */
final class Generator {

	public const PAGE      = 'bid-rechtstexte';
	public const ACTION    = 'bid_legal_import';
	public const RESULT    = 'bid_legal_import_result_';
	public const MAX_BYTES = 300000;

	/**
	 * Seiten, die der Generator kennt.
	 */
	public const SLUGS = array( 'impressum', 'datenschutz' );

	/**
	 * Kurzcodes, die im Impressum stehen müssen.
	 */
	public const IMPRINT_REQUIRED = array( '[bid_kontakt feld="name"', '[bid_kontakt feld="email"' );

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ), 21 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_import' ) );
	}

	/**
	 * Menüpunkt unter „Impressum“.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			Plugin::ADMIN_SLUG,
			__( 'Rechtstexte-Generator', 'bid-core' ),
			__( 'Rechtstexte', 'bid-core' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render_page' ),
			2
		);
	}

	/**
	 * Fakten über die Website für den Prompt (ohne persönliche Daten).
	 *
	 * @return list<string>
	 */
	public static function facts(): array {
		$data = Contact::data();

		$facts = array(
			/* translators: 1: Name der Website, 2: Adresse. */
			sprintf( __( 'Website „%1$s“ (%2$s), deutschsprachig, Markt Deutschland. Shopping- und Durchblick-Magazin: zeigt Produkte und erklärt sie, verkauft nichts selbst, kein Shop, keine Kasse, keine Besucherkonten.', 'bid-core' ), (string) get_bloginfo( 'name' ), (string) home_url( '/' ) ),
			__( 'Betreiber: Einzelperson oder Firma laut Impressum-Maske. Persönliche Angaben stehen nie im Text, sondern als Kurzcode [bid_kontakt feld="…"].', 'bid-core' ),
			__( 'Kein Kontaktformular. Kontakt per E-Mail.', 'bid-core' ) . ' ' . ( '' !== $data['telefon'] ? __( 'Eine Telefonnummer ist hinterlegt.', 'bid-core' ) : __( 'Keine Telefonnummer hinterlegt.', 'bid-core' ) ),
			'' !== $data['ustid'] ? __( 'Umsatzsteuer-ID ist hinterlegt.', 'bid-core' ) : __( 'Keine Umsatzsteuer-ID hinterlegt.', 'bid-core' ),
			'' !== $data['mstv_name'] ? __( 'Für § 18 Abs. 2 MStV ist eine eigene verantwortliche Person hinterlegt.', 'bid-core' ) : __( 'Verantwortlich nach § 18 Abs. 2 MStV ist der Betreiber selbst.', 'bid-core' ),
			__( 'Links zu anderen Websites geben nur die eigene Domain als verweisende Seite weiter (Referrer-Policy strict-origin-when-cross-origin).', 'bid-core' ),
			__( 'Keine Webfonts: Die Seite nutzt nur die Schriften, die auf dem Gerät schon vorhanden sind (z. B. San Francisco auf Apple-Geräten, Roboto auf Android). Es werden keine Schriftdateien geladen, weder von Google Fonts noch vom eigenen Server. Keine Analysedienste von Drittanbietern, keine Werbenetzwerke.', 'bid-core' ),
			__( 'Keine Kommentarfunktion, keine Avatare (kein Gravatar), keine WordPress-Emojis (keine Emoji-Grafiken von s.w.org, Emojis zeigt das Gerät selbst), kein oEmbed-Anbieter (keine Einbett-Links, kein Skript wp-embed). Ressourcen-Hinweise (dns-prefetch, preconnect) zu fremden Servern werden entfernt. Autor aller Inhalte ist öffentlich „Brauch ich doch! Redaktion“, keine Personenprofile.', 'bid-core' ),
			__( 'Betreiber ist eine Privatperson als Kleinunternehmer (§ 19 UStG), Sitz in Hessen. Zuständige Aufsicht: Der Hessische Beauftragte für Datenschutz und Informationsfreiheit, Postfach 31 63, 65021 Wiesbaden. Kein Datenschutzbeauftragter benannt. Keine automatisierten Entscheidungen oder Profiling.', 'bid-core' ),
			__( 'Hosting und E-Mail-Postfach: Hostinger International Ltd., 61 Lordou Vironos Street, 6023 Larnaka, Zypern. Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO ist abgeschlossen.', 'bid-core' ),
			__( 'Server-Protokolle (IP-Adresse, Zeit, Adresse, Browser) hält Hostinger nach eigener Angabe bis zu 7 Tage.', 'bid-core' ),
			__( 'E-Mails werden gelöscht, sobald die Anfrage erledigt ist, spätestens 12 Monate nach der letzten Nachricht; länger nur bei gesetzlicher Aufbewahrungspflicht und nur so lange wie vorgeschrieben.', 'bid-core' ),
			__( 'Partnerprogramm: Amazon (Amazon Europe Core S.à r.l., 38 avenue John F. Kennedy, L-1855 Luxemburg).', 'bid-core' ),
		);

		$categories = Consent::categories();
		if ( array() === $categories ) {
			$facts[] = __( 'Derzeit keine Funktion, die eine Einwilligung braucht; der Einwilligungsbanner erscheint dann nicht.', 'bid-core' );
		}
		foreach ( $categories as $key => $category ) {
			/* translators: 1: Schlüssel, 2: Bezeichnung, 3: Beschreibung. */
			$facts[] = sprintf( __( 'Einwilligungsstufe „%2$s“ (%1$s): %3$s', 'bid-core' ), $key, $category['label'], $category['text'] );
		}
		if ( ! defined( 'BID_KI_BILDER' ) || false !== constant( 'BID_KI_BILDER' ) ) {
			$facts[] = __( 'Einige Bilder (Produktwelten, Hauptkategorien) werden mit einem KI-Bilddienst (OpenAI) erstellt und als „KI“ gekennzeichnet. Dabei werden keine Daten von Besuchern übertragen.', 'bid-core' );
		}

		/**
		 * Fakten für den Rechtstexte-Prompt. Nie persönliche Daten, Zugangsdaten oder Amazon-Produktdaten.
		 *
		 * @param list<string> $facts Fakten als ganze Sätze.
		 */
		$facts = apply_filters( 'bid_legal_facts', $facts );
		return array_values( array_filter( array_map( static fn( $fact ): string => trim( wp_strip_all_tags( (string) $fact ) ), (array) $facts ) ) );
	}

	/**
	 * Entfernt persönliche Angaben aus einem Text: gespeicherte Werte werden zu Kurzcodes,
	 * übrige E-Mail-Adressen und Telefonnummern zu Platzhaltern.
	 *
	 * @param string                $text Text.
	 * @param array<string, string> $data Gespeicherte Angaben.
	 */
	public static function scrub( string $text, array $data ): string {
		$text = self::to_shortcodes( $text, $data );
		$text = (string) preg_replace( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[E-MAIL ENTFERNT]', $text );
		return (string) preg_replace( '/(?<![\w.])(?:\+|00|0)\d[\d \/()\-]{5,}\d/', '[TELEFON ENTFERNT]', $text );
	}

	/**
	 * Ersetzt gespeicherte persönliche Werte durch die passenden Kurzcodes.
	 *
	 * @param string                $text Text.
	 * @param array<string, string> $data Gespeicherte Angaben.
	 */
	public static function to_shortcodes( string $text, array $data ): string {
		$map = array(
			'email'     => '[bid_kontakt feld="email"]',
			'telefon'   => '[bid_kontakt feld="telefon"]',
			'ustid'     => '[bid_kontakt feld="ustid"]',
			'mstv_name' => '[bid_kontakt feld="mstv"]',
			'name'      => '[bid_kontakt feld="name"]',
			'strasse'   => '[bid_kontakt feld="strasse"]',
			'ort'       => '[bid_kontakt feld="ort"]',
		);
		// Längere Werte zuerst, damit ein kurzer Wert keinen längeren zerstückelt.
		uksort( $map, static fn( string $a, string $b ): int => mb_strlen( $data[ $b ] ?? '' ) <=> mb_strlen( $data[ $a ] ?? '' ) );
		foreach ( $map as $key => $code ) {
			$value = trim( (string) ( $data[ $key ] ?? '' ) );
			if ( mb_strlen( $value ) < 3 ) {
				continue;
			}
			$text = str_ireplace( array( $value, esc_html( $value ) ), $code, $text );
		}
		return $text;
	}

	/**
	 * Aktueller Inhalt einer Seite (Rohtext mit Kurzcodes).
	 *
	 * @param string $slug Slug.
	 */
	private static function current( string $slug ): string {
		$page = get_page_by_path( $slug, OBJECT, 'page' );
		return $page instanceof \WP_Post ? (string) $page->post_content : '';
	}

	/**
	 * Der fertige Prompt.
	 *
	 * @param array<int, string>    $facts Fakten.
	 * @param array<string, string> $pages Aktuelle Inhalte je Slug.
	 * @param array<string, string> $data  Gespeicherte Angaben (nur zum Entfernen).
	 */
	public static function prompt( array $facts, array $pages, array $data ): string {
		$lines   = array();
		$lines[] = 'Du bist Fachautor für deutsche Rechtstexte von Websites (DDG, MStV, DSGVO, TDDDG). Überarbeite Impressum und Datenschutzerklärung der unten beschriebenen Website. Das ist keine Rechtsberatung; der Betreiber lässt das Ergebnis prüfen.';
		$lines[] = '';
		$lines[] = 'REGELN';
		$lines[] = '1. Persönliche Angaben des Betreibers kennst du nicht und schreibst du nie aus. Setze stattdessen genau diese Kurzcodes ein: [bid_kontakt feld="name"], [bid_kontakt feld="anschrift"] (Straße, PLZ/Ort, Land untereinander), [bid_kontakt feld="anschrift" form="zeile"] (in einer Zeile), [bid_kontakt feld="email"], [bid_kontakt feld="telefon" vor="Telefon: "] (erscheint nur, wenn hinterlegt), [bid_kontakt feld="ustid"] (erscheint nur, wenn hinterlegt, mit Satz „Umsatzsteuer-Identifikationsnummer nach § 27a UStG“), [bid_kontakt feld="mstv"] (Verantwortliche Person nach § 18 Abs. 2 MStV mit Anschrift).';
		$lines[] = '2. Das Impressum muss mindestens [bid_kontakt feld="name"], [bid_kontakt feld="anschrift"] und [bid_kontakt feld="email"] enthalten. Kein Kontaktformular, kein Kurzcode [bid_kontaktformular].';
		$lines[] = '3. Die Datenschutzerklärung nennt den Verantwortlichen mit [bid_kontakt feld="name"], [bid_kontakt feld="anschrift" form="zeile"] und [bid_kontakt feld="email"]. Die Kurzcodes [bid_einwilligung] und [bid_bilder_einwilligung] am Ende bleiben erhalten, falls sie im bisherigen Text stehen.';
		$lines[] = '4. Beschreibe nur, was in den Fakten oder im bisherigen Text steht. Nichts erfinden: keine Dienste, Cookies, Speicherdauern oder Firmenanschriften, die nicht belegt sind. Was fehlt oder unklar ist, schreibst du nie in den Seitentext, sondern nur in die Liste „offen“. Der Seitentext enthält keine Notizen, Hinweise an den Betreiber oder eckigen Klammern außer den Kurzcodes.';
		$lines[] = '5. Ansprache der Besucher mit „du“, klar und freundlich, ohne Übertreibung. Keine Superlative, kein Fachchinesisch ohne Erklärung.';
		$lines[] = '6. Amazon-Hinweis wörtlich übernehmen, falls er vorkommt: „Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.“';
		$lines[] = '7. Format: WordPress-Blockmarkup (<!-- wp:heading --> <h2 class="wp-block-heading">…</h2> <!-- /wp:heading -->, <!-- wp:paragraph --> <p>…</p> <!-- /wp:paragraph -->, <!-- wp:list --> <ul class="wp-block-list"><!-- wp:list-item --><li>…</li><!-- /wp:list-item --></ul> <!-- /wp:list -->). Keine Skripte, keine Bilder, keine Inline-Styles. Die Seitenüberschrift (Titel) nicht wiederholen.';
		$lines[] = '';
		$lines[] = 'ANTWORT';
		$lines[] = 'Antworte nur mit einem JSON-Objekt, ohne Erklärung davor oder danach: {"impressum": "<Blockmarkup>", "datenschutz": "<Blockmarkup>", "offen": ["kurze Liste offener Punkte"]}. Zeilenumbrüche im JSON als \n, Anführungszeichen im HTML als \".';
		$lines[] = '';
		$lines[] = 'FAKTEN ZUR WEBSITE';
		foreach ( $facts as $fact ) {
			$lines[] = '- ' . self::scrub( $fact, $data );
		}
		foreach ( $pages as $slug => $content ) {
			$lines[] = '';
			$lines[] = 'BISHERIGER TEXT: ' . strtoupper( $slug );
			$lines[] = '' !== trim( $content ) ? self::scrub( $content, $data ) : '(noch leer)';
		}
		return implode( "\n", $lines );
	}

	/**
	 * Liest das JSON aus der KI-Antwort (auch mit ```json-Zaun oder Text drumherum).
	 *
	 * @param string $raw Eingefügter Text.
	 * @return array{pages: array<string, string>, open: list<string>, error: string}
	 */
	public static function parse( string $raw ): array {
		$empty = array(
			'pages' => array(),
			'open'  => array(),
			'error' => '',
		);

		$raw = trim( $raw );
		if ( '' === $raw ) {
			$empty['error'] = __( 'Kein Text eingefügt.', 'bid-core' );
			return $empty;
		}
		if ( strlen( $raw ) > self::MAX_BYTES ) {
			$empty['error'] = __( 'Der Text ist zu lang.', 'bid-core' );
			return $empty;
		}
		$start = strpos( $raw, '{' );
		$end   = strrpos( $raw, '}' );
		$json  = false !== $start && false !== $end && $end > $start ? substr( $raw, $start, $end - $start + 1 ) : $raw;
		$data  = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			$empty['error'] = __( 'Das ist kein gültiges JSON. Bitte die ganze Antwort der KI einfügen.', 'bid-core' );
			return $empty;
		}
		foreach ( self::SLUGS as $slug ) {
			if ( isset( $data[ $slug ] ) && is_string( $data[ $slug ] ) && '' !== trim( $data[ $slug ] ) ) {
				$empty['pages'][ $slug ] = trim( $data[ $slug ] );
			}
		}
		if ( array() === $empty['pages'] ) {
			$empty['error'] = __( 'Im JSON fehlen „impressum“ und „datenschutz“.', 'bid-core' );
			return $empty;
		}
		foreach ( (array) ( $data['offen'] ?? array() ) as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$empty['open'][] = trim( wp_strip_all_tags( (string) $item ) );
			}
		}
		return $empty;
	}

	/**
	 * Bereitet einen Seitentext zum Speichern vor und prüft die Pflicht-Kurzcodes.
	 *
	 * @param string                $slug    impressum|datenschutz.
	 * @param string                $content Text aus der KI.
	 * @param array<string, string> $data    Gespeicherte Angaben.
	 * @return array{content: string, error: string}
	 */
	public static function prepare( string $slug, string $content, array $data ): array {
		$content = self::to_shortcodes( str_replace( "\r\n", "\n", $content ), $data );
		$content = trim( Contact::strip_contact_form( $content ) );
		$missing = array();
		if ( 'impressum' === $slug ) {
			foreach ( self::IMPRINT_REQUIRED as $code ) {
				if ( ! str_contains( $content, $code ) ) {
					$missing[] = $code . ']';
				}
			}
			if ( ! str_contains( $content, '[bid_kontakt feld="anschrift"' ) && ! ( str_contains( $content, '[bid_kontakt feld="strasse"' ) && str_contains( $content, '[bid_kontakt feld="ort"' ) ) ) {
				$missing[] = '[bid_kontakt feld="anschrift"]';
			}
		} elseif ( ! Contact::page_uses_shortcode( $content ) ) {
			$missing[] = '[bid_kontakt feld="name"]';
		}
		if ( array() !== $missing ) {
			return array(
				'content' => '',
				/* translators: 1: Seite, 2: fehlende Kurzcodes. */
				'error'   => sprintf( __( '%1$s nicht gespeichert: Es fehlen %2$s. Bitte die KI bitten, die Regeln aus dem Prompt einzuhalten.', 'bid-core' ), ucfirst( $slug ), implode( ', ', $missing ) ),
			);
		}
		return array(
			'content' => $content,
			'error'   => '',
		);
	}

	/**
	 * JSON verarbeiten und Seiten speichern.
	 */
	public static function handle_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$raw    = isset( $_POST['bid_legal_json'] ) ? (string) wp_unslash( $_POST['bid_legal_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, wird unten geprüft und per wp_kses_post bereinigt.
		$parsed = self::parse( $raw );
		$result = array(
			'saved'  => array(),
			'errors' => '' !== $parsed['error'] ? array( $parsed['error'] ) : array(),
			'open'   => $parsed['open'],
		);

		$data = Contact::data();
		foreach ( $parsed['pages'] as $slug => $content ) {
			// Arbeitsnotizen der KI ([OFFEN: …]) gehören in die Liste offener Punkte, nie in den Seitentext.
			$extracted      = InternalNotes::extract( wp_kses_post( $content ) );
			$result['open'] = array_merge( (array) $result['open'], $extracted['notes'] );
			$prepared       = self::prepare( $slug, $extracted['content'], $data );
			if ( '' !== $prepared['error'] ) {
				$result['errors'][] = $prepared['error'];
				continue;
			}
			$page = get_page_by_path( $slug, OBJECT, 'page' );
			if ( $page instanceof \WP_Post ) {
				$id = wp_update_post(
					array(
						'ID'           => $page->ID,
						'post_content' => wp_slash( $prepared['content'] ),
					),
					true
				);
			} else {
				$id = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'draft',
						'post_name'    => $slug,
						'post_title'   => 'impressum' === $slug ? __( 'Impressum', 'bid-core' ) : __( 'Datenschutz', 'bid-core' ),
						'post_content' => wp_slash( $prepared['content'] ),
					),
					true
				);
			}
			if ( is_wp_error( $id ) ) {
				$result['errors'][] = $id->get_error_message();
			} else {
				$result['saved'][] = $slug;
			}
		}
		set_transient( self::RESULT . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Admin-Seite.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$data  = Contact::data();
		$pages = array();
		foreach ( self::SLUGS as $slug ) {
			$pages[ $slug ] = self::current( $slug );
		}
		$prompt = self::prompt( self::facts(), $pages, $data );

		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		self::render_result();
		echo '<p style="max-width:900px">' . esc_html__( 'So entstehen Impressum und Datenschutzerklärung mit einer KI deiner Wahl, ohne dass deine persönlichen Angaben übertragen werden. Name, Anschrift, E-Mail und Telefon stehen im Prompt nur als Kurzcodes. Die echten Werte kommen beim Anzeigen aus „BrauchIchDoch → Impressum“. Ersetzt keine Rechtsprüfung.', 'bid-core' ) . '</p>';
		if ( array() !== Contact::missing( $data ) ) {
			printf(
				'<div class="notice notice-warning inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Tipp: Trag zuerst deine Angaben in der Impressum-Maske ein. Dann kann der Generator sie sicher aus dem Prompt herausfiltern, falls sie irgendwo im bisherigen Text stehen.', 'bid-core' ),
				esc_url( admin_url( 'admin.php?page=' . Contact::PAGE ) ),
				esc_html__( 'Zur Impressum-Maske', 'bid-core' )
			);
		}

		echo '<h2>' . esc_html__( '1. Prompt kopieren', 'bid-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Den Prompt in ChatGPT, Claude oder eine andere KI einfügen. Er enthält die Fakten zur Website und die bisherigen Texte, aber keine persönlichen Angaben.', 'bid-core' ) . '</p>';
		echo '<textarea id="bid-legal-prompt" class="large-text code" rows="16" readonly>' . esc_textarea( $prompt ) . '</textarea>';
		$copy = 'var t=document.getElementById("bid-legal-prompt");t.select();if(navigator.clipboard){navigator.clipboard.writeText(t.value);}else{document.execCommand("copy");}this.textContent=' . wp_json_encode( __( 'Kopiert', 'bid-core' ) ) . ';';
		echo '<p><button type="button" class="button button-secondary" onclick="' . esc_attr( $copy ) . '">' . esc_html__( 'Prompt kopieren', 'bid-core' ) . '</button></p>';

		echo '<h2>' . esc_html__( '2. Antwort der KI einfügen', 'bid-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Die ganze Antwort (das JSON) hier einfügen. Impressum und Datenschutz werden ersetzt, ihr Status (Entwurf oder veröffentlicht) bleibt. Die alte Fassung liegt in den Revisionen der Seite. Stehen deine echten Angaben doch im JSON, werden sie automatisch durch die Kurzcodes ersetzt. Ein Kontaktformular wird herausgenommen.', 'bid-core' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<textarea name="bid_legal_json" class="large-text code" rows="12" placeholder="{&quot;impressum&quot;: &quot;…&quot;, &quot;datenschutz&quot;: &quot;…&quot;}"></textarea>';
		submit_button( __( 'Rechtstexte einsetzen', 'bid-core' ) );
		echo '</form></div>';
	}

	/**
	 * Ergebnis des letzten Einsetzens.
	 */
	private static function render_result(): void {
		$key    = self::RESULT . get_current_user_id();
		$result = get_transient( $key );
		if ( ! is_array( $result ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( (array) ( $result['errors'] ?? array() ) as $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( (string) $error ) . '</p></div>';
		}
		$saved = (array) ( $result['saved'] ?? array() );
		if ( array() !== $saved ) {
			echo '<div class="notice notice-success inline"><p>';
			/* translators: %s: Seiten. */
			echo esc_html( sprintf( __( 'Gespeichert: %s.', 'bid-core' ), implode( ', ', array_map( 'ucfirst', array_map( 'strval', $saved ) ) ) ) );
			foreach ( $saved as $slug ) {
				$page = get_page_by_path( (string) $slug, OBJECT, 'page' );
				if ( $page instanceof \WP_Post ) {
					echo ' <a href="' . esc_url( (string) get_permalink( $page ) ) . '" target="_blank" rel="noopener">' . esc_html( ucfirst( (string) $slug ) ) . ' ' . esc_html__( 'ansehen', 'bid-core' ) . '</a>';
				}
			}
			echo '</p></div>';
		}
		$open = (array) ( $result['open'] ?? array() );
		if ( array() !== $open ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Offene Punkte laut KI:', 'bid-core' ) . '</strong></p><ul style="list-style:disc;margin-left:2em">';
			foreach ( $open as $item ) {
				echo '<li>' . esc_html( (string) $item ) . '</li>';
			}
			echo '</ul></div>';
		}
	}
}
