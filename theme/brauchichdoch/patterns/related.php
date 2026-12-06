<?php
/**
 * Title: Passt auch dazu
 * Slug: brauchichdoch/related
 * Categories: query
 * Inserter: no
 *
 * Drei weitere Inhalte als Karten über die volle Breite: zuerst die gepflegten verwandten Beiträge (bid-core,
 * `bid_core_related_posts`), dann aus derselben Kategorie, ohne den aktuellen. Ohne Treffer bleibt der Abschnitt leer.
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
$bid_related  = function_exists( 'bid_core_related_posts' ) ? bid_core_related_posts( $bid_post->ID ) : array();
if ( null !== $bid_category && count( $bid_related ) < 3 ) {
	$bid_related = array_merge(
		$bid_related,
		get_posts(
			$bid_args + array(
				'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- ein Begriff.
					array(
						'taxonomy' => 'bid_category',
						'terms'    => array( $bid_category->term_id ),
					),
				),
			)
		)
	);
}
if ( count( $bid_related ) < 3 ) {
	$bid_related = array_merge( $bid_related, get_posts( $bid_args ) );
}
$bid_unique = array();
foreach ( $bid_related as $bid_item ) {
	if ( $bid_item instanceof WP_Post && $bid_item->ID !== $bid_post->ID && brauchichdoch_is_listable( $bid_item ) ) {
		$bid_unique[ $bid_item->ID ] = $bid_item;
	}
}
$bid_related = array_slice( array_values( $bid_unique ), 0, 3 );
if ( array() === $bid_related ) {
	return;
}
?>
<!-- wp:html -->
<section data-bid-box="related" class="bid-related" aria-labelledby="bid-related-title">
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
