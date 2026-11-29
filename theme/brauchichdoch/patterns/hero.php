<?php
/**
 * Title: Startseite: Aufmacher
 * Slug: brauchichdoch/hero
 * Categories: banner
 * Inserter: no
 *
 * Markenaussage links, rechts der neueste Inhalt mit Bild als Aufmacher. Ohne Inhalte nur die Aussage.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_lead = null;
foreach ( get_posts(
	array(
		'post_type'        => brauchichdoch_content_types(),
		'numberposts'      => 12,
		'suppress_filters' => false,
	)
) as $bid_candidate ) {
	if ( ! brauchichdoch_is_listable( $bid_candidate ) ) {
		continue;
	}
	if ( null === $bid_lead || ( has_post_thumbnail( $bid_candidate ) && ! has_post_thumbnail( $bid_lead ) ) ) {
		$bid_lead = $bid_candidate;
	}
	if ( has_post_thumbnail( $bid_lead ) ) {
		break;
	}
}
$bid_guides = get_post_type_archive_link( 'bid_guide' );
?>
<!-- wp:html -->
<section class="bid-hero<?php echo null === $bid_lead ? ' bid-hero--solo' : ''; ?>">
<div class="bid-hero__text">
<p class="bid-eyebrow"><?php esc_html_e( 'Das Shopping-Magazin', 'brauchichdoch' ); ?></p>
<h1 class="bid-hero__title"><?php echo wp_kses( __( 'Brauch ich nicht? <mark>Brauch ich doch.</mark>', 'brauchichdoch' ), array( 'mark' => array() ) ); ?></h1>
<p class="bid-hero__lead"><?php esc_html_e( 'Dinge, die den Alltag ein bisschen besser machen. Wir zeigen, was sich lohnt, und erklären, warum. Und manchmal sagen wir auch: Brauchst du wirklich nicht.', 'brauchichdoch' ); ?></p>
<p class="bid-hero__actions">
<a class="bid-button" href="#entdecken"><?php esc_html_e( 'Jetzt entdecken', 'brauchichdoch' ); ?></a>
<?php if ( is_string( $bid_guides ) && (int) ( wp_count_posts( 'bid_guide' )->publish ?? 0 ) > 0 ) : ?>
<a class="bid-button bid-button--ghost" href="<?php echo esc_url( $bid_guides ); ?>"><?php esc_html_e( 'Zur Kaufberatung', 'brauchichdoch' ); ?></a>
<?php endif; ?>
</p>
</div>
<?php if ( null !== $bid_lead ) : ?>
	<?php $bid_format = brauchichdoch_format( $bid_lead ); ?>
<a class="bid-hero__feature" href="<?php echo esc_url( (string) get_permalink( $bid_lead ) ); ?>">
	<?php echo brauchichdoch_media( $bid_lead, 'large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt. ?>
<span class="bid-hero__card">
	<?php if ( '' !== $bid_format ) : ?>
<span class="bid-pill"><?php echo esc_html( $bid_format ); ?></span>
	<?php endif; ?>
<strong><?php echo esc_html( get_the_title( $bid_lead ) ); ?></strong>
<span class="bid-hero__excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt( $bid_lead ), 16 ) ); ?></span>
<span class="bid-hero__more"><?php esc_html_e( 'Weiterlesen →', 'brauchichdoch' ); ?></span>
</span>
</a>
<?php endif; ?>
</section>
<!-- /wp:html -->
