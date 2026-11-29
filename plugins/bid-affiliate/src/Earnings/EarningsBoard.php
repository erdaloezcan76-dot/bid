<?php
/**
 * Einnahmen-Übersicht: Tabelle, Awin-Abruf, Erfassung von Hand, Admin-Seite.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Earnings;

use BrauchIchDoch\Affiliate\Clicks\ClickSignal;
use BrauchIchDoch\Affiliate\Clicks\Clicks;
use BrauchIchDoch\Affiliate\Domain\PartnerStore;

/**
 * Bestätigte, offene und abgelehnte Provisionen stehen immer in getrennten Spalten.
 * Zugangsdaten für Awin nur aus wp-config.php oder Umgebungsvariablen, nie aus der Datenbank.
 */
final class EarningsBoard {

	public const IMPORT_HOOK   = 'bid_earnings_import';
	public const OPTION_STATUS = 'bid_earnings_import_status';

	private const SLUG   = 'bid-earnings';
	private const ACTION = 'bid_earnings_save';
	private const API    = 'https://api.awin.com/publishers/%s/transactions/';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::IMPORT_HOOK, array( self::class, 'import_awin' ) );
		if ( ! wp_next_scheduled( self::IMPORT_HOOK ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::IMPORT_HOOK );
		}
		if ( is_admin() ) {
			add_action( 'admin_init', array( self::class, 'maybe_install' ) );
			add_action( 'admin_menu', array( self::class, 'menu' ), 23 );
			add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		}
	}

	/**
	 * Tabellenname.
	 */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . Earnings::TABLE;
	}

	/**
	 * Tabelle anlegen oder anpassen.
	 */
	public static function maybe_install(): void {
		if ( get_option( Earnings::OPTION_DB ) === Earnings::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( Earnings::create_statement( $wpdb->prefix, $wpdb->get_charset_collate() ) );
		update_option( Earnings::OPTION_DB, Earnings::DB_VERSION, true );
	}

	/**
	 * Wert aus wp-config.php oder Umgebung.
	 *
	 * @param string $name Name der Konstante.
	 */
	private static function secret( string $name ): string {
		if ( defined( $name ) ) {
			return (string) constant( $name );
		}
		$env = getenv( $name );
		return is_string( $env ) ? $env : '';
	}

	/**
	 * Zeile speichern; mit Quelle ersetzt sie eine frühere Zeile derselben Quelle.
	 *
	 * @param array{partner: string, source_ref: string, day: string, status: string, commission_cents: int, currency: string, world: string, post_id: int} $row Bereinigte Zeile.
	 */
	public static function upsert( array $row ): void {
		global $wpdb;
		$table = self::table();
		$data  = $row + array( 'imported_at' => gmdate( 'Y-m-d H:i:s' ) );
		$id    = '' === $row['source_ref'] ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE partner = %s AND source_ref = %s', $table, $row['partner'], $row['source_ref'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle.
		if ( $id > 0 ) {
			$wpdb->update( $table, $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle.
		} else {
			$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle.
		}
	}

	/**
	 * Awin-Buchungen der letzten 31 Tage abrufen (höchster Zeitraum der Schnittstelle).
	 */
	public static function import_awin(): void {
		$token     = self::secret( 'BID_AWIN_API_TOKEN' );
		$publisher = self::secret( 'BID_AWIN_PUBLISHER_ID' );
		$partner   = '';
		foreach ( ( new PartnerStore() )->all() as $candidate ) {
			if ( 'awin' === $candidate->network ) {
				$partner = $candidate->slug;
				break;
			}
		}
		if ( '' === $token || 1 !== preg_match( '/^\d+$/', $publisher ) || '' === $partner ) {
			self::status( 'skipped', __( 'Kein Abruf: BID_AWIN_API_TOKEN und BID_AWIN_PUBLISHER_ID in wp-config.php setzen und einen Awin-Partner anlegen.', 'bid-affiliate' ) );
			return;
		}
		$url      = add_query_arg(
			array(
				'startDate' => gmdate( 'Y-m-d\T00:00:00', time() - 31 * DAY_IN_SECONDS ),
				'endDate'   => gmdate( 'Y-m-d\T23:59:59' ),
				'timezone'  => 'Europe/Berlin',
			),
			sprintf( self::API, $publisher )
		);
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$body     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_wp_error( $response ) || 200 !== $code || ! is_array( $body ) ) {
			/* translators: %d: HTTP-Status. */
			self::status( 'error', sprintf( __( 'Awin-Abruf fehlgeschlagen (Status %d). Es wurde nichts geändert.', 'bid-affiliate' ), $code ) );
			return;
		}
		$count = 0;
		foreach ( $body as $transaction ) {
			$row = is_array( $transaction ) ? Earnings::from_awin( $transaction, $partner ) : null;
			if ( null !== $row ) {
				self::upsert( $row );
				++$count;
			}
		}
		/* translators: %d: Anzahl Buchungen. */
		self::status( 'ok', sprintf( __( '%d Awin-Buchungen übernommen.', 'bid-affiliate' ), $count ) );
	}

	/**
	 * Zustand des letzten Abrufs merken.
	 *
	 * @param string $state   ok, error oder skipped.
	 * @param string $message Text.
	 */
	private static function status( string $state, string $message ): void {
		update_option(
			self::OPTION_STATUS,
			array(
				'state'   => $state,
				'message' => $message,
				'at'      => gmdate( 'Y-m-d H:i:s' ),
			),
			false
		);
	}

	/**
	 * Zeilen der letzten Monate.
	 *
	 * @param int $months Monate zurück.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( int $months ): array {
		global $wpdb;
		$since = gmdate( 'Y-m-01', strtotime( '-' . max( 0, $months - 1 ) . ' months' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, partner, source_ref, day, status, commission_cents, currency, world FROM %i WHERE day >= %s ORDER BY day DESC LIMIT 20000', self::table(), $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- eigene Tabelle, nur im Admin.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Untermenü.
	 */
	public static function menu(): void {
		add_submenu_page( 'bid', __( 'Einnahmen', 'bid-affiliate' ), __( 'Einnahmen', 'bid-affiliate' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Tabelle mit getrennten Spalten ausgeben.
	 *
	 * @param string                            $title  Überschrift.
	 * @param string                            $column Bezeichnung der ersten Spalte.
	 * @param array<string, array<string, int>> $sums   Summen aus Earnings::summarize().
	 */
	private static function table_html( string $title, string $column, array $sums ): void {
		$labels = Earnings::status_labels();
		echo '<h2>' . esc_html( $title ) . '</h2>';
		if ( array() === $sums ) {
			echo '<p>' . esc_html__( 'Noch keine Einträge.', 'bid-affiliate' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:820px"><thead><tr><th>' . esc_html( $column ) . '</th>';
		foreach ( $labels as $label ) {
			echo '<th>' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $sums as $key => $values ) {
			list( $name, $currency ) = array_pad( explode( '|', $key, 2 ), 2, 'EUR' );
			echo '<tr><td>' . esc_html( $name ) . '</td>';
			foreach ( array_keys( $labels ) as $status ) {
				echo '<td>' . esc_html( Earnings::money( $values[ $status ] ?? 0, $currency ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Admin-Seite.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rows   = self::rows( 12 );
		$status = get_option( self::OPTION_STATUS, array() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Einnahmen', 'bid-affiliate' ) . '</h1>';
		echo '<p>' . esc_html__( 'Bestätigt, offen und abgelehnt stehen immer getrennt. Amazon-Einnahmen werden höchstens einer Welt zugeordnet, nie einem einzelnen Artikel. Schätzungen erscheinen erst, wenn genug bestätigte Einnahmen und Klicks vorliegen.', 'bid-affiliate' ) . '</p>';
		if ( is_array( $status ) && isset( $status['message'] ) ) {
			echo '<p><strong>' . esc_html__( 'Awin-Abruf:', 'bid-affiliate' ) . '</strong> ' . esc_html( (string) $status['message'] ) . ' <small>(' . esc_html( (string) ( $status['at'] ?? '' ) ) . ' UTC)</small></p>';
		}
		self::table_html( __( 'Je Monat (12 Monate)', 'bid-affiliate' ), __( 'Monat', 'bid-affiliate' ), Earnings::summarize( $rows, 'month' ) );
		self::table_html( __( 'Je Partner', 'bid-affiliate' ), __( 'Partner', 'bid-affiliate' ), Earnings::summarize( $rows, 'partner' ) );
		self::table_html( __( 'Je Produktwelt', 'bid-affiliate' ), __( 'Welt („-“ = ohne Zuordnung)', 'bid-affiliate' ), Earnings::summarize( $rows, 'world' ) );

		echo '<h2>' . esc_html__( 'Klicks der letzten 30 Tage', 'bid-affiliate' ) . '</h2><p>';
		$clicks = array();
		foreach ( ClickSignal::totals( Clicks::WINDOW_DAYS, 'partner' ) as $row ) {
			$clicks[] = (string) ( $row['partner'] ?? '' ) . ': ' . number_format_i18n( (int) ( $row['clicks'] ?? 0 ) );
		}
		echo esc_html( array() === $clicks ? __( 'Noch keine Klicks.', 'bid-affiliate' ) : implode( ' · ', $clicks ) ) . '</p>';

		self::render_form();
		echo '</div>';
	}

	/**
	 * Formular für Monatswerte von Hand (z. B. aus dem Amazon-Bericht) und Abruf-Knopf.
	 */
	private static function render_form(): void {
		$worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds( false ) : array();
		echo '<h2>' . esc_html__( 'Monatswert von Hand erfassen', 'bid-affiliate' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Für Partner ohne Schnittstelle, z. B. Amazon. Ein neuer Wert für denselben Partner, Monat, Status und dieselbe Welt ersetzt den alten.', 'bid-affiliate' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="manual" /><p>';
		echo '<select name="partner">';
		foreach ( ( new PartnerStore() )->all() as $partner ) {
			echo '<option value="' . esc_attr( $partner->slug ) . '">' . esc_html( $partner->name ) . '</option>';
		}
		echo '</select> <input type="month" name="month" value="' . esc_attr( gmdate( 'Y-m' ) ) . '" required /> <select name="world"><option value="">' . esc_html__( 'ohne Welt', 'bid-affiliate' ) . '</option>';
		foreach ( $worlds as $world ) {
			echo '<option value="' . esc_attr( (string) $world['slug'] ) . '">' . esc_html( (string) $world['title'] ) . '</option>';
		}
		echo '</select> <select name="status">';
		foreach ( Earnings::status_labels() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="text" name="amount" placeholder="' . esc_attr__( 'Betrag, z. B. 12,34', 'bid-affiliate' ) . '" required /></p>';
		submit_button( __( 'Erfassen', 'bid-affiliate' ), 'primary', 'submit', false );
		echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="import" />';
		submit_button( __( 'Awin jetzt abrufen', 'bid-affiliate' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Formulare verarbeiten.
	 */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-affiliate' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$task = isset( $_POST['bid_task'] ) ? sanitize_key( wp_unslash( $_POST['bid_task'] ) ) : '';
		if ( 'import' === $task ) {
			self::import_awin();
		} elseif ( 'manual' === $task ) {
			$partner = isset( $_POST['partner'] ) ? sanitize_key( wp_unslash( $_POST['partner'] ) ) : '';
			$month   = isset( $_POST['month'] ) ? sanitize_text_field( wp_unslash( $_POST['month'] ) ) : '';
			$world   = isset( $_POST['world'] ) ? sanitize_key( wp_unslash( $_POST['world'] ) ) : '';
			$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$amount  = isset( $_POST['amount'] ) ? Earnings::cents( sanitize_text_field( wp_unslash( $_POST['amount'] ) ) ) : null;
			$row     = Earnings::row(
				array(
					'partner'          => $partner,
					'source_ref'       => 'manual:' . $month . ':' . $world . ':' . $status,
					'day'              => $month . '-01',
					'status'           => $status,
					'commission_cents' => $amount,
					'world'            => $world,
				)
			);
			if ( null !== $row && null !== ( new PartnerStore() )->get( $row['partner'] ) ) {
				self::upsert( $row );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&updated=1' ) );
		exit;
	}
}
