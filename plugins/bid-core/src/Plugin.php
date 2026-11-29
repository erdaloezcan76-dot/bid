<?php
/**
 * Startet bid-core.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core;

use BrauchIchDoch\Core\Admin\Menu;
use BrauchIchDoch\Core\Content\PageSeeder;
use BrauchIchDoch\Core\Content\StarterContent;
use BrauchIchDoch\Core\Environment\Indexing;
use BrauchIchDoch\Core\Privacy\ExternalMedia;

/**
 * Verdrahtet die Module des Core-Plugins.
 */
final class Plugin {

	/**
	 * Slug der Admin-Zentrale, unter der alle BID-Plugins ihre Seiten einhängen.
	 */
	public const ADMIN_SLUG = 'bid';

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		( new Indexing( wp_get_environment_type() ) )->register();
		ExternalMedia::register();
		if ( is_admin() ) {
			( new Menu() )->register();
			( new PageSeeder( dirname( __DIR__ ) . '/data/pages.json' ) )->register();
			( new StarterContent( dirname( __DIR__ ) . '/data/starter-content.json' ) )->register();
		}

		/**
		 * Signalisiert anderen BID-Plugins, dass bid-core geladen ist.
		 */
		do_action( 'bid_core_loaded' );
	}
}
