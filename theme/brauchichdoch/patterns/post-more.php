<?php
/**
 * Title: Mehr Produkte zum Beitrag
 * Slug: brauchichdoch/post-more
 * Categories: query
 * Inserter: no
 *
 * Weitere Regale am Beitragsende über die volle Breite, vor „Passt auch dazu“ (bid-sources: „Neu bei Amazon“, „gut bewertet“).
 * Muss nach der Seitenleiste stehen, weil das Plugin bereits gezeigte Produkte weglässt. Ohne Plugin oder Produkte leer.
 *
 * @package BrauchIchDoch\Theme
 */

if ( ! function_exists( 'bid_sources_amazon_post_more' ) ) {
	return;
}
$bid_more = bid_sources_amazon_post_more( (int) get_the_ID() );
if ( '' === $bid_more ) {
	return;
}
?>
<!-- wp:html -->
<div class="bid-shelf-wrap bid-article-more">
	<?php echo $bid_more; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Plugin escaped. ?>
</div>
<!-- /wp:html -->
