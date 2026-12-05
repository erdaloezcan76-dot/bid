<?php
/**
 * Title: Kategorie: Kopf
 * Slug: brauchichdoch/category-head
 * Categories: banner
 * Inserter: no
 *
 * Brotkrumen mit Produktwelt, Titel, Beschreibung (Text oben, im Admin pflegbar), Unterkategorien und Bild.
 * Ein Bild haben nur Hauptkategorien (bid-core). Ohne Bild steht rechts die Markenfläche (brauchichdoch_brand_panel).
 *
 * @package BrauchIchDoch\Theme
 */

$bid_term = get_queried_object();
if ( ! $bid_term instanceof WP_Term ) {
	return;
}
$bid_image    = function_exists( 'bid_core_term_image' ) ? bid_core_term_image( $bid_term->term_id, 'large' ) : '';
$bid_text     = trim( (string) term_description( $bid_term->term_id ) );
$bid_children = get_terms(
	array(
		'taxonomy'   => $bid_term->taxonomy,
		'parent'     => $bid_term->term_id,
		'hide_empty' => true,
	)
);
$bid_parent   = $bid_term->parent > 0 ? get_term( $bid_term->parent, $bid_term->taxonomy ) : null;
$bid_world    = brauchichdoch_world_of_term( $bid_term );
?>
<!-- wp:html -->
<section class="bid-head">
<div class="bid-head__text">
<nav class="bid-crumbs" aria-label="<?php esc_attr_e( 'Brotkrumen', 'brauchichdoch' ); ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Start', 'brauchichdoch' ); ?></a>
<?php echo null !== $bid_world ? ' / <a href="' . esc_url( (string) $bid_world['url'] ) . '">' . esc_html( (string) $bid_world['title'] ) . '</a>' : ''; ?>
<?php
if ( $bid_parent instanceof WP_Term ) {
	$bid_parent_link = get_term_link( $bid_parent );
	echo is_string( $bid_parent_link ) ? ' / <a href="' . esc_url( $bid_parent_link ) . '">' . esc_html( $bid_parent->name ) . '</a>' : '';
}
?>
</nav>
<h1 class="bid-head__title"><?php echo esc_html( $bid_term->name ); ?></h1>
<?php echo '' !== $bid_text ? '<div class="bid-head__lead">' . wp_kses_post( $bid_text ) . '</div>' : ''; ?>
<?php if ( is_array( $bid_children ) && array() !== $bid_children ) : ?>
<nav aria-label="<?php esc_attr_e( 'Unterkategorien', 'brauchichdoch' ); ?>"><ul class="bid-chips">
	<?php foreach ( $bid_children as $bid_child ) : ?>
		<?php $bid_link = $bid_child instanceof WP_Term ? get_term_link( $bid_child ) : ''; ?>
		<?php if ( is_string( $bid_link ) && '' !== $bid_link ) : ?>
<li><a class="bid-chip-link" href="<?php echo esc_url( $bid_link ); ?>"><?php echo esc_html( $bid_child->name ); ?></a></li>
		<?php endif; ?>
	<?php endforeach; ?>
</ul></nav>
<?php endif; ?>
</div>
<?php if ( '' !== $bid_image ) : ?>
<div class="bid-head__media"><?php echo wp_kses_post( $bid_image ); ?></div>
<?php else : ?>
	<?php echo brauchichdoch_brand_panel( $bid_term->name, null !== $bid_world ? (string) $bid_world['slug'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Funktion escapt selbst. ?>
<?php endif; ?>
</section>
<!-- /wp:html -->
