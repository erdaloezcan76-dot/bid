<?php
/**
 * Title: Seitenfuß
 * Slug: brauchichdoch/footer
 * Categories: footer
 * Inserter: no
 *
 * Marke, veröffentlichte Welten, veröffentlichte Infoseiten und Werbehinweis.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
$bid_pages  = array();
foreach ( array( 'so-arbeiten-wir', 'werbung-und-partnerlinks', 'impressum', 'datenschutz' ) as $bid_slug ) {
	$bid_page = get_page_by_path( $bid_slug );
	if ( $bid_page instanceof WP_Post && 'publish' === $bid_page->post_status ) {
		$bid_pages[] = $bid_page;
	}
}
?>
<!-- wp:html -->
<footer class="bid-footer">
<div class="bid-footer__inner">
<div class="bid-footer__cols">
<div class="bid-footer__brand">
<a class="bid-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><img class="bid-brand__logo" src="<?php echo esc_url( get_theme_file_uri( 'assets/brand/logo-dark.svg' ) ); ?>" width="437" height="52" alt="<?php esc_attr_e( 'Brauch ich doch! – zur Startseite', 'brauchichdoch' ); ?>" /></a>
<p><?php esc_html_e( 'Das Shopping-Magazin für Dinge, die sich lohnen.', 'brauchichdoch' ); ?></p>
</div>
<?php if ( array() !== $bid_worlds ) : ?>
<nav aria-labelledby="bid-footer-worlds"><p class="bid-footer__label" id="bid-footer-worlds"><?php esc_html_e( 'Welten', 'brauchichdoch' ); ?></p><ul>
	<?php foreach ( $bid_worlds as $bid_world ) : ?>
<li><a href="<?php echo esc_url( $bid_world['url'] ); ?>"><?php echo esc_html( $bid_world['title'] ); ?></a></li>
	<?php endforeach; ?>
</ul></nav>
<?php endif; ?>
<?php if ( array() !== $bid_pages ) : ?>
<nav aria-labelledby="bid-footer-about"><p class="bid-footer__label" id="bid-footer-about"><?php esc_html_e( 'Über uns', 'brauchichdoch' ); ?></p><ul>
	<?php foreach ( $bid_pages as $bid_page ) : ?>
<li><a href="<?php echo esc_url( (string) get_permalink( $bid_page ) ); ?>"><?php echo esc_html( get_the_title( $bid_page ) ); ?></a></li>
	<?php endforeach; ?>
</ul></nav>
<?php endif; ?>
</div>
<div class="bid-footer__legal">
<?php echo do_blocks( '<!-- wp:pattern {"slug":"brauchichdoch/disclosure"} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Muster escapt selbst. ?>
</div>
</div>
</footer>
<!-- /wp:html -->
