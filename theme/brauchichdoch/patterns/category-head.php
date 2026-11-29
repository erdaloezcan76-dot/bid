<?php
/**
 * Title: Kategorie: Kopf
 * Slug: brauchichdoch/category-head
 * Categories: banner
 * Inserter: no
 *
 * Brotkrumen mit Produktwelt, Titel, Beschreibung, Unterkategorien und Kategoriebild (bid-core). Ohne Bild einspaltig.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_term = get_queried_object();
if ( ! $bid_term instanceof WP_Term ) {
	return;
}
$bid_image       = function_exists( 'bid_core_term_image' ) ? bid_core_term_image( $bid_term->term_id, 'large' ) : '';
$bid_description = trim( wp_strip_all_tags( term_description( $bid_term->term_id ) ) );
$bid_children    = get_terms(
	array(
		'taxonomy'   => $bid_term->taxonomy,
		'parent'     => $bid_term->term_id,
		'hide_empty' => true,
	)
);
$bid_world       = null;
if ( function_exists( 'bid_catalog_worlds' ) && function_exists( 'bid_catalog_categories' ) ) {
	foreach ( bid_catalog_worlds() as $bid_candidate ) {
		foreach ( bid_catalog_categories( (int) $bid_candidate['id'] ) as $bid_category ) {
			if ( (int) $bid_category['id'] === $bid_term->term_id ) {
				$bid_world = $bid_candidate;
				break 2;
			}
		}
	}
}
$bid_inner = 'bid-world-head__inner' . ( '' === $bid_image ? ' bid-world-head__inner--solo' : '' );
?>
<!-- wp:html -->
<section class="bid-world-head bid-category-head">
<div class="<?php echo esc_attr( $bid_inner ); ?>">
<div class="bid-world-head__text">
<nav class="bid-crumbs" aria-label="<?php esc_attr_e( 'Brotkrumen', 'brauchichdoch' ); ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Start', 'brauchichdoch' ); ?></a>
<?php echo null !== $bid_world ? ' / <a href="' . esc_url( (string) $bid_world['url'] ) . '">' . esc_html( (string) $bid_world['title'] ) . '</a>' : ''; ?>
</nav>
<h1><?php echo esc_html( $bid_term->name ); ?></h1>
<?php echo '' !== $bid_description ? '<p class="bid-world-head__lead">' . esc_html( $bid_description ) . '</p>' : ''; ?>
<?php if ( is_array( $bid_children ) && array() !== $bid_children ) : ?>
<nav aria-label="<?php esc_attr_e( 'Unterkategorien', 'brauchichdoch' ); ?>"><ul class="bid-category-chips">
	<?php foreach ( $bid_children as $bid_child ) : ?>
		<?php $bid_link = $bid_child instanceof WP_Term ? get_term_link( $bid_child ) : ''; ?>
		<?php if ( is_string( $bid_link ) && '' !== $bid_link ) : ?>
<li><a href="<?php echo esc_url( $bid_link ); ?>"><?php echo esc_html( $bid_child->name ); ?></a></li>
		<?php endif; ?>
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
