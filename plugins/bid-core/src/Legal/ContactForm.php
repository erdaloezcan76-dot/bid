<?php
/**
 * Allgemeines Kontaktformular (zweiter schneller Kontaktweg im Impressum).
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Legal;

/**
 * Kurzcode `[bid_kontaktformular]` (aus Tierstartklar übernommen, ohne Konfiguration).
 *
 * Funktioniert ohne JavaScript und auf zwischengespeicherten Seiten. Die Nachricht geht
 * nur per E-Mail an das eigene Postfach (Filter `bid_contact_inbox`, sonst Impressum-E-Mail, sonst Administrator-E-Mail) und wird nicht in der
 * Datenbank gespeichert. An Absender wird keine E-Mail verschickt (kein Missbrauch als
 * Spam-Schleuder). Spamschutz ohne Fremddienst: verstecktes Feld, signierter Zeitstempel,
 * höchstens drei Nachrichten je Stunde und Absender (nur gehasht), Linkzahl begrenzt.
 */
final class ContactForm {

	/**
	 * Aktion für admin-post.php.
	 */
	public const ACTION = 'bid_kontakt';

	/**
	 * Name des Kurzcodes.
	 */
	public const SHORTCODE = 'bid_kontaktformular';

	/**
	 * Name des versteckten Feldes (Honigtopf).
	 */
	public const HONEYPOT = 'bid_homepage';

	/**
	 * Mindestzeit zwischen Aufruf und Absenden in Sekunden.
	 */
	public const MIN_SECONDS = 3;

	/**
	 * Anker des Formulars.
	 */
	public const ANCHOR = 'kontaktformular';

	/**
	 * Hängt Kurzcode und Verarbeitung ein.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Registriert den Kurzcode.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
	}

	/**
	 * Signierter Zeitstempel (ohne Sitzung, funktioniert mit Seiten-Cache).
	 *
	 * @param int $time Zeitpunkt.
	 */
	public static function token( int $time ): string {
		return $time . '.' . substr( wp_hash( 'bid-kontakt|' . $time ), 0, 16 );
	}

	/**
	 * Prüft den Zeitstempel: echt, mindestens 3 Sekunden alt, höchstens 3 Tage.
	 *
	 * @param string $token Wert aus dem Formular.
	 * @param int    $now   Jetzt.
	 */
	public static function check_token( string $token, int $now ): bool {
		if ( 1 !== preg_match( '/^(\d{9,11})\.([a-f0-9]{16})$/', $token, $m ) ) {
			return false;
		}
		$time = (int) $m[1];
		if ( ! hash_equals( self::token( $time ), $token ) ) {
			return false;
		}
		$age = $now - $time;
		return $age >= self::MIN_SECONDS && $age <= 3 * 86400;
	}

	/**
	 * Prüft und bereinigt die Eingaben.
	 *
	 * @param array<string, mixed> $input Rohwerte (ohne Slashes).
	 * @return array{data: array{name: string, mail: string, betreff: string, nachricht: string}, errors: list<string>}
	 */
	public static function validate( array $input ): array {
		$mail   = sanitize_email( is_string( $input['bid_mail'] ?? null ) ? $input['bid_mail'] : '' );
		$data   = array(
			'name'      => mb_substr( sanitize_text_field( is_string( $input['bid_name'] ?? null ) ? $input['bid_name'] : '' ), 0, 120 ),
			'mail'      => is_email( $mail ) ? $mail : '',
			'betreff'   => mb_substr( sanitize_text_field( is_string( $input['bid_betreff'] ?? null ) ? $input['bid_betreff'] : '' ), 0, 150 ),
			'nachricht' => mb_substr( sanitize_textarea_field( is_string( $input['bid_nachricht'] ?? null ) ? $input['bid_nachricht'] : '' ), 0, 5000 ),
		);
		$errors = array();
		if ( '' === $data['mail'] ) {
			$errors[] = 'mail';
		}
		if ( mb_strlen( $data['nachricht'] ) < 10 ) {
			$errors[] = 'nachricht';
		}
		if ( preg_match_all( '#https?://#i', $data['nachricht'] ) > 3 ) {
			$errors[] = 'links';
		}
		return array(
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/**
	 * Fehlermeldungen.
	 *
	 * @return array<string, string>
	 */
	public static function messages(): array {
		return array(
			'mail'      => __( 'Bitte gib eine gültige E-Mail-Adresse für die Antwort an.', 'bid-core' ),
			'nachricht' => __( 'Bitte beschreib dein Anliegen in mindestens 10 Zeichen.', 'bid-core' ),
			'links'     => __( 'Die Nachricht enthält zu viele Links.', 'bid-core' ),
			'spam'      => __( 'Die Nachricht konnte nicht gesendet werden. Lade die Seite bitte neu und versuch es noch einmal.', 'bid-core' ),
			'limit'     => __( 'Es wurden gerade mehrere Nachrichten gesendet. Versuch es bitte später noch einmal.', 'bid-core' ),
			'versand'   => __( 'Die Nachricht konnte gerade nicht zugestellt werden. Versuch es bitte später noch einmal oder schreib an die E-Mail-Adresse oben.', 'bid-core' ),
		);
	}

	/**
	 * Gibt das Formular aus (escaped).
	 */
	public static function render(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Rückmeldung nach dem Absenden, es wird nichts verarbeitet.
		$state  = isset( $_GET['kontakt'] ) ? sanitize_key( wp_unslash( $_GET['kontakt'] ) ) : '';
		$failed = isset( $_GET['f'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_GET['f'] ) ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$html = '<div class="bid-kontaktformular" id="' . esc_attr( self::ANCHOR ) . '">';
		if ( 'ok' === $state ) {
			return $html . '<p class="bid-kontaktformular__meldung is-ok" role="status"><strong>' . esc_html__( 'Danke, deine Nachricht ist angekommen.', 'bid-core' ) . '</strong> ' . esc_html__( 'Wir antworten an die angegebene E-Mail-Adresse.', 'bid-core' ) . '</p></div>';
		}
		if ( 'fehler' === $state && array() !== $failed ) {
			$messages = self::messages();
			$html    .= '<div class="bid-kontaktformular__meldung is-fehler" role="alert"><ul>';
			foreach ( $failed as $key ) {
				if ( isset( $messages[ $key ] ) ) {
					$html .= '<li>' . esc_html( $messages[ $key ] ) . '</li>';
				}
			}
			$html .= '</ul></div>';
		}

		$page_id = (int) get_queried_object_id();
		$html   .= '<form class="bid-kontaktformular__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html   .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		$html   .= '<input type="hidden" name="bid_token" value="' . esc_attr( self::token( time() ) ) . '">';
		$html   .= '<input type="hidden" name="bid_seite" value="' . esc_attr( (string) $page_id ) . '">';
		$html   .= '<p><label for="bid-kontakt-name">' . esc_html__( 'Name', 'bid-core' ) . ' <small>' . esc_html__( '(optional)', 'bid-core' ) . '</small></label><input type="text" id="bid-kontakt-name" name="bid_name" maxlength="120" autocomplete="name"></p>';
		$html   .= '<p><label for="bid-kontakt-mail">' . esc_html__( 'E-Mail für die Antwort', 'bid-core' ) . ' <span aria-hidden="true">*</span></label><input type="email" id="bid-kontakt-mail" name="bid_mail" maxlength="120" required aria-required="true" autocomplete="email"></p>';
		$html   .= '<p><label for="bid-kontakt-betreff">' . esc_html__( 'Betreff', 'bid-core' ) . ' <small>' . esc_html__( '(optional)', 'bid-core' ) . '</small></label><input type="text" id="bid-kontakt-betreff" name="bid_betreff" maxlength="150"></p>';
		$html   .= '<p><label for="bid-kontakt-nachricht">' . esc_html__( 'Nachricht', 'bid-core' ) . ' <span aria-hidden="true">*</span></label><textarea id="bid-kontakt-nachricht" name="bid_nachricht" rows="6" minlength="10" maxlength="5000" required aria-required="true"></textarea></p>';
		$html   .= '<p class="bid-kontaktformular__hp" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"><label for="bid-kontakt-hp">' . esc_html__( 'Dieses Feld bitte leer lassen', 'bid-core' ) . '</label><input type="text" id="bid-kontakt-hp" name="' . esc_attr( self::HONEYPOT ) . '" tabindex="-1" autocomplete="off"></p>';

		$privacy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		$privacy = '' !== $privacy ? $privacy : home_url( '/datenschutz/' );
		/* translators: %s: Link „Datenschutzerklärung“. */
		$notice = sprintf( esc_html__( 'Deine Angaben nutzen wir nur, um deine Nachricht zu beantworten. Sie gehen per E-Mail an unser Postfach und werden nicht in der Datenbank der Website gespeichert. Mehr dazu im %s.', 'bid-core' ), '<a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Datenschutz', 'bid-core' ) . '</a>' );
		$html  .= '<p class="bid-kontaktformular__hinweis has-small-font-size">' . $notice . '</p>';
		$html  .= '<p><button type="submit" class="wp-element-button bid-button">' . esc_html__( 'Nachricht senden', 'bid-core' ) . '</button></p>';
		return $html . '</form></div>';
	}

	/**
	 * Zieladresse nach dem Absenden.
	 *
	 * @param int                   $page_id Seite mit dem Formular.
	 * @param array<string, string> $args    Parameter.
	 */
	private static function back( int $page_id, array $args ): string {
		$url = $page_id > 0 ? get_permalink( $page_id ) : false;
		$url = is_string( $url ) ? $url : home_url( '/impressum/' );
		return add_query_arg( $args, $url ) . '#' . self::ANCHOR;
	}

	/**
	 * Leitet mit Fehlercode zurück.
	 *
	 * @param int    $page_id Seite.
	 * @param string $codes   Fehlercodes (Komma-getrennt).
	 */
	private static function fail( int $page_id, string $codes ): void {
		wp_safe_redirect(
			self::back(
				$page_id,
				array(
					'kontakt' => 'fehler',
					'f'       => $codes,
				)
			)
		);
		exit;
	}

	/**
	 * Verarbeitet das Formular (admin-post.php).
	 */
	public static function handle(): void {
		// Kein Nonce: Das Formular steht auf zwischengespeicherten Seiten. Schutz über signierten
		// Zeitstempel, Honigtopf und Begrenzung; es werden keine Rechte benötigt oder verändert.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$page_id = isset( $_POST['bid_seite'] ) ? absint( $_POST['bid_seite'] ) : 0;
		$token   = isset( $_POST['bid_token'] ) ? sanitize_text_field( wp_unslash( $_POST['bid_token'] ) ) : '';
		$honey   = isset( $_POST[ self::HONEYPOT ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::HONEYPOT ] ) ) : '';
		if ( '' !== $honey || ! self::check_token( $token, time() ) ) {
			self::fail( $page_id, 'spam' );
		}
		if ( self::limited() ) {
			self::fail( $page_id, 'limit' );
		}
		$raw = array();
		foreach ( array( 'bid_name', 'bid_mail', 'bid_betreff', 'bid_nachricht' ) as $key ) {
			$raw[ $key ] = isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$result = self::validate( $raw );
		if ( array() !== $result['errors'] ) {
			self::fail( $page_id, implode( ',', $result['errors'] ) );
		}
		if ( ! self::send( $result['data'] ) ) {
			self::fail( $page_id, 'versand' );
		}
		wp_safe_redirect( self::back( $page_id, array( 'kontakt' => 'ok' ) ) );
		exit;
	}

	/**
	 * Höchstens drei Nachrichten je Stunde und Absender (Absender nur gehasht).
	 */
	private static function limited(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'bid_kf_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
		$hit = (int) get_transient( $key );
		set_transient( $key, $hit + 1, HOUR_IN_SECONDS );
		return $hit >= 3;
	}

	/**
	 * Empfänger: Filter `bid_contact_inbox`, sonst die E-Mail-Adresse aus „BrauchIchDoch → Impressum“,
	 * sonst die Administrator-E-Mail (Einstellungen → Allgemein).
	 */
	public static function inbox(): string {
		$default = Contact::email();
		$default = '' !== $default ? $default : (string) get_option( 'admin_email' );
		$mail    = sanitize_email( (string) apply_filters( 'bid_contact_inbox', $default ) );
		return is_email( $mail ) ? $mail : '';
	}

	/**
	 * Schickt die Nachricht an das eigene Postfach.
	 *
	 * @param array{name: string, mail: string, betreff: string, nachricht: string} $data Geprüfte Angaben.
	 */
	public static function send( array $data ): bool {
		$name  = str_replace( array( '<', '>', '"', ',', ';', "\r", "\n" ), '', $data['name'] );
		$lines = array(
			__( 'Neue Nachricht über das Kontaktformular', 'bid-core' ),
			'',
			__( 'Name:', 'bid-core' ) . ' ' . $data['name'],
			__( 'E-Mail:', 'bid-core' ) . ' ' . $data['mail'],
			__( 'Betreff:', 'bid-core' ) . ' ' . $data['betreff'],
			'',
			$data['nachricht'],
		);
		/* translators: 1: Name der Website, 2: Betreff. */
		$subject = sprintf( __( '[%1$s] Kontakt: %2$s', 'bid-core' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), '' !== $data['betreff'] ? $data['betreff'] : __( 'Nachricht', 'bid-core' ) );
		$inbox   = self::inbox();
		if ( '' === $inbox ) {
			return false;
		}
		return (bool) wp_mail(
			$inbox,
			$subject,
			implode( "\n", $lines ),
			array( 'Reply-To: ' . ( '' !== $name ? $name . ' ' : '' ) . '<' . $data['mail'] . '>' )
		);
	}
}
