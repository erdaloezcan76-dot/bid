<?php
/**
 * Title: Mehr vom gleichen Typ
 * Slug: brauchichdoch/related
 * Categories: query
 * Inserter: no
 *
 * Drei weitere Inhalte desselben Typs, ohne den aktuellen. Ohne Treffer bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_type   = (string) get_post_type();
$bid_object = get_post_type_object( $bid_type );
if ( '' === $bid_type || ! $bid_object instanceof WP_Post_Type ) {
	return;
}
$bid_related = get_posts(
	array(
		'post_type'        => $bid_type,
		'numberposts'      => 3,
		'post__not_in'     => array( (int) get_the_ID() ),
		'suppress_filters' => false,
	)
);
if ( array() === $bid_related ) {
	return;
}
/* translators: %s: Inhaltstyp, z. B. „Kaufberatungen“. */
$bid_heading = sprintf( __( 'Mehr %s', 'brauchichdoch' ), $bid_object->labels->name );
?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"24px"}}},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<div class="wp-block-group" style="padding-top:24px">
<!-- wp:heading {"fontSize":"large"} -->
<h2 class="wp-block-heading has-large-font-size"><?php echo esc_html( $bid_heading ); ?></h2>
<!-- /wp:heading -->
<!-- wp:html -->
<ul class="bid-card-grid">
<?php foreach ( $bid_related as $bid_post ) : ?>
<li class="bid-card"><a href="<?php echo esc_url( (string) get_permalink( $bid_post ) ); ?>"><strong class="bid-card__title"><?php echo esc_html( get_the_title( $bid_post ) ); ?></strong><span class="bid-card__excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt( $bid_post ), 14 ) ); ?></span></a></li>
<?php endforeach; ?>
</ul>
<!-- /wp:html -->
</div>
<!-- /wp:group -->
