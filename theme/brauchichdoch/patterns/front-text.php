<?php
/**
 * Title: Startseite: Text unten
 * Slug: brauchichdoch/front-text
 * Categories: text
 * Inserter: no
 *
 * Inhalt der statischen Startseite (Einstellungen > Lesen) als Text unten, z. B. Einleitung und häufige Fragen. Im Editor der Seite pflegbar.
 * Gestaltet als Magazin-Strecke (brauchichdoch_front_copy): Einleitung groß, jeder h3-Abschnitt eine Karte.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_page_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
$bid_page    = $bid_page_id > 0 ? get_post( $bid_page_id ) : null;
if ( $bid_page instanceof WP_Post && '' !== trim( $bid_page->post_content ) ) {
	$bid_html = (string) apply_filters( 'the_content', $bid_page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core-Filter.
} else {
	// Ohne eigene Startseite: Text aus BrauchIchDoch → SEO bzw. der eingebaute Starttext (bid-catalog).
	$bid_html = function_exists( 'bid_catalog_front_text' ) ? bid_catalog_front_text() : '';
}
if ( '' === trim( $bid_html ) ) {
	return;
}
?>
<!-- wp:html -->
<section class="bid-band bid-band--last bid-band--copy">
<?php echo brauchichdoch_front_copy( $bid_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inhalt aus dem Editor bzw. wp_kses_post, gefiltert. ?>
</section>
<!-- /wp:html -->
