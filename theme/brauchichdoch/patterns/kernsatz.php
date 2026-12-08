<?php
/**
 * Title: Beitrag: Kurz gesagt
 * Slug: brauchichdoch/kernsatz
 * Categories: text
 * Inserter: no
 *
 * Statt eines Beitragsbilds: der Kernsatz des Beitrags auf der Farbe seiner Welt (Entscheidung vom 01.12.2026).
 * Kernsatz im Beitrag pflegbar (bid-core), sonst der erste Satz des Auszugs. Ohne beides bleibt der Abschnitt leer.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_post = get_post();
if ( ! $bid_post instanceof WP_Post ) {
	return;
}
$bid_text = brauchichdoch_kernsatz( $bid_post );
if ( '' === $bid_text || get_the_title( $bid_post ) === $bid_text ) {
	return;
}
$bid_world   = brauchichdoch_world_slug( $bid_post );
$bid_verdict = brauchichdoch_verdict( $bid_post );
?>
<!-- wp:html -->
<aside class="bid-kernsatz<?php echo ' ' . esc_attr( brauchichdoch_tint( $bid_world ) ); ?>" aria-label="<?php esc_attr_e( 'Kurz gesagt', 'brauchichdoch' ); ?>">
<?php if ( null !== $bid_verdict && 'nicht' === $bid_verdict['key'] ) : ?>
<span class="bid-head__sticker bid-kernsatz__sticker bid-kernsatz__sticker--nicht"><span><?php esc_html_e( 'Brauch ich', 'brauchichdoch' ); ?></span><s aria-hidden="true"><?php esc_html_e( 'doch', 'brauchichdoch' ); ?></s><strong><?php esc_html_e( 'nicht!', 'brauchichdoch' ); ?></strong></span>
<?php elseif ( null !== $bid_verdict && 'kommt-drauf-an' === $bid_verdict['key'] ) : ?>
<span class="bid-head__sticker bid-kernsatz__sticker bid-kernsatz__sticker--mitte"><span><?php esc_html_e( 'Brauch ich?', 'brauchichdoch' ); ?></span><strong><?php esc_html_e( 'Kommt drauf an.', 'brauchichdoch' ); ?></strong></span>
<?php else : ?>
<span class="bid-head__sticker bid-kernsatz__sticker"<?php echo null === $bid_verdict ? ' aria-hidden="true"' : ''; ?>><span><?php esc_html_e( 'Brauch ich', 'brauchichdoch' ); ?></span><s aria-hidden="true"><?php esc_html_e( 'nicht', 'brauchichdoch' ); ?></s><strong><?php esc_html_e( 'doch!', 'brauchichdoch' ); ?></strong></span>
<?php endif; ?>
<p class="bid-eyebrow"><?php esc_html_e( 'Kurz gesagt', 'brauchichdoch' ); ?></p>
<p class="bid-kernsatz__quote">
<?php
/* translators: %s: Kernsatz des Beitrags. */
echo esc_html( sprintf( __( '„%s“', 'brauchichdoch' ), $bid_text ) );
?>
</p>
</aside>
<!-- /wp:html -->
