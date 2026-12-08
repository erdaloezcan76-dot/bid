<?php
/**
 * Title: Startseite: Aufmacher
 * Slug: brauchichdoch/hero
 * Categories: banner
 * Inserter: no
 *
 * Schwarzer Aufmacher (Design-Schärfung, 08.12.2026): Haltung statt Katalog. Links die Markenaussage und die
 * freiwillige Auswahl „Was interessiert dich?“ (bid-advisor, ohne Plugin die Hauptkategorien als Schnellzugriff),
 * rechts der Aufmacher-Beitrag (neuester Inhalt, mit genug Klickdaten der meistgeklickte der 12 neuesten) mit
 * Fazit-Stempel. Darunter ein gelbes Band „Ehrlich gesagt“ mit den Kernsätzen der neuesten Beiträge aus
 * „Brauch ich doch!“ und „Brauch ich wirklich nicht“.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_lead   = brauchichdoch_front_lead();
$bid_picker = '';
if ( function_exists( 'bid_advisor_interest_picker' ) && ( ! function_exists( 'bid_catalog_worlds' ) || count( bid_catalog_worlds() ) >= 2 ) ) {
	$bid_picker = bid_advisor_interest_picker();
}
$bid_quick = array();
if ( '' === $bid_picker ) {
	foreach ( function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array() as $bid_world ) {
		foreach ( brauchichdoch_top_categories( (int) $bid_world['id'] ) as $bid_category ) {
			$bid_quick[] = $bid_category;
		}
	}
	$bid_quick = array_slice( $bid_quick, 0, 6 );
}
// Band „Ehrlich gesagt“: die Formate, die den Markennamen tragen.
$bid_honest = array();
if ( taxonomy_exists( 'bid_format' ) ) {
	$bid_honest = array_values(
		array_filter(
			get_posts(
				array(
					'post_type'        => brauchichdoch_content_types(),
					'numberposts'      => 8,
					'suppress_filters' => false,
					'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- zwei Begriffe, einmal je Startseite.
						array(
							'taxonomy' => 'bid_format',
							'field'    => 'slug',
							'terms'    => array( 'brauch-ich-wirklich-nicht', 'brauch-ich-doch' ),
						),
					),
				)
			),
			static fn( WP_Post $bid_p ): bool => brauchichdoch_is_listable( $bid_p ) && ( null === $bid_lead || $bid_p->ID !== $bid_lead->ID )
		)
	);
	$bid_honest = array_slice( $bid_honest, 0, 3 );
}
?>
<!-- wp:html -->
<div class="bid-hero-band">
<section class="bid-hero<?php echo null === $bid_lead ? ' bid-hero--solo' : ''; ?>" data-bid-box="hero">
<div class="bid-hero__text">
<p class="bid-eyebrow"><?php esc_html_e( 'Kein Shop. Keine Kasse. Nur Durchblick.', 'brauchichdoch' ); ?></p>
<h1 class="bid-hero__title"><span class="bid-hero__brand"><?php esc_html_e( 'Brauch ich doch! Das Shopping-Magazin für Dinge, die den Alltag besser machen', 'brauchichdoch' ); ?></span> <?php echo wp_kses( __( 'Brauchst du nicht. <mark>Außer, wenn doch.</mark>', 'brauchichdoch' ), array( 'mark' => array() ) ); ?></h1>
<p class="bid-hero__lead"><?php esc_html_e( 'Wir sagen dir ehrlich, wofür sich Dinge lohnen und wann du dein Geld behalten kannst. Mode, Küche, Alltag und alles dazwischen. Entscheiden tust du.', 'brauchichdoch' ); ?></p>
<?php if ( '' !== $bid_picker ) : ?>
<div class="bid-hero__interests">
	<?php echo $bid_picker; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bid-advisor escapt jedes Feld. ?>
</div>
<?php elseif ( array() !== $bid_quick ) : ?>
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
</div>
<?php if ( array() !== $bid_honest ) : ?>
<section class="bid-honest" aria-labelledby="bid-honest-title" data-bid-box="honest">
<div class="bid-honest__inner">
<h2 class="bid-honest__title" id="bid-honest-title"><?php esc_html_e( 'Ehrlich gesagt', 'brauchichdoch' ); ?></h2>
<ul class="bid-honest__list">
	<?php foreach ( $bid_honest as $bid_post ) : ?>
		<?php $bid_verdict = brauchichdoch_verdict( $bid_post ); ?>
<li data-bid-item="p<?php echo (int) $bid_post->ID; ?>"><a href="<?php echo esc_url( (string) get_permalink( $bid_post ) ); ?>">
		<?php if ( null !== $bid_verdict ) : ?>
<span class="bid-honest__verdict bid-honest__verdict--<?php echo esc_attr( $bid_verdict['key'] ); ?>"><?php echo esc_html( $bid_verdict['label'] ); ?></span>
		<?php endif; ?>
<strong><?php echo esc_html( brauchichdoch_display_title( $bid_post ) ); ?></strong>
<span><?php echo esc_html( brauchichdoch_kernsatz( $bid_post ) ); ?></span>
</a></li>
	<?php endforeach; ?>
</ul>
</div>
</section>
<?php endif; ?>
<!-- /wp:html -->
