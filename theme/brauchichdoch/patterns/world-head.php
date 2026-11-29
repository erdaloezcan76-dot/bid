<?php
/**
 * Title: Produktwelt: Kopf
 * Slug: brauchichdoch/world-head
 * Categories: banner
 * Inserter: no
 *
 * Titel, Kurzbeschreibung, Kategorien und Bild der Welt. Kategorien kommen aus bid-catalog.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_world_id   = (int) get_the_ID();
$bid_tagline    = (string) get_post_meta( $bid_world_id, 'bid_tagline', true );
$bid_categories = function_exists( 'bid_catalog_categories' ) ? bid_catalog_categories( $bid_world_id ) : array();
$bid_image      = has_post_thumbnail( $bid_world_id ) ? (string) get_the_post_thumbnail( $bid_world_id, 'large' ) : '';
?>
<!-- wp:html -->
<section class="bid-world-head">
<div class="bid-world-head__inner<?php echo '' === $bid_image ? ' bid-world-head__inner--solo' : ''; ?>">
<div class="bid-world-head__text">
<nav class="bid-crumbs" aria-label="<?php esc_attr_e( 'Brotkrumen', 'brauchichdoch' ); ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Start', 'brauchichdoch' ); ?></a> / <?php esc_html_e( 'Produktwelten', 'brauchichdoch' ); ?></nav>
<h1><?php echo esc_html( get_the_title( $bid_world_id ) ); ?></h1>
<?php if ( '' !== $bid_tagline ) : ?>
<p class="bid-world-head__lead"><?php echo esc_html( $bid_tagline ); ?></p>
<?php endif; ?>
<?php if ( array() !== $bid_categories ) : ?>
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
<?php endif; ?>
</div>
<?php if ( '' !== $bid_image ) : ?>
<div class="bid-world-head__media"><?php echo wp_kses_post( $bid_image ); ?></div>
<?php endif; ?>
</div>
</section>
<!-- /wp:html -->
