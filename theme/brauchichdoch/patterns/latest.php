<?php
/**
 * Title: Startseite: Frisch erschienen
 * Slug: brauchichdoch/latest
 * Categories: query
 * Inserter: no
 *
 * Die neuesten Inhalte ohne den Aufmacher: drei als Textkacheln, vier als Zeilen. Ohne Inhalte bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_posts = array_values(
	array_filter(
		get_posts(
			array(
				'post_type'        => brauchichdoch_content_types(),
				'numberposts'      => 10,
				'suppress_filters' => false,
			)
		),
		'brauchichdoch_is_listable'
	)
);
// Der erste steht schon als Aufmacher oben.
$bid_posts = array_slice( $bid_posts, 1, 7 );
if ( array() === $bid_posts ) {
	return;
}
$bid_page = (int) get_option( 'page_for_posts' );
$bid_all  = $bid_page > 0 ? (string) get_permalink( $bid_page ) : '';
?>
<!-- wp:html -->
<section class="bid-section" aria-labelledby="bid-latest-title">
<?php echo brauchichdoch_section_head( 'bid-latest-title', __( 'Neu bei uns', 'brauchichdoch' ), __( 'Neue Beiträge: frisch erschienen', 'brauchichdoch' ), '', $bid_all, __( 'Alle Beiträge', 'brauchichdoch' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<?php echo brauchichdoch_post_list( $bid_posts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
</section>
<!-- /wp:html -->
