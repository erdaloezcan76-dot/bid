<?php
/**
 * Title: Produktwelt: Kopf
 * Slug: brauchichdoch/world-head
 * Categories: banner
 * Inserter: no
 *
 * Brotkrumen, Titel, Text oben (Auszug der Welt, sonst Kurzbeschreibung) und Bild der Welt. Ohne Bild die Markenfläche.
 * Gibt es einen Auszug, steht die Kurzbeschreibung als Stichworte neben der Zahl der Kategorien.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_world_id = (int) get_the_ID();
$bid_tagline  = (string) get_post_meta( $bid_world_id, 'bid_tagline', true );
$bid_intro    = has_excerpt( $bid_world_id ) ? trim( (string) get_post_field( 'post_excerpt', $bid_world_id ) ) : '';
$bid_lead     = '' !== $bid_intro ? $bid_intro : $bid_tagline;
$bid_keywords = '' !== $bid_intro ? $bid_tagline : '';
$bid_count    = count( brauchichdoch_top_categories( $bid_world_id ) );
$bid_image    = brauchichdoch_world_image( $bid_world_id, 'large', true );
?>
<!-- wp:html -->
<section class="bid-head">
<div class="bid-head__text">
<nav class="bid-crumbs" aria-label="<?php esc_attr_e( 'Brotkrumen', 'brauchichdoch' ); ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Start', 'brauchichdoch' ); ?></a> / <?php esc_html_e( 'Produktwelten', 'brauchichdoch' ); ?></nav>
<h1 class="bid-head__title"><?php echo esc_html( get_the_title( $bid_world_id ) ); ?></h1>
<?php if ( '' !== $bid_lead ) : ?>
<p class="bid-head__lead"><?php echo esc_html( $bid_lead ); ?></p>
<?php endif; ?>
<?php if ( $bid_count > 0 || '' !== $bid_keywords ) : ?>
<p class="bid-head__facts">
	<?php if ( $bid_count > 0 ) : ?>
<span><?php echo brauchichdoch_icon( 'list', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- festes SVG. ?><?php echo esc_html( sprintf( /* translators: %d: Anzahl. */ _n( '%d Kategorie', '%d Kategorien', $bid_count, 'brauchichdoch' ), $bid_count ) ); ?></span>
	<?php endif; ?>
	<?php if ( '' !== $bid_keywords ) : ?>
<span><?php echo esc_html( $bid_keywords ); ?></span>
	<?php endif; ?>
</p>
<?php endif; ?>
</div>
<?php if ( '' !== $bid_image ) : ?>
<div class="bid-head__media"><?php echo wp_kses_post( $bid_image ); ?></div>
<?php else : ?>
	<?php echo brauchichdoch_brand_panel( get_the_title( $bid_world_id ), (string) get_post_field( 'post_name', $bid_world_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Funktion escapt selbst. ?>
<?php endif; ?>
</section>
<!-- /wp:html -->
