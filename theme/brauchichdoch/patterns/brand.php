<?php
/**
 * Title: Logo im Seitenkopf
 * Slug: brauchichdoch/brand
 * Categories: header
 * Inserter: no
 *
 * Logo „Brauch ich nicht doch!“ als SVG (Richtung 3, Entscheidung vom 29.11.2026), verlinkt zur Startseite.
 * Zwei Fassungen: hell und dunkel; das Farbschema blendet die jeweils andere aus.
 *
 * @package BrauchIchDoch\Theme
 */

?>
<!-- wp:html -->
<a class="bid-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
	<img class="bid-brand__logo bid-brand__logo--light" src="<?php echo esc_url( get_theme_file_uri( 'assets/brand/logo.svg' ) ); ?>" width="437" height="52" alt="<?php esc_attr_e( 'Brauch ich doch! – zur Startseite', 'brauchichdoch' ); ?>" />
	<img class="bid-brand__logo bid-brand__logo--dark" src="<?php echo esc_url( get_theme_file_uri( 'assets/brand/logo-dark.svg' ) ); ?>" width="437" height="52" alt="<?php esc_attr_e( 'Brauch ich doch! – zur Startseite', 'brauchichdoch' ); ?>" />
</a>
<!-- /wp:html -->
