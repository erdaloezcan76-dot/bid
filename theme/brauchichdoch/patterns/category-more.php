<?php
/**
 * Title: Kategorie: Mehr aus der Welt
 * Slug: brauchichdoch/category-more
 * Categories: query
 * Inserter: no
 *
 * Die anderen Hauptkategorien derselben Welt als Chips. Ohne Welt oder ohne weitere Kategorien bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_term = get_queried_object();
if ( ! $bid_term instanceof WP_Term ) {
	return;
}
$bid_world = brauchichdoch_world_of_term( $bid_term );
if ( null === $bid_world ) {
	return;
}
$bid_others = array_filter( brauchichdoch_top_categories( (int) $bid_world['id'] ), static fn( array $bid_c ): bool => (int) $bid_c['id'] !== $bid_term->term_id );
if ( array() === $bid_others ) {
	return;
}
?>
<!-- wp:html -->
<nav class="bid-section bid-more" aria-labelledby="bid-more-title">
<p class="bid-eyebrow" id="bid-more-title">
<?php
/* translators: %s: Name der Produktwelt. */
echo esc_html( sprintf( __( 'Mehr aus %s', 'brauchichdoch' ), (string) $bid_world['title'] ) );
?>
</p>
<ul class="bid-chips">
<?php foreach ( $bid_others as $bid_other ) : ?>
<li><a class="bid-chip-link" href="<?php echo esc_url( $bid_other['url'] ); ?>"><?php echo esc_html( $bid_other['name'] ); ?></a></li>
<?php endforeach; ?>
</ul>
</nav>
<!-- /wp:html -->
