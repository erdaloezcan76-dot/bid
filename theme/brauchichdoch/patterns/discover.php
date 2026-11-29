<?php
/**
 * Title: Startseite: Entdecken
 * Slug: brauchichdoch/discover
 * Categories: featured
 * Inserter: no
 *
 * Die Bereiche kommen aus bid-advisor. Ohne Plugin oder ohne belegte Treffer bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_advisor_discovery' ) ) {
	return;
}
$bid_discovery = bid_advisor_discovery();
if ( '' === $bid_discovery ) {
	return;
}
?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"32px","bottom":"16px","left":"16px","right":"16px"}}},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<div class="wp-block-group" style="padding-top:32px;padding-right:16px;padding-bottom:16px;padding-left:16px">
<!-- wp:heading {"fontSize":"large"} -->
<h2 class="wp-block-heading has-large-font-size"><?php esc_html_e( 'Entdecken', 'brauchichdoch' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:html -->
<?php echo $bid_discovery; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bid-advisor escapt jedes Feld. ?>
<!-- /wp:html -->
</div>
<!-- /wp:group -->
