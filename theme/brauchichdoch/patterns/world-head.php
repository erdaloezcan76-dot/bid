<?php
/**
 * Title: Produktwelt: Kopf
 * Slug: brauchichdoch/world-head
 * Categories: banner
 * Inserter: no
 *
 * Brotkrumen, Titel, Kurzbeschreibung (Text oben, im Admin pflegbar) und Bild der Welt. Ohne Bild einspaltig.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_world_id = (int) get_the_ID();
$bid_tagline  = (string) get_post_meta( $bid_world_id, 'bid_tagline', true );
$bid_count    = count( brauchichdoch_top_categories( $bid_world_id ) );
$bid_image    = brauchichdoch_world_image( $bid_world_id, 'large', true );
?>
<!-- wp:html -->
<section class="bid-head<?php echo '' === $bid_image ? ' bid-head--solo' : ''; ?>">
<div class="bid-head__text">
<nav class="bid-crumbs" aria-label="<?php esc_attr_e( 'Brotkrumen', 'brauchichdoch' ); ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Start', 'brauchichdoch' ); ?></a> / <?php esc_html_e( 'Produktwelten', 'brauchichdoch' ); ?></nav>
<h1 class="bid-head__title"><?php echo esc_html( get_the_title( $bid_world_id ) ); ?></h1>
<?php if ( '' !== $bid_tagline ) : ?>
<p class="bid-head__lead"><?php echo esc_html( $bid_tagline ); ?></p>
<?php endif; ?>
<?php if ( $bid_count > 0 ) : ?>
<p class="bid-head__facts"><span><?php echo brauchichdoch_icon( 'list', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- festes SVG. ?><?php echo esc_html( sprintf( /* translators: %d: Anzahl. */ _n( '%d Kategorie', '%d Kategorien', $bid_count, 'brauchichdoch' ), $bid_count ) ); ?></span></p>
<?php endif; ?>
</div>
<?php if ( '' !== $bid_image ) : ?>
<div class="bid-head__media"><?php echo wp_kses_post( $bid_image ); ?></div>
<?php endif; ?>
</section>
<!-- /wp:html -->
