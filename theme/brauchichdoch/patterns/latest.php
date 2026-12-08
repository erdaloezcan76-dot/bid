<?php
/**
 * Title: Startseite: Frisch erschienen
 * Slug: brauchichdoch/latest
 * Categories: query
 * Inserter: no
 *
 * Die neuesten Inhalte ohne den Aufmacher: sechs Karten, davon höchstens eine gekennzeichnete Produkt-Kachel,
 * darunter ein Knopf zu allen Beiträgen (sonst zu Entdecken). Keine Zeilenliste mehr, damit die Startseite kurz
 * bleibt (Design-Schärfung, 08.12.2026). Ohne Inhalte bleibt der Abschnitt leer.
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
// Der Aufmacher steht schon oben; die Liste bleibt nach Datum (sie heißt „frisch erschienen“).
$bid_lead  = brauchichdoch_front_lead();
$bid_posts = array_slice( array_values( array_filter( $bid_posts, static fn( WP_Post $bid_p ): bool => null === $bid_lead || $bid_p->ID !== $bid_lead->ID ) ), 0, 10 );
if ( array() === $bid_posts ) {
	return;
}
// Eine Produkt-Kachel aus bid-sources (Amazon, als Anzeige gekennzeichnet) an zweiter Stelle; ohne Plugin oder Daten nur Beiträge.
$bid_products = function_exists( 'bid_sources_amazon_front_cards' ) ? array_slice( array_filter( (array) bid_sources_amazon_front_cards( 1 ), 'is_string' ), 0, 1 ) : array();
$bid_cards    = array() === $bid_products ? 6 : 5;
$bid_posts    = array_slice( $bid_posts, 0, $bid_cards );
$bid_page     = (int) get_option( 'page_for_posts' );
$bid_all      = $bid_page > 0 ? (string) get_permalink( $bid_page ) : '';
?>
<!-- wp:html -->
<section class="bid-section" aria-labelledby="bid-latest-title" data-bid-box="latest">
<?php echo brauchichdoch_section_head( 'bid-latest-title', __( 'Neu bei uns', 'brauchichdoch' ), __( 'Frisch auf dem Tisch', 'brauchichdoch' ), __( 'Das Neueste aus der Redaktion. Der Rest wartet weiter unten, versprochen.', 'brauchichdoch' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<?php echo brauchichdoch_post_list( $bid_posts, $bid_cards, $bid_products ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Beiträge in der Funktion, Produkte im Plugin escapt. ?>
<p class="bid-latest-more"><a class="bid-button" href="<?php echo esc_url( '' !== $bid_all ? $bid_all : '#entdecken' ); ?>"><?php echo esc_html( '' !== $bid_all ? __( 'Alle Beiträge ansehen', 'brauchichdoch' ) : __( 'Mehr entdecken', 'brauchichdoch' ) ); ?></a></p>
<?php if ( array() !== $bid_products && function_exists( 'bid_sources_amazon_disclosure_text' ) ) : ?>
	<?php echo bid_sources_amazon_disclosure_text(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Plugin escapt. ?>
<?php elseif ( array() !== $bid_products ) : ?>
<p class="bid-products-note"><sup>*</sup> <?php esc_html_e( 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen. Produkte mit „Anzeige“ führen zu Amazon. Kein Test, keine Empfehlung, Preise siehst du bei Amazon.', 'brauchichdoch' ); ?></p>
<?php endif; ?>
</section>
<!-- /wp:html -->
