<?php
/**
 * Title: Startseite: Was interessiert dich?
 * Slug: brauchichdoch/interests
 * Categories: featured
 * Inserter: no
 *
 * Die Auswahl kommt aus bid-advisor. Ohne das Plugin bleibt der Bereich leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_advisor_interest_picker' ) ) {
	return;
}
$bid_picker = bid_advisor_interest_picker();
if ( '' === $bid_picker ) {
	return;
}
?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"48px","bottom":"16px","left":"16px","right":"16px"}}},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<div class="wp-block-group" style="padding-top:48px;padding-right:16px;padding-bottom:16px;padding-left:16px">
<!-- wp:html -->
<?php echo $bid_picker; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bid-advisor escapt jedes Feld. ?>
<!-- /wp:html -->
</div>
<!-- /wp:group -->
