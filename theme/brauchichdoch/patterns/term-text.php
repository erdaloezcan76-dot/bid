<?php
/**
 * Title: Kategorie: Text unten
 * Slug: brauchichdoch/term-text
 * Categories: text
 * Inserter: no
 *
 * Text unten auf der Kategorieseite (bid-catalog, Feld „Text unten auf der Seite“), z. B. Kaufhinweise, Begriffe, Fragen. Ohne Text bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_catalog_term_text' ) || ! is_tax() ) {
	return;
}
$bid_text = bid_catalog_term_text( (int) get_queried_object_id() );
if ( '' === $bid_text ) {
	return;
}
?>
<!-- wp:html -->
<section class="bid-band">
<div class="bid-section bid-text">
<?php echo $bid_text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Plugin mit wp_kses_post bereinigt. ?>
</div>
</section>
<!-- /wp:html -->
