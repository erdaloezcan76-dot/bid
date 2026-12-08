<?php
/**
 * Title: Beitrag: Kopf
 * Slug: brauchichdoch/article-head
 * Categories: text
 * Inserter: no
 *
 * Brotkrumen, Format, Titel, Anriss und Meta-Zeile eines Beitrags, einer Durchblick-Seite oder Kollektion.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_post = get_post();
if ( ! $bid_post instanceof WP_Post ) {
	return;
}
$bid_world    = function_exists( 'bid_catalog_world_of_post' ) ? bid_catalog_world_of_post( $bid_post->ID ) : null;
$bid_category = brauchichdoch_category( $bid_post );
$bid_format   = brauchichdoch_format( $bid_post );
$bid_how      = get_page_by_path( 'so-arbeiten-wir' );
$bid_type     = get_post_type_object( $bid_post->post_type );
if ( '' === $bid_format && 'post' !== $bid_post->post_type && $bid_type instanceof WP_Post_Type ) {
	$bid_format = (string) $bid_type->labels->singular_name;
}
?>
<!-- wp:html -->
<header class="bid-article-head">
<nav class="bid-crumbs" aria-label="<?php esc_attr_e( 'Brotkrumen', 'brauchichdoch' ); ?>">
<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Start', 'brauchichdoch' ); ?></a>
<?php if ( null !== $bid_world ) : ?>
/ <a href="<?php echo esc_url( $bid_world['url'] ); ?>"><?php echo esc_html( $bid_world['title'] ); ?></a>
<?php endif; ?>
<?php if ( null !== $bid_category ) : ?>
	<?php
	$bid_cat_link = get_term_link( $bid_category );
	$bid_cat_html = is_string( $bid_cat_link ) ? '<a href="' . esc_url( $bid_cat_link ) . '">' . esc_html( $bid_category->name ) . '</a>' : esc_html( $bid_category->name );
	?>
/ <?php echo $bid_cat_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben escapt. ?>
<?php endif; ?>
</nav>
<?php if ( '' !== $bid_format ) : ?>
	<?php $bid_format_term = brauchichdoch_format_term( $bid_post ); ?>
<span class="bid-pill"><?php echo brauchichdoch_icon( brauchichdoch_format_icon( null !== $bid_format_term ? $bid_format_term->slug : '' ), 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- festes SVG. ?><?php echo esc_html( $bid_format ); ?></span>
<?php endif; ?>
<h1 class="bid-article-head__title"><?php echo esc_html( brauchichdoch_display_title( $bid_post ) ); ?></h1>
<?php if ( has_excerpt( $bid_post ) ) : ?>
<p class="bid-article-head__lead"><?php echo esc_html( get_the_excerpt( $bid_post ) ); ?></p>
<?php endif; ?>
<p class="bid-article-head__meta">
<span><?php echo esc_html( (string) get_the_date( 'j. F Y', $bid_post ) ); ?></span>
<span aria-hidden="true">·</span>
<span><?php echo esc_html( sprintf( /* translators: %d: Minuten. */ __( '%d Min. Lesezeit', 'brauchichdoch' ), brauchichdoch_reading_minutes( $bid_post ) ) ); ?></span>
<?php if ( $bid_how instanceof WP_Post && 'publish' === $bid_how->post_status ) : ?>
<span aria-hidden="true">·</span>
<a href="<?php echo esc_url( (string) get_permalink( $bid_how ) ); ?>"><?php esc_html_e( 'So arbeiten wir', 'brauchichdoch' ); ?></a>
<?php endif; ?>
</p>
</header>
<!-- /wp:html -->
