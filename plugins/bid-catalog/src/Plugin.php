<?php
/**
 * Startet bid-catalog.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog;

use BrauchIchDoch\Catalog\Admin\CategoryFields;
use BrauchIchDoch\Catalog\Admin\FormatFields;
use BrauchIchDoch\Catalog\Admin\WorldMetaBox;
use BrauchIchDoch\Catalog\Domain\Seeder;

/**
 * Registriert Inhaltstypen, Taxonomien und Admin-Oberflächen.
 */
final class Plugin {

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		add_action( 'init', array( Registry::class, 'register' ) );
		if ( is_admin() ) {
			( new WorldMetaBox() )->register();
			( new FormatFields() )->register();
			( new CategoryFields() )->register();
			add_action( 'admin_init', array( self::class, 'seed_categories' ) );
		}
	}

	/**
	 * Startkategorien nachziehen (einmalig, auch nach einem Datei-Update ohne Aktivierung).
	 */
	public static function seed_categories(): void {
		if ( current_user_can( 'manage_categories' ) ) {
			( new Seeder( dirname( PLUGIN_FILE ) . '/data' ) )->run_categories();
		}
	}

	/**
	 * Aktivierung: Typen registrieren, Startdaten einmalig anlegen.
	 */
	public static function activate(): void {
		Registry::register();
		$seeder = new Seeder( dirname( PLUGIN_FILE ) . '/data' );
		$seeder->run();
		$seeder->run_categories();
		flush_rewrite_rules();
	}
}
