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
<!-- wp:html -->
<div class="bid-section bid-discover-wrap" id="entdecken">
<?php echo $bid_discovery; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bid-advisor escapt jedes Feld. ?>
</div>
<!-- /wp:html -->
