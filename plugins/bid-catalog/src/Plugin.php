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
use BrauchIchDoch\Catalog\Admin\PublishCheckBox;
use BrauchIchDoch\Catalog\Admin\WorldMaintenance;
use BrauchIchDoch\Catalog\Admin\WorldMetaBox;
use BrauchIchDoch\Catalog\Admin\WorldPartnersBulk;
use BrauchIchDoch\Catalog\Domain\Seeder;
use BrauchIchDoch\Catalog\Seo\Fields;
use BrauchIchDoch\Catalog\Seo\Head;
use BrauchIchDoch\Catalog\Seo\LegacyPaths;
use BrauchIchDoch\Catalog\Seo\LegalPages;
use BrauchIchDoch\Catalog\Seo\Rollout;
use BrauchIchDoch\Catalog\Seo\RolloutPage;
use BrauchIchDoch\Catalog\Seo\Settings;
use BrauchIchDoch\Catalog\Seo\Visibility;

/**
 * Registriert Inhaltstypen, Taxonomien und Admin-Oberflächen.
 */
final class Plugin {

	/**
	 * Stand der Pfade; bei Änderung werden die Permalinks einmalig neu geschrieben.
	 */
	public const REWRITE_VERSION = '3';

	public const OPTION_REWRITE = 'bid_catalog_rewrite_version';

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		add_action( 'init', array( Registry::class, 'register' ) );
		add_action( 'init', array( self::class, 'maybe_flush_rewrites' ), 99 );
		PublishCheckBox::register_guards();
		Visibility::register();
		LegalPages::register();
		Rollout::register();
		LegacyPaths::register();
		Fields::register();
		Head::register();
		( new WorldMaintenance() )->register();
		if ( is_admin() ) {
			( new PublishCheckBox() )->register();
			( new WorldMetaBox() )->register();
			( new WorldPartnersBulk() )->register();
			( new FormatFields() )->register();
			( new CategoryFields() )->register();
			( new Settings() )->register();
			( new RolloutPage() )->register();
			add_action( 'admin_init', array( self::class, 'seed_categories' ) );
		}
	}

	/**
	 * Permalinks nach neuen Inhaltstypen einmalig neu schreiben, auch ohne erneute Aktivierung.
	 */
	public static function maybe_flush_rewrites(): void {
		if ( get_option( self::OPTION_REWRITE ) === self::REWRITE_VERSION ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::OPTION_REWRITE, self::REWRITE_VERSION, true );
	}

	/**
	 * Startkategorien nachziehen (einmalig, auch nach einem Datei-Update ohne Aktivierung).
	 */
	public static function seed_categories(): void {
		if ( current_user_can( 'manage_categories' ) ) {
			$seeder = new Seeder( dirname( PLUGIN_FILE ) . '/data' );
			$seeder->run_categories();
			$seeder->run_formats();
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
		$seeder->run_formats();
		flush_rewrite_rules();
		update_option( self::OPTION_REWRITE, self::REWRITE_VERSION, true );
	}
}
