<?php
/**
 * Startet bid-affiliate.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate;

use BrauchIchDoch\Affiliate\Admin\PageSwitches;
use BrauchIchDoch\Affiliate\Admin\PartnersPage;
use BrauchIchDoch\Affiliate\Clicks\ClickSignal;
use BrauchIchDoch\Affiliate\Domain\DisclosureOutput;
use BrauchIchDoch\Affiliate\Domain\PartnerStore;
use BrauchIchDoch\Affiliate\Earnings\EarningsBoard;

/**
 * Verdrahtet Partner, Regeln und Admin.
 */
final class Plugin {

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		add_filter( 'bid_partner_choices', array( self::class, 'choices' ) );
		ClickSignal::register();
		DisclosureOutput::register();
		EarningsBoard::register();
		if ( is_admin() ) {
			( new PartnersPage( new PartnerStore() ) )->register();
			( new PageSwitches( new PartnerStore() ) )->register();
		}
	}

	/**
	 * Aktivierung: Amazon und Awin als ausgeschaltete Partner anlegen.
	 */
	public static function activate(): void {
		( new PartnerStore() )->seed_defaults();
		ClickSignal::maybe_install();
		EarningsBoard::maybe_install();
	}

	/**
	 * Partner für die Auswahl in einer Produktwelt.
	 *
	 * @param array<string, string> $choices Bisherige Auswahl.
	 * @return array<string, string>
	 */
	public static function choices( array $choices ): array {
		foreach ( ( new PartnerStore() )->all() as $partner ) {
			$choices[ $partner->slug ] = $partner->name;
		}
		return $choices;
	}
}
