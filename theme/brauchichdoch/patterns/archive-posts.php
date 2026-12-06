<?php
/**
 * Title: Liste der Inhalte
 * Slug: brauchichdoch/archive-posts
 * Categories: query
 * Inserter: no
 *
 * Inhalte der aktuellen Seite (Kategorie, Format, Archiv, Suche): die ersten drei als Textkacheln, die übrigen als Zeilen, darunter die Seitenzahlen.
 *
 * @package BrauchIchDoch\Theme
 */

global $wp_query;
$bid_posts = $wp_query instanceof WP_Query ? array_values( array_filter( $wp_query->posts, static fn( mixed $bid_p ): bool => $bid_p instanceof WP_Post && brauchichdoch_is_listable( $bid_p ) ) ) : array();
$bid_title = '';
if ( is_tax( 'bid_category' ) ) {
	/* translators: %s: Name der Kategorie. */
	$bid_title = sprintf( __( 'Beiträge in %s', 'brauchichdoch' ), single_term_title( '', false ) );
}
?>
<!-- wp:html -->
<section data-bid-box="posts" class="bid-section bid-archive" aria-label="<?php esc_attr_e( 'Beiträge', 'brauchichdoch' ); ?>">
<?php if ( '' !== $bid_title && array() !== $bid_posts ) : ?>
<div class="bid-section__head"><h2><?php echo esc_html( $bid_title ); ?></h2></div>
<?php endif; ?>
<?php if ( array() === $bid_posts ) : ?>
<p class="bid-empty"><?php esc_html_e( 'Hier ist noch nichts. Schau gern in die anderen Welten.', 'brauchichdoch' ); ?></p>
<?php else : ?>
	<?php echo brauchichdoch_post_list( $bid_posts, is_paged() ? 0 : 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
	<?php
	echo get_the_posts_pagination( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core-Ausgabe.
		array(
			'prev_text' => __( 'Zurück', 'brauchichdoch' ),
			'next_text' => __( 'Weiter', 'brauchichdoch' ),
			'class'     => 'bid-pagination',
		)
	);
	?>
<?php endif; ?>
</section>
<!-- /wp:html -->
