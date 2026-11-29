<?php
/**
 * Title: Werbehinweis im Fuß
 * Slug: brauchichdoch/disclosure
 * Categories: footer
 * Inserter: no
 *
 * Der Amazon-Pflichthinweis erscheint, sobald Amazon als Partner eingeschaltet ist (Wortlaut laut Betriebsvereinbarung §5).
 *
 * @package BrauchIchDoch\Theme
 */

$bid_amazon_active = false;
if ( function_exists( 'bid_affiliate_partners' ) ) {
	foreach ( bid_affiliate_partners() as $bid_partner ) {
		if ( 'amazon' === $bid_partner['network'] && $bid_partner['enabled'] ) {
			$bid_amazon_active = true;
		}
	}
}
$bid_disclosure = __( '* Anzeige: Mit Sternchen markierte Links sind Partnerlinks. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'brauchichdoch' );
if ( $bid_amazon_active ) {
	$bid_disclosure .= ' ' . __( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', 'brauchichdoch' );
}
$bid_disclosure .= ' ' . __( 'Bilder mit dem Hinweis „KI“ sind mit künstlicher Intelligenz erstellt.', 'brauchichdoch' );
?>
<!-- wp:paragraph {"className":"bid-disclosure"} -->
<p class="bid-disclosure"><?php echo esc_html( $bid_disclosure ); ?></p>
<!-- /wp:paragraph -->
