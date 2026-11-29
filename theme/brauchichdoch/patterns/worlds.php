<?php
/**
 * Title: Startseite: Produktwelten
 * Slug: brauchichdoch/worlds
 * Categories: featured
 * Inserter: no
 *
 * Zeigt nur veröffentlichte Welten als Bildkacheln. Unfertige Welten erscheinen nicht (ADR-0001).
 *
 * @package BrauchIchDoch\Theme
 */

$bid_worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
if ( array() === $bid_worlds ) {
	return;
}
?>
<!-- wp:html -->
<section class="bid-section" aria-labelledby="bid-worlds-title">
<div class="bid-section__head"><h2 id="bid-worlds-title"><?php esc_html_e( 'Produktwelten', 'brauchichdoch' ); ?></h2></div>
<ul class="bid-worlds" data-bid-world-list>
<?php foreach ( $bid_worlds as $bid_world ) : ?>
	<?php $bid_image = has_post_thumbnail( $bid_world['id'] ) ? (string) get_the_post_thumbnail( $bid_world['id'], 'large', array( 'loading' => 'lazy' ) ) : ''; ?>
<li data-bid-world="<?php echo esc_attr( $bid_world['slug'] ); ?>"><a href="<?php echo esc_url( $bid_world['url'] ); ?>">
<span class="bid-worlds__media<?php echo '' === $bid_image ? ' bid-card__media--empty' : ''; ?>"><?php echo wp_kses_post( $bid_image ); ?></span>
<span class="bid-worlds__label"><strong><?php echo esc_html( $bid_world['title'] ); ?></strong><?php if ( '' !== $bid_world['tagline'] ) : ?><span><?php echo esc_html( $bid_world['tagline'] ); ?></span><?php endif; ?></span>
<span class="bid-worlds__arrow" aria-hidden="true">→</span>
</a></li>
<?php endforeach; ?>
</ul>
</section>
<!-- /wp:html -->
