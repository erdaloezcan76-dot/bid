<?php
/**
 * Template-Tags.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

use BrauchIchDoch\Affiliate\Admin\PageSwitches;
use BrauchIchDoch\Affiliate\Domain\PartnerRules;
use BrauchIchDoch\Affiliate\Domain\PartnerStore;

if ( ! function_exists( 'bid_affiliate_partners' ) ) {
	/**
	 * Alle Partner als Arrays.
	 *
	 * @return list<array<string, mixed>>
	 */
	function bid_affiliate_partners(): array {
		return array_map( static fn( $p ): array => $p->to_array(), ( new PartnerStore() )->all() );
	}
}

if ( ! function_exists( 'bid_affiliate_partner_active' ) ) {
	/**
	 * Darf der Partner auf diesem Inhalt erscheinen? Global an, in der Welt freigegeben, auf der Seite nicht abgeschaltet.
	 *
	 * @param string $slug    Partner.
	 * @param int    $post_id Inhalt (0 = keine Seite, nur der globale Schalter zählt).
	 */
	function bid_affiliate_partner_active( string $slug, int $post_id = 0 ): bool {
		$partner = ( new PartnerStore() )->get( $slug );
		if ( null === $partner ) {
			return false;
		}
		$world = $post_id > 0 && function_exists( 'bid_catalog_world_partners' ) ? bid_catalog_world_partners( $post_id ) : null;
		return PartnerRules::is_active( $partner, $world, $post_id > 0 ? PageSwitches::disabled( $post_id ) : array() );
	}
}
