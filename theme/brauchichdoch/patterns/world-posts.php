<?php
/**
 * Title: Produktwelt: Beiträge
 * Slug: brauchichdoch/world-posts
 * Categories: query
 * Inserter: no
 *
 * Die neuesten Beiträge aus den Kategorien der Welt. Ohne Kategorien oder Beiträge bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_categories = function_exists( 'bid_catalog_categories' ) ? bid_catalog_categories( (int) get_the_ID() ) : array();
$bid_term_ids   = array_map( static fn( array $bid_c ): int => (int) $bid_c['id'], $bid_categories );
if ( array() === $bid_term_ids ) {
	return;
}
$bid_posts = get_posts(
	array(
		'post_type'        => function_exists( 'bid_catalog_content_types' ) ? bid_catalog_content_types() : 'post',
		'numberposts'      => 12,
		'suppress_filters' => false,
		'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- eine Taxonomie, wenige Begriffe.
			array(
				'taxonomy' => 'bid_category',
				'terms'    => $bid_term_ids,
			),
		),
	)
);
if ( array() === $bid_posts ) {
	return;
}
?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"16px","bottom":"56px","left":"16px","right":"16px"}}},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<div class="wp-block-group" style="padding-top:16px;padding-right:16px;padding-bottom:56px;padding-left:16px">
<!-- wp:heading {"fontSize":"large"} -->
<h2 class="wp-block-heading has-large-font-size"><?php esc_html_e( 'Beiträge aus dieser Welt', 'brauchichdoch' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:html -->
<ul class="bid-card-grid">
<?php foreach ( $bid_posts as $bid_post ) : ?>
	<?php $bid_formats = get_the_terms( $bid_post, 'bid_format' ); ?>
<li class="bid-card"><a href="<?php echo esc_url( (string) get_permalink( $bid_post ) ); ?>">
	<?php if ( is_array( $bid_formats ) && array() !== $bid_formats ) : ?>
<span class="bid-card__format"><?php echo esc_html( $bid_formats[0]->name ); ?></span>
	<?php endif; ?>
<strong class="bid-card__title"><?php echo esc_html( get_the_title( $bid_post ) ); ?></strong>
<span class="bid-card__excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt( $bid_post ), 18 ) ); ?></span></a></li>
<?php endforeach; ?>
</ul>
<!-- /wp:html -->
</div>
<!-- /wp:group -->
