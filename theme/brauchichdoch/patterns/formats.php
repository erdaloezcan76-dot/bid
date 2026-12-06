<?php
/**
 * Title: Startseite: Jeder Beitrag hat ein Format
 * Slug: brauchichdoch/formats
 * Categories: featured
 * Inserter: no
 *
 * Formate mit mindestens einem Inhalt, mit Symbol und Beschreibung (Beschreibung des Formats im Admin). Ohne Inhalte bleibt der Abschnitt leer.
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
<section data-bid-box="formats" class="bid-band" aria-labelledby="bid-formats-title">
<div class="bid-section">
<?php
echo brauchichdoch_section_head( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt.
	'bid-formats-title',
	__( 'So findest du dich zurecht', 'brauchichdoch' ),
	__( 'Beitragsformate: So erkennst du, was dich erwartet', 'brauchichdoch' ),
	__( 'Am Format erkennst du sofort, was dich erwartet: eine ehrliche Abwägung, ein kleiner Kauf mit großer Wirkung oder etwas, das du dir einfach mal gönnst.', 'brauchichdoch' )
);
?>
<ul class="bid-formats">
<?php foreach ( $bid_formats as $bid_term ) : ?>
	<?php
	$bid_link = $bid_term instanceof WP_Term ? get_term_link( $bid_term ) : '';
	if ( ! is_string( $bid_link ) || '' === $bid_link ) {
		continue;
	}
	$bid_text = trim( wp_strip_all_tags( term_description( $bid_term->term_id ) ) );
	?>
<li><a class="bid-format" href="<?php echo esc_url( $bid_link ); ?>"><span class="bid-format__icon"><?php echo brauchichdoch_icon( brauchichdoch_format_icon( $bid_term->slug ), 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- festes SVG. ?></span>
<span class="bid-format__text"><strong><?php echo esc_html( $bid_term->name ); ?></strong><?php echo '' !== $bid_text ? '<span>' . esc_html( $bid_text ) . '</span>' : ''; ?></span></a></li>
<?php endforeach; ?>
</ul>
</div>
</section>
<!-- /wp:html -->
