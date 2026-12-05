<?php
/**
 * Title: Seitenleiste im Beitrag
 * Slug: brauchichdoch/article-aside
 * Categories: query
 * Inserter: no
 *
 * Rechte Spalte auf Beitragsseiten: Produkte (bid-sources) und „In diesem Beitrag“ (Zwischenüberschriften, läuft beim Scrollen mit).
 * Auf dem Handy steht sie unter dem Text. Ohne Produkte und mit weniger als zwei Zwischenüberschriften entfällt sie, der Text nutzt dann die Breite.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_post = get_post();
if ( ! $bid_post instanceof WP_Post ) {
	return;
}
$bid_shelf    = function_exists( 'bid_sources_amazon_shelf' ) ? bid_sources_amazon_shelf( 0, $bid_post->ID ) : '';
$bid_headings = brauchichdoch_headings( $bid_post );
if ( '' === $bid_shelf && count( $bid_headings ) < 2 ) {
	return;
}
?>
<!-- wp:html -->
<aside class="bid-article-aside" aria-label="<?php esc_attr_e( 'Zum Beitrag', 'brauchichdoch' ); ?>">
<?php if ( '' !== $bid_shelf ) : ?>
<div class="bid-article-aside__shelf">
	<?php echo $bid_shelf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Plugin escaped. ?>
</div>
<?php endif; ?>
<?php if ( count( $bid_headings ) >= 2 ) : ?>
<nav class="bid-toc" aria-labelledby="bid-toc-title">
<p class="bid-eyebrow" id="bid-toc-title"><?php esc_html_e( 'In diesem Beitrag', 'brauchichdoch' ); ?></p>
<ol>
	<?php foreach ( $bid_headings as $bid_heading ) : ?>
<li><a href="<?php echo esc_url( '#' . $bid_heading['id'] ); ?>"><?php echo esc_html( $bid_heading['text'] ); ?></a></li>
	<?php endforeach; ?>
</ol>
</nav>
<?php endif; ?>
</aside>
<!-- /wp:html -->
