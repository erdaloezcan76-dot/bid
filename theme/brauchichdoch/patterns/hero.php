<?php
/**
 * Title: Startseite: Aufmacher
 * Slug: brauchichdoch/hero
 * Categories: banner
 * Inserter: no
 *
 * Markenaussage, Schnellzugriff auf Hauptkategorien und der neueste Inhalt als Aufmacher (mit dem Bild seiner Welt oder als Textkachel).
 *
 * @package BrauchIchDoch\Theme
 */

$bid_lead = null;
foreach ( get_posts(
	array(
		'post_type'        => brauchichdoch_content_types(),
		'numberposts'      => 6,
		'suppress_filters' => false,
	)
) as $bid_candidate ) {
	if ( brauchichdoch_is_listable( $bid_candidate ) ) {
		$bid_lead = $bid_candidate;
		break;
	}
}
$bid_quick = array();
foreach ( function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array() as $bid_world ) {
	foreach ( brauchichdoch_top_categories( (int) $bid_world['id'] ) as $bid_category ) {
		$bid_quick[] = $bid_category;
	}
}
$bid_quick = array_slice( $bid_quick, 0, 6 );
?>
<!-- wp:html -->
<section class="bid-hero<?php echo null === $bid_lead ? ' bid-hero--solo' : ''; ?>">
<div class="bid-hero__text">
<p class="bid-eyebrow"><?php esc_html_e( 'Kein Shop. Keine Kasse. Nur Durchblick.', 'brauchichdoch' ); ?></p>
<h1 class="bid-hero__title"><span class="bid-hero__brand"><?php esc_html_e( 'Brauch ich doch! Das Shopping-Magazin für Mode, Outdoor und Alltag', 'brauchichdoch' ); ?></span> <?php echo wp_kses( __( 'Was cool ist, was du brauchst. <span>Und was eher nicht.</span>', 'brauchichdoch' ), array( 'span' => array() ) ); ?></h1>
<p class="bid-hero__lead"><?php esc_html_e( 'Wir zeigen Dinge, die den Alltag ein bisschen besser machen können, und erklären, wofür sie taugen und wofür nicht. Entscheiden tust du. Und manchmal lautet die Antwort: Brauchst du nicht.', 'brauchichdoch' ); ?></p>
<?php if ( array() !== $bid_quick ) : ?>
<nav class="bid-hero__quick" aria-labelledby="bid-hero-quick"><p id="bid-hero-quick"><?php esc_html_e( 'Direkt zu:', 'brauchichdoch' ); ?></p><ul class="bid-chips">
	<?php foreach ( $bid_quick as $bid_category ) : ?>
<li><a class="bid-chip-link" href="<?php echo esc_url( $bid_category['url'] ); ?>"><?php echo esc_html( $bid_category['name'] ); ?></a></li>
	<?php endforeach; ?>
</ul></nav>
<?php endif; ?>
</div>
<?php if ( null !== $bid_lead ) : ?>
	<?php echo brauchichdoch_lead_card( $bid_lead, __( 'Aufmacher', 'brauchichdoch' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<?php endif; ?>
</section>
<!-- /wp:html -->
