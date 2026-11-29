<?php
/**
 * Startet bid-catalog.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog;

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
		}
	}

	/**
	 * Aktivierung: Typen registrieren, Startdaten einmalig anlegen.
	 */
	public static function activate(): void {
		Registry::register();
		( new Seeder( dirname( PLUGIN_FILE ) . '/data' ) )->run();
		flush_rewrite_rules();
	}
}
