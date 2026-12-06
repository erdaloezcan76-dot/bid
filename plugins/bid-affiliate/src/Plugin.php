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
use BrauchIchDoch\Affiliate\Stats\Board;
use BrauchIchDoch\Affiliate\Stats\Tracker;

/**
 * Verdrahtet Partner, Regeln und Admin.
 */
final class Plugin {

	/**
	 * Hooks registrieren.
	 */
	public static function boot(): void {
		add_filter( 'bid_partner_choices', array( self::class, 'choices' ) );
		add_filter( 'bid_legal_facts', array( self::class, 'legal_facts' ) );
		ClickSignal::register();
		Tracker::register();
		DisclosureOutput::register();
		EarningsBoard::register();
		if ( is_admin() ) {
			( new PartnersPage( new PartnerStore() ) )->register();
			Board::register();
			( new PageSwitches( new PartnerStore() ) )->register();
		}
	}

	/**
	 * Aktivierung: Amazon und Awin als ausgeschaltete Partner anlegen.
	 */
	public static function activate(): void {
		( new PartnerStore() )->seed_defaults();
		ClickSignal::maybe_install();
		Tracker::maybe_install();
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

	/**
	 * Fakten zu Partnern für den Rechtstexte-Generator (bid-core), ohne Zugangsdaten.
	 *
	 * @param mixed $facts Bisherige Fakten.
	 * @return list<string>
	 */
	public static function legal_facts( mixed $facts ): array {
		$facts = array_values( array_map( 'strval', is_array( $facts ) ? $facts : array() ) );
		return array_merge( $facts, self::partner_facts( ( new PartnerStore() )->all() ) );
	}

	/**
	 * Sätze zu den eingeschalteten Partnern.
	 *
	 * @param array<int, Domain\Partner> $partners Partner.
	 * @return list<string>
	 */
	public static function partner_facts( array $partners ): array {
		$facts  = array();
		$active = array_values( array_filter( $partners, static fn( Domain\Partner $partner ): bool => $partner->enabled ) );
		if ( array() === $active ) {
			return array( __( 'Derzeit ist kein Partnerprogramm eingeschaltet. Vorbereitet sind Partnerlinks zu Shops und Netzwerken (z. B. Amazon, Awin), gekennzeichnet mit „Anzeige“.', 'bid-affiliate' ) );
		}
		foreach ( $active as $partner ) {
			if ( $partner->is_amazon() ) {
				$facts[] = __( 'Amazon-Partnerprogramm (Amazon Europe Core S.à r.l.): Produktboxen und Links führen direkt zu amazon.de, ohne Weiterleitung über die eigene Website. Amazon-Preise werden nie angezeigt. Produktbilder von Amazon-Servern laden erst nach Klick oder Einwilligung.', 'bid-affiliate' );
				continue;
			}
			/* translators: 1: Partnername, 2: Netzwerk. */
			$facts[] = sprintf( __( 'Partnerprogramm „%1$s“ (Netzwerk: %2$s): gekennzeichnete Partnerlinks; der Partner kann nach dem Klick eigene Cookies setzen.', 'bid-affiliate' ), $partner->name, $partner->network ) . ( $partner->show_prices ? ' ' . __( 'Preise dieses Partners werden angezeigt.', 'bid-affiliate' ) : '' );
		}
		return $facts;
	}
}
