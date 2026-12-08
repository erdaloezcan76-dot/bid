<?php
/**
 * Anbieterangaben (Impressum) mit Eingabemaske und geschützter Ausgabe.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Legal;

use BrauchIchDoch\Core\Plugin;

use const BrauchIchDoch\Core\PLUGIN_FILE;
use const BrauchIchDoch\Core\VERSION;

/**
 * Technik aus Tierstartklar übernommen (`TierPortal\Core\Legal\Contact`), ohne Daten und Konfiguration.
 *
 * Die Angaben pflegt der Inhaber unter „BrauchIchDoch → Impressum“. Sie liegen nur in der
 * Datenbank (Option `bid_contact`), nie im Repository, nie in der REST-API.
 *
 * Schutz von Name, E-Mail und Telefon gegen Adresssammler:
 * - Im HTML steht der Wert nur rückwärts; CSS dreht ihn für die Anzeige wieder um.
 *   Bots ohne Browser finden so keine E-Mail-Adresse und keine Telefonnummer.
 * - Markieren und Kopieren ist abgeschaltet (`user-select: none`).
 * - Ein kleines Skript macht daraus einen `mailto:`- bzw. `tel:`-Link mit lesbarem Text
 *   für Screenreader. Ohne Skript bleibt der Wert für Menschen sichtbar.
 *
 * Kurzcode: `[bid_kontakt feld="name|email|telefon|strasse|ort|land|anschrift|ustid|mstv" vor="Telefon: "]`.
 * `vor` erscheint nur, wenn das Feld einen Wert hat. E-Mail-Adressen, die direkt im Text von
 * Seiten und Beiträgen stehen, werden automatisch genauso geschützt.
 */
final class Contact {

	/**
	 * Option mit den Angaben.
	 */
	public const OPTION = 'bid_contact';

	/**
	 * Admin-Seite (zugleich Gruppe der Einstellungen).
	 */
	public const PAGE = 'bid-impressum';

	/**
	 * Name des Kurzcodes.
	 */
	public const SHORTCODE = 'bid_kontakt';

	/**
	 * Geschützte Felder (rückwärts im Quelltext, nicht kopierbar).
	 */
	public const FIELDS = array( 'name', 'email', 'telefon', 'mstv_name' );

	/**
	 * Felder, die als normaler Text erscheinen.
	 */
	public const PLAIN_FIELDS = array( 'strasse', 'ort', 'land', 'ustid', 'mstv_anschrift' );

	/**
	 * Pflichtangaben fürs Impressum (Name, ladungsfähige Anschrift, E-Mail).
	 */
	public const REQUIRED = array( 'name', 'strasse', 'ort', 'email' );

	/**
	 * Aktion „Angaben in Impressum und Datenschutz einsetzen“.
	 */
	public const INSERT_ACTION = 'bid_contact_insert';

	/**
	 * Alter Abschnitt mit Kontaktformular aus dem ersten Impressum-Entwurf.
	 */
	public const OLD_FORM_SECTION = '<!-- wp:heading -->' . "\n" . '<h2 class="wp-block-heading">Schnell erreichbar</h2>' . "\n" . '<!-- /wp:heading -->' . "\n\n" . '<!-- wp:paragraph -->' . "\n" . '<p>Neben der E-Mail-Adresse oben erreichst du uns auch über dieses Formular. Die Nachricht landet direkt in unserem Postfach.</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:shortcode -->' . "\n" . '[bid_kontaktformular]' . "\n" . '<!-- /wp:shortcode -->' . "\n\n";

	/**
	 * Alter Wortlaut zum Kontaktformular in der Datenschutzerklärung und sein Ersatz.
	 */
	public const PRIVACY_FORM_TEXT = array(
		'<h2 class="wp-block-heading">7. Kontaktformular und E-Mail</h2>' => '<h2 class="wp-block-heading">7. Kontakt per E-Mail</h2>',
		'<p>Schreibst du uns über das Kontaktformular oder per E-Mail, verarbeiten wir deine Angaben (Name, wenn angegeben, E-Mail-Adresse, Betreff, Nachricht), um deine Anfrage zu beantworten. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO, bei Anfragen zu einem Vertrag lit. b. Die Nachricht geht per E-Mail an unser Postfach und wird in der Datenbank der Website nicht gespeichert. Gegen Missbrauch merkt sich die Website für eine Stunde nur eine gekürzte Prüfsumme (Hash) deiner IP-Adresse, nicht die Adresse selbst, um mehr als drei Nachrichten pro Stunde zu bremsen. ' => '<p>Schreibst du uns eine E-Mail (oder rufst du an, falls im Impressum eine Telefonnummer steht), verarbeiten wir deine Angaben (E-Mail-Adresse, Name, wenn angegeben, und den Inhalt deiner Nachricht), um deine Anfrage zu beantworten. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO, bei Anfragen zu einem Vertrag lit. b. Die Website selbst speichert dabei nichts. ',
	);

	/**
	 * Platzhalter der ersten Datenschutz-Fassung und die Angaben des Inhabers (06.12.2026).
	 * Der Knopf „Angaben einsetzen“ tauscht sie auch in Entwürfen, die schon bearbeitet wurden.
	 */
	// phpcs:disable WordPress.Arrays.MultipleStatementAlignment -- Lange Textschlüssel, Ausrichtung unlesbar.
	public const PRIVACY_FACTS = array(
		'<!-- wp:paragraph -->' . "\n" . '<p>[PLATZHALTER: Entwurf. Vor der Veröffentlichung rechtlich prüfen lassen und alle Platzhalter füllen.]</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n" => '',
		'Hostinger [PLATZHALTER: Firmenname und Anschrift laut Vertrag]. Mit dem Anbieter besteht ein Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO [PLATZHALTER: Abschluss bestätigen].' => self::PRIVACY_HOSTING,
		' [PLATZHALTER: Speicherdauer der Protokolle und ob volle Adressen mit Parametern gespeichert werden, beim Hoster klären.]' => ' ' . self::PRIVACY_LOGS,
		'zum Beispiel zu Amazon oder über Awin.' => 'zum Beispiel zu Amazon.',
		'ihre Datenschutzerklärungen gelten. Wir erhalten' => 'ihre Datenschutzerklärungen gelten. Für Amazon ist das die Amazon Europe Core S.à r.l., 38 avenue John F. Kennedy, L-1855 Luxemburg. Wir erhalten',
		' [PLATZHALTER: E-Mail-Anbieter und wie lange Nachrichten im Postfach bleiben.]' => ' ' . self::PRIVACY_MAIL,
		'der für uns zuständigen [PLATZHALTER: zuständige Aufsichtsbehörde]. Für alle Anliegen genügt eine Nachricht an die Adresse aus Abschnitt 1.' => 'der für uns zuständigen Behörde: Der Hessische Beauftragte für Datenschutz und Informationsfreiheit, Postfach 31 63, 65021 Wiesbaden. Für alle Anliegen genügt eine Nachricht an die Adresse aus Abschnitt 1. Automatisierte Entscheidungen im Einzelfall oder Profiling (Art. 22 DSGVO) gibt es hier nicht.',
		'Stand: [PLATZHALTER: Datum der Veröffentlichung]' => 'Stand: Dezember 2026',
	);
	// phpcs:enable WordPress.Arrays.MultipleStatementAlignment

	/**
	 * Abschnitt 4 der Datenschutz-Vorlage: alte Klickzählung und neue eigene Statistik (ADR-0015, 06.12.2026).
	 * Der Knopf „Angaben einsetzen“ tauscht ihn auch in schon veröffentlichten Seiten, solange der alte Wortlaut dort steht.
	 */
	// phpcs:disable WordPress.Arrays.MultipleStatementAlignment -- Lange Textschlüssel.
	public const PRIVACY_STATS = array(
		"<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">4. Klickzählung nach Einwilligung</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Erlaubst du im Banner „Statistik“, zählen wir Klicks auf Partnerlinks. Gespeichert werden nur Tag, Seite, Partner und Anzahl. Die Zählung selbst speichert keine IP-Adresse, setzt kein Cookie und liest keine Gerätedaten aus. Der Aufruf, der den Klick meldet, landet aber wie jeder andere im Server-Protokoll (siehe Abschnitt 2). Zweck ist zu erkennen, welche Inhalte und Partner für Besucher nützlich sind. Rechtsgrundlage ist deine Einwilligung (Art. 6 Abs. 1 lit. a DSGVO, § 25 Abs. 1 TDDDG). Die Zahlen werden nach 400 Tagen gelöscht. Ohne Einwilligung wird nichts gezählt. Du kannst die Einwilligung jederzeit für die Zukunft widerrufen, unten auf dieser Seite oder über „Cookie-Einstellungen“ am Seitenende.</p>\n<!-- /wp:paragraph -->\n\n" => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">4. Eigene Statistik nach Einwilligung</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Erlaubst du im Banner „Statistik“, zählt unsere Website selbst mit, wie die Seite genutzt wird. Einen fremden Analysedienst gibt es nicht. Dein Browser schickt beim Aufruf einer Seite und beim Klicken kurze Meldungen an unseren Server. Gespeichert werden nur Tagessummen, zum Beispiel „Startseite, 5. Dezember, über eine Suchmaschine, Handy: 12 Aufrufe“. Erfasst wird:</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item --><li>welche Seite aufgerufen wurde,</li><!-- /wp:list-item --><!-- wp:list-item --><li>woher der Aufruf kam: nur die Art (direkt, Suchmaschine, KI-Assistent, soziales Netzwerk, andere Website, Kampagne) und der Name der Suchmaschine oder die Domain der vorherigen Website, nie die vollständige Adresse und nie dein Suchbegriff; bei Links mit Kampagnen-Kennzeichnung (utm-Parameter) deren Quelle und Name,</li><!-- /wp:list-item --><!-- wp:list-item --><li>eine grobe Geräteklasse aus der Fensterbreite (Handy, Tablet, Computer) und eine grobe Stufe der Bildschirmbreite (fünf Stufen),</li><!-- /wp:list-item --><!-- wp:list-item --><li>welche Bereiche und Einträge (Beiträge, Produktkarten) mindestens zur Hälfte zu sehen waren und welche davon angeklickt wurden,</li><!-- /wp:list-item --><!-- wp:list-item --><li>Klicks auf Partnerlinks je Tag, Seite und Partner.</li><!-- /wp:list-item --></ul>\n<!-- /wp:list -->\n\n<!-- wp:paragraph -->\n<p>Nicht gespeichert werden IP-Adresse, Uhrzeit, Browser- oder Gerätekennung, Cookies oder Einträge im Speicher deines Browsers. Mehrere Aufrufe werden nicht miteinander verbunden. Wir können also weder erkennen, wer etwas aufgerufen hat, noch ob zwei Aufrufe von derselben Person stammen. Die Meldungen landen wie jeder Aufruf im Server-Protokoll des Hosters (siehe Abschnitt 2). Eine Verknüpfung mit der Statistik findet nicht statt.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Zweck ist zu erkennen, welche Inhalte und Bereiche nützlich sind, woher Besucher kommen und auf welchen Geräten die Seite gut funktionieren muss. Außerdem ordnen sich manche Listen, etwa auf der Startseite oder in Produktregalen, automatisch danach, was häufiger angeklickt wird. Das gilt für alle Besucher gleich und nicht persönlich für dich, ein Profil entsteht nicht. Rechtsgrundlage ist deine Einwilligung (Art. 6 Abs. 1 lit. a DSGVO, § 25 Abs. 1 TDDDG). Die Tageswerte werden nach 400 Tagen gelöscht. Ohne Einwilligung wird nichts gesendet und nichts gezählt. Du kannst die Einwilligung jederzeit für die Zukunft widerrufen, unten auf dieser Seite oder über „Cookie-Einstellungen“ am Seitenende.</p>\n<!-- /wp:paragraph -->\n\n",
	);
	// phpcs:enable WordPress.Arrays.MultipleStatementAlignment

	/**
	 * Abschnitt 8 der Datenschutz-Vorlage: Emoji und oEmbed sind abgeschaltet (Nachtrag ADR-0016, 08.12.2026).
	 * Wird einmalig automatisch und mit dem Knopf „Angaben einsetzen“ getauscht, solange der alte Wortlaut dort steht.
	 */
	public const PRIVACY_EXTRAS = array(
		'<li>Keine Kommentarfunktion und keine Profilbilder (kein Gravatar). ' => '<li>Keine Kommentarfunktion, keine Profilbilder (kein Gravatar) und keine Emoji-Grafiken von WordPress-Servern: Emojis zeigt dein Gerät selbst an. Unsere Seiten bieten auch keine Einbett-Funktion (oEmbed) für andere Websites an. ',
	);

	/**
	 * Merker der einmaligen Anpassung der veröffentlichten Datenschutzerklärung.
	 */
	public const PRIVACY_TEXT_OPTION = 'bid_privacy_text_version';

	/**
	 * Stand der Anpassung. Hochzählen, wenn neue Ersetzungen einmalig laufen sollen.
	 */
	public const PRIVACY_TEXT_VERSION = 1;

	/**
	 * Hosting-Angabe in der Datenschutzerklärung.
	 */
	public const PRIVACY_HOSTING = 'Hostinger (Hostinger International Ltd., 61 Lordou Vironos Street, 6023 Larnaka, Zypern). Mit dem Anbieter besteht ein Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO.';

	/**
	 * Speicherdauer der Server-Protokolle.
	 */
	public const PRIVACY_LOGS = 'Hostinger bewahrt diese Protokolle nach eigener Angabe bis zu 7 Tage auf, danach werden sie gelöscht.';

	/**
	 * E-Mail-Postfach und Höchstdauer.
	 */
	public const PRIVACY_MAIL = 'Das Postfach liegt ebenfalls bei Hostinger (siehe Abschnitt 2, gleicher Vertrag zur Auftragsverarbeitung). Wir löschen deine Nachricht, sobald die Sache erledigt ist, spätestens 12 Monate nach der letzten Nachricht dazu. Länger bleibt eine Nachricht nur, wenn ein Gesetz das verlangt, etwa bei geschäftlichen Schreiben aus steuerlichen Gründen, und dann nur so lange wie vorgeschrieben.';

	/**
	 * Alte Platzhalter aus den ersten Seitenentwürfen, die der Knopf ersetzt.
	 */
	public const OLD_PLACEHOLDERS = array(
		'impressum'   => array(
			'anbieter' => '<!-- wp:paragraph -->' . "\n" . '<p>[PLATZHALTER: Angaben nach § 5 DDG ergänzt der Inhaber: Name, ladungsfähige Anschrift, E-Mail-Adresse. Rechtliche Prüfung vor Veröffentlichung.]</p>' . "\n" . '<!-- /wp:paragraph -->',
			'mstv'     => '<!-- wp:paragraph -->' . "\n" . '<p>[PLATZHALTER: Falls vorhanden: Umsatzsteuer-ID, Verantwortlicher für journalistisch-redaktionelle Inhalte nach § 18 Abs. 2 MStV.]</p>' . "\n" . '<!-- /wp:paragraph -->',
		),
		'datenschutz' => array(
			'anbieter' => '<p>[PLATZHALTER: Name, ladungsfähige Anschrift und E-Mail-Adresse wie im Impressum.]</p>',
		),
	);

	/**
	 * Hängt Kurzcode, Inhaltsfilter und Einstellungen ein.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_filter( 'the_content', array( self::class, 'protect_content' ), 30 );
		add_action( 'admin_init', array( self::class, 'register_settings' ), 20 );
		add_action( 'admin_menu', array( self::class, 'add_menu' ), 20 );
		add_action( 'admin_notices', array( self::class, 'admin_notice' ) );
		add_action( 'admin_post_' . self::INSERT_ACTION, array( self::class, 'handle_insert' ) );
		add_action( 'admin_init', array( self::class, 'maybe_update_privacy' ), 30 );
	}

	/**
	 * Kurzcode und Dateien registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		wp_register_style( 'bid-kontakt', plugins_url( 'assets/kontakt.css', PLUGIN_FILE ), array(), VERSION );
		wp_register_script(
			'bid-kontakt',
			plugins_url( 'assets/kontakt.js', PLUGIN_FILE ),
			array(),
			VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Menüpunkt „Impressum“ direkt unter „Übersicht“.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			Plugin::ADMIN_SLUG,
			__( 'Impressum und Anbieterangaben', 'bid-core' ),
			__( 'Impressum', 'bid-core' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render_page' ),
			1
		);
	}

	/**
	 * Beschriftungen der Felder in der Eingabemaske.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'name'           => __( 'Vor- und Nachname (oder Firma mit Rechtsform)', 'bid-core' ),
			'strasse'        => __( 'Straße und Hausnummer', 'bid-core' ),
			'ort'            => __( 'PLZ und Ort', 'bid-core' ),
			'land'           => __( 'Land (optional)', 'bid-core' ),
			'email'          => __( 'E-Mail-Adresse', 'bid-core' ),
			'telefon'        => __( 'Telefonnummer (empfohlen)', 'bid-core' ),
			'ustid'          => __( 'Umsatzsteuer-ID (optional)', 'bid-core' ),
			'mstv_name'      => __( 'Verantwortlich nach § 18 Abs. 2 MStV (optional, sonst der Name oben)', 'bid-core' ),
			'mstv_anschrift' => __( 'Anschrift der verantwortlichen Person (optional, sonst „Anschrift wie oben“)', 'bid-core' ),
		);
	}

	/**
	 * Kurze Beschriftung eines Felds (für Hinweise).
	 *
	 * @param string $key Schlüssel.
	 */
	public static function label( string $key ): string {
		$short = array(
			'name'    => __( 'Name', 'bid-core' ),
			'strasse' => __( 'Straße und Hausnummer', 'bid-core' ),
			'ort'     => __( 'PLZ und Ort', 'bid-core' ),
			'email'   => __( 'E-Mail-Adresse', 'bid-core' ),
		);
		return $short[ $key ] ?? $key;
	}

	/**
	 * Gespeicherte Angaben.
	 *
	 * @return array<string, string>
	 */
	public static function data(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$data   = array();
		foreach ( array_merge( self::FIELDS, self::PLAIN_FIELDS ) as $key ) {
			$data[ $key ] = isset( $stored[ $key ] ) && is_scalar( $stored[ $key ] ) ? trim( (string) $stored[ $key ] ) : '';
		}
		return $data;
	}

	/**
	 * Fehlende Pflichtangaben.
	 *
	 * @param array<string, string> $data Angaben.
	 * @return list<string> Schlüssel der fehlenden Felder.
	 */
	public static function missing( array $data ): array {
		$missing = array();
		foreach ( self::REQUIRED as $key ) {
			if ( '' === trim( (string) ( $data[ $key ] ?? '' ) ) ) {
				$missing[] = $key;
			}
		}
		return $missing;
	}

	/**
	 * Gespeicherte E-Mail-Adresse fürs Impressum (leer, wenn keine gültige).
	 */
	public static function email(): string {
		$mail = self::data()['email'];
		return '' !== $mail && is_email( $mail ) ? $mail : '';
	}

	/**
	 * Kehrt einen Text zeichengenau um (UTF-8-sicher).
	 *
	 * @param string $text Text.
	 */
	public static function reverse( string $text ): string {
		return implode( '', array_reverse( mb_str_split( $text, 1, 'UTF-8' ) ) );
	}

	/**
	 * Wert für den Quelltext: rückwärts, Klammern getauscht (die Rechts-nach-links-Anzeige spiegelt sie zurück).
	 *
	 * @param string $value Wert.
	 */
	public static function encode( string $value ): string {
		return strtr( self::reverse( $value ), '()[]{}<>', ')(][}{><' );
	}

	/**
	 * Geschützte Ausgabe eines Werts.
	 *
	 * @param string $type  name|email|telefon.
	 * @param string $value Wert.
	 */
	public static function render( string $type, string $value ): string {
		$value = trim( $value );
		if ( '' === $value || ! in_array( $type, array( 'name', 'email', 'telefon' ), true ) ) {
			return '';
		}
		if ( 'email' === $type && ! is_email( $value ) ) {
			return '';
		}
		wp_enqueue_style( 'bid-kontakt' );
		wp_enqueue_script( 'bid-kontakt' );
		return sprintf(
			'<span class="bid-geschuetzt" data-bid-typ="%1$s" translate="no"><span class="bid-geschuetzt__wert" style="unicode-bidi:bidi-override;direction:rtl">%2$s</span></span>',
			esc_attr( $type ),
			esc_html( self::encode( $value ) )
		);
	}

	/**
	 * Kurzcode `[bid_kontakt feld="email"]`.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts  = shortcode_atts(
			array(
				'feld' => 'email',
				'vor'  => '',
				'form' => 'zeilen',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		$field = sanitize_key( (string) $atts['feld'] );
		$field = 'phone' === $field || 'telephone' === $field ? 'telefon' : $field;
		$out   = self::field( $field, self::data(), 'zeile' === $atts['form'] );
		// Beschriftung (`vor="Telefon: "`) nur, wenn das Feld einen Wert hat: keine leeren Zeilen.
		return '' === $out ? '' : esc_html( (string) $atts['vor'] ) . $out;
	}

	/**
	 * HTML für ein Feld.
	 *
	 * @param string                $field  Feld.
	 * @param array<string, string> $data   Angaben.
	 * @param bool                  $inline Anschrift in einer Zeile statt untereinander.
	 */
	public static function field( string $field, array $data, bool $inline = false ): string {
		switch ( $field ) {
			case 'name':
			case 'email':
			case 'telefon':
				return self::render( $field, $data[ $field ] ?? '' );
			case 'strasse':
			case 'ort':
			case 'land':
				return esc_html( $data[ $field ] ?? '' );
			case 'anschrift':
				$lines = array_filter(
					array( $data['strasse'] ?? '', $data['ort'] ?? '', $data['land'] ?? '' ),
					static fn( string $line ): bool => '' !== trim( $line )
				);
				return implode( $inline ? ', ' : '<br />', array_map( 'esc_html', $lines ) );
			case 'ustid':
				if ( '' === ( $data['ustid'] ?? '' ) ) {
					return '';
				}
				/* translators: %s: Umsatzsteuer-Identifikationsnummer. */
				return esc_html( sprintf( __( 'Umsatzsteuer-Identifikationsnummer nach § 27a UStG: %s', 'bid-core' ), $data['ustid'] ) );
			case 'mstv':
				$name = '' !== ( $data['mstv_name'] ?? '' ) ? $data['mstv_name'] : ( $data['name'] ?? '' );
				$html = self::render( 'name', $name );
				if ( '' === $html ) {
					return '';
				}
				$address = '' !== ( $data['mstv_anschrift'] ?? '' ) ? $data['mstv_anschrift'] : __( 'Anschrift wie oben', 'bid-core' );
				return $html . ', ' . esc_html( $address );
		}
		return '';
	}

	/**
	 * Schützt E-Mail-Adressen (auch als `mailto:`-Link) sowie Name und Telefonnummer aus der Impressum-Maske,
	 * wenn sie als Klartext im Inhalt stehen. Bots finden im Quelltext dann nur die umgedrehte Fassung.
	 *
	 * @param string $content Inhalt.
	 */
	public static function protect_content( string $content ): string {
		if ( str_contains( $content, '@' ) ) {
			$content = self::protect_emails( $content );
		}
		return self::protect_values( $content, self::data() );
	}

	/**
	 * Ersetzt gespeicherten Namen und Telefonnummer im Seitentext durch die geschützte Ausgabe.
	 * Attribute, Skripte, Formularfelder und Code bleiben unverändert.
	 *
	 * @param string                $html HTML.
	 * @param array<string, string> $data Gespeicherte Angaben.
	 */
	public static function protect_values( string $html, array $data ): string {
		$values = array();

		$types = array(
			'name'      => 'name',
			'mstv_name' => 'name',
			'telefon'   => 'telefon',
		);
		foreach ( $types as $key => $type ) {
			$value = trim( (string) ( $data[ $key ] ?? '' ) );
			if ( mb_strlen( $value ) >= 3 ) {
				$values[ $value ] = $type;
			}
		}
		if ( array() === $values ) {
			return $html;
		}
		// Längere Werte zuerst, damit ein kurzer Wert keinen längeren zerstückelt.
		uksort( $values, static fn( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );
		$parts = preg_split( '/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $html;
		}
		$skip = 0;
		foreach ( $parts as $index => $part ) {
			if ( str_starts_with( $part, '<' ) ) {
				if ( preg_match( '#^<(script|style|textarea|code|pre)\b#i', $part ) ) {
					++$skip;
				} elseif ( preg_match( '#^</(script|style|textarea|code|pre)>#i', $part ) ) {
					$skip = max( 0, $skip - 1 );
				}
				continue;
			}
			if ( 0 !== $skip || '' === trim( $part ) ) {
				continue;
			}
			foreach ( $values as $value => $type ) {
				foreach ( array_unique( array( $value, esc_html( $value ) ) ) as $needle ) {
					if ( str_contains( $parts[ $index ], $needle ) ) {
						$parts[ $index ] = str_replace( $needle, self::render( $type, $value ), $parts[ $index ] );
					}
				}
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Ersetzt E-Mail-Adressen und `mailto:`-Links durch die geschützte Ausgabe.
	 * Adressen in Attributen (z. B. `value`) und in Skripten, Formularfeldern und Code bleiben unverändert.
	 *
	 * @param string $html HTML.
	 */
	public static function protect_emails( string $html ): string {
		$html  = (string) preg_replace_callback(
			'#<a\b[^>]*href=(["\'])mailto:([^"\'?]+)[^"\']*\1[^>]*>.*?</a>#is',
			static fn( array $m ): string => self::render( 'email', rawurldecode( $m[2] ) ),
			$html
		);
		$parts = preg_split( '/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $html;
		}
		$skip = 0;
		foreach ( $parts as $index => $part ) {
			if ( str_starts_with( $part, '<' ) ) {
				if ( preg_match( '#^<(script|style|textarea|code|pre)\b#i', $part ) ) {
					++$skip;
				} elseif ( preg_match( '#^</(script|style|textarea|code|pre)>#i', $part ) ) {
					$skip = max( 0, $skip - 1 );
				}
				continue;
			}
			if ( 0 === $skip && str_contains( $part, '@' ) ) {
				$parts[ $index ] = (string) preg_replace_callback(
					'/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
					static function ( array $m ): string {
						$protected = self::render( 'email', $m[0] );
						return '' !== $protected ? $protected : $m[0];
					},
					$part
				);
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Einstellungen und Felder der Eingabemaske.
	 */
	public static function register_settings(): void {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
		add_settings_section(
			'bid_contact',
			__( 'Angaben für Impressum und Datenschutzerklärung', 'bid-core' ),
			static function (): void {
				echo '<p>' . esc_html__( 'Diese Angaben erscheinen automatisch im Impressum und in der Datenschutzerklärung. Sie werden nur in der Datenbank dieser Website gespeichert. Name, E-Mail-Adresse und Telefonnummer sind für Besucher lesbar und anklickbar, stehen aber nicht im Klartext im Quelltext und lassen sich nicht markieren oder kopieren. Anschrift und Umsatzsteuer-ID erscheinen als normaler Text.', 'bid-core' ) . '</p>';
				echo '<p>' . esc_html__( 'Pflicht sind Name, Straße, PLZ und Ort sowie E-Mail-Adresse. Das Impressum hat kein Kontaktformular. Als zweiter schneller Kontaktweg neben der E-Mail wird deshalb eine Telefonnummer empfohlen.', 'bid-core' ) . '</p>';
			},
			self::PAGE
		);
		foreach ( self::labels() as $key => $label ) {
			add_settings_field(
				'bid_contact_' . $key,
				$label,
				array( self::class, 'render_field' ),
				self::PAGE,
				'bid_contact',
				array(
					'key'       => $key,
					'label_for' => 'bid-contact-' . $key,
				)
			);
		}
	}

	/**
	 * Eingabefeld.
	 *
	 * @param array{key: string, label_for: string} $args Feldangaben.
	 */
	public static function render_field( array $args ): void {
		$data     = self::data();
		$required = in_array( $args['key'], self::REQUIRED, true ) ? ' required' : '';
		printf(
			'<input type="%1$s" class="regular-text" id="%2$s" name="%3$s[%4$s]" value="%5$s" autocomplete="off"%6$s />',
			esc_attr( 'email' === $args['key'] ? 'email' : ( 'telefon' === $args['key'] ? 'tel' : 'text' ) ),
			esc_attr( $args['label_for'] ),
			esc_attr( self::OPTION ),
			esc_attr( $args['key'] ),
			esc_attr( $data[ $args['key'] ] ?? '' ),
			$required // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fester Text.
		);
	}

	/**
	 * Bereinigt die Eingaben.
	 *
	 * @param mixed $input Rohwerte.
	 * @return array<string, string>
	 */
	public static function sanitize( mixed $input ): array {
		$input = is_array( $input ) ? $input : array();
		$text  = static fn( string $key ): string => isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';
		$clean = array(
			'name'           => $text( 'name' ),
			'strasse'        => $text( 'strasse' ),
			'ort'            => $text( 'ort' ),
			'land'           => $text( 'land' ),
			'email'          => isset( $input['email'] ) && is_scalar( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '',
			'telefon'        => isset( $input['telefon'] ) && is_scalar( $input['telefon'] ) ? trim( (string) preg_replace( '/[^0-9+\/ ()\-]/', '', (string) $input['telefon'] ) ) : '',
			'ustid'          => isset( $input['ustid'] ) && is_scalar( $input['ustid'] ) ? strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $input['ustid'] ) ) : '',
			'mstv_name'      => $text( 'mstv_name' ),
			'mstv_anschrift' => $text( 'mstv_anschrift' ),
		);
		if ( '' !== $clean['email'] && ! is_email( $clean['email'] ) ) {
			$clean['email'] = '';
		}
		return $clean;
	}

	/**
	 * Eingabemaske.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		// Rückmeldung nach dem Speichern; WordPress zeigt sie nur unter „Einstellungen“ von selbst.
		settings_errors();
		self::render_status();
		echo '<form action="options.php" method="post" style="max-width:900px">';
		settings_fields( self::PAGE );
		do_settings_sections( self::PAGE );
		submit_button( __( 'Angaben speichern', 'bid-core' ) );
		echo '</form></div>';
	}

	/**
	 * Übersicht: Was fehlt noch, und zeigen die Seiten die Angaben an (ohne die Werte zu wiederholen).
	 */
	public static function render_status(): void {
		$missing = self::missing( self::data() );
		if ( array() === $missing ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Alle Pflichtangaben sind gespeichert.', 'bid-core' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Noch nicht gespeichert:', 'bid-core' ) . ' ' . esc_html( implode( ', ', array_map( array( self::class, 'label' ), $missing ) ) ) . '. ' . esc_html__( 'Nach dem Ausfüllen unten auf „Angaben speichern“ klicken.', 'bid-core' ) . '</p></div>';
		}
		if ( array() === $missing && '' === self::data()['telefon'] ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Tipp: Ohne Kontaktformular fehlt im Impressum ein zweiter schneller Kontaktweg neben der E-Mail. Gerichte verlangen ihn teils. Eine Telefonnummer schließt die Lücke; sie ist wie die E-Mail gegen Adresssammler geschützt.', 'bid-core' ) . '</p></div>';
		}
		$open = array();

		$pages = array(
			'impressum'   => __( 'Impressum', 'bid-core' ),
			'datenschutz' => __( 'Datenschutzerklärung', 'bid-core' ),
		);
		foreach ( $pages as $slug => $title ) {
			$page = get_page_by_path( $slug, OBJECT, 'page' );
			if ( ! $page instanceof \WP_Post ) {
				printf(
					'<div class="notice notice-error inline"><p>%s</p></div>',
					/* translators: 1: Seitentitel, 2: Adresse. */
					esc_html( sprintf( __( 'Keine Seite „%1$s“ mit der Adresse %2$s gefunden. Unter „BrauchIchDoch → Startinhalte“ auf „Seitenentwürfe aktualisieren“ klicken, dann wird sie angelegt.', 'bid-core' ), $title, '/' . $slug . '/' ) )
				);
				continue;
			}
			$link  = (string) get_permalink( $page );
			$draft = 'publish' !== $page->post_status ? ' ' . __( '(noch Entwurf: nur angemeldet sichtbar, vor dem Start veröffentlichen)', 'bid-core' ) : '';
			if ( self::insert_into( $slug, (string) $page->post_content ) === (string) $page->post_content ) {
				printf(
					'<p>%1$s <a href="%2$s" target="_blank" rel="noopener">%3$s</a></p>',
					/* translators: %s: Seitentitel. */
					esc_html( sprintf( __( '%s übernimmt die Angaben automatisch.', 'bid-core' ), $title ) . $draft ),
					esc_url( $link ),
					esc_html__( 'Ansehen', 'bid-core' )
				);
			} else {
				$open[] = $title;
			}
		}
		if ( array() !== $open ) {
			echo '<div class="notice notice-warning inline"><p>';
			/* translators: %s: Liste der Seiten. */
			echo esc_html( sprintf( __( 'Diese Seiten zeigen die Angaben noch nicht an oder enthalten noch das Kontaktformular: %s.', 'bid-core' ), implode( ', ', $open ) ) );
			echo '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 .8em">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::INSERT_ACTION ) . '" />';
			wp_nonce_field( self::INSERT_ACTION );
			submit_button( __( 'Angaben in Impressum und Datenschutz einsetzen', 'bid-core' ), 'primary', 'submit', false );
			echo '</form><p>' . esc_html__( 'Setzt die Platzhalter für Name, Anschrift, E-Mail und Telefon in die Seiten ein und nimmt das Kontaktformular heraus. Dein übriger Text bleibt, die alte Fassung liegt unter „Revisionen“.', 'bid-core' ) . '</p></div>';
		}
		$result = isset( $_GET['bid_eingesetzt'] ) ? sanitize_key( wp_unslash( $_GET['bid_eingesetzt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		if ( 'ok' === $result ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Angaben eingesetzt. Impressum und Datenschutz zeigen sie jetzt an.', 'bid-core' ) . '</p></div>';
		}
	}

	/**
	 * Setzt die Kurzcodes in Impressum und Datenschutz ein (nur Seiten ohne Kurzcode).
	 */
	public static function handle_insert(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::INSERT_ACTION );
		foreach ( array( 'impressum', 'datenschutz' ) as $slug ) {
			$page = get_page_by_path( $slug, OBJECT, 'page' );
			if ( ! $page instanceof \WP_Post ) {
				continue;
			}
			$new = self::insert_into( $slug, (string) $page->post_content );
			if ( $new === (string) $page->post_content ) {
				continue;
			}
			wp_update_post(
				array(
					'ID'           => $page->ID,
					'post_content' => wp_slash( $new ),
				)
			);
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&bid_eingesetzt=ok' ) );
		exit;
	}

	/**
	 * Passt die vorhandene Datenschutzerklärung einmalig an neue Fakten an (nur die Sätze aus PRIVACY_EXTRAS).
	 * Von Hand geänderte oder per Generator ersetzte Texte bleiben unberührt, wenn der alte Wortlaut fehlt.
	 */
	public static function maybe_update_privacy(): void {
		if ( (int) get_option( self::PRIVACY_TEXT_OPTION, 0 ) >= self::PRIVACY_TEXT_VERSION || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::PRIVACY_TEXT_OPTION, self::PRIVACY_TEXT_VERSION, false );
		$page = get_page_by_path( 'datenschutz', OBJECT, 'page' );
		if ( ! $page instanceof \WP_Post ) {
			return;
		}
		$old = (string) $page->post_content;
		$new = self::update_privacy_text( $old );
		if ( $new !== $old ) {
			wp_update_post(
				array(
					'ID'           => $page->ID,
					'post_content' => wp_slash( $new ),
				)
			);
		}
	}

	/**
	 * Tauscht die Sätze aus PRIVACY_EXTRAS.
	 *
	 * @param string $content Inhalt der Datenschutzerklärung.
	 */
	public static function update_privacy_text( string $content ): string {
		return strtr( $content, self::PRIVACY_EXTRAS );
	}

	/**
	 * Baut die Kurzcodes in einen Seiteninhalt ein: alte Platzhalter werden ersetzt,
	 * sonst kommt der Anbieterblock an den Anfang (Impressum) bzw. hinter „Verantwortlich“ (Datenschutz).
	 *
	 * @param string $slug    impressum|datenschutz.
	 * @param string $content Bisheriger Inhalt.
	 */
	public static function insert_into( string $slug, string $content ): string {
		$content = self::strip_contact_form( str_replace( "\r\n", "\n", $content ) );
		// Klartext-Angaben (z. B. aus dem Rechtstexte-Generator oder von Hand getippt) werden zu Kurzcodes.
		$content = Generator::to_shortcodes( $content, self::data() );
		if ( 'datenschutz' === $slug ) {
			$content = strtr( $content, self::PRIVACY_FORM_TEXT + self::PRIVACY_FACTS + self::PRIVACY_STATS + self::PRIVACY_EXTRAS );
		}
		if ( self::page_uses_shortcode( $content ) ) {
			return $content;
		}
		if ( 'impressum' === $slug ) {
			$block = self::imprint_block();
			$old   = self::OLD_PLACEHOLDERS['impressum'];
			$out   = str_contains( $content, $old['anbieter'] ) ? str_replace( $old['anbieter'], $block, $content ) : $block . "\n\n" . $content;
			$mstv  = '<!-- wp:heading -->' . "\n" . '<h2 class="wp-block-heading">' . esc_html__( 'Verantwortlich für den Inhalt nach § 18 Abs. 2 MStV', 'bid-core' ) . '</h2>' . "\n" . '<!-- /wp:heading -->' . "\n\n" . '<!-- wp:paragraph -->' . "\n" . '<p>[bid_kontakt feld="mstv"]</p>' . "\n" . '<!-- /wp:paragraph -->';
			return str_contains( $out, $old['mstv'] ) ? str_replace( $old['mstv'], $mstv, $out ) : rtrim( $out ) . "\n\n" . $mstv;
		}
		$line = '<p>[bid_kontakt feld="name"], [bid_kontakt feld="anschrift" form="zeile"], ' . esc_html__( 'E-Mail:', 'bid-core' ) . ' [bid_kontakt feld="email"]</p>';
		$old  = self::OLD_PLACEHOLDERS['datenschutz']['anbieter'];
		if ( str_contains( $content, $old ) ) {
			return str_replace( $old, $line, $content );
		}
		$para = '<!-- wp:paragraph -->' . "\n" . $line . "\n" . '<!-- /wp:paragraph -->';
		if ( 1 === preg_match( '#<h2[^>]*>[^<]*Verantwortlich[^<]*</h2>\s*<!-- /wp:heading -->#u', $content, $m, PREG_OFFSET_CAPTURE ) ) {
			$end = (int) $m[0][1] + strlen( $m[0][0] );
			return substr( $content, 0, $end ) . "\n\n" . $para . substr( $content, $end );
		}
		return $para . "\n\n" . $content;
	}

	/**
	 * Enthält der Inhalt das Kontaktformular?
	 *
	 * @param string $content Inhalt.
	 */
	public static function has_contact_form( string $content ): bool {
		return str_contains( $content, '[' . ContactForm::SHORTCODE );
	}

	/**
	 * Entfernt das Kontaktformular samt altem Abschnitt „Schnell erreichbar“ (E, 05.12.2026: kein Formular im Impressum).
	 *
	 * @param string $content Inhalt.
	 */
	public static function strip_contact_form( string $content ): string {
		if ( ! self::has_contact_form( $content ) ) {
			return $content;
		}
		$content = str_replace( self::OLD_FORM_SECTION, '', $content );
		$content = (string) preg_replace( '#<!-- wp:shortcode -->\s*\[' . ContactForm::SHORTCODE . '[^\]]*\]\s*<!-- /wp:shortcode -->\s*#', '', $content );
		$content = (string) preg_replace( '#\[' . ContactForm::SHORTCODE . '[^\]]*\]#', '', $content );
		return trim( $content );
	}

	/**
	 * Anbieterblock fürs Impressum (Blockmarkup mit Kurzcodes, ohne Daten).
	 */
	public static function imprint_block(): string {
		return '<!-- wp:heading -->' . "\n" . '<h2 class="wp-block-heading">' . esc_html__( 'Angaben nach § 5 DDG', 'bid-core' ) . '</h2>' . "\n" . '<!-- /wp:heading -->' . "\n\n"
			. '<!-- wp:paragraph -->' . "\n" . '<p>[bid_kontakt feld="name"]<br />' . "\n" . '[bid_kontakt feld="anschrift"]</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n"
			. '<!-- wp:heading -->' . "\n" . '<h2 class="wp-block-heading">' . esc_html__( 'Kontakt', 'bid-core' ) . '</h2>' . "\n" . '<!-- /wp:heading -->' . "\n\n"
			. '<!-- wp:paragraph -->' . "\n" . '<p>' . esc_html__( 'E-Mail:', 'bid-core' ) . ' [bid_kontakt feld="email"]<br />' . "\n" . '[bid_kontakt feld="telefon" vor="Telefon: "]</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n"
			. '<!-- wp:shortcode -->' . "\n" . '[bid_kontakt feld="ustid"]' . "\n" . '<!-- /wp:shortcode -->';
	}

	/**
	 * Enthält der Seiteninhalt den Kurzcode?
	 *
	 * @param string $content Inhalt.
	 */
	public static function page_uses_shortcode( string $content ): bool {
		return str_contains( $content, '[' . self::SHORTCODE . ' ' ) || str_contains( $content, '[' . self::SHORTCODE . ']' );
	}

	/**
	 * Hinweis im Admin-Bereich, solange Pflichtangaben fehlen.
	 */
	public static function admin_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && str_contains( (string) $screen->id, self::PAGE ) ) {
			return;
		}
		$missing = self::missing( self::data() );
		if ( array() === $missing ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Impressum unvollständig:', 'bid-core' ),
			esc_html( implode( ', ', array_map( array( self::class, 'label' ), $missing ) ) ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ),
			esc_html__( 'Jetzt unter „BrauchIchDoch → Impressum“ eintragen', 'bid-core' )
		);
	}
}
