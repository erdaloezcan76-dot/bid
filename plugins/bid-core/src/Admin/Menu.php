<?php
/**
 * Admin-Zentrale „BrauchIchDoch“ mit Systemstatus.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Admin;

use BrauchIchDoch\Core\Capabilities;
use BrauchIchDoch\Core\Plugin;

/**
 * Hauptmenü, unter dem alle BID-Plugins ihre Seiten einhängen.
 */
final class Menu {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 5 );
	}

	/**
	 * Menü anlegen.
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'BrauchIchDoch', 'bid-core' ),
			__( 'BrauchIchDoch', 'bid-core' ),
			Capabilities::VIEW_REPORTS,
			Plugin::ADMIN_SLUG,
			array( $this, 'render' ),
			'dashicons-lightbulb',
			3
		);
		add_submenu_page(
			Plugin::ADMIN_SLUG,
			__( 'Übersicht und Systemstatus', 'bid-core' ),
			__( 'Übersicht', 'bid-core' ),
			Capabilities::VIEW_REPORTS,
			Plugin::ADMIN_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Übersichtsseite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::VIEW_REPORTS ) ) {
			return;
		}
		$items = Status::items( wp_get_environment_type() );
		echo '<div class="wrap"><h1>' . esc_html__( 'BrauchIchDoch: Übersicht', 'bid-core' ) . '</h1>';
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Bereich', 'bid-core' ) . '</th><th>' . esc_html__( 'Status', 'bid-core' ) . '</th><th>' . esc_html__( 'Hinweis', 'bid-core' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$color = Status::OK === $item['state'] ? '#1e7e34' : ( Status::WARN === $item['state'] ? '#9a6700' : '#b32d2e' );
			printf(
				'<tr><td>%1$s</td><td><strong style="color:%2$s">%3$s</strong></td><td>%4$s</td></tr>',
				esc_html( $item['label'] ),
				esc_attr( $color ),
				esc_html( $item['value'] ),
				esc_html( $item['hint'] )
			);
		}
		echo '</tbody></table></div>';
	}
}
