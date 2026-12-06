<?php
/**
 * Admin-Seite „Google-Freigabe“ (ADR-0012).
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

use BrauchIchDoch\Catalog\Domain\WorldRepository;

/**
 * Einstellungen, Fortschritt, Vorschau der nächsten Charge und Knöpfe für Hand-Freigaben.
 */
final class RolloutPage {

	public const PAGE = 'bid-rollout';

	private const RELEASE = 'bid_rollout_release';
	private const RESET   = 'bid_rollout_reset';
	private const PREVIEW = 30;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 31 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_' . self::RELEASE, array( $this, 'release' ) );
		add_action( 'admin_post_' . self::RESET, array( $this, 'reset' ) );
	}

	/**
	 * Einstellung registrieren.
	 */
	public function register_setting(): void {
		register_setting(
			self::PAGE,
			Rollout::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => static function ( mixed $value ): array {
					delete_transient( 'bid_rollout_queue' );
					return Rollout::merge( is_array( $value ) ? $value : array() );
				},
			)
		);
	}

	/**
	 * Menüpunkt.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'Google-Freigabe', 'bid-catalog' ), __( 'Google-Freigabe', 'bid-catalog' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Charge von Hand freigeben.
	 */
	public function release(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-catalog' ) );
		}
		check_admin_referer( self::RELEASE );
		$size  = isset( $_POST['bid_count'] ) ? absint( $_POST['bid_count'] ) : Rollout::settings()['batch'];
		$count = Rollout::release_batch( min( 1000, max( 1, $size ) ), 'manual' );
		wp_safe_redirect( add_query_arg( 'bid_released', $count, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Alle Freigaben zurücknehmen.
	 */
	public function reset(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-catalog' ) );
		}
		check_admin_referer( self::RESET );
		$count = Rollout::reset();
		wp_safe_redirect( add_query_arg( 'bid_reset', $count, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Rollout::settings();
		$name  = Rollout::OPTION;
		$queue = Rollout::queue( isset( $_GET['bid_fresh'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		$total = $queue['released'] + $queue['held'];
		$live  = 'production' === wp_get_environment_type();
		$last  = (int) get_option( Rollout::OPTION_LAST, 0 );

		echo '<div class="wrap"><h1>' . esc_html__( 'Google-Freigabe', 'bid-catalog' ) . '</h1>';
		echo '<p>' . esc_html__( 'Beiträge, Durchblicke und Kollektionen gehen in Chargen an Suchmaschinen, die wichtigsten zuerst. Noch nicht freigegebene Inhalte tragen „noindex, follow“ und fehlen in der Sitemap, bleiben für Besucher aber normal erreichbar. Startseite, Seiten, Welten und Kategorien sind immer freigegeben.', 'bid-catalog' ) . '</p>';
		if ( isset( $_GET['bid_released'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
			/* translators: %d: Anzahl. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( '%d Inhalte freigegeben. Sie stehen jetzt in der Sitemap.', 'bid-catalog' ), absint( $_GET['bid_released'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		}
		if ( isset( $_GET['bid_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
			/* translators: %d: Anzahl. */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( '%d Freigaben zurückgenommen.', 'bid-catalog' ), absint( $_GET['bid_reset'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		}
		if ( ! $live ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Testumgebung: Die ganze Seite trägt noindex und hat keine Sitemap. Automatische Chargen starten erst in der Produktion, die erste gleich nach dem Livegang.', 'bid-catalog' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Fortschritt', 'bid-catalog' ) . '</h2>';
		$percent = $total > 0 ? (int) round( 100 * $queue['released'] / $total ) : 0;
		/* translators: 1: freigegeben, 2: gesamt, 3: Prozent. */
		echo '<p><strong>' . esc_html( sprintf( __( '%1$d von %2$d Inhalten freigegeben (%3$d %%)', 'bid-catalog' ), $queue['released'], $total, $percent ) ) . '</strong></p>';
		echo '<div style="max-width:600px;height:12px;background:#e5e5e5;border-radius:6px;overflow:hidden"><div style="height:12px;width:' . esc_attr( (string) $percent ) . '%;background:#2271b1"></div></div>';
		echo '<ul>';
		/* translators: %d: Anzahl. */
		echo '<li>' . esc_html( sprintf( __( 'In der Warteschlange: %d', 'bid-catalog' ), $queue['held'] ) ) . '</li>';
		/* translators: %d: Anzahl. */
		echo '<li>' . esc_html( sprintf( __( 'Ausgenommen (zurückgehalten, noindex von Hand oder zu kurz): %d', 'bid-catalog' ), $queue['excluded'] ) ) . '</li>';
		/* translators: %d: Anzahl. */
		echo '<li>' . esc_html( sprintf( __( 'Wartet auf unveröffentlichte Welt: %d', 'bid-catalog' ), $queue['waiting_world'] ) ) . '</li>';
		if ( $s['enabled'] && $s['auto'] && $queue['held'] > 0 ) {
			$next    = $last > 0 ? $last + $s['interval'] * DAY_IN_SECONDS - HOUR_IN_SECONDS : 0;
			$batches = (int) ceil( $queue['held'] / $s['batch'] );
			$when    = $live ? ( $next > time() ? wp_date( 'd.m.Y, H:i', $next ) : __( 'mit der nächsten stündlichen Prüfung', 'bid-catalog' ) ) : __( 'nach dem Livegang', 'bid-catalog' );
			/* translators: 1: Anzahl, 2: Zeitpunkt. */
			echo '<li>' . esc_html( sprintf( __( 'Nächste Charge: %1$d Inhalte, %2$s', 'bid-catalog' ), min( $s['batch'], $queue['held'] ), $when ) ) . '</li>';
			/* translators: 1: Chargen, 2: Tage. */
			echo '<li>' . esc_html( sprintf( __( 'Rest bei diesen Einstellungen: %1$d Chargen, etwa %2$d Tage', 'bid-catalog' ), $batches, max( 0, ( $batches - 1 ) * $s['interval'] ) ) ) . '</li>';
		}
		echo '</ul>';

		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<h2>' . esc_html__( 'Einstellungen', 'bid-catalog' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Gestaffelte Freigabe', 'bid-catalog' ) . '</th><td><input type="hidden" name="' . esc_attr( $name ) . '[enabled]" value="0" /><label><input type="checkbox" name="' . esc_attr( $name ) . '[enabled]" value="1" ' . checked( $s['enabled'], true, false ) . ' /> ' . esc_html__( 'An. Aus heißt: alle Inhalte sofort indexierbar und in der Sitemap.', 'bid-catalog' ) . '</label></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Automatik', 'bid-catalog' ) . '</th><td><input type="hidden" name="' . esc_attr( $name ) . '[auto]" value="0" /><label><input type="checkbox" name="' . esc_attr( $name ) . '[auto]" value="1" ' . checked( $s['auto'], true, false ) . ' /> ' . esc_html__( 'Chargen automatisch freigeben. Aus: nur von Hand mit dem Knopf unten.', 'bid-catalog' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="bid-rollout-batch">' . esc_html__( 'Inhalte je Charge', 'bid-catalog' ) . '</label></th><td><input type="number" min="10" max="1000" id="bid-rollout-batch" name="' . esc_attr( $name ) . '[batch]" value="' . esc_attr( (string) $s['batch'] ) . '" class="small-text" /></td></tr>';
		echo '<tr><th scope="row"><label for="bid-rollout-interval">' . esc_html__( 'Abstand in Tagen', 'bid-catalog' ) . '</label></th><td><input type="number" min="1" max="30" id="bid-rollout-interval" name="' . esc_attr( $name ) . '[interval]" value="' . esc_attr( (string) $s['interval'] ) . '" class="small-text" /><p class="description">' . esc_html__( 'Empfehlung für eine neue Domain: 200 Inhalte alle 3 Tage. Läuft die Indexierung in der Search Console gut, darf es mehr oder öfter sein.', 'bid-catalog' ) . '</p></td></tr>';
		echo '</table>';
		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'Von Hand freigeben', 'bid-catalog' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::RELEASE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RELEASE ) . '" />';
		echo '<p><label>' . esc_html__( 'Die nächsten', 'bid-catalog' ) . ' <input type="number" min="1" max="1000" name="bid_count" value="' . esc_attr( (string) $s['batch'] ) . '" class="small-text" /> ' . esc_html__( 'Inhalte der Warteschlange jetzt freigeben.', 'bid-catalog' ) . '</label> ';
		submit_button( __( 'Jetzt freigeben', 'bid-catalog' ), 'secondary', 'submit', false );
		echo '</p><p class="description">' . esc_html__( 'Zählt als Charge: Die nächste automatische folgt nach dem eingestellten Abstand. Einzelne Inhalte steuerst du im Editor im Kasten „Google-Freigabe“ (vorziehen, sofort, zurückhalten).', 'bid-catalog' ) . '</p></form>';

		echo '<h2>' . esc_html__( 'Die nächsten Inhalte in der Warteschlange', 'bid-catalog' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Rangfolge: von Hand Vorgezogene zuerst, dann reihum je Welt. Punkte: Durchblick 30, Kollektion 20, Beitrag 10; je Link von einem anderen Inhalt 3 (höchstens 30); je 150 Wörter 1 (höchstens 15); häufige Fragen 5.', 'bid-catalog' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&bid_fresh=1' ) ) . '">' . esc_html__( 'Neu berechnen', 'bid-catalog' ) . '</a></p>';
		$worlds = array();
		foreach ( ( new WorldRepository() )->all( false ) as $world ) {
			$worlds[ $world['id'] ] = $world['title'];
		}
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>#</th><th>' . esc_html__( 'Inhalt', 'bid-catalog' ) . '</th><th>' . esc_html__( 'Art', 'bid-catalog' ) . '</th><th>' . esc_html__( 'Welt', 'bid-catalog' ) . '</th><th>' . esc_html__( 'Punkte', 'bid-catalog' ) . '</th></tr></thead><tbody>';
		$repository = new WorldRepository();
		foreach ( array_slice( $queue['ids'], 0, self::PREVIEW ) as $index => $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$type  = get_post_type_object( $post->post_type );
			$world = $repository->world_id_of_post( $id );
			$pin   = 'pin' === (string) get_post_meta( $id, Rollout::META_MANUAL, true ) ? ' ★' : '';
			echo '<tr><td>' . esc_html( (string) ( $index + 1 ) ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>' . esc_html( $pin ) . '</td><td>' . esc_html( null !== $type ? (string) $type->labels->singular_name : $post->post_type ) . '</td><td>' . esc_html( $worlds[ $world ] ?? '–' ) . '</td><td>' . esc_html( (string) ( $queue['scores'][ $id ] ?? 0 ) ) . '</td></tr>';
		}
		if ( array() === $queue['ids'] ) {
			echo '<tr><td colspan="5">' . esc_html__( 'Die Warteschlange ist leer.', 'bid-catalog' ) . '</td></tr>';
		}
		echo '</tbody></table>';

		$log = get_option( Rollout::OPTION_LOG, array() );
		if ( is_array( $log ) && array() !== $log ) {
			echo '<h2>' . esc_html__( 'Bisherige Chargen', 'bid-catalog' ) . '</h2><table class="widefat striped" style="max-width:600px"><thead><tr><th>' . esc_html__( 'Zeitpunkt', 'bid-catalog' ) . '</th><th>' . esc_html__( 'Inhalte', 'bid-catalog' ) . '</th><th>' . esc_html__( 'Auslöser', 'bid-catalog' ) . '</th></tr></thead><tbody>';
			foreach ( array_reverse( $log ) as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				echo '<tr><td>' . esc_html( wp_date( 'd.m.Y, H:i', (int) ( $entry['time'] ?? 0 ) ) ) . '</td><td>' . esc_html( (string) (int) ( $entry['count'] ?? 0 ) ) . '</td><td>' . esc_html( 'auto' === ( $entry['mode'] ?? '' ) ? __( 'automatisch', 'bid-catalog' ) : __( 'von Hand', 'bid-catalog' ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html__( 'Zurücksetzen', 'bid-catalog' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( __( 'Wirklich alle Freigaben zurücknehmen? Nach dem Livegang verschwinden die Inhalte damit wieder aus Google.', 'bid-catalog' ) ) . '\');">';
		wp_nonce_field( self::RESET );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RESET ) . '" />';
		echo '<p class="description">' . esc_html__( 'Nimmt alle Freigaben zurück, z. B. nach Tests vor dem Livegang. Nach dem Livegang nicht benutzen.', 'bid-catalog' ) . '</p>';
		submit_button( __( 'Alle Freigaben zurücknehmen', 'bid-catalog' ), 'delete', 'submit', false );
		echo '</form></div>';
	}
}
