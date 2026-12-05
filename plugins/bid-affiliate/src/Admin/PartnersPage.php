<?php
/**
 * Admin-Seite „Partner und Vergütung“.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Admin;

use BrauchIchDoch\Affiliate\Domain\Partner;
use BrauchIchDoch\Affiliate\Domain\PartnerStore;
use BrauchIchDoch\Affiliate\Domain\Rate;

/**
 * Partner anlegen, schalten und Vergütungssätze pflegen.
 */
final class PartnersPage {

	private const SLUG   = 'bid-partners';
	private const CAP    = 'bid_manage';
	private const ACTION = 'bid_partners_save';

	/**
	 * Konstruktor.
	 *
	 * @param PartnerStore $store Speicher.
	 */
	public function __construct( private readonly PartnerStore $store ) {}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 15 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Untermenü.
	 */
	public function menu(): void {
		add_submenu_page( 'bid', __( 'Partner und Vergütung', 'bid-affiliate' ), __( 'Partner', 'bid-affiliate' ), self::CAP, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Formulare verarbeiten.
	 */
	public function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-affiliate' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$task = isset( $_POST['bid_task'] ) ? sanitize_key( wp_unslash( $_POST['bid_task'] ) ) : '';

		switch ( $task ) {
			case 'partner':
				$raw     = isset( $_POST['partner'] ) ? (array) wp_unslash( $_POST['partner'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Partner::from_array bereinigt jedes Feld.
				$partner = Partner::from_array( $raw );
				if ( null !== $partner ) {
					$this->store->save( $partner );
				}
				break;
			case 'partner_delete':
				$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
				$this->store->delete( $slug );
				break;
			case 'rate':
				$raw = isset( $_POST['rate'] ) ? (array) wp_unslash( $_POST['rate'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rate::sanitize bereinigt jedes Feld.
				$this->store->add_rate( $raw );
				break;
			case 'rate_delete':
				$this->store->delete_rate( isset( $_POST['index'] ) ? absint( $_POST['index'] ) : -1 );
				break;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Partner und Vergütung', 'bid-affiliate' ) . '</h1>';
		echo '<p>' . esc_html__( 'Neue Partner sind ausgeschaltet. Vor dem Einschalten auf der öffentlichen Seite Recht und Vertrag prüfen. Zugangsdaten gehören nie hierher, sondern in wp-config.php.', 'bid-affiliate' ) . '</p>';

		echo '<h2>' . esc_html__( 'Partner', 'bid-affiliate' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Name', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Netzwerk', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Aktiv', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Preise', 'bid-affiliate' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $this->store->all() as $partner ) {
			echo '<tr><td>' . esc_html( $partner->name ) . ' <code>' . esc_html( $partner->slug ) . '</code></td><td>' . esc_html( $partner->network ) . '</td>';
			echo '<td>' . ( $partner->enabled ? '✓' : '–' ) . '</td>';
			echo '<td>' . esc_html( $partner->is_amazon() ? __( 'nie (Amazon)', 'bid-affiliate' ) : ( $partner->show_prices ? __( 'an', 'bid-affiliate' ) : __( 'aus', 'bid-affiliate' ) ) ) . '</td><td>';
			$this->toggle_form( $partner );
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Partner anlegen oder ändern', 'bid-affiliate' ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="bid_task" value="partner">';
		echo '<p><input name="partner[slug]" placeholder="' . esc_attr__( 'schluessel', 'bid-affiliate' ) . '" required> <input name="partner[name]" placeholder="' . esc_attr__( 'Name', 'bid-affiliate' ) . '" required> <select name="partner[network]">';
		foreach ( Partner::NETWORKS as $network ) {
			echo '<option value="' . esc_attr( $network ) . '">' . esc_html( $network ) . '</option>';
		}
		echo '</select> <label><input type="checkbox" name="partner[enabled]" value="1"> ' . esc_html__( 'aktiv', 'bid-affiliate' ) . '</label> <label><input type="checkbox" name="partner[show_prices]" value="1"> ' . esc_html__( 'Preise zeigen (nie bei Amazon)', 'bid-affiliate' ) . '</label> ';
		submit_button( __( 'Speichern', 'bid-affiliate' ), 'secondary', 'submit', false );
		echo '</p></form>';

		/**
		 * Weitere Abschnitte auf der Partnerseite (z. B. Partner in allen Welten freischalten, bid-catalog).
		 *
		 * @param list<array<string, mixed>> $partners Partner als Arrays.
		 */
		do_action( 'bid_affiliate_partners_page', array_map( static fn( Partner $p ): array => $p->to_array(), $this->store->all() ) );

		$this->render_rates();
		echo '</div>';
	}

	/**
	 * Schalter für einen Partner.
	 *
	 * @param Partner $partner Partner.
	 */
	private function toggle_form( Partner $partner ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( self::ACTION );
		$data            = $partner->to_array();
		$data['enabled'] = ! $partner->enabled;
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="bid_task" value="partner">';
		foreach ( $data as $key => $value ) {
			if ( is_bool( $value ) ) {
				if ( $value ) {
					echo '<input type="hidden" name="partner[' . esc_attr( $key ) . ']" value="1">';
				}
				continue;
			}
			echo '<input type="hidden" name="partner[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $value ) . '">';
		}
		submit_button( $partner->enabled ? __( 'Ausschalten', 'bid-affiliate' ) : __( 'Einschalten', 'bid-affiliate' ), 'small', 'submit', false );
		echo '</form>';
	}

	/**
	 * Vergütungssätze.
	 */
	private function render_rates(): void {
		echo '<h2>' . esc_html__( 'Vergütungssätze', 'bid-affiliate' ) . '</h2>';
		echo '<p>' . esc_html__( 'Nur für Schätzungen, solange keine Netzwerkzahlen vorliegen. Maßgeblich sind immer die Berichte der Netzwerke. Einträge älter als 90 Tage werden markiert.', 'bid-affiliate' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Partner', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Bereich', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Neukunde', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Bestandskunde', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Cookie (Tage)', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Quelle', 'bid-affiliate' ) . '</th><th>' . esc_html__( 'Geprüft am', 'bid-affiliate' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $this->store->rates() as $index => $rate ) {
			$stale = Rate::is_stale( (string) $rate['checked_at'], time() );
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s %%</td><td>%4$s %%</td><td>%5$d</td><td>%6$s</td><td>%7$s%8$s</td><td>',
				esc_html( (string) $rate['partner'] ),
				esc_html( (string) $rate['scope'] ),
				esc_html( number_format_i18n( (float) $rate['rate_new'], 2 ) ),
				esc_html( number_format_i18n( (float) $rate['rate_existing'], 2 ) ),
				(int) $rate['cookie_days'],
				esc_html( (string) $rate['source'] ),
				esc_html( (string) $rate['checked_at'] ),
				$stale ? ' <strong style="color:#9a6700">' . esc_html__( 'neu prüfen', 'bid-affiliate' ) . '</strong>' : ''
			);
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::ACTION );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="bid_task" value="rate_delete"><input type="hidden" name="index" value="' . (int) $index . '">';
			submit_button( __( 'Entfernen', 'bid-affiliate' ), 'small', 'submit', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="bid_task" value="rate">';
		echo '<input name="rate[partner]" placeholder="amazon" required size="10"> <input name="rate[scope]" placeholder="' . esc_attr__( 'z. B. Bekleidung', 'bid-affiliate' ) . '"> <input name="rate[rate_new]" placeholder="8" size="5"> <input name="rate[rate_existing]" placeholder="8" size="5"> <input name="rate[cookie_days]" placeholder="1" size="4"> <input name="rate[source]" placeholder="' . esc_attr__( 'Quelle (Link)', 'bid-affiliate' ) . '"> <input type="date" name="rate[checked_at]" required> <input name="rate[notes]" placeholder="' . esc_attr__( 'Besonderheiten', 'bid-affiliate' ) . '"> ';
		submit_button( __( 'Satz hinzufügen', 'bid-affiliate' ), 'secondary', 'submit', false );
		echo '</p></form>';
	}
}
