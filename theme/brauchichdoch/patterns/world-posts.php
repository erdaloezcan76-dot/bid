<?php
/**
 * Title: Produktwelt: Beiträge
 * Slug: brauchichdoch/world-posts
 * Categories: query
 * Inserter: no
 *
 * Die neuesten Inhalte aus den Kategorien der Welt: der erste als Aufmacher (Textkachel), daneben weitere als Zeilen.
 * Ohne Kategorien oder Inhalte bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_categories = function_exists( 'bid_catalog_categories' ) ? bid_catalog_categories( (int) get_the_ID() ) : array();
$bid_term_ids   = array_map( static fn( array $bid_c ): int => (int) $bid_c['id'], $bid_categories );
if ( array() === $bid_term_ids ) {
	return;
}
$bid_posts = get_posts(
	array(
		'post_type'        => brauchichdoch_content_types(),
		'numberposts'      => 9,
		'suppress_filters' => false,
		'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- eine Taxonomie, wenige Begriffe.
			array(
				'taxonomy' => 'bid_category',
				'terms'    => $bid_term_ids,
			),
		),
	)
);
if ( array() === $bid_posts ) {
	return;
}
$bid_lead = array_shift( $bid_posts );
?>
<!-- wp:html -->
<section data-bid-box="posts" class="bid-section bid-split bid-split--lead" aria-label="<?php esc_attr_e( 'Beiträge', 'brauchichdoch' ); ?>">
<?php echo brauchichdoch_lead_card( $bid_lead, __( 'Aufmacher', 'brauchichdoch' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<?php if ( array() !== $bid_posts ) : ?>
<div>
<p class="bid-eyebrow"><?php esc_html_e( 'Weitere Beiträge', 'brauchichdoch' ); ?></p>
<ul class="bid-rows">
	<?php foreach ( $bid_posts as $bid_post ) : ?>
		<?php echo brauchichdoch_row( $bid_post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
	<?php endforeach; ?>
</ul>
</div>
<?php endif; ?>
</section>
<!-- /wp:html -->
