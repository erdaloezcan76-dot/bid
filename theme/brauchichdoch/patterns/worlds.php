<?php
/**
 * Title: Startseite: Produktwelten
 * Slug: brauchichdoch/worlds
 * Categories: featured
 * Inserter: no
 *
 * Veröffentlichte Welten als Karten mit Bild der Welt (sonst Farbfläche) und ihren Hauptkategorien. Unfertige Welten erscheinen nicht (ADR-0001).
 *
 * @package BrauchIchDoch\Theme
 */

$bid_worlds = function_exists( 'bid_catalog_worlds' ) ? bid_catalog_worlds() : array();
if ( array() === $bid_worlds ) {
	return;
}
$bid_count = count( $bid_worlds );
?>
<!-- wp:html -->
<section class="bid-band" aria-labelledby="bid-worlds-title">
<div class="bid-section">
<?php
echo brauchichdoch_section_head( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in der Funktion escapt.
	'bid-worlds-title',
	1 === $bid_count ? __( 'Produktwelt', 'brauchichdoch' ) : sprintf( /* translators: %d: Anzahl. */ __( '%d Produktwelten', 'brauchichdoch' ), $bid_count ),
	__( 'Produktwelten: Wo willst du anfangen?', 'brauchichdoch' ),
	__( 'Jede Welt hat eigene Kategorien, Ideen und passende Produkte. Ohne Konto, ohne Anmeldung.', 'brauchichdoch' )
);
?>
<ul class="bid-worlds" data-bid-world-list>
<?php foreach ( $bid_worlds as $bid_world ) : ?>
	<?php
	$bid_image = brauchichdoch_world_image( (int) $bid_world['id'] );
	$bid_names = array_map( static fn( array $bid_c ): string => (string) $bid_c['name'], array_slice( brauchichdoch_top_categories( (int) $bid_world['id'] ), 0, 5 ) );
	$bid_text  = array() !== $bid_names ? implode( ', ', $bid_names ) : $bid_world['tagline'];
	?>
<li class="bid-card bid-card--world" data-bid-world="<?php echo esc_attr( $bid_world['slug'] ); ?>"><a href="<?php echo esc_url( $bid_world['url'] ); ?>">
<span class="bid-card__media bid-card__media--photo <?php echo esc_attr( brauchichdoch_tint( $bid_world['slug'] ) ); ?>"><?php echo wp_kses_post( $bid_image ); ?></span>
<span class="bid-card__body"><strong class="bid-card__title"><?php echo esc_html( $bid_world['title'] ); ?></strong><?php echo '' !== $bid_text ? '<span class="bid-card__excerpt">' . esc_html( $bid_text ) . '</span>' : ''; ?></span>
</a></li>
<?php endforeach; ?>
</ul>
</div>
</section>
<!-- /wp:html -->
