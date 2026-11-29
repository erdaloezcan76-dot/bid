<?php
/**
 * Title: Startseite: Aufmacher
 * Slug: brauchichdoch/hero
 * Categories: banner
 * Inserter: no
 *
 * @package BrauchIchDoch\Theme
 */

?>
<!-- wp:group {"backgroundColor":"ink","textColor":"paper","style":{"spacing":{"padding":{"top":"64px","bottom":"72px","left":"16px","right":"16px"},"blockGap":"20px"}},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<div class="wp-block-group has-paper-color has-ink-background-color has-text-color has-background" style="padding-top:64px;padding-right:16px;padding-bottom:72px;padding-left:16px">
<!-- wp:paragraph {"style":{"typography":{"fontSize":"30px","fontWeight":"700"},"color":{"text":"#BDBDBD"}},"fontFamily":"display"} -->
<p class="has-text-color has-display-font-family" style="color:#BDBDBD;font-size:30px;font-weight:700"><?php echo wp_kses( __( 'Brauch ich <span class="bid-strike">nicht</span>.', 'brauchichdoch' ), array( 'span' => array( 'class' => true ) ) ); ?></p>
<!-- /wp:paragraph -->
<!-- wp:heading {"level":1,"textColor":"signal","fontSize":"huge"} -->
<h1 class="wp-block-heading has-signal-color has-text-color has-huge-font-size"><?php esc_html_e( 'Brauch ich doch!', 'brauchichdoch' ); ?></h1>
<!-- /wp:heading -->
<!-- wp:paragraph {"style":{"typography":{"fontSize":"20px"}}} -->
<p style="font-size:20px"><?php esc_html_e( 'Dinge, die dein Leben ein bisschen besser machen. Wir zeigen dir, was sich lohnt, und erklären, warum. Und manchmal sagen wir auch: Brauchst du wirklich nicht.', 'brauchichdoch' ); ?></p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
