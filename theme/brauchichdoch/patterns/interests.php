<?php
/**
 * Title: Startseite: Was interessiert dich?
 * Slug: brauchichdoch/interests
 * Categories: featured
 * Inserter: no
 *
 * Die Auswahl kommt aus bid-advisor. Erscheint erst ab zwei veröffentlichten Welten, vorher gibt es nichts zu wählen.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_advisor_interest_picker' ) ) {
	return;
}
if ( function_exists( 'bid_catalog_worlds' ) && count( bid_catalog_worlds() ) < 2 ) {
	return;
}
$bid_picker = bid_advisor_interest_picker();
if ( '' === $bid_picker ) {
	return;
}
?>
<!-- wp:html -->
<div class="bid-section bid-interests-wrap">
<?php echo $bid_picker; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bid-advisor escapt jedes Feld. ?>
</div>
<!-- /wp:html -->
