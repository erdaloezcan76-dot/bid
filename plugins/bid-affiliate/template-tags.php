<?php
/**
 * Template-Tags.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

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
