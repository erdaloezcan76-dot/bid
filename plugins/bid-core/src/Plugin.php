<?php
/**
 * Startet bid-core.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core;

use BrauchIchDoch\Core\Admin\Menu;
use BrauchIchDoch\Core\AiImages\AdminPage as AiImagesAdmin;
use BrauchIchDoch\Core\AiImages\Batch as AiImagesBatch;
use BrauchIchDoch\Core\AiImages\Display as AiImagesDisplay;
use BrauchIchDoch\Core\AiImages\Generator as AiImagesGenerator;
use BrauchIchDoch\Core\AiImages\Images as AiImages;
use BrauchIchDoch\Core\AiImages\Optimizer as AiImagesOptimizer;
use BrauchIchDoch\Core\Content\PageSeeder;
use BrauchIchDoch\Core\Content\StarterContent;
use BrauchIchDoch\Core\Environment\Indexing;
use BrauchIchDoch\Core\Legal\Contact;
use BrauchIchDoch\Core\Legal\ContactForm;
use BrauchIchDoch\Core\Legal\Generator;
use BrauchIchDoch\Core\Performance\LiteSpeed;
use BrauchIchDoch\Core\Privacy\Consent;
use BrauchIchDoch\Core\Privacy\Discussion;
use BrauchIchDoch\Core\Privacy\ExternalMedia;
use BrauchIchDoch\Core\Privacy\Hardening;
use BrauchIchDoch\Core\Privacy\ReferrerPolicy;
use BrauchIchDoch\Core\Privacy\Scan\AdminPage as PrivacyScanAdmin;
use BrauchIchDoch\Core\Privacy\Scan\CookieList;
use BrauchIchDoch\Core\Privacy\Scan\Scanner as PrivacyScanner;
use BrauchIchDoch\Core\Privacy\UserPrivacy;
use BrauchIchDoch\Core\Privacy\Webfonts;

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
		Consent::register();
		ReferrerPolicy::register();
		Hardening::register();
		Discussion::register();
		Webfonts::register();
		UserPrivacy::hooks();
		PrivacyScanner::register();
		CookieList::register();
		LiteSpeed::register();
		Contact::hooks();
		Generator::hooks();
		ContactForm::hooks();
		Content\Kernsatz::register();
		Content\Verdict::register();
		Content\LaunchCleanup::register();
		Content\InternalNotes::register();
		Content\Links::register();
		Content\DefaultCategory::register();
		if ( ! defined( 'BID_KI_BILDER' ) || false !== constant( 'BID_KI_BILDER' ) ) {
			AiImages::hooks();
			AiImagesOptimizer::hooks();
			AiImagesGenerator::hooks();
			AiImagesDisplay::hooks();
			AiImagesBatch::hooks();
			( new StarterContent( dirname( __DIR__ ) . '/data/starter-content.json' ) )->register_motifs();
			if ( is_admin() ) {
				AiImagesAdmin::hooks();
			}
		}
		if ( is_admin() ) {
			( new Menu() )->register();
			PrivacyScanAdmin::register();
			( new PageSeeder( dirname( __DIR__ ) . '/data/pages.json' ) )->register();
			( new StarterContent( dirname( __DIR__ ) . '/data/starter-content.json' ) )->register();
			( new Content\PageTexts( dirname( __DIR__ ) . '/data/page-texts.json' ) )->register();
		}

		/**
		 * Signalisiert anderen BID-Plugins, dass bid-core geladen ist.
		 */
		do_action( 'bid_core_loaded' );
	}
}
