<?php
/**
 * Title: Produktwelt: Kategorien
 * Slug: brauchichdoch/world-categories
 * Categories: query
 * Inserter: no
 *
 * Hauptkategorien der Welt als Karten. Nur Hauptkategorien haben ein Bild (Entscheidung vom 01.12.2026); ohne Bild bleibt die Farbfläche der Welt.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_world_id   = (int) get_the_ID();
$bid_categories = brauchichdoch_top_categories( $bid_world_id );
if ( array() === $bid_categories ) {
	return;
}
$bid_slug = (string) get_post_field( 'post_name', $bid_world_id );
?>
<!-- wp:html -->
<section data-bid-box="categories" class="bid-band" aria-labelledby="bid-world-categories-title">
<div class="bid-section">
<?php
echo brauchichdoch_section_head( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt.
	'bid-world-categories-title',
	__( 'Kategorien', 'brauchichdoch' ),
	/* translators: %s: Name der Produktwelt. */
	sprintf( __( 'Was suchst du in %s?', 'brauchichdoch' ), get_the_title( $bid_world_id ) )
);
?>
<ul class="bid-card-grid bid-card-grid--cats">
<?php foreach ( $bid_categories as $bid_category ) : ?>
	<?php
	$bid_image = function_exists( 'bid_core_term_image' ) ? bid_core_term_image( (int) $bid_category['id'], 'medium_large', false ) : '';
	$bid_text  = wp_trim_words( wp_strip_all_tags( term_description( (int) $bid_category['id'] ) ), 16 );
	?>
<li class="bid-card bid-card--cat"><a href="<?php echo esc_url( $bid_category['url'] ); ?>">
<span class="bid-card__media bid-card__media--photo <?php echo esc_attr( brauchichdoch_tint( $bid_slug ) ); ?>"><?php echo wp_kses_post( $bid_image ); ?></span>
<span class="bid-card__body"><strong class="bid-card__title"><?php echo esc_html( $bid_category['name'] ); ?></strong><?php echo '' !== $bid_text ? '<span class="bid-card__excerpt">' . esc_html( $bid_text ) . '</span>' : ''; ?></span>
</a></li>
<?php endforeach; ?>
</ul>
</div>
</section>
<!-- /wp:html -->
