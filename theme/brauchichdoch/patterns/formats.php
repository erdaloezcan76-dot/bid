<?php
/**
 * Title: Startseite: Nach Format stöbern
 * Slug: brauchichdoch/formats
 * Categories: featured
 * Inserter: no
 *
 * Formate mit mindestens einem Inhalt als Chips. Ohne bid-catalog oder ohne Inhalte bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! taxonomy_exists( 'bid_format' ) ) {
	return;
}
$bid_formats = get_terms(
	array(
		'taxonomy'   => 'bid_format',
		'hide_empty' => true,
	)
);
if ( ! is_array( $bid_formats ) || array() === $bid_formats ) {
	return;
}
?>
<!-- wp:html -->
<section class="bid-section bid-formats" aria-labelledby="bid-formats-title">
<p class="bid-eyebrow" id="bid-formats-title"><?php esc_html_e( 'Nach Format stöbern', 'brauchichdoch' ); ?></p>
<ul class="bid-chips">
<?php foreach ( $bid_formats as $bid_term ) : ?>
	<?php
	$bid_link = $bid_term instanceof WP_Term ? get_term_link( $bid_term ) : '';
	if ( ! is_string( $bid_link ) || '' === $bid_link ) {
		continue;
	}
	?>
<li><a class="bid-chip-link" href="<?php echo esc_url( $bid_link ); ?>"><?php echo esc_html( $bid_term->name ); ?></a></li>
<?php endforeach; ?>
</ul>
</section>
<!-- /wp:html -->
