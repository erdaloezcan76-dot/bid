<?php
/**
 * Admin-Seite „Entdecken“.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor\Discovery;

/**
 * Bereiche umbenennen, sortieren, an- und abschalten, Kriterien einstellen und neue Bereiche anlegen.
 */
final class AdminPage {

	private const SLUG   = 'bid-discovery';
	private const CAP    = 'bid_manage';
	private const ACTION = 'bid_discovery_save';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 17 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Untermenü.
	 */
	public static function menu(): void {
		add_submenu_page( 'bid', __( 'Entdeckungsbereiche', 'bid-advisor' ), __( 'Entdecken', 'bid-advisor' ), self::CAP, self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Saisons als Textzeilen „Schlagwort | Überschrift | Monate“.
	 *
	 * @param array<int, array<string, mixed>> $seasons Saisons.
	 */
	public static function seasons_to_text( array $seasons ): string {
		$lines = array();
		foreach ( $seasons as $season ) {
			$lines[] = (string) $season['tag'] . ' | ' . (string) $season['label'] . ' | ' . implode( ',', array_map( 'intval', (array) $season['months'] ) );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Textzeilen in Saisons umwandeln.
	 *
	 * @param string $text Eingabe.
	 * @return list<array{tag: string, label: string, months: string[]}>
	 */
	public static function text_to_seasons( string $text ): array {
		$seasons = array();
		$lines   = preg_split( '/\r\n|\r|\n/', $text );
		foreach ( false === $lines ? array() : $lines as $line ) {
			$parts = array_map( 'trim', explode( '|', (string) $line ) );
			if ( count( $parts ) < 3 ) {
				continue;
			}
			$seasons[] = array(
				'tag'    => $parts[0],
				'label'  => $parts[1],
				'months' => explode( ',', $parts[2] ),
			);
		}
		return $seasons;
	}

	/**
	 * Formulare verarbeiten.
	 */
	public static function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'bid-advisor' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$task = isset( $_POST['bid_task'] ) ? sanitize_key( wp_unslash( $_POST['bid_task'] ) ) : '';

		if ( 'reset' === $task ) {
			delete_option( Areas::OPTION );
			Query::flush();
		} elseif ( 'save' === $task ) {
			$rows = isset( $_POST['areas'] ) && is_array( $_POST['areas'] ) ? wp_unslash( $_POST['areas'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Areas::sanitize bereinigt jedes Feld.
			$keep = array();
			foreach ( Areas::all() as $current ) {
				$raw = isset( $rows[ $current['slug'] ] ) && is_array( $rows[ $current['slug'] ] ) ? $rows[ $current['slug'] ] : array();
				if ( ! empty( $raw['delete'] ) ) {
					continue;
				}
				$area           = $current;
				$area['label']  = sanitize_text_field( (string) ( $raw['label'] ?? $current['label'] ) );
				$area['active'] = ! empty( $raw['active'] );
				$area['min']    = absint( $raw['min'] ?? $current['min'] );
				$area['show']   = absint( $raw['show'] ?? $current['show'] );
				$area['days']   = absint( $raw['days'] ?? $current['days'] );
				$area['order']  = (int) ( $raw['order'] ?? 0 );
				if ( isset( $raw['formats'] ) ) {
					$area['formats'] = array_map( 'sanitize_key', explode( ',', sanitize_text_field( (string) $raw['formats'] ) ) );
				}
				if ( isset( $raw['types'] ) ) {
					$area['types'] = array_map( 'sanitize_key', explode( ',', sanitize_text_field( (string) $raw['types'] ) ) );
				}
				if ( isset( $raw['seasons'] ) ) {
					$area['seasons'] = self::text_to_seasons( sanitize_textarea_field( (string) $raw['seasons'] ) );
				}
				$keep[] = $area;
			}
			$new = isset( $_POST['new'] ) && is_array( $_POST['new'] ) ? wp_unslash( $_POST['new'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Areas::sanitize bereinigt jedes Feld.
			if ( '' !== (string) ( $new['slug'] ?? '' ) ) {
				$keep[] = array(
					'slug'      => sanitize_key( (string) $new['slug'] ),
					'label'     => sanitize_text_field( (string) ( $new['label'] ?? '' ) ),
					'criterion' => sanitize_key( (string) ( $new['criterion'] ?? 'formats' ) ),
					'formats'   => array_map( 'sanitize_key', explode( ',', sanitize_text_field( (string) ( $new['formats'] ?? '' ) ) ) ),
					'types'     => array_map( 'sanitize_key', explode( ',', sanitize_text_field( (string) ( $new['types'] ?? '' ) ) ) ),
					'active'    => false,
					'order'     => 999,
				);
			}
			usort( $keep, static fn( array $a, array $b ): int => (int) ( $a['order'] ?? 0 ) <=> (int) ( $b['order'] ?? 0 ) );
			$clean = array_values( array_filter( array_map( array( Areas::class, 'sanitize' ), $keep ) ) );
			update_option( Areas::OPTION, $clean, false );
			Query::flush();
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&updated=1' ) );
		exit;
	}

	/**
	 * Seite ausgeben.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$labels = Areas::criteria_labels();
		echo '<div class="wrap"><h1>' . esc_html__( 'Entdeckungsbereiche', 'bid-advisor' ) . '</h1>';
		echo '<p>' . esc_html__( 'Ein Bereich erscheint auf der Startseite erst, wenn sein Kriterium mindestens die eingestellte Zahl an Treffern liefert. So stehen Begriffe wie „Neu“ oder „Beliebt“ nur dort, wo Daten sie belegen. „Zeigen“ begrenzt die Karten je Bereich (Vorgabe 6), damit die Startseite kurz bleibt. Auf der Startseite stehen die Bereiche als Reiter; „Neu bei uns“ fehlt dort, weil „Frisch erschienen“ dieselben Beiträge zeigt.', 'bid-advisor' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="save" />';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Reihenfolge', 'bid-advisor' ) . '</th><th>' . esc_html__( 'Aktiv', 'bid-advisor' ) . '</th><th>' . esc_html__( 'Überschrift', 'bid-advisor' ) . '</th><th>' . esc_html__( 'Kriterium', 'bid-advisor' ) . '</th><th>' . esc_html__( 'Mindestens', 'bid-advisor' ) . '</th><th>' . esc_html__( 'Zeigen', 'bid-advisor' ) . '</th><th>' . esc_html__( 'Einstellung', 'bid-advisor' ) . '</th><th>' . esc_html__( 'Entfernen', 'bid-advisor' ) . '</th></tr></thead><tbody>';
		foreach ( Areas::all() as $index => $area ) {
			$name = 'areas[' . $area['slug'] . ']';
			echo '<tr>';
			echo '<td><input type="number" style="width:60px" name="' . esc_attr( $name . '[order]' ) . '" value="' . esc_attr( (string) ( ( $index + 1 ) * 10 ) ) . '" /></td>';
			echo '<td><input type="checkbox" name="' . esc_attr( $name . '[active]' ) . '" value="1" ' . checked( $area['active'], true, false ) . ' /></td>';
			echo '<td><input type="text" name="' . esc_attr( $name . '[label]' ) . '" value="' . esc_attr( $area['label'] ) . '" /><br /><code>' . esc_html( $area['slug'] ) . '</code></td>';
			echo '<td>' . esc_html( $labels[ $area['criterion'] ] ?? $area['criterion'] ) . '</td>';
			echo '<td><input type="number" min="1" max="' . esc_attr( (string) Areas::MAX_ITEMS ) . '" style="width:60px" name="' . esc_attr( $name . '[min]' ) . '" value="' . esc_attr( (string) $area['min'] ) . '" /></td>';
			echo '<td><input type="number" min="1" max="' . esc_attr( (string) Areas::MAX_ITEMS ) . '" style="width:60px" name="' . esc_attr( $name . '[show]' ) . '" value="' . esc_attr( (string) $area['show'] ) . '" /></td><td>';
			if ( 'latest' === $area['criterion'] ) {
				echo '<label><input type="number" min="1" max="365" style="width:70px" name="' . esc_attr( $name . '[days]' ) . '" value="' . esc_attr( (string) $area['days'] ) . '" /> ' . esc_html__( 'Tage', 'bid-advisor' ) . '</label>';
			} elseif ( 'formats' === $area['criterion'] ) {
				echo '<input type="text" class="regular-text" name="' . esc_attr( $name . '[formats]' ) . '" value="' . esc_attr( implode( ',', $area['formats'] ) ) . '" /><br /><small>' . esc_html__( 'Schlüssel der Formate, mit Komma getrennt', 'bid-advisor' ) . '</small>';
			} elseif ( 'types' === $area['criterion'] ) {
				echo '<input type="text" class="regular-text" name="' . esc_attr( $name . '[types]' ) . '" value="' . esc_attr( implode( ',', $area['types'] ) ) . '" /><br /><small>' . esc_html__( 'Inhaltstypen, mit Komma getrennt (bid_guide = Durchblick, bid_collection = Kollektion, post = Beitrag)', 'bid-advisor' ) . '</small>';
			} elseif ( 'season' === $area['criterion'] ) {
				echo '<textarea rows="4" class="large-text" name="' . esc_attr( $name . '[seasons]' ) . '">' . esc_textarea( self::seasons_to_text( $area['seasons'] ) ) . '</textarea><small>' . esc_html__( 'Je Zeile: Schlagwort | Überschrift | Monate (z. B. saison-winter | Jetzt im Winter | 12,1,2). Beiträge mit dem Schlagwort erscheinen in diesen Monaten.', 'bid-advisor' ) . '</small>';
			} else {
				echo '<small>' . esc_html__( 'Erscheint, sobald Daten vorliegen.', 'bid-advisor' ) . '</small>';
			}
			echo '</td><td><input type="checkbox" name="' . esc_attr( $name . '[delete]' ) . '" value="1" /></td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Neuen Bereich anlegen', 'bid-advisor' ) . '</h2><p>';
		echo '<input type="text" name="new[slug]" placeholder="' . esc_attr__( 'Schlüssel, z. B. geschenkideen', 'bid-advisor' ) . '" /> ';
		echo '<input type="text" name="new[label]" placeholder="' . esc_attr__( 'Überschrift', 'bid-advisor' ) . '" /> ';
		echo '<select name="new[criterion]">';
		foreach ( $labels as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="text" name="new[formats]" placeholder="' . esc_attr__( 'Formate (bei Kriterium Formate)', 'bid-advisor' ) . '" /> <input type="text" name="new[types]" placeholder="' . esc_attr__( 'Inhaltstypen (bei Kriterium Inhaltstypen)', 'bid-advisor' ) . '" /></p>';
		echo '<p class="description">' . esc_html__( 'Neue Bereiche starten ausgeschaltet.', 'bid-advisor' ) . '</p>';
		submit_button( __( 'Speichern', 'bid-advisor' ) );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="bid_task" value="reset" />';
		submit_button( __( 'Auf Startwerte zurücksetzen', 'bid-advisor' ), 'secondary' );
		echo '</form></div>';
	}
}
