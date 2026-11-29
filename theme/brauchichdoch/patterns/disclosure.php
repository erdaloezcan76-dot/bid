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
?>
<!-- wp:paragraph {"style":{"typography":{"fontSize":"14px"}}} -->
<p style="font-size:14px"><?php esc_html_e( '* Anzeige: Mit Sternchen markierte Links sind Partnerlinks. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'brauchichdoch' ); ?><?php if ( $bid_amazon_active ) : ?> <?php esc_html_e( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', 'brauchichdoch' ); ?><?php endif; ?></p>
<!-- /wp:paragraph -->
