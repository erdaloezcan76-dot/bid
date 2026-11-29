<?php
/**
 * Admin-Seite „Partner-Feeds“.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Feeds;

/**
 * Importabstand einstellen, Zustand je Partner sehen, Import von Hand starten.
 *
 * Feed-Adressen werden hier bewusst weder angezeigt noch eingegeben (Zugangsdaten nur in wp-config.php).
 */
final class AdminPage {

	private const SLUG   = 'bid-feeds';
	private const CAP    = 'bid_manage';
	private const ACTION = 'bid_feeds_save';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 16 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Untermenü.
	 */
	public static function menu(): void {
		add_submenu_page( 'bid', __( 'Partner-Feeds', 'bid-sources' ), __( 'Feeds', 'bid-sources' ), self::CAP, self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Formulare verarbeiten.
	 */
	public static function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-sources' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$task   = isset( $_POST['bid_task'] ) ? sanitize_key( wp_unslash( $_POST['bid_task'] ) ) : '';
		$notice = '';

		if ( 'interval' === $task ) {
			$hours = isset( $_POST['interval'] ) ? absint( wp_unslash( $_POST['interval'] ) ) : Source::DEFAULT_INTERVAL;
			update_option( Source::OPTION_INTERVAL, max( 1, min( 168, $hours ) ), false );
			$notice = __( 'Importabstand gespeichert.', 'bid-sources' );
		} elseif ( 'import' === $task ) {
			$slug    = isset( $_POST['partner'] ) ? sanitize_key( wp_unslash( $_POST['partner'] ) ) : '';
			$message = Importer::start( $slug );
			$notice  = '' === $message ? __( 'Import gestartet. Er läuft im Hintergrund weiter.', 'bid-sources' ) : $message;
		}

		set_transient( 'bid_feeds_notice_' . get_current_user_id(), $notice, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Seite ausgeben.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$notice = get_transient( 'bid_feeds_notice_' . get_current_user_id() );
		delete_transient( 'bid_feeds_notice_' . get_current_user_id() );

		echo '<div class="wrap"><h1>' . esc_html__( 'Partner-Feeds', 'bid-sources' ) . '</h1>';
		if ( is_string( $notice ) && '' !== $notice ) {
			echo '<div class="notice notice-info"><p>' . esc_html( $notice ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Partner werden unter „Partner“ angelegt und eingeschaltet. Die Feed-Adresse enthält meist einen persönlichen Schlüssel und steht deshalb nur in wp-config.php.', 'bid-sources' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="interval" />';
		echo '<p><label>' . esc_html__( 'Importabstand in Stunden', 'bid-sources' ) . ' <input type="number" min="1" max="168" name="interval" value="' . esc_attr( (string) Source::interval_hours() ) . '" /></label> ';
		submit_button( __( 'Speichern', 'bid-sources' ), 'secondary', 'submit', false );
		echo '</p></form>';

		$partners = Source::partners( false );
		if ( array() === $partners ) {
			echo '<p>' . esc_html__( 'Noch kein Partner mit Feed angelegt.', 'bid-sources' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Partner', 'bid-sources' ), __( 'Feed-Adresse', 'bid-sources' ), __( 'Zustand', 'bid-sources' ), __( 'Artikel', 'bid-sources' ), __( 'Letzter Lauf', 'bid-sources' ), '' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $partners as $partner ) {
			$status = Importer::status( $partner['slug'] );
			$has    = '' !== Source::url( $partner['slug'] );
			echo '<tr><td><strong>' . esc_html( $partner['name'] ) . '</strong><br /><code>' . esc_html( $partner['slug'] ) . '</code> · ' . esc_html( $partner['network'] ) . ( $partner['enabled'] ? '' : ' · ' . esc_html__( 'aus', 'bid-sources' ) ) . '</td>';
			echo '<td>' . ( $has ? esc_html__( 'hinterlegt', 'bid-sources' ) : esc_html__( 'fehlt:', 'bid-sources' ) . ' <code>' . esc_html( Source::constant_name( $partner['slug'] ) ) . '</code>' ) . '</td>';
			echo '<td>' . esc_html( self::state_label( (string) ( $status['state'] ?? '' ) ) ) . ( '' !== (string) ( $status['message'] ?? '' ) ? '<br /><small>' . esc_html( (string) $status['message'] ) . '</small>' : '' ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( Store::count( $partner['slug'] ) ) );
			if ( isset( $status['read'] ) ) {
				/* translators: 1: gelesen, 2: gespeichert, 3: verworfen, 4: entfernt. */
				echo '<br /><small>' . esc_html( sprintf( __( '%1$d gelesen, %2$d gespeichert, %3$d verworfen, %4$d entfernt', 'bid-sources' ), (int) $status['read'], (int) ( $status['saved'] ?? 0 ), (int) ( $status['rejected'] ?? 0 ), (int) ( $status['removed'] ?? 0 ) ) ) . '</small>';
			}
			echo '</td><td>' . esc_html( (int) ( $status['started'] ?? 0 ) > 0 ? wp_date( 'd.m.Y H:i', (int) $status['started'] ) : '–' ) . '</td><td>';
			if ( $has && $partner['enabled'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( self::ACTION );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="import" /><input type="hidden" name="partner" value="' . esc_attr( $partner['slug'] ) . '" />';
				submit_button( __( 'Jetzt importieren', 'bid-sources' ), 'small', 'submit', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		$by_world = Store::count_by_world();
		if ( array() !== $by_world ) {
			echo '<h2>' . esc_html__( 'Artikel je Produktwelt', 'bid-sources' ) . '</h2>';
			echo '<p>' . esc_html__( 'Zuordnung über die Feed-Regeln der Welten (BrauchIchDoch → Produktwelten). Artikel ohne Welt erscheinen in keiner Welt.', 'bid-sources' ) . '</p>';
			echo '<table class="widefat striped" style="max-width:500px"><tbody>';
			foreach ( $by_world as $world => $count ) {
				echo '<tr><td>' . esc_html( '' === $world ? __( 'ohne Welt', 'bid-sources' ) : $world ) . '</td><td>' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * Lesbarer Zustand.
	 *
	 * @param string $state Zustand.
	 */
	public static function state_label( string $state ): string {
		return match ( $state ) {
			Importer::RUNNING => __( 'läuft', 'bid-sources' ),
			Importer::DONE    => __( 'fertig', 'bid-sources' ),
			Importer::FAILED  => __( 'Fehler', 'bid-sources' ),
			default           => __( 'noch nicht gelaufen', 'bid-sources' ),
		};
	}
}
