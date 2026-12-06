<?php
/**
 * Title: Startseite: Frisch erschienen
 * Slug: brauchichdoch/latest
 * Categories: query
 * Inserter: no
 *
 * Die neuesten Inhalte ohne den Aufmacher: drei (mit Produkten sechs) als Textkacheln, dazwischen bis zu drei Produkt-Kacheln, der Rest als Zeilen. Ohne Inhalte bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_posts = array_values(
	array_filter(
		get_posts(
			array(
				'post_type'        => brauchichdoch_content_types(),
				'numberposts'      => 12,
				'suppress_filters' => false,
			)
		),
		'brauchichdoch_is_listable'
	)
);
// Der erste steht schon als Aufmacher oben.
$bid_posts = array_slice( $bid_posts, 1, 10 );
if ( array() === $bid_posts ) {
	return;
}
// Produkt-Kacheln aus bid-sources (Amazon, als Anzeige gekennzeichnet) zwischen den Beitragskarten; ohne Plugin oder Daten nur Beiträge.
$bid_products = function_exists( 'bid_sources_amazon_front_cards' ) ? array_filter( (array) bid_sources_amazon_front_cards( 3 ), 'is_string' ) : array();
$bid_cards    = array() === $bid_products ? 3 : 6;
$bid_posts    = array_slice( $bid_posts, 0, $bid_cards + 4 );
$bid_page     = (int) get_option( 'page_for_posts' );
$bid_all      = $bid_page > 0 ? (string) get_permalink( $bid_page ) : '';
?>
<!-- wp:html -->
<section class="bid-section" aria-labelledby="bid-latest-title">
<?php echo brauchichdoch_section_head( 'bid-latest-title', __( 'Neu bei uns', 'brauchichdoch' ), __( 'Neue Beiträge: frisch erschienen', 'brauchichdoch' ), '', $bid_all, __( 'Alle Beiträge', 'brauchichdoch' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<?php echo brauchichdoch_post_list( $bid_posts, $bid_cards, $bid_products ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Beiträge in der Funktion, Produkte im Plugin escapt. ?>
<?php if ( array() !== $bid_products && function_exists( 'bid_sources_amazon_disclosure_text' ) ) : ?>
	<?php echo bid_sources_amazon_disclosure_text(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Plugin escapt. ?>
<?php elseif ( array() !== $bid_products ) : ?>
<p class="bid-products-note"><sup>*</sup> <?php esc_html_e( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen. Produkte mit „Anzeige“ führen zu Amazon. Kein Test, keine Empfehlung, Preise siehst du bei Amazon.', 'brauchichdoch' ); ?></p>
<?php endif; ?>
</section>
<!-- /wp:html -->
