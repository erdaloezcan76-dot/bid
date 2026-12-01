<?php
/**
 * Title: Produktwelt: Passende Produkte
 * Slug: brauchichdoch/world-shelf
 * Categories: query
 * Inserter: no
 *
 * Regal der Welt aus den Regalen ihrer Kategorien (bid-sources). Ohne Plugin, Freigabe oder Produkte bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_sources_amazon_world_shelf' ) ) {
	return;
}
$bid_shelf = bid_sources_amazon_world_shelf( (int) get_the_ID() );
if ( '' === $bid_shelf ) {
	return;
}
?>
<div class="bid-shelf-wrap">
	<?php echo $bid_shelf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Plugin escaped. ?>
</div>
