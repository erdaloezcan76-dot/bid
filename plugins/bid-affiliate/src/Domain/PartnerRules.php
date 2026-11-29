<?php
/**
 * Wann ein Partner auf einer Seite verwendet werden darf.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Domain;

/**
 * Drei Ebenen: global, je Produktwelt, je Seite (ADR-0003).
 */
final class PartnerRules {

	/**
	 * Darf der Partner hier erscheinen?
	 *
	 * @param Partner           $partner        Partner.
	 * @param list<string>|null $world_partners In der Welt freigegebene Partner; null = Seite gehört zu keiner Welt.
	 * @param list<string>      $page_disabled  Auf dieser Seite abgeschaltete Partner.
	 */
	public static function is_active( Partner $partner, ?array $world_partners, array $page_disabled = array() ): bool {
		if ( ! $partner->enabled ) {
			return false;
		}
		if ( null !== $world_partners && ! in_array( $partner->slug, $world_partners, true ) ) {
			return false;
		}
		return ! in_array( $partner->slug, $page_disabled, true );
	}

	/**
	 * Darf ein Preis gezeigt werden?
	 *
	 * @param Partner $partner Partner.
	 */
	public static function may_show_price( Partner $partner ): bool {
		return ! $partner->is_amazon() && $partner->enabled && $partner->show_prices;
	}
}
