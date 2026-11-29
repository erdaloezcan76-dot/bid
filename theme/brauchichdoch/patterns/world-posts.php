<?php
/**
 * Title: Produktwelt: Beiträge
 * Slug: brauchichdoch/world-posts
 * Categories: query
 * Inserter: no
 *
 * Die neuesten Inhalte aus den Kategorien der Welt: der erste als Aufmacher, die übrigen als Karten.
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
		'numberposts'      => 13,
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
$bid_lead     = array_shift( $bid_posts );
$bid_format   = brauchichdoch_format( $bid_lead );
$bid_category = brauchichdoch_category( $bid_lead );
?>
<!-- wp:html -->
<section class="bid-section">
<a class="bid-feature" href="<?php echo esc_url( (string) get_permalink( $bid_lead ) ); ?>">
	<?php echo brauchichdoch_media( $bid_lead, 'large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<span class="bid-feature__text">
<span class="bid-eyebrow"><?php esc_html_e( 'Aufmacher', 'brauchichdoch' ); ?></span>
	<?php if ( '' !== $bid_format ) : ?>
<span class="bid-pill"><?php echo esc_html( $bid_format ); ?></span>
	<?php endif; ?>
<strong class="bid-feature__title"><?php echo esc_html( get_the_title( $bid_lead ) ); ?></strong>
<span class="bid-feature__excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt( $bid_lead ), 28 ) ); ?></span>
<span class="bid-card__meta"><?php echo esc_html( ( null !== $bid_category ? $bid_category->name . ' · ' : '' ) . sprintf( /* translators: %d: Minuten. */ __( '%d Min.', 'brauchichdoch' ), brauchichdoch_reading_minutes( $bid_lead ) ) ); ?></span>
</span>
</a>
</section>
<?php if ( array() !== $bid_posts ) : ?>
<section class="bid-section" aria-labelledby="bid-world-posts-title">
<div class="bid-section__head"><h2 id="bid-world-posts-title"><?php esc_html_e( 'Alle Beiträge', 'brauchichdoch' ); ?></h2></div>
<ul class="bid-card-grid">
	<?php foreach ( $bid_posts as $bid_post ) : ?>
		<?php echo brauchichdoch_card( $bid_post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
	<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>
<!-- /wp:html -->
