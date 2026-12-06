<?php
/**
 * Admin-Seite „Datenschutz-Scan“ und Warnhinweis.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy\Scan;

use BrauchIchDoch\Core\Plugin;

/**
 * BrauchIchDoch → Datenschutz-Scan: Einstellungen, „Jetzt prüfen“, Funde, Bestätigen.
 */
final class AdminPage {

	public const SLUG    = 'bid-privacy-scan';
	public const SAVE    = 'bid_privacy_scan_save';
	public const RUN     = 'bid_privacy_scan_now';
	public const CONFIRM = 'bid_privacy_scan_confirm';
	public const FORGET  = 'bid_privacy_scan_forget';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 40 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_' . self::SAVE, array( self::class, 'save' ) );
		add_action( 'admin_post_' . self::RUN, array( self::class, 'run_now' ) );
		add_action( 'admin_post_' . self::CONFIRM, array( self::class, 'confirm' ) );
		add_action( 'admin_post_' . self::FORGET, array( self::class, 'forget' ) );
	}

	/**
	 * Untermenü.
	 */
	public static function menu(): void {
		add_submenu_page( Plugin::ADMIN_SLUG, __( 'Datenschutz-Scan', 'bid-core' ), __( 'Datenschutz-Scan', 'bid-core' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Warnung auf allen Admin-Seiten, solange es unbekannte Funde gibt.
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! Scanner::settings()['enabled'] ) {
			return;
		}
		$last  = Scanner::last();
		$count = count( $last['unknown'] );
		if ( 0 === $count ) {
			return;
		}
		$link = admin_url( 'admin.php?page=' . self::SLUG );
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Datenschutz-Scan:', 'bid-core' ) . '</strong> ';
		/* translators: %d: Anzahl. */
		echo esc_html( sprintf( _n( '%d neuer Cookie, Speicher-Eintrag oder fremder Server gefunden, der in keiner Liste steht.', '%d neue Cookies, Speicher-Einträge oder fremde Server gefunden, die in keiner Liste stehen.', $count, 'bid-core' ), $count ) );
		echo ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Jetzt ansehen', 'bid-core' ) . '</a></p></div>';
	}

	/**
	 * Zurück zur Seite mit Meldung.
	 *
	 * @param string $msg Kurzzeichen der Meldung.
	 */
	private static function back( string $msg ): never {
		wp_safe_redirect( add_query_arg( 'bid-msg', $msg, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Berechtigung und Nonce prüfen.
	 *
	 * @param string $action Aktion.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Einstellungen speichern.
	 */
	public static function save(): void {
		self::guard( self::SAVE );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$settings = Scanner::sanitize_settings(
			array(
				'enabled'  => ! empty( $_POST['enabled'] ),
				'interval' => isset( $_POST['interval'] ) ? sanitize_key( wp_unslash( $_POST['interval'] ) ) : 'daily',
				'mail'     => ! empty( $_POST['mail'] ),
				'urls'     => isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		update_option( Scanner::SETTINGS, $settings, false );
		Scanner::schedule();
		self::back( 'saved' );
	}

	/**
	 * Sofort prüfen.
	 */
	public static function run_now(): void {
		self::guard( self::RUN );
		Scanner::run( 'manual' );
		self::back( 'scanned' );
	}

	/**
	 * Fund bestätigen und einordnen.
	 */
	public static function confirm(): void {
		self::guard( self::CONFIRM );
		$raw = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		foreach ( array( 'type', 'key', 'category', 'audience', 'provider', 'purpose', 'duration' ) as $field ) {
			$raw[ $field ] = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$categories = array_keys( Scanner::categories() );
		// Was ohne Einwilligung lädt, lässt sich nur als notwendig bestätigen. Alles andere gehört hinter den Banner.
		if ( 'host' === $raw['type'] || 'script' === $raw['type'] ) {
			$categories = array( 'necessary' );
		}
		$entry = Inventory::sanitize_entry( $raw, $categories );
		if ( null === $entry ) {
			self::back( 'invalid' );
		}
		$known = get_option( Scanner::KNOWN, array() );
		$known = is_array( $known ) ? $known : array();
		$known[ Inventory::id( $entry['type'], $entry['key'] ) ] = $entry + array( 'confirmed' => gmdate( 'Y-m-d' ) );
		update_option( Scanner::KNOWN, $known, false );
		self::back( 'confirmed' );
	}

	/**
	 * Bestätigung zurücknehmen.
	 */
	public static function forget(): void {
		self::guard( self::FORGET );
		$id    = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- in guard() geprüft.
		$known = get_option( Scanner::KNOWN, array() );
		if ( is_array( $known ) && isset( $known[ $id ] ) ) {
			unset( $known[ $id ] );
			update_option( Scanner::KNOWN, $known, false );
		}
		self::back( 'forgotten' );
	}

	/**
	 * Seite ausgeben.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Scanner::settings();
		$last     = Scanner::last();
		$post     = admin_url( 'admin-post.php' );
		$messages = array(
			'saved'     => __( 'Einstellungen gespeichert.', 'bid-core' ),
			'scanned'   => __( 'Scan abgeschlossen.', 'bid-core' ),
			'confirmed' => __( 'Eintrag bestätigt. Er steht jetzt auf der Cookie-Seite.', 'bid-core' ),
			'forgotten' => __( 'Bestätigung entfernt.', 'bid-core' ),
			'invalid'   => __( 'Eintrag ungültig. Was ohne Einwilligung von fremden Servern lädt, lässt sich nur als „Notwendig“ bestätigen.', 'bid-core' ),
		);

		$msg = isset( $_GET['bid-msg'] ) ? sanitize_key( wp_unslash( $_GET['bid-msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.

		echo '<div class="wrap"><h1>' . esc_html__( 'Datenschutz-Scan', 'bid-core' ) . '</h1>';
		if ( isset( $messages[ $msg ] ) ) {
			echo '<div class="notice notice-' . ( 'invalid' === $msg ? 'error' : 'success' ) . '"><p>' . esc_html( $messages[ $msg ] ) . '</p></div>';
		}
		echo '<p style="max-width:820px">' . esc_html__( 'Der Scan ruft einige deiner Seiten wie ein Besucher ohne Einwilligung ab und sucht nach Cookies, Einträgen im Browser-Speicher und Verbindungen zu fremden Servern (auch Preconnect und DNS-Prefetch). Er läuft regelmäßig und zwei Minuten nach jeder Plugin- oder Theme-Änderung. Was in keiner Liste steht, erscheint unten und als Warnung im Admin.', 'bid-core' ) . '</p>';
		echo '<p style="max-width:820px"><em>' . esc_html__( 'Grenzen: Der Scan sieht nur, was beim Seitenaufruf ohne Klick passiert, und nur auf den geprüften Seiten. Was ein Skript erst nach einem Klick oder per Code mit unlesbaren Namen speichert, erkennt er nicht immer. Er ersetzt keine rechtliche Prüfung.', 'bid-core' ) . '</em></p>';

		// Stand.
		echo '<h2>' . esc_html__( 'Letzter Lauf', 'bid-core' ) . '</h2>';
		if ( 0 === $last['time'] ) {
			echo '<p>' . esc_html__( 'Noch kein Lauf.', 'bid-core' ) . '</p>';
		} else {
			/* translators: 1: Datum, 2: geprüfte Seiten, 3: Seiten gesamt. */
			echo '<p>' . esc_html( sprintf( __( '%1$s, %2$d von %3$d Seiten geprüft.', 'bid-core' ), wp_date( 'd.m.Y H:i', $last['time'] ), $last['checked'], count( $last['pages'] ) ) ) . '</p>';
			if ( ! $last['dom'] ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Auf dem Server fehlt die PHP-Erweiterung „dom“. Ohne sie kann der Scan die Seiten nicht auswerten. Bitte im Hostinger-Panel unter PHP-Konfiguration „dom“ einschalten.', 'bid-core' ) . '</p></div>';
			}
			echo '<h3>' . esc_html__( 'Geprüfte Seiten', 'bid-core' ) . '</h3>';
			echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Status', 'bid-core' ) . '</th><th>' . esc_html__( 'Adresse', 'bid-core' ) . '</th><th>' . esc_html__( 'Titel der Antwort', 'bid-core' ) . '</th><th>' . esc_html__( 'Größe', 'bid-core' ) . '</th><th>' . esc_html__( 'Skripte', 'bid-core' ) . '</th><th>' . esc_html__( 'Hinweis', 'bid-core' ) . '</th></tr></thead><tbody>';
			foreach ( $last['pages'] as $page ) {
				$url = (string) ( $page['url'] ?? '' );
				echo '<tr><td><code>' . esc_html( (string) ( $page['code'] ?? '' ) ) . '</code></td>';
				echo '<td><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a></td>';
				echo '<td>' . esc_html( (string) ( $page['title'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) size_format( (int) ( $page['bytes'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $page['scripts'] ?? '' ) ) . '</td>';
				echo '<td><strong>' . esc_html( (string) ( $page['note'] ?? '' ) ) . '</strong></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<form method="post" action="' . esc_url( $post ) . '" style="margin:12px 0">';
		wp_nonce_field( self::RUN );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RUN ) . '" />';
		submit_button( __( 'Jetzt prüfen', 'bid-core' ), 'primary', 'submit', false );
		echo '</form>';

		// Unbekannt.
		echo '<h2>' . esc_html__( 'Unbekannt: bitte prüfen', 'bid-core' ) . '</h2>';
		if ( array() === $last['unknown'] ) {
			echo '<p>' . esc_html__( 'Nichts Unbekanntes gefunden.', 'bid-core' ) . '</p>';
		} else {
			echo '<p style="max-width:820px">' . esc_html__( 'Für jeden Fund: Woher kommt er (welches Plugin, welcher Dienst)? Lädt ein fremder Server ohne Einwilligung, gehört er entfernt oder hinter den Banner; bestätigen lässt er sich nur, wenn er technisch nötig ist. Cookies und Speicher-Einträge ordnest du einer Stufe zu. Bestätigte Einträge erscheinen auf der Cookie-Seite.', 'bid-core' ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Art', 'bid-core' ) . '</th><th>' . esc_html__( 'Name', 'bid-core' ) . '</th><th>' . esc_html__( 'Fundstelle', 'bid-core' ) . '</th><th>' . esc_html__( 'Einordnen', 'bid-core' ) . '</th></tr></thead><tbody>';
			foreach ( $last['unknown'] as $row ) {
				self::unknown_row( $row, $post );
			}
			echo '</tbody></table>';
		}

		// Bekannt.
		echo '<h2>' . esc_html__( 'Bekannt', 'bid-core' ) . '</h2>';
		if ( array() === $last['known'] ) {
			echo '<p>' . esc_html__( 'Keine bekannten Funde im letzten Lauf.', 'bid-core' ) . '</p>';
		} else {
			$labels = Scanner::categories();
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Art', 'bid-core' ) . '</th><th>' . esc_html__( 'Name', 'bid-core' ) . '</th><th>' . esc_html__( 'Stufe', 'bid-core' ) . '</th><th>' . esc_html__( 'Zweck', 'bid-core' ) . '</th></tr></thead><tbody>';
			foreach ( $last['known'] as $row ) {
				$entry    = is_array( $row['entry'] ?? null ) ? $row['entry'] : array();
				$category = 'consent-host' === $row['type'] ? 'media' : (string) ( $entry['category'] ?? '' );
				echo '<tr><td>' . esc_html( Scanner::type_label( (string) $row['type'] ) ) . '</td><td><code>' . esc_html( (string) $row['key'] ) . '</code></td><td>' . esc_html( $labels[ $category ] ?? $category ) . '</td><td>' . esc_html( (string) ( $entry['purpose'] ?? $row['detail'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		// Bestätigt.
		$confirmed = get_option( Scanner::KNOWN, array() );
		if ( is_array( $confirmed ) && array() !== $confirmed ) {
			echo '<h2>' . esc_html__( 'Von dir bestätigt', 'bid-core' ) . '</h2><table class="widefat striped"><tbody>';
			foreach ( $confirmed as $id => $entry ) {
				echo '<tr><td>' . esc_html( Scanner::type_label( (string) ( $entry['type'] ?? '' ) ) ) . '</td><td><code>' . esc_html( (string) ( $entry['key'] ?? '' ) ) . '</code></td><td>' . esc_html( (string) ( $entry['purpose'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $entry['confirmed'] ?? '' ) ) . '</td><td>';
				echo '<form method="post" action="' . esc_url( $post ) . '">';
				wp_nonce_field( self::FORGET );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::FORGET ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
				submit_button( __( 'Zurücknehmen', 'bid-core' ), 'small', 'submit', false );
				echo '</form></td></tr>';
			}
			echo '</tbody></table>';
		}

		// Einstellungen.
		echo '<h2>' . esc_html__( 'Einstellungen', 'bid-core' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( $post ) . '">';
		wp_nonce_field( self::SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '" /><table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Automatischer Scan', 'bid-core' ) . '</th><td><label><input type="checkbox" name="enabled" value="1"' . checked( $settings['enabled'], true, false ) . ' /> ' . esc_html__( 'an (regelmäßig und nach Plugin- oder Theme-Änderungen)', 'bid-core' ) . '</label></td></tr>';
		echo '<tr><th>' . esc_html__( 'Rhythmus', 'bid-core' ) . '</th><td><select name="interval"><option value="daily"' . selected( $settings['interval'], 'daily', false ) . '>' . esc_html__( 'täglich', 'bid-core' ) . '</option><option value="weekly"' . selected( $settings['interval'], 'weekly', false ) . '>' . esc_html__( 'wöchentlich', 'bid-core' ) . '</option></select></td></tr>';
		echo '<tr><th>' . esc_html__( 'E-Mail bei neuen Funden', 'bid-core' ) . '</th><td><label><input type="checkbox" name="mail" value="1"' . checked( $settings['mail'], true, false ) . ' /> ' . esc_html__( 'an die Admin-Adresse aus den WordPress-Einstellungen', 'bid-core' ) . '</label></td></tr>';
		echo '<tr><th>' . esc_html__( 'Weitere Adressen', 'bid-core' ) . '</th><td><textarea name="urls" rows="4" cols="70" placeholder="https://brauchichdoch.de/…">' . esc_textarea( implode( "\n", $settings['urls'] ) ) . '</textarea><p class="description">' . esc_html__( 'Eine Adresse je Zeile, höchstens 10. Startseite, Rechtstexte, je ein Inhalt jeder Art, eine Welt, eine Kategorie und eine 404-Seite prüft der Scan immer.', 'bid-core' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( __( 'Speichern', 'bid-core' ) );
		echo '</form></div>';
	}

	/**
	 * Zeile für einen unbekannten Fund mit Formular zum Einordnen.
	 *
	 * @param array<string, mixed> $row  Fund.
	 * @param string               $post Adresse von admin-post.php.
	 */
	private static function unknown_row( array $row, string $post ): void {
		$type       = (string) $row['type'];
		$categories = Scanner::categories();
		if ( 'host' === $type || 'script' === $type ) {
			$categories = array_intersect_key( $categories, array( 'necessary' => true ) );
		}
		echo '<tr><td>' . esc_html( Scanner::type_label( $type ) ) . '</td><td><code>' . esc_html( (string) $row['key'] ) . '</code><br /><small>' . esc_html( (string) $row['detail'] ) . '</small></td><td><small>';
		foreach ( (array) $row['where'] as $where ) {
			echo esc_html( (string) $where ) . '<br />';
		}
		echo '</small></td><td><form method="post" action="' . esc_url( $post ) . '">';
		wp_nonce_field( self::CONFIRM );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::CONFIRM ) . '" /><input type="hidden" name="type" value="' . esc_attr( $type ) . '" /><input type="hidden" name="key" value="' . esc_attr( (string) $row['key'] ) . '" />';
		echo '<select name="category">';
		foreach ( $categories as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> <select name="audience"><option value="visitors">' . esc_html__( 'alle Besucher', 'bid-core' ) . '</option><option value="editors">' . esc_html__( 'nur Redaktion', 'bid-core' ) . '</option></select><br />';
		echo '<input type="text" name="provider" placeholder="' . esc_attr__( 'Anbieter', 'bid-core' ) . '" /> <input type="text" name="duration" placeholder="' . esc_attr__( 'Dauer', 'bid-core' ) . '" /><br />';
		echo '<input type="text" name="purpose" class="regular-text" placeholder="' . esc_attr__( 'Zweck (erscheint auf der Cookie-Seite)', 'bid-core' ) . '" /> ';
		submit_button( __( 'Bestätigen', 'bid-core' ), 'small', 'submit', false );
		echo '</form></td></tr>';
	}
}
