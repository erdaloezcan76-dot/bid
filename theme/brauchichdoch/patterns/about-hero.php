<?php
/**
 * Title: Über uns: Bühne
 * Slug: brauchichdoch/about-hero
 * Categories: text
 * Inserter: no
 *
 * Dunkle Bühne für die Seite „Über uns“: große Ansage links, rechts ein kleines Markenuniversum
 * (Planet, Umlaufbahnen, Sticker „Brauch ich nicht doch!“) aus reinem CSS, ohne Bilddatei und ohne externe Quelle.
 * Bewegung nur, wenn das System keine reduzierte Bewegung wünscht. Seitentitel bleibt die H1.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_chips = array(
	__( 'Kein Shop', 'brauchichdoch' ),
	__( 'Keine Kasse', 'brauchichdoch' ),
	__( 'Kein Konto', 'brauchichdoch' ),
	__( 'Kein Zeitdruck', 'brauchichdoch' ),
	__( 'Werbung gekennzeichnet', 'brauchichdoch' ),
);
?>
<!-- wp:html -->
<section class="bid-about-hero">
<span class="bid-about-hero__shoot" aria-hidden="true"></span>
<div class="bid-about-hero__inner">
<div class="bid-about-hero__text">
<h1 class="bid-about-hero__eyebrow"><?php echo esc_html( get_the_title() ); ?></h1>
<p class="bid-about-hero__title"><?php esc_html_e( 'Wir verkaufen nichts.', 'brauchichdoch' ); ?> <span class="bid-about-hero__accent"><?php esc_html_e( 'Wir finden Zeug, das du', 'brauchichdoch' ); ?> <s><?php esc_html_e( 'nicht', 'brauchichdoch' ); ?></s> <?php esc_html_e( 'doch brauchst.', 'brauchichdoch' ); ?></span></p>
<p class="bid-about-hero__lead"><?php esc_html_e( 'Ein Shopping-Magazin ohne Warenkorb: Wir suchen Dinge, die den Alltag besser machen können, und erklären, wofür sie taugen. Und wofür nicht.', 'brauchichdoch' ); ?></p>
<ul class="bid-about-hero__chips">
<?php foreach ( $bid_chips as $bid_chip ) : ?>
<li><?php echo esc_html( $bid_chip ); ?></li>
<?php endforeach; ?>
</ul>
</div>
<div class="bid-about-hero__space" aria-hidden="true">
<span class="bid-about-hero__orbit bid-about-hero__orbit--outer"><span class="bid-about-hero__moon"></span></span>
<span class="bid-about-hero__orbit bid-about-hero__orbit--inner"><span class="bid-about-hero__moon bid-about-hero__moon--small"></span></span>
<span class="bid-about-hero__planet"></span>
<span class="bid-about-hero__sticker"><span><?php esc_html_e( 'Brauch ich', 'brauchichdoch' ); ?></span><s><?php esc_html_e( 'nicht', 'brauchichdoch' ); ?></s><strong><?php esc_html_e( 'doch!', 'brauchichdoch' ); ?></strong></span>
<span class="bid-about-hero__tag bid-about-hero__tag--1"><?php esc_html_e( '0 Warenkörbe', 'brauchichdoch' ); ?></span>
<span class="bid-about-hero__tag bid-about-hero__tag--2"><?php esc_html_e( 'Null Kaufdruck', 'brauchichdoch' ); ?></span>
<span class="bid-about-hero__tag bid-about-hero__tag--3"><?php esc_html_e( 'Ehrlich abraten inklusive', 'brauchichdoch' ); ?></span>
</div>
</div>
</section>
<!-- /wp:html -->
