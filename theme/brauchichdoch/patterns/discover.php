<?php
/**
 * Title: Startseite: Entdecken
 * Slug: brauchichdoch/discover
 * Categories: featured
 * Inserter: no
 *
 * Die Bereiche kommen aus bid-advisor, je höchstens „Zeigen“ Karten (Vorgabe 6) und eine Anzeige. Mit JavaScript
 * stehen sie als Reiter nebeneinander (assets/js/front.js), ohne untereinander. Ohne Plugin oder ohne belegte
 * Treffer bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_advisor_discovery' ) ) {
	return;
}
// Die Bereiche stehen als H3 unter einer gemeinsamen H2, damit die Gliederung der Startseite stimmt.
$bid_area_h3 = static fn(): string => 'h3';
add_filter( 'bid_advisor_area_heading', $bid_area_h3 );
// Je Bereich 2–3 gekennzeichnete Produktkarten (bid-sources) zwischen die Beiträge, nur hier auf der Startseite.
add_filter( 'bid_advisor_area_cards', 'brauchichdoch_mix_area_products', 10, 2 );
// „Neu bei uns“ steht schon als „Frisch auf dem Tisch“ darüber.
add_filter( 'bid_advisor_area_active', 'brauchichdoch_front_area_active', 10, 2 );
$bid_discovery = bid_advisor_discovery();
remove_filter( 'bid_advisor_area_active', 'brauchichdoch_front_area_active', 10 );
remove_filter( 'bid_advisor_area_cards', 'brauchichdoch_mix_area_products', 10 );
remove_filter( 'bid_advisor_area_heading', $bid_area_h3 );
if ( '' === $bid_discovery ) {
	return;
}
?>
<!-- wp:html -->
<div class="bid-section bid-discover-wrap" id="entdecken" data-bid-tabs>
<?php echo brauchichdoch_section_head( 'bid-discover-head', __( 'Entdecken', 'brauchichdoch' ), __( 'Stöbern mit Haltung', 'brauchichdoch' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<?php echo $bid_discovery; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bid-advisor escapt jedes Feld. ?>
</div>
<!-- /wp:html -->
