<?php
/**
 * Startet bid-advisor.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor;

/**
 * Registriert Personalisierung und Entdeckungsbereiche. Der Brauch-ich-das-Check folgt in Phase 2.
 */
final class Plugin {

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
		add_shortcode( 'bid_interessen', static fn(): string => bid_advisor_interest_picker() );
		add_shortcode( 'bid_entdecken', static fn(): string => bid_advisor_discovery() );
		Discovery\Query::register();
		add_action( 'init', array( Discovery\Areas::class, 'maybe_upgrade' ) );
		QuickCheck::register();
		QuickCheckRender::register();
		if ( is_admin() ) {
			Discovery\AdminPage::register();
		}
	}

	/**
	 * Aktivierung: nichts zu tun, keine Daten auf dem Server.
	 */
	public static function activate(): void {}

	/**
	 * Skript registrieren; geladen wird es nur, wenn die Auswahl auf der Seite steht.
	 */
	public static function register_assets(): void {
		wp_register_script(
			'bid-interests',
			plugins_url( 'assets/interests.js', PLUGIN_FILE ),
			array(),
			VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}
}
