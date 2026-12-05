<?php
/**
 * Title: Passt auch dazu
 * Slug: brauchichdoch/related
 * Categories: query
 * Inserter: no
 *
 * Drei weitere Inhalte als Karten über die volle Breite, bevorzugt aus derselben Kategorie, ohne den aktuellen. Ohne Treffer bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_post = get_post();
if ( ! $bid_post instanceof WP_Post ) {
	return;
}
$bid_category = brauchichdoch_category( $bid_post );
$bid_args     = array(
	'post_type'        => brauchichdoch_content_types(),
	'numberposts'      => 6,
	'post__not_in'     => array( $bid_post->ID ),
	'suppress_filters' => false,
);
$bid_related  = array();
if ( null !== $bid_category ) {
	$bid_related = get_posts(
		$bid_args + array(
			'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- ein Begriff.
				array(
					'taxonomy' => 'bid_category',
					'terms'    => array( $bid_category->term_id ),
				),
			),
		)
	);
}
if ( count( $bid_related ) < 3 ) {
	$bid_seen = array_map( static fn( WP_Post $bid_p ): int => $bid_p->ID, $bid_related );
	foreach ( get_posts( $bid_args ) as $bid_more ) {
		if ( ! in_array( $bid_more->ID, $bid_seen, true ) ) {
			$bid_related[] = $bid_more;
		}
	}
}
$bid_related = array_slice( array_values( array_filter( $bid_related, 'brauchichdoch_is_listable' ) ), 0, 3 );
if ( array() === $bid_related ) {
	return;
}
?>
<!-- wp:html -->
<section class="bid-related" aria-labelledby="bid-related-title">
<div class="bid-related__inner">
<p class="bid-eyebrow" id="bid-related-title"><?php esc_html_e( 'Passt auch dazu', 'brauchichdoch' ); ?></p>
<ul class="bid-card-grid">
<?php foreach ( $bid_related as $bid_item ) : ?>
	<?php echo brauchichdoch_card( $bid_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<?php endforeach; ?>
</ul>
</div>
</section>
<!-- /wp:html -->
