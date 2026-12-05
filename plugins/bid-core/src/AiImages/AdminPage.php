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
		add_action( 'admin_post_bid_ki_batch_start', array( self::class, 'handle_batch_start' ) );
		add_action( 'admin_post_bid_ki_batch_stop', array( self::class, 'handle_batch_stop' ) );
		add_action( 'admin_post_bid_ki_approve_all', array( self::class, 'handle_approve_all' ) );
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
		$quality = Generator::sanitize_quality( isset( $_POST['bid_quality'] ) ? sanitize_key( wp_unslash( $_POST['bid_quality'] ) ) : 'medium' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard_batch() geprüft. // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard() geprüft.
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
	 * Rechte und Nonce für Stapel-Aktionen prüfen.
	 *
	 * @param string $task Aufgabe.
	 */
	private static function guard_batch( string $task ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-core' ), 403 );
		}
		check_admin_referer( 'bid_ki_' . $task );
	}

	/**
	 * Zurück zur Liste mit Meldung.
	 *
	 * @param string $message Meldung.
	 * @param bool   $error   Fehler.
	 */
	private static function back_to_list( string $message, bool $error = false ): never {
		set_transient(
			'bid_ki_msg_' . get_current_user_id(),
			array(
				'text'  => $message,
				'error' => $error,
			),
			120
		);
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Stapel starten: nächste 10, nächste 20 oder alle offenen Bildplätze.
	 */
	public static function handle_batch_start(): void {
		self::guard_batch( 'batch_start' );
		$scope   = isset( $_POST['bid_scope'] ) ? sanitize_key( wp_unslash( $_POST['bid_scope'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard_batch() geprüft.
		$limit   = isset( $_POST['bid_limit'] ) ? absint( wp_unslash( $_POST['bid_limit'] ) ) : 10; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard_batch() geprüft.
		$quality = Generator::sanitize_quality( isset( $_POST['bid_quality'] ) ? sanitize_key( wp_unslash( $_POST['bid_quality'] ) ) : 'medium' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard_batch() geprüft.
		$auto    = ! empty( $_POST['bid_auto'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in guard_batch() geprüft.
		if ( null === Generator::key() ) {
			self::back_to_list( __( 'Der OpenAI-Schlüssel fehlt in wp-config.php (BID_OPENAI_KEY).', 'bid-core' ), true );
		}
		$keys = Batch::select( Batch::rows(), $scope, in_array( $limit, array( 10, 20 ), true ) ? $limit : 0 );
		if ( array() === $keys ) {
			self::back_to_list( __( 'Es gibt keine offenen Bildplätze mit Motiv in diesem Bereich.', 'bid-core' ), true );
		}
		if ( ! Generator::within_budget( 1, $quality ) ) {
			self::back_to_list( __( 'Das Monatsbudget für KI-Bilder ist erreicht.', 'bid-core' ), true );
		}
		Batch::start( $keys, $quality, $auto );
		/* translators: %d: Anzahl Bilder. */
		self::back_to_list( sprintf( _n( 'Stapel gestartet: %d Bild.', 'Stapel gestartet: %d Bilder.', count( $keys ), 'bid-core' ), count( $keys ) ) );
	}

	/**
	 * Stapel anhalten.
	 */
	public static function handle_batch_stop(): void {
		self::guard_batch( 'batch_stop' );
		Batch::stop( 'user' );
		self::back_to_list( __( 'Stapel angehalten. Fertige Bilder bleiben erhalten.', 'bid-core' ) );
	}

	/**
	 * Sammelfreigabe: alle wartenden Entwürfe auf einmal freigeben (Wunsch des Inhabers vom 05.12.2026).
	 * Die Kennzeichnung „KI“ auf der Seite bleibt, sie hängt am Bild, nicht an der Prüfung.
	 */
	public static function handle_approve_all(): void {
		self::guard_batch( 'approve_all' );
		$count = Images::approve_all();
		if ( 0 === $count ) {
			self::back_to_list( __( 'Es gibt keine Entwürfe zum Freigeben.', 'bid-core' ), true );
		}
		/* translators: %d: Anzahl Bilder. */
		self::back_to_list( sprintf( _n( '%d Bild freigegeben.', '%d Bilder freigegeben.', $count, 'bid-core' ), $count ) );
	}

	/**
	 * Knopf „Alle freigeben“ mit Sicherheitsabfrage, nur wenn Entwürfe warten.
	 */
	private static function render_approve_all(): void {
		$pending = Images::pending_count();
		if ( 0 === $pending ) {
			return;
		}
		/* translators: %d: Anzahl Entwürfe. */
		$question = sprintf( _n( '%d Entwurf ohne weitere Prüfung freigeben? Das Bild erscheint danach auf der Seite (mit KI-Kennzeichnung).', '%d Entwürfe ohne weitere Prüfung freigeben? Die Bilder erscheinen danach auf der Seite (mit KI-Kennzeichnung).', $pending, 'bid-core' ), $pending );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 12px" onsubmit="return window.confirm(this.dataset.question);" data-question="' . esc_attr( $question ) . '">';
		wp_nonce_field( 'bid_ki_approve_all' );
		echo '<input type="hidden" name="action" value="bid_ki_approve_all" />';
		/* translators: %d: Anzahl Entwürfe. */
		submit_button( sprintf( _n( '%d Entwurf freigeben', 'Alle %d Entwürfe freigeben', $pending, 'bid-core' ), $pending ), 'primary', 'submit', false );
		echo ' <span class="description">' . esc_html__( 'Gibt alle wartenden Entwürfe auf einmal frei. Einzelne Bilder lassen sich danach jederzeit über „Bild bearbeiten“ ersetzen.', 'bid-core' ) . '</span>';
		echo '</form>';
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
	 * Status eines Bildplatzes für die Liste.
	 *
	 * @param Target   $target Ziel.
	 * @param string[] $queue  Warteschlange.
	 * @return array{0: string, 1: string} Text und Farbe.
	 */
	private static function status( Target $target, array $queue ): array {
		if ( array() !== Images::drafts( $target ) ) {
			return array( __( 'Entwurf prüfen', 'bid-core' ), '#614200' );
		}
		if ( $target->image_id() > 0 ) {
			return array( __( 'Freigegeben', 'bid-core' ), '#00450c' );
		}
		if ( in_array( $target->key(), $queue, true ) ) {
			return array( __( 'In der Warteschlange', 'bid-core' ), '#0a4b78' );
		}
		if ( '' === Images::motif( $target ) ) {
			return array( __( 'Motiv fehlt', 'bid-core' ), '#8a2424' );
		}
		if ( '' !== Images::error( $target ) ) {
			return array( __( 'Fehlgeschlagen', 'bid-core' ), '#8a2424' );
		}
		return array( __( 'Offen', 'bid-core' ), '#50575e' );
	}

	/**
	 * Kasten „Bilder im Stapel erzeugen“.
	 */
	private static function render_batch(): void {
		$state = Batch::state();
		$rows  = Batch::rows();
		$open  = count( Batch::select( $rows, 'all', 0 ) );
		$cost  = Generator::COST_CENT['medium'];
		echo '<div class="card" style="max-width:none;padding:16px 20px;margin:16px 0">';
		echo '<h2 style="margin-top:0">' . esc_html__( 'Bilder im Stapel erzeugen', 'bid-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Der Stapel erzeugt ein Bild nach dem anderen mit den hinterlegten Motiven und hält automatisch an, wenn das Monatsbudget erreicht ist. Er läuft im Hintergrund weiter. Führt der Server keine Hintergrundaufgaben aus, geht es weiter, solange diese Seite offen ist.', 'bid-core' ) . '</p>';
		$status = Batch::status_text( $state );
		if ( '' !== $status ) {
			echo '<div class="notice notice-info inline" style="margin:12px 0"><p><span data-bid-batch-status>' . esc_html( $status ) . '</span>';
			if ( Batch::running() ) {
				echo ' ';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				wp_nonce_field( 'bid_ki_batch_stop' );
				echo '<input type="hidden" name="action" value="bid_ki_batch_stop" />';
				submit_button( __( 'Anhalten', 'bid-core' ), 'link', 'submit', false );
				echo '</form>';
			}
			echo '</p></div>';
		}
		if ( Batch::running() ) {
			self::render_batch_script();
			echo '</div>';
			return;
		}
		if ( 0 === $open ) {
			echo '<p><strong>' . esc_html__( 'Alle Bildplätze mit Motiv haben ein Bild oder einen Entwurf.', 'bid-core' ) . '</strong></p></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'bid_ki_batch_start' );
		echo '<input type="hidden" name="action" value="bid_ki_batch_start" />';
		echo '<p style="display:flex;flex-wrap:wrap;gap:16px;align-items:center">';
		echo '<label>' . esc_html__( 'Bildplätze', 'bid-core' ) . ' <select name="bid_scope">';
		foreach ( array(
			'all'    => __( 'Produktwelten und Hauptkategorien', 'bid-core' ),
			'worlds' => __( 'Nur Produktwelten', 'bid-core' ),
			'terms'  => __( 'Nur Hauptkategorien', 'bid-core' ),
		) as $value => $label ) {
			/* translators: 1: Bereich, 2: Anzahl offen. */
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( sprintf( __( '%1$s (%2$d offen)', 'bid-core' ), $label, count( Batch::select( $rows, $value, 0 ) ) ) ) . '</option>';
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'Qualität', 'bid-core' ) . ' <select name="bid_quality"><option value="medium">' . esc_html( sprintf( /* translators: %s: Betrag. */ __( 'Mittel, ca. %s je Bild', 'bid-core' ), self::euro( Generator::COST_CENT['medium'] ) ) ) . '</option><option value="high">' . esc_html( sprintf( /* translators: %s: Betrag. */ __( 'Hoch, ca. %s je Bild', 'bid-core' ), self::euro( Generator::COST_CENT['high'] ) ) ) . '</option></select></label>';
		echo '<label><input type="checkbox" name="bid_auto" value="1" /> ' . esc_html__( 'Entwürfe ohne Prüfung direkt freigeben', 'bid-core' ) . '</label>';
		echo '</p><p style="display:flex;flex-wrap:wrap;gap:8px">';
		foreach ( array( 10, 20 ) as $limit ) {
			if ( $open > $limit ) {
				/* translators: 1: Anzahl, 2: Betrag. */
				echo '<button type="submit" class="button" name="bid_limit" value="' . esc_attr( (string) $limit ) . '">' . esc_html( sprintf( __( 'Nächste %1$d erzeugen (ca. %2$s)', 'bid-core' ), $limit, self::euro( $limit * $cost ) ) ) . '</button>';
			}
		}
		/* translators: 1: Anzahl, 2: Betrag. */
		echo '<button type="submit" class="button button-primary" name="bid_limit" value="0">' . esc_html( sprintf( __( 'Alle %1$d offenen erzeugen (ca. %2$s)', 'bid-core' ), $open, self::euro( $open * $cost ) ) ) . '</button>';
		echo '</p><p class="description">' . esc_html__( 'Die Beträge gelten für mittlere Qualität und alle Bereiche. Ohne Haken landet jedes Bild als Entwurf in der Liste und wartet auf deine Freigabe.', 'bid-core' ) . '</p></form></div>';
	}

	/**
	 * Treibt den Stapel an, solange die Seite offen ist, und lädt sie neu, wenn er fertig ist.
	 */
	private static function render_batch_script(): void {
		$config = array(
			'url'    => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( Batch::AJAX ),
			'action' => Batch::AJAX,
		);
		$js     = '(function(c){var el=document.querySelector("[data-bid-batch-status]");function step(){var b=new FormData();b.append("action",c.action);b.append("_ajax_nonce",c.nonce);fetch(c.url,{method:"POST",body:b,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(r){if(!r||!r.success){setTimeout(step,30000);return;}if(el){el.textContent=r.data.text;}if(r.data.more){setTimeout(step,3000);}else{location.reload();}}).catch(function(){setTimeout(step,30000);});}setTimeout(step,1500);})(' . wp_json_encode( $config ) . ');';
		wp_print_inline_script_tag( $js );
	}

	/**
	 * Liste aller Bildplätze.
	 */
	private static function render_list(): void {
		self::render_batch();
		self::render_approve_all();
		$queue = Batch::state()['queue'];
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Bild', 'bid-core' ) . '</th><th>' . esc_html__( 'Ziel', 'bid-core' ) . '</th><th>' . esc_html__( 'Motiv', 'bid-core' ) . '</th><th>' . esc_html__( 'Status', 'bid-core' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Images::targets() as $target ) {
			$thumb  = $target->image_id();
			$drafts = Images::drafts( $target );
			$shown  = $thumb > 0 ? $thumb : ( $drafts[0] ?? 0 );
			$status = self::status( $target, $queue );
			echo '<tr><td style="width:96px">' . ( $shown > 0 ? wp_kses_post( wp_get_attachment_image( $shown, array( 80, 54 ) ) ) : '<span style="color:#999">' . esc_html__( 'fehlt', 'bid-core' ) . '</span>' ) . '</td>';
			echo '<td><strong>' . esc_html( $target->title ) . '</strong><br /><span style="color:#666">' . esc_html( $target->label ) . '</span></td>';
			$motif = Images::motif( $target );
			echo '<td>' . ( '' !== $motif ? esc_html( wp_trim_words( $motif, 14 ) ) : '<span style="color:#666">' . esc_html__( 'Noch kein Motiv. Unter „Bild bearbeiten“ eintragen.', 'bid-core' ) . '</span>' ) . '</td>';
			echo '<td><span style="font-weight:600;color:' . esc_attr( $status[1] ) . '">' . esc_html( $status[0] ) . '</span>';
			$error = $thumb <= 0 && array() === $drafts ? Images::error( $target ) : '';
			if ( '' !== $error ) {
				echo '<br /><span style="color:#8a2424;font-size:12px">' . esc_html( $error ) . '</span>';
			}
			echo '</td>';
			echo '<td><a class="button" href="' . esc_url( self::url( $target->key() ) ) . '">' . esc_html( array() !== $drafts ? __( 'Prüfen', 'bid-core' ) : __( 'Bild bearbeiten', 'bid-core' ) ) . '</a></td></tr>';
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
			echo '<p>' . esc_html__( 'Dieses Bild erscheint im Kopf der Kategorie und auf ihrer Karte in der Produktwelt.', 'bid-core' ) . '</p>';
		}
		$thumb = $target->image_id();
		if ( $thumb > 0 ) {
			echo '<p>' . esc_html__( 'Aktuelles Bild:', 'bid-core' ) . '</p>' . wp_kses_post( wp_get_attachment_image( $thumb, 'medium' ) );
		}

		$error = Images::error( $target );
		if ( '' !== $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Letzter Versuch fehlgeschlagen:', 'bid-core' ) . ' ' . esc_html( $error ) . '</p></div>';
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
