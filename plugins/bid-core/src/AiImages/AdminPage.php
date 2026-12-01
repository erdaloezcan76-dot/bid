<?php
/**
 * Verwaltungsseite für KI-Bilder.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

/**
 * BrauchIchDoch → KI-Bilder: Motiv pflegen, Entwurf erzeugen, prüfen, freigeben.
 */
final class AdminPage {

	public const SLUG = 'bid-ki-bilder';

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 40 );
		foreach ( array( 'motif', 'generate', 'approve', 'discard' ) as $task ) {
			add_action( 'admin_post_bid_ki_' . $task, array( self::class, 'handle_' . $task ) );
		}
	}

	/**
	 * Untermenü.
	 */
	public static function menu(): void {
		add_submenu_page( 'bid', __( 'KI-Bilder', 'bid-core' ), __( 'KI-Bilder', 'bid-core' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Betrag in Euro.
	 *
	 * @param int $cent Cent.
	 */
	public static function euro( int $cent ): string {
		return number_format( $cent / 100, 2, ',', '.' ) . ' €';
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param string $key Ziel oder leer für die Liste.
	 */
	private static function url( string $key = '' ): string {
		$args = array( 'page' => self::SLUG );
		if ( '' !== $key ) {
			$args['target'] = $key;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Rechte und Nonce prüfen, Ziel lesen.
	 *
	 * @param string $task Aufgabe.
	 */
	private static function guard( string $task ): Target {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), 403 );
		}
		check_admin_referer( 'bid_ki_' . $task );
		$target = Target::from_key( isset( $_POST['bid_target'] ) ? sanitize_text_field( wp_unslash( $_POST['bid_target'] ) ) : '' );
		if ( null === $target ) {
			wp_die( esc_html__( 'Unbekanntes Ziel.', 'bid-core' ), 400 );
		}
		return $target;
	}

	/**
	 * Zurück zur Detailseite mit Meldung.
	 *
	 * @param Target $target  Ziel.
	 * @param string $message Meldung.
	 * @param bool   $error   Fehler.
	 */
	private static function back( Target $target, string $message, bool $error = false ): never {
		set_transient(
			'bid_ki_msg_' . get_current_user_id(),
			array(
				'text'  => $message,
				'error' => $error,
			),
			120
		);
		wp_safe_redirect( self::url( $target->key() ) );
		exit;
	}

	/**
	 * Motiv speichern.
	 */
	public static function handle_motif(): void {
		$target = self::guard( 'motif' );
		$motif  = Images::clean_motif( isset( $_POST['bid_motif'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bid_motif'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard() geprüft.
		$target->set_meta( Images::META_MOTIF, $motif );
		self::back( $target, __( 'Motiv gespeichert.', 'bid-core' ) );
	}

	/**
	 * Entwurf erzeugen.
	 */
	public static function handle_generate(): void {
		$target  = self::guard( 'generate' );
		$quality = Generator::sanitize_quality( isset( $_POST['bid_quality'] ) ? sanitize_key( wp_unslash( $_POST['bid_quality'] ) ) : 'medium' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard() geprüft.
		$result  = Generator::generate( $target, $quality );
		if ( is_wp_error( $result ) ) {
			self::back( $target, $result->get_error_message(), true );
		}
		self::back( $target, __( 'Entwurf erzeugt. Bitte genau ansehen und dann freigeben oder verwerfen.', 'bid-core' ) );
	}

	/**
	 * Entwurf freigeben.
	 */
	public static function handle_approve(): void {
		$target = self::guard( 'approve' );
		$draft  = isset( $_POST['bid_draft'] ) ? absint( wp_unslash( $_POST['bid_draft'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard() geprüft.
		$alt    = isset( $_POST['bid_alt'] ) ? sanitize_text_field( wp_unslash( $_POST['bid_alt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard() geprüft.
		if ( ! Images::approve( $target, $draft, $alt ) ) {
			self::back( $target, __( 'Bitte einen Entwurf auswählen.', 'bid-core' ), true );
		}
		self::back( $target, __( 'Bild freigegeben.', 'bid-core' ) );
	}

	/**
	 * Entwurf verwerfen.
	 */
	public static function handle_discard(): void {
		$target = self::guard( 'discard' );
		$draft  = isset( $_POST['bid_draft'] ) ? absint( wp_unslash( $_POST['bid_draft'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard() geprüft.
		if ( in_array( $draft, Images::drafts( $target ), true ) ) {
			wp_delete_attachment( $draft, true );
		}
		self::back( $target, __( 'Entwurf verworfen.', 'bid-core' ) );
	}

	/**
	 * Formular öffnen.
	 *
	 * @param string $task   Aufgabe.
	 * @param Target $target Ziel.
	 */
	private static function form_open( string $task, Target $target ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'bid_ki_' . $task );
		echo '<input type="hidden" name="action" value="' . esc_attr( 'bid_ki_' . $task ) . '" /><input type="hidden" name="bid_target" value="' . esc_attr( $target->key() ) . '" />';
	}

	/**
	 * Seite ausgeben.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'KI-Bilder', 'bid-core' ) . '</h1>';
		$message = get_transient( 'bid_ki_msg_' . get_current_user_id() );
		if ( is_array( $message ) ) {
			delete_transient( 'bid_ki_msg_' . get_current_user_id() );
			echo '<div class="notice ' . esc_attr( empty( $message['error'] ) ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( (string) ( $message['text'] ?? '' ) ) . '</p></div>';
		}
		$key = null !== Generator::key();
		echo '<p>' . esc_html__( 'Stimmungsbilder für Produktwelten und Hauptkategorien, nie als Produktfoto. Beiträge und Unterkategorien bekommen kein Bild. Jedes Bild wird vor der Freigabe geprüft und auf der Seite mit „KI“ gekennzeichnet.', 'bid-core' ) . '</p>';
		/* translators: 1: Schlüssel-Status, 2: verbraucht, 3: Budget, 4: Modell. */
		echo '<p><strong>' . esc_html( sprintf( __( 'OpenAI-Schlüssel: %1$s · Verbrauch diesen Monat: %2$s von %3$s · Modell: %4$s', 'bid-core' ), $key ? __( 'gesetzt', 'bid-core' ) : __( 'fehlt (BID_OPENAI_KEY in wp-config.php)', 'bid-core' ), self::euro( Generator::spent_cent() ), self::euro( Generator::budget_cent() ), Generator::model() ) ) . '</strong></p>';
		$target = Target::from_key( isset( $_GET['target'] ) ? sanitize_text_field( wp_unslash( $_GET['target'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		if ( null !== $target ) {
			self::render_detail( $target );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/**
	 * Liste aller Inhalte.
	 */
	private static function render_list(): void {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Bild', 'bid-core' ) . '</th><th>' . esc_html__( 'Inhalt', 'bid-core' ) . '</th><th>' . esc_html__( 'Motiv', 'bid-core' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Images::targets() as $target ) {
			$thumb = $target->image_id();
			echo '<tr><td style="width:96px">' . ( $thumb > 0 ? wp_kses_post( wp_get_attachment_image( $thumb, array( 80, 54 ) ) ) : '<span style="color:#999">' . esc_html__( 'fehlt', 'bid-core' ) . '</span>' ) . '</td>';
			echo '<td><strong>' . esc_html( $target->title ) . '</strong><br /><span style="color:#666">' . esc_html( $target->label ) . '</span></td>';
			echo '<td>' . esc_html( wp_trim_words( Images::motif( $target ), 14 ) ) . '</td>';
			echo '<td><a class="button" href="' . esc_url( self::url( $target->key() ) ) . '">' . esc_html__( 'Bild bearbeiten', 'bid-core' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Detailansicht eines Inhalts.
	 *
	 * @param Target $target Ziel.
	 */
	private static function render_detail( Target $target ): void {
		echo '<p><a href="' . esc_url( self::url() ) . '">← ' . esc_html__( 'Alle Bildplätze', 'bid-core' ) . '</a></p>';
		echo '<h2>' . esc_html( $target->title ) . '</h2>';
		if ( 'term' === $target->type ) {
			echo '<p>' . esc_html__( 'Dieses Bild zeigen alle Artikel der Kategorie, die kein eigenes Bild haben.', 'bid-core' ) . '</p>';
		}
		$thumb = $target->image_id();
		if ( $thumb > 0 ) {
			echo '<p>' . esc_html__( 'Aktuelles Bild:', 'bid-core' ) . '</p>' . wp_kses_post( wp_get_attachment_image( $thumb, 'medium' ) );
		}

		echo '<h3>' . esc_html__( '1. Motiv (englisch)', 'bid-core' ) . '</h3>';
		self::form_open( 'motif', $target );
		echo '<textarea name="bid_motif" rows="3" class="large-text">' . esc_textarea( Images::motif( $target ) ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Nur das Motiv. Stil, Farben und Verbote (kein Text, keine Logos, keine erkennbaren Gesichter, keine Marken) ergänzt das Plugin.', 'bid-core' ) . '</p>';
		submit_button( __( 'Motiv speichern', 'bid-core' ), 'secondary', 'submit', false );
		echo '</form>';

		echo '<h3>' . esc_html__( '2. Entwurf erzeugen', 'bid-core' ) . '</h3>';
		self::form_open( 'generate', $target );
		echo '<select name="bid_quality"><option value="medium">' . esc_html( sprintf( /* translators: %s: Betrag. */ __( 'Mittel, ca. %s', 'bid-core' ), self::euro( Generator::COST_CENT['medium'] ) ) ) . '</option><option value="high">' . esc_html( sprintf( /* translators: %s: Betrag. */ __( 'Hoch, ca. %s', 'bid-core' ), self::euro( Generator::COST_CENT['high'] ) ) ) . '</option></select> ';
		submit_button( __( 'Entwurf erzeugen', 'bid-core' ), 'primary', 'submit', false );
		echo '<p class="description">' . esc_html__( 'Dauert bis zu einer Minute. Jeder Klick erzeugt genau ein Bild.', 'bid-core' ) . '</p></form>';

		$drafts = Images::drafts( $target );
		if ( array() === $drafts ) {
			return;
		}
		echo '<h3>' . esc_html__( '3. Prüfen und freigeben', 'bid-core' ) . '</h3>';
		self::form_open( 'approve', $target );
		echo '<div style="display:flex;flex-wrap:wrap;gap:16px">';
		foreach ( $drafts as $index => $draft ) {
			echo '<label style="display:block;max-width:420px"><input type="radio" name="bid_draft" value="' . esc_attr( (string) $draft ) . '"' . checked( 0, $index, false ) . ' /> ' . wp_kses_post( wp_get_attachment_image( $draft, 'medium_large', false, array( 'style' => 'width:100%;height:auto' ) ) ) . '</label>';
		}
		echo '</div><p><label>' . esc_html__( 'Alt-Text', 'bid-core' ) . ' <input type="text" name="bid_alt" class="regular-text" value="' . esc_attr( $target->title ) . '" /></label></p>';
		submit_button( __( 'Ausgewählten Entwurf freigeben', 'bid-core' ), 'primary', 'submit', false );
		echo '</form><p>';
		foreach ( $drafts as $index => $draft ) {
			self::form_open( 'discard', $target );
			echo '<input type="hidden" name="bid_draft" value="' . esc_attr( (string) $draft ) . '" />';
			/* translators: %d: Nummer des Entwurfs. */
			submit_button( sprintf( __( 'Entwurf %d verwerfen', 'bid-core' ), $index + 1 ), 'delete small', 'submit', false );
			echo '</form>';
		}
		echo '</p>';
	}
}
