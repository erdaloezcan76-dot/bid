<?php
/**
 * SEO-Einstellungen (BrauchIchDoch → SEO).
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

use BrauchIchDoch\Catalog\Registry;

/**
 * Seitenweite Vorgaben: Startseite, Archive, Organisation, Profile, Vorschaubilder und Schalter.
 * Alles im Admin pflegbar; jede Ausgabe ist einzeln abschaltbar.
 */
final class Settings {

	public const OPTION = 'bid_seo';
	public const PAGE   = 'bid-seo';

	private const PURGE = 'bid_seo_purge_cards';

	/**
	 * Standardwerte.
	 *
	 * @return array{home_title: string, home_description: string, home_text: string, separator: string, archives: array<string, string>, org_name: string, same_as: string, twitter_site: string, default_image: int, prefer_featured: bool, og: bool, schema: bool, cards: bool}
	 */
	public static function defaults(): array {
		return array(
			'home_title'       => '',
			'home_description' => '',
			'home_text'        => '',
			'separator'        => '|',
			'archives'         => array(),
			'org_name'         => '',
			'same_as'          => '',
			'twitter_site'     => '',
			'default_image'    => 0,
			'prefer_featured'  => false,
			'og'               => true,
			'schema'           => true,
			'cards'            => true,
		);
	}

	/**
	 * Gespeicherte Einstellungen mit Standardwerten.
	 *
	 * @return array{home_title: string, home_description: string, home_text: string, separator: string, archives: array<string, string>, org_name: string, same_as: string, twitter_site: string, default_image: int, prefer_featured: bool, og: bool, schema: bool, cards: bool}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return self::merge( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Werte bereinigen und mit Standardwerten zusammenführen.
	 *
	 * @param array<string, mixed> $raw Rohwerte.
	 * @return array{home_title: string, home_description: string, home_text: string, separator: string, archives: array<string, string>, org_name: string, same_as: string, twitter_site: string, default_image: int, prefer_featured: bool, og: bool, schema: bool, cards: bool}
	 */
	public static function merge( array $raw ): array {
		$defaults  = self::defaults();
		$separator = trim( (string) ( $raw['separator'] ?? $defaults['separator'] ) );
		$archives  = array();
		foreach ( (array) ( $raw['archives'] ?? array() ) as $type => $text ) {
			$archives[ (string) $type ] = Text::plain( (string) $text );
		}
		$handle = ltrim( trim( (string) ( $raw['twitter_site'] ?? '' ) ), '@' );
		return array(
			'home_title'       => Text::plain( (string) ( $raw['home_title'] ?? '' ) ),
			'home_description' => Text::plain( (string) ( $raw['home_description'] ?? '' ) ),
			'home_text'        => trim( function_exists( 'wp_kses_post' ) ? wp_kses_post( (string) ( $raw['home_text'] ?? '' ) ) : strip_tags( (string) ( $raw['home_text'] ?? '' ), '<h2><h3><p><a><strong><em><ul><ol><li>' ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- nur ohne WordPress (Tests).
			'separator'        => in_array( $separator, array( '|', '–', '-', '·', '•', '/' ), true ) ? $separator : $defaults['separator'],
			'archives'         => $archives,
			'org_name'         => Text::plain( (string) ( $raw['org_name'] ?? '' ) ),
			'same_as'          => implode( "\n", self::urls( (string) ( $raw['same_as'] ?? '' ) ) ),
			'twitter_site'     => 1 === preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? '@' . $handle : '',
			'default_image'    => max( 0, (int) ( $raw['default_image'] ?? 0 ) ),
			'prefer_featured'  => ! empty( $raw['prefer_featured'] ),
			'og'               => array_key_exists( 'og', $raw ) ? ! empty( $raw['og'] ) : $defaults['og'],
			'schema'           => array_key_exists( 'schema', $raw ) ? ! empty( $raw['schema'] ) : $defaults['schema'],
			'cards'            => array_key_exists( 'cards', $raw ) ? ! empty( $raw['cards'] ) : $defaults['cards'],
		);
	}

	/**
	 * Gültige https-Adressen aus einer Liste (eine je Zeile).
	 *
	 * @param string $text Liste.
	 * @return list<string>
	 */
	public static function urls( string $text ): array {
		$urls  = array();
		$lines = preg_split( '/[\r\n,]+/', $text );
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$line = trim( $line );
			if ( 1 === preg_match( '#^https://[^\s<>"]+$#i', $line ) ) {
				$urls[] = $line;
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_' . self::PURGE, array( $this, 'purge' ) );
	}

	/**
	 * Einstellung registrieren.
	 */
	public function register_setting(): void {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => static fn( mixed $value ): array => self::merge( is_array( $value ) ? $value : array() ),
			)
		);
	}

	/**
	 * Menüpunkt.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'SEO', 'bid-catalog' ), __( 'SEO', 'bid-catalog' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Gespeicherte Vorschaubilder löschen; sie entstehen beim nächsten Aufruf neu.
	 */
	public function purge(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-catalog' ) );
		}
		check_admin_referer( self::PURGE );
		$deleted = Cards::purge();
		wp_safe_redirect( add_query_arg( 'bid_purged', $deleted, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_media();
		$s    = self::get();
		$name = self::OPTION;
		echo '<div class="wrap"><h1>' . esc_html__( 'SEO', 'bid-catalog' ) . '</h1>';
		echo '<p>' . esc_html__( 'Seitenweite Vorgaben für Suchmaschinen und soziale Netzwerke. Titel und Beschreibung einzelner Seiten pflegst du direkt am Inhalt (Kasten „SEO“) oder an der Kategorie. Leere Felder füllt BrauchIchDoch automatisch sinnvoll.', 'bid-catalog' ) . '</p>';
		if ( isset( $_GET['bid_purged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %d: Anzahl. */ __( '%d Vorschaubilder gelöscht. Sie werden beim nächsten Aufruf der Seiten neu gezeichnet.', 'bid-catalog' ), absint( $_GET['bid_purged'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		}
		if ( Head::foreign_plugin() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Ein anderes SEO-Plugin ist aktiv. Damit nichts doppelt im Seitenkopf steht, gibt BrauchIchDoch Titel, Beschreibung, Open Graph und Schema.org gerade nicht aus.', 'bid-catalog' ) . '</p></div>';
		}
		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<h2>' . esc_html__( 'Startseite', 'bid-catalog' ) . '</h2><table class="form-table" role="presentation">';
		self::text_row( $name . '[home_title]', __( 'SEO-Titel', 'bid-catalog' ), $s['home_title'], __( 'Leer: „Brauch ich doch! – Untertitel der Website“. Empfohlen 30–60 Zeichen.', 'bid-catalog' ), Text::TITLE_MAX );
		self::area_row( $name . '[home_description]', __( 'Meta-Beschreibung', 'bid-catalog' ), $s['home_description'], __( 'Leer: Untertitel der Website. Empfohlen 70–155 Zeichen.', 'bid-catalog' ) );
		echo '<tr><th scope="row"><label for="bid-seo-home-text">' . esc_html__( 'Text unten auf der Startseite', 'bid-catalog' ) . '</label></th><td><textarea class="large-text code" rows="12" id="bid-seo-home-text" name="' . esc_attr( $name ) . '[home_text]">' . esc_textarea( $s['home_text'] ) . '</textarea><p class="description">' . esc_html__( 'HTML erlaubt (h2, h3, p, Listen, Links). Leer: der eingebaute Starttext über Brauch ich doch! und die Produktwelten. Ist eine eigene Startseite mit Inhalt eingestellt, erscheint deren Inhalt.', 'bid-catalog' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="bid-seo-sep">' . esc_html__( 'Trenner im Titel', 'bid-catalog' ) . '</label></th><td><select id="bid-seo-sep" name="' . esc_attr( $name ) . '[separator]">';
		foreach ( array( '|', '–', '-', '·', '•', '/' ) as $sep ) {
			echo '<option value="' . esc_attr( $sep ) . '"' . selected( $s['separator'], $sep, false ) . '>' . esc_html( 'Seite ' . $sep . ' Brauch ich doch!' ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Die Marke wird nur angehängt, wenn der Titel dann noch höchstens 60 Zeichen hat.', 'bid-catalog' ) . '</p></td></tr></table>';

		echo '<h2>' . esc_html__( 'Übersichtsseiten', 'bid-catalog' ) . '</h2><table class="form-table" role="presentation">';
		foreach ( array( Registry::GUIDE, Registry::COLLECTION ) as $type ) {
			$object = get_post_type_object( $type );
			if ( null === $object ) {
				continue;
			}
			self::area_row( $name . '[archives][' . $type . ']', sprintf( /* translators: %s: Bereich. */ __( 'Beschreibung „%s“', 'bid-catalog' ), (string) $object->labels->name ), $s['archives'][ $type ] ?? '', __( 'Meta-Beschreibung der Übersicht. Leer: automatischer Satz.', 'bid-catalog' ) );
		}
		echo '</table>';

		echo '<h2>' . esc_html__( 'Organisation und Profile', 'bid-catalog' ) . '</h2><table class="form-table" role="presentation">';
		self::text_row( $name . '[org_name]', __( 'Name der Organisation', 'bid-catalog' ), $s['org_name'], __( 'Für Schema.org. Leer: Titel der Website.', 'bid-catalog' ), 0 );
		self::area_row( $name . '[same_as]', __( 'Profile in sozialen Netzwerken', 'bid-catalog' ), $s['same_as'], __( 'Eine https-Adresse je Zeile (z. B. Instagram, Pinterest). Erscheint als sameAs.', 'bid-catalog' ) );
		self::text_row( $name . '[twitter_site]', __( 'X/Twitter-Konto', 'bid-catalog' ), $s['twitter_site'], __( 'Optional, z. B. @brauchichdoch.', 'bid-catalog' ), 0 );
		echo '</table>';

		echo '<h2>' . esc_html__( 'Vorschaubilder beim Teilen', 'bid-catalog' ) . '</h2><table class="form-table" role="presentation">';
		self::check_row( $name . '[cards]', __( 'Markengrafik je Seite', 'bid-catalog' ), $s['cards'], __( 'Jede Seite bekommt ein eigenes Bild 1200 × 630 mit Titel, Kernsatz, Weltfarbe, wechselndem Akzent und Logo. Wird auf dem Server gezeichnet und gespeichert, ohne externe Dienste.', 'bid-catalog' ) );
		self::check_row( $name . '[prefer_featured]', __( 'Beitragsbild bevorzugen', 'bid-catalog' ), $s['prefer_featured'], __( 'Hat eine Seite ein eigenes Bild (z. B. Welten), wird es statt der Markengrafik geteilt.', 'bid-catalog' ) );
		$image = $s['default_image'] > 0 ? wp_get_attachment_image( $s['default_image'], 'medium' ) : '';
		echo '<tr><th scope="row">' . esc_html__( 'Ersatzbild', 'bid-catalog' ) . '</th><td><input type="number" min="0" id="bid-seo-image" name="' . esc_attr( $name ) . '[default_image]" value="' . esc_attr( (string) $s['default_image'] ) . '" class="small-text" /> <button type="button" class="button" id="bid-seo-pick">' . esc_html__( 'Aus Mediathek wählen', 'bid-catalog' ) . '</button><div>' . wp_kses_post( $image ) . '</div><p class="description">' . esc_html__( 'Nur nötig, wenn die Markengrafik aus ist oder der Server keine Bilder zeichnen kann. Leer: Standardgrafik.', 'bid-catalog' ) . '</p></td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Ausgaben', 'bid-catalog' ) . '</h2><table class="form-table" role="presentation">';
		self::check_row( $name . '[og]', __( 'Open Graph und X Cards', 'bid-catalog' ), $s['og'], __( 'Titel, Beschreibung und Bild für Facebook, WhatsApp, LinkedIn, X und andere.', 'bid-catalog' ) );
		self::check_row( $name . '[schema]', __( 'Strukturierte Daten (Schema.org)', 'bid-catalog' ), $s['schema'], __( 'Organisation, Website, Brotkrumen, Artikel, Sammelseiten und häufige Fragen. Nie Produkte, Preise oder Amazon-Daten.', 'bid-catalog' ) );
		echo '</table>';
		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'Vorschaubilder neu zeichnen', 'bid-catalog' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::PURGE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::PURGE ) . '" />';
		echo '<p>' . esc_html( OgImage::available() ? __( 'Der Server kann Vorschaubilder zeichnen (GD mit FreeType).', 'bid-catalog' ) : __( 'Der Server kann keine Bilder zeichnen (GD mit FreeType fehlt). Es wird das Ersatzbild geteilt.', 'bid-catalog' ) ) . '</p>';
		submit_button( __( 'Alle Vorschaubilder löschen', 'bid-catalog' ), 'secondary', 'submit', false );
		echo '</form></div>';
		echo '<script>document.getElementById("bid-seo-pick")?.addEventListener("click",function(){if(!window.wp||!wp.media){return;}var f=wp.media({multiple:false,library:{type:"image"}});f.on("select",function(){var a=f.state().get("selection").first().toJSON();document.getElementById("bid-seo-image").value=a.id;});f.open();});</script>';
	}

	/**
	 * Zeile mit Textfeld.
	 *
	 * @param string $name  Feldname.
	 * @param string $label Beschriftung.
	 * @param string $value Wert.
	 * @param string $help  Hilfetext.
	 * @param int    $max   Empfohlene Höchstlänge (0 = ohne Zähler).
	 */
	private static function text_row( string $name, string $label, string $value, string $help, int $max ): void {
		$id = sanitize_key( str_replace( array( '[', ']' ), '-', $name ) );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="large-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $max > 0 ? ' data-bid-count="' . esc_attr( (string) $max ) . '"' : '' ) . ' /><p class="description">' . esc_html( $help ) . '</p></td></tr>';
	}

	/**
	 * Zeile mit Textbereich.
	 *
	 * @param string $name  Feldname.
	 * @param string $label Beschriftung.
	 * @param string $value Wert.
	 * @param string $help  Hilfetext.
	 */
	private static function area_row( string $name, string $label, string $value, string $help ): void {
		$id = sanitize_key( str_replace( array( '[', ']' ), '-', $name ) );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea><p class="description">' . esc_html( $help ) . '</p></td></tr>';
	}

	/**
	 * Zeile mit Kontrollkästchen. Ein verstecktes Feld sorgt dafür, dass „aus“ auch gespeichert wird.
	 *
	 * @param string $name    Feldname.
	 * @param string $label   Beschriftung.
	 * @param bool   $checked Gesetzt.
	 * @param string $help    Hilfetext.
	 */
	private static function check_row( string $name, string $label, bool $checked, string $help ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><input type="hidden" name="' . esc_attr( $name ) . '" value="0" /><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . ' /> ' . esc_html( $help ) . '</label></td></tr>';
	}
}
