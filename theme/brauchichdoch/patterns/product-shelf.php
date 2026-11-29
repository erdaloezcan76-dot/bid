<?php
/**
 * Title: Passende Produkte
 * Slug: brauchichdoch/product-shelf
 * Categories: query
 * Inserter: no
 *
 * Regal der Kategorie (bid-sources). Ohne Plugin, ohne Freigabe oder ohne Produkte bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_sources_amazon_shelf' ) ) {
	return;
}
$bid_term_id = is_tax( 'bid_category' ) ? (int) get_queried_object_id() : 0;
$bid_shelf   = bid_sources_amazon_shelf( $bid_term_id, 0 === $bid_term_id ? (int) get_the_ID() : 0 );
if ( '' === $bid_shelf ) {
	return;
}
?>
<div class="bid-shelf-wrap">
	<?php echo $bid_shelf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Plugin escaped. ?>
</div>
