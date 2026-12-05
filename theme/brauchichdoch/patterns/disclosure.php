<?php
/**
 * Title: Werbehinweis im Fuß
 * Slug: brauchichdoch/disclosure
 * Categories: footer
 * Inserter: no
 *
 * Ergänzt die Kennzeichnung „Anzeige“ direkt an jedem Link und jeder Box (bid-affiliate, bid-sources).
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
$bid_disclosure = __( 'Mit „Anzeige“ gekennzeichnete Links und Boxen sind Partnerlinks. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'brauchichdoch' );
if ( $bid_amazon_active ) {
	// Sternchen als Fußnotenzeichen (Wunsch des Inhabers vom 05.12.2026); der Amazon-Wortlaut selbst bleibt unverändert.
	$bid_disclosure .= ' *' . __( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.', 'brauchichdoch' );
}
$bid_disclosure .= ' ' . __( 'Bilder mit dem Hinweis „KI“ sind mit künstlicher Intelligenz erstellt.', 'brauchichdoch' );
?>
<!-- wp:paragraph {"className":"bid-disclosure"} -->
<p class="bid-disclosure"><?php echo esc_html( $bid_disclosure ); ?></p>
<!-- /wp:paragraph -->
