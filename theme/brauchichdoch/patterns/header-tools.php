<?php
/**
 * Title: Werkzeuge im Seitenkopf
 * Slug: brauchichdoch/header-tools
 * Categories: header
 * Inserter: no
 *
 * Suche (aufklappbar), Farbschema (Hell, Dunkel, Automatisch) und Menüknopf für schmale Bildschirme.
 * Ohne JavaScript bleibt die Suche ein normales Formular; Lupe, Farbschema und Menüknopf erscheinen erst mit Skript
 * (assets/js/header.js), weil sie ohne Skript nichts tun könnten.
 * Das Farbschema speichert nur der Browser (localStorage `bid_color_scheme`), kein Cookie, nichts geht an den Server.
 *
 * @package BrauchIchDoch\Theme
 */

$bid_schemes = array(
	'light' => array( 'sun', __( 'Hell', 'brauchichdoch' ) ),
	'dark'  => array( 'moon', __( 'Dunkel', 'brauchichdoch' ) ),
	'auto'  => array( 'auto', __( 'Automatisch', 'brauchichdoch' ) ),
);
?>
<!-- wp:html -->
<div class="bid-header__tools">
<button type="button" class="bid-tool" data-bid-search-toggle aria-expanded="false" aria-controls="bid-header-search" hidden>
<?php echo brauchichdoch_icon( 'search', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?>
<span class="screen-reader-text"><?php esc_html_e( 'Suche öffnen', 'brauchichdoch' ); ?></span>
</button>
<div class="bid-scheme" data-bid-scheme hidden>
<button type="button" class="bid-tool bid-scheme__toggle" aria-expanded="false" aria-controls="bid-scheme-menu">
<?php foreach ( $bid_schemes as $bid_key => $bid_scheme ) : ?>
<span class="bid-scheme__icon bid-scheme__icon--<?php echo esc_attr( $bid_key ); ?>"><?php echo brauchichdoch_icon( $bid_scheme[0], 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?></span>
<?php endforeach; ?>
<span class="screen-reader-text"><?php esc_html_e( 'Farbschema wählen', 'brauchichdoch' ); ?></span>
</button>
<div class="bid-scheme__menu" id="bid-scheme-menu" role="group" aria-label="<?php esc_attr_e( 'Farbschema', 'brauchichdoch' ); ?>" hidden>
<?php foreach ( $bid_schemes as $bid_key => $bid_scheme ) : ?>
<button type="button" class="bid-scheme__option" data-bid-scheme-value="<?php echo esc_attr( $bid_key ); ?>" aria-pressed="false"><?php echo brauchichdoch_icon( $bid_scheme[0], 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?><?php echo esc_html( $bid_scheme[1] ); ?></button>
<?php endforeach; ?>
</div>
</div>
<button type="button" class="bid-tool bid-menu-toggle" data-bid-menu-toggle aria-expanded="false" aria-controls="bid-nav" hidden>
<span class="bid-menu-toggle__open"><?php echo brauchichdoch_icon( 'menu', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?></span>
<span class="bid-menu-toggle__close"><?php echo brauchichdoch_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?></span>
<span class="screen-reader-text"><?php esc_html_e( 'Menü', 'brauchichdoch' ); ?></span>
</button>
</div>
<form class="bid-header__search" id="bid-header-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
<div class="bid-header__search-inner">
<label class="screen-reader-text" for="bid-header-search-input"><?php esc_html_e( 'Suche', 'brauchichdoch' ); ?></label>
<input type="search" id="bid-header-search-input" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Was brauchst du?', 'brauchichdoch' ); ?>" />
<button type="submit" class="bid-header__search-submit"><?php echo brauchichdoch_icon( 'search', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?><span class="screen-reader-text"><?php esc_html_e( 'Suchen', 'brauchichdoch' ); ?></span></button>
<button type="button" class="bid-tool bid-header__search-close" data-bid-search-close hidden><?php echo brauchichdoch_icon( 'close', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?><span class="screen-reader-text"><?php esc_html_e( 'Suche schließen', 'brauchichdoch' ); ?></span></button>
</div>
</form>
<!-- /wp:html -->
