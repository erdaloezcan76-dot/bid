<?php
/**
 * Title: Startseite: Produktwelten
 * Slug: brauchichdoch/worlds
 * Categories: featured
 * Inserter: no
 *
 * Zeigt nur veröffentlichte Welten. Unfertige Welten erscheinen nicht (ADR-0001).
 *
 * @package BrauchIchDoch\Theme
 */

$bid_worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
if ( array() === $bid_worlds ) {
	return;
}
?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"32px","bottom":"64px","left":"16px","right":"16px"}}},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<div class="wp-block-group" style="padding-top:32px;padding-right:16px;padding-bottom:64px;padding-left:16px">
<!-- wp:heading {"fontSize":"large"} -->
<h2 class="wp-block-heading has-large-font-size"><?php esc_html_e( 'Produktwelten', 'brauchichdoch' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:html -->
<ul class="bid-worlds" data-bid-world-list>
<?php foreach ( $bid_worlds as $bid_world ) : ?>
<li data-bid-world="<?php echo esc_attr( $bid_world['slug'] ); ?>"><a href="<?php echo esc_url( $bid_world['url'] ); ?>"><strong><?php echo esc_html( $bid_world['title'] ); ?></strong><span><?php echo esc_html( $bid_world['tagline'] ); ?></span></a></li>
<?php endforeach; ?>
</ul>
<!-- /wp:html -->
</div>
<!-- /wp:group -->
