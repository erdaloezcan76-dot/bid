<?php
/**
 * Title: Produktwelt: Kopf
 * Slug: brauchichdoch/world-head
 * Categories: banner
 * Inserter: no
 *
 * Titel, Kurzbeschreibung und Kategorien der Welt. Kategorien kommen aus bid-catalog.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_world_id   = (int) get_the_ID();
$bid_tagline    = (string) get_post_meta( $bid_world_id, 'bid_tagline', true );
$bid_categories = function_exists( 'bid_catalog_categories' ) ? bid_catalog_categories( $bid_world_id ) : array();
?>
<!-- wp:group {"backgroundColor":"ink","textColor":"paper","style":{"spacing":{"padding":{"top":"48px","bottom":"48px","left":"16px","right":"16px"},"blockGap":"16px"}},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<div class="wp-block-group has-paper-color has-ink-background-color has-text-color has-background" style="padding-top:48px;padding-right:16px;padding-bottom:48px;padding-left:16px">
<!-- wp:heading {"level":1,"textColor":"signal","fontSize":"huge"} -->
<h1 class="wp-block-heading has-signal-color has-text-color has-huge-font-size"><?php echo esc_html( get_the_title( $bid_world_id ) ); ?></h1>
<!-- /wp:heading -->
<?php if ( '' !== $bid_tagline ) : ?>
<!-- wp:paragraph {"style":{"typography":{"fontSize":"20px"}}} -->
<p style="font-size:20px"><?php echo esc_html( $bid_tagline ); ?></p>
<!-- /wp:paragraph -->
<?php endif; ?>
<?php if ( array() !== $bid_categories ) : ?>
<!-- wp:html -->
<nav aria-label="<?php esc_attr_e( 'Kategorien', 'brauchichdoch' ); ?>"><ul class="bid-category-chips">
	<?php foreach ( $bid_categories as $bid_category ) : ?>
		<?php
		if ( 0 !== $bid_category['parent'] || '' === $bid_category['url'] ) {
			continue;
		}
		?>
<li><a href="<?php echo esc_url( $bid_category['url'] ); ?>"><?php echo esc_html( $bid_category['name'] ); ?></a></li>
	<?php endforeach; ?>
</ul></nav>
<!-- /wp:html -->
<?php endif; ?>
</div>
<!-- /wp:group -->
