<?php
/**
 * Title: Seitenfuß
 * Slug: brauchichdoch/footer
 * Categories: footer
 * Inserter: no
 *
 * Marke (mit „Über uns“), Welten, Bereiche, Rechtliches (Impressum, Datenschutz, Werbung, Einstellungen) und Werbehinweis.
 * Rechtliche Seiten erscheinen, sobald sie veröffentlicht sind. Angemeldete Redakteure sehen Entwürfe
 * mit dem Zusatz „Entwurf“, damit auf der Testseite sichtbar bleibt, was vor dem Start noch fehlt.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();

$bid_areas = array();
foreach ( array( 'bid_guide', 'bid_collection' ) as $bid_type ) {
	$bid_object = get_post_type_object( $bid_type );
	$bid_link   = $bid_object instanceof WP_Post_Type ? get_post_type_archive_link( $bid_type ) : false;
	if ( is_string( $bid_link ) && (int) ( wp_count_posts( $bid_type )->publish ?? 0 ) > 0 ) {
		$bid_areas[] = array(
			'url'   => $bid_link,
			'label' => (string) $bid_object->labels->menu_name,
			'draft' => false,
		);
	}
}

$bid_preview = current_user_can( 'edit_pages' );
$bid_pages   = static function ( array $slugs ) use ( $bid_preview ): array {
	$items = array();
	foreach ( $slugs as $bid_slug ) {
		$bid_page = get_page_by_path( $bid_slug );
		if ( ! $bid_page instanceof WP_Post ) {
			continue;
		}
		$bid_published = 'publish' === $bid_page->post_status;
		if ( $bid_published || ( $bid_preview && in_array( $bid_page->post_status, array( 'draft', 'pending', 'private' ), true ) ) ) {
			$items[] = array(
				'url'   => $bid_published ? (string) get_permalink( $bid_page ) : (string) get_preview_post_link( $bid_page ),
				'label' => get_the_title( $bid_page ),
				'draft' => ! $bid_published,
			);
		}
	}
	return $items;
};
$bid_about   = $bid_pages( array( 'ueber-uns' ) );
$bid_legal   = $bid_pages( array( 'impressum', 'datenschutz', 'cookies', 'werbung-und-partnerlinks', 'so-arbeiten-wir' ) );
$bid_consent = function_exists( 'bid_core_consent_active' ) && bid_core_consent_active();

$bid_links = static function ( array $items ): void {
	foreach ( $items as $bid_item ) {
		echo '<li><a href="' . esc_url( $bid_item['url'] ) . '">' . esc_html( $bid_item['label'] ) . '</a>';
		if ( $bid_item['draft'] ) {
			echo ' <span class="bid-footer__draft">' . esc_html__( 'Entwurf', 'brauchichdoch' ) . '</span>';
		}
		echo '</li>';
	}
};
?>
<!-- wp:html -->
<footer class="bid-footer">
<div class="bid-footer__inner">
<div class="bid-footer__cols">
<div class="bid-footer__brand">
<a class="bid-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><img class="bid-brand__logo" src="<?php echo esc_url( get_theme_file_uri( 'assets/brand/logo-dark.svg' ) ); ?>" width="437" height="52" alt="<?php esc_attr_e( 'Brauch ich doch! – zur Startseite', 'brauchichdoch' ); ?>" /></a>
<p><?php esc_html_e( 'Das Shopping-Magazin für Dinge, die sich lohnen.', 'brauchichdoch' ); ?></p>
<p class="bid-footer__claim"><?php esc_html_e( 'Kein Shop. Keine Kasse. Nur Durchblick.', 'brauchichdoch' ); ?></p>
<?php if ( array() !== $bid_about ) : ?>
<ul class="bid-footer__about">
	<?php foreach ( $bid_about as $bid_item ) : ?>
<li><a class="bid-footer__about-link" href="<?php echo esc_url( $bid_item['url'] ); ?>"><span class="bid-footer__planet" aria-hidden="true"></span><span class="bid-footer__about-text"><strong><?php echo esc_html( $bid_item['label'] ); ?></strong><span><?php esc_html_e( 'Warum wir', 'brauchichdoch' ); ?> <s><?php esc_html_e( 'etwas', 'brauchichdoch' ); ?></s> <?php esc_html_e( 'nichts verkaufen', 'brauchichdoch' ); ?></span></span><span class="bid-footer__about-arrow" aria-hidden="true">→</span></a>
		<?php if ( $bid_item['draft'] ) : ?>
<span class="bid-footer__draft"><?php esc_html_e( 'Entwurf', 'brauchichdoch' ); ?></span>
		<?php endif; ?>
</li>
	<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<?php if ( array() !== $bid_worlds ) : ?>
<nav class="bid-footer__col" aria-labelledby="bid-footer-worlds"><p class="bid-footer__label" id="bid-footer-worlds"><?php esc_html_e( 'Welten', 'brauchichdoch' ); ?></p><ul>
	<?php foreach ( $bid_worlds as $bid_world ) : ?>
<li><a href="<?php echo esc_url( $bid_world['url'] ); ?>"><?php echo esc_html( $bid_world['title'] ); ?></a></li>
	<?php endforeach; ?>
</ul></nav>
<?php endif; ?>
<?php if ( array() !== $bid_areas ) : ?>
<nav class="bid-footer__col" aria-labelledby="bid-footer-areas"><p class="bid-footer__label" id="bid-footer-areas"><?php esc_html_e( 'Entdecken', 'brauchichdoch' ); ?></p><ul>
	<?php $bid_links( $bid_areas ); ?>
</ul></nav>
<?php endif; ?>
<?php if ( array() !== $bid_legal || $bid_consent ) : ?>
<nav class="bid-footer__col" aria-labelledby="bid-footer-legal"><p class="bid-footer__label" id="bid-footer-legal"><?php esc_html_e( 'Rechtliches', 'brauchichdoch' ); ?></p><ul>
	<?php $bid_links( $bid_legal ); ?>
	<?php if ( $bid_consent ) : ?>
<li><button type="button" class="bid-footer__consent" data-bid-consent-open><?php esc_html_e( 'Cookie-Einstellungen', 'brauchichdoch' ); ?></button></li>
	<?php endif; ?>
</ul></nav>
<?php endif; ?>
</div>
<div class="bid-footer__legal">
<?php echo do_blocks( '<!-- wp:pattern {"slug":"brauchichdoch/disclosure"} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Muster escapt selbst. ?>
</div>
<div class="bid-footer__bottom">
<p class="bid-footer__copy">
<?php
/* translators: %s: Jahr. */
echo esc_html( sprintf( __( '© %s Brauch ich doch!', 'brauchichdoch' ), wp_date( 'Y' ) ) );
?>
</p>
<p class="bid-footer__credit">
<?php
echo wp_kses(
	sprintf(
		/* translators: 1: Herz-Symbol, 2: Link zu Netvee. */
		esc_html__( 'Created with %1$s by %2$s', 'brauchichdoch' ),
		'<span class="bid-footer__heart" aria-hidden="true">♥</span><span class="screen-reader-text">' . esc_html__( 'Liebe', 'brauchichdoch' ) . '</span>',
		'<a href="' . esc_url( 'https://netvee.de' ) . '">Netvee</a>'
	),
	array(
		'span' => array(
			'class'       => true,
			'aria-hidden' => true,
		),
		'a'    => array( 'href' => true ),
	)
);
?>
</p>
</div>
</div>
</footer>
<!-- /wp:html -->
