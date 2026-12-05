<?php
/**
 * Title: Navigation der Produktwelten
 * Slug: brauchichdoch/world-nav
 * Categories: header
 * Inserter: no
 *
 * Auf breiten Bildschirmen eine Zeile; was nicht hineinpasst, landet unter „Mehr“ (assets/js/header.js).
 * Auf schmalen Bildschirmen öffnet der Menüknopf aus brauchichdoch/header-tools die Liste.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
// Durchblick und Kollektionen erscheinen erst, wenn es dort veröffentlichte Inhalte gibt.
$bid_areas = array();
foreach ( array( 'bid_guide', 'bid_collection' ) as $bid_type ) {
	$bid_object = get_post_type_object( $bid_type );
	$bid_link   = $bid_object instanceof WP_Post_Type ? get_post_type_archive_link( $bid_type ) : false;
	if ( is_string( $bid_link ) && (int) ( wp_count_posts( $bid_type )->publish ?? 0 ) > 0 ) {
		$bid_areas[] = array(
			'url'   => $bid_link,
			'label' => (string) $bid_object->labels->menu_name,
		);
	}
}
if ( array() === $bid_worlds && array() === $bid_areas ) {
	return;
}
?>
<!-- wp:html -->
<nav class="bid-nav" id="bid-nav" aria-label="<?php esc_attr_e( 'Hauptmenü', 'brauchichdoch' ); ?>" data-bid-nav><ul class="bid-world-nav" data-bid-world-list>
<?php foreach ( $bid_worlds as $bid_world ) : ?>
<li data-bid-world="<?php echo esc_attr( $bid_world['slug'] ); ?>"><a href="<?php echo esc_url( $bid_world['url'] ); ?>"><?php echo esc_html( $bid_world['title'] ); ?></a></li>
<?php endforeach; ?>
<?php foreach ( $bid_areas as $bid_area ) : ?>
<li class="bid-world-nav__area"><a href="<?php echo esc_url( $bid_area['url'] ); ?>"><?php echo esc_html( $bid_area['label'] ); ?></a></li>
<?php endforeach; ?>
</ul>
<div class="bid-nav__more" data-bid-nav-more hidden>
<button type="button" class="bid-nav__more-toggle" aria-expanded="false" aria-controls="bid-nav-more-list"><?php esc_html_e( 'Mehr', 'brauchichdoch' ); ?><?php echo brauchichdoch_icon( 'chevron', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?></button>
<ul class="bid-nav__more-list" id="bid-nav-more-list" hidden></ul>
</div></nav>
<!-- /wp:html -->
