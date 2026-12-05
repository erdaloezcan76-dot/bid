<?php
/**
 * Title: Startseite: So arbeiten wir
 * Slug: brauchichdoch/principles
 * Categories: text
 * Inserter: no
 *
 * Kurzfassung der Seite „So arbeiten wir“ (Auszug der Seite, im Admin pflegbar) mit Link. Ohne veröffentlichte Seite bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_page = get_page_by_path( 'so-arbeiten-wir' );
if ( ! $bid_page instanceof WP_Post || 'publish' !== $bid_page->post_status ) {
	return;
}
$bid_text = has_excerpt( $bid_page ) ? get_the_excerpt( $bid_page ) : __( 'Wir verdienen Geld über Partnerlinks. Wir verkaufen selbst nichts. Damit Partnerlinks nie bestimmen, was wir schreiben, gelten feste Regeln.', 'brauchichdoch' );
?>
<!-- wp:html -->
<section class="bid-section bid-split" aria-labelledby="bid-principles-title">
<div class="bid-section__titles">
<p class="bid-eyebrow"><?php esc_html_e( 'Worauf du dich verlassen kannst', 'brauchichdoch' ); ?></p>
<h2 id="bid-principles-title"><?php echo esc_html( get_the_title( $bid_page ) ); ?></h2>
</div>
<div class="bid-principles">
<p><?php echo esc_html( $bid_text ); ?></p>
<a class="bid-section__link" href="<?php echo esc_url( (string) get_permalink( $bid_page ) ); ?>"><?php esc_html_e( 'Unsere Regeln lesen', 'brauchichdoch' ); ?></a>
</div>
</section>
<!-- /wp:html -->
