<?php
/**
 * Title: Navigation der Produktwelten
 * Slug: brauchichdoch/world-nav
 * Categories: header
 * Inserter: no
 *
 * @package BrauchIchDoch\Theme
 */

$bid_worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
if ( array() === $bid_worlds ) {
	return;
}
?>
<!-- wp:html -->
<nav aria-label="<?php esc_attr_e( 'Produktwelten', 'brauchichdoch' ); ?>"><ul class="bid-world-nav" data-bid-world-list>
<?php foreach ( $bid_worlds as $bid_world ) : ?>
<li data-bid-world="<?php echo esc_attr( $bid_world['slug'] ); ?>"><a href="<?php echo esc_url( $bid_world['url'] ); ?>"><?php echo esc_html( $bid_world['title'] ); ?></a></li>
<?php endforeach; ?>
</ul></nav>
<!-- /wp:html -->
