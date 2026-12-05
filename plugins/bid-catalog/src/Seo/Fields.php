<?php
/**
 * Eingabefelder für SEO-Titel und Meta-Beschreibung an Inhalten und Kategorien.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

use BrauchIchDoch\Catalog\Registry;

/**
 * Kasten „SEO“ im Editor (Seiten, Welten, Beiträge, Durchblick, Kollektionen) und Felder an Kategorien
 * und Formaten. Mit Zeichenzähler nach den Google-Längen und einer schlichten Suchergebnis-Vorschau.
 */
final class Fields {

	private const NONCE      = 'bid_seo_fields';
	private const TAXONOMIES = array( Registry::CATEGORY, Registry::FORMAT );

	/**
	 * Inhaltstypen mit SEO-Feldern.
	 *
	 * @return list<string>
	 */
	public static function post_types(): array {
		return array_values( array_unique( array_merge( array( 'page', Registry::WORLD ), Registry::CONTENT_TYPES ) ) );
	}

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
		add_action( 'save_post', array( self::class, 'save_post' ), 10, 2 );
		foreach ( self::TAXONOMIES as $taxonomy ) {
			add_action( $taxonomy . '_edit_form_fields', array( self::class, 'render_term' ), 20 );
			add_action( 'edited_' . $taxonomy, array( self::class, 'save_term' ) );
		}
		add_action( 'admin_footer', array( self::class, 'counter_script' ) );
	}

	/**
	 * Meta-Felder registrieren (REST nur für Berechtigte schreibbar).
	 */
	public static function register_meta(): void {
		foreach ( self::post_types() as $type ) {
			foreach ( array( Context::META_TITLE, Context::META_DESCRIPTION ) as $key ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => array( self::class, 'clean' ),
						'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
					)
				);
			}
		}
		foreach ( self::TAXONOMIES as $taxonomy ) {
			foreach ( array( Context::META_TITLE, Context::META_DESCRIPTION ) as $key ) {
				register_term_meta(
					$taxonomy,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => array( self::class, 'clean' ),
					)
				);
			}
			register_term_meta(
				$taxonomy,
				Context::TERM_NOINDEX,
				array(
					'type'         => 'boolean',
					'single'       => true,
					'show_in_rest' => true,
				)
			);
		}
	}

	/**
	 * Eingabe bereinigen: reiner Text in einer Zeile.
	 *
	 * @param mixed $value Eingabe.
	 */
	public static function clean( mixed $value ): string {
		return Text::plain( sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' ) );
	}

	/**
	 * Kasten anlegen.
	 */
	public static function add_box(): void {
		foreach ( self::post_types() as $type ) {
			add_meta_box( 'bid-seo', __( 'SEO: Titel und Beschreibung', 'bid-catalog' ), array( self::class, 'render_post' ), $type, 'normal', 'low' );
		}
	}

	/**
	 * Kasten ausgeben.
	 *
	 * @param \WP_Post $post Inhalt.
	 */
	public static function render_post( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		$title = (string) get_post_meta( $post->ID, Context::META_TITLE, true );
		$desc  = (string) get_post_meta( $post->ID, Context::META_DESCRIPTION, true );
		$site  = Text::plain( (string) get_bloginfo( 'name' ) );
		$auto  = Text::title( Text::plain( $post->post_title ), $site, Settings::get()['separator'] );
		echo '<p><label for="bid_seo_title"><strong>' . esc_html__( 'SEO-Titel', 'bid-catalog' ) . '</strong></label><br />';
		echo '<input type="text" class="widefat" id="bid_seo_title" name="bid_seo_title" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr( $auto ) . '" data-bid-count="' . esc_attr( (string) Text::TITLE_MAX ) . '" data-bid-min="' . esc_attr( (string) Text::TITLE_MIN ) . '" /></p>';
		echo '<p><label for="bid_seo_description"><strong>' . esc_html__( 'Meta-Beschreibung', 'bid-catalog' ) . '</strong></label><br />';
		echo '<textarea class="widefat" rows="3" id="bid_seo_description" name="bid_seo_description" placeholder="' . esc_attr__( 'Leer: Auszug, Kernsatz oder Textanfang (automatisch gekürzt).', 'bid-catalog' ) . '" data-bid-count="' . esc_attr( (string) Text::DESCRIPTION_MAX ) . '" data-bid-min="' . esc_attr( (string) Text::DESCRIPTION_MIN ) . '">' . esc_textarea( $desc ) . '</textarea></p>';
		echo '<p class="description">' . esc_html__( 'Google empfiehlt eindeutige, beschreibende Titel (etwa 30–60 Zeichen) und eine Zusammenfassung des Inhalts (etwa 70–155 Zeichen). Keine Preise, keine Versprechen, die der Text nicht hält. Leer lassen = automatische Vorgabe.', 'bid-catalog' ) . '</p>';
	}

	/**
	 * Kasten speichern.
	 *
	 * @param int      $post_id Inhalt.
	 * @param \WP_Post $post    Inhalt.
	 */
	public static function save_post( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( false !== wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}
		foreach ( array(
			'bid_seo_title'       => Context::META_TITLE,
			'bid_seo_description' => Context::META_DESCRIPTION,
		) as $field => $key ) {
			$value = isset( $_POST[ $field ] ) ? self::clean( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() bereinigt.
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	/**
	 * Felder an Kategorie und Format.
	 *
	 * @param \WP_Term $term Begriff.
	 */
	public static function render_term( \WP_Term $term ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		$title   = (string) get_term_meta( $term->term_id, Context::META_TITLE, true );
		$desc    = (string) get_term_meta( $term->term_id, Context::META_DESCRIPTION, true );
		$noindex = '1' === (string) get_term_meta( $term->term_id, Context::TERM_NOINDEX, true );
		echo '<tr class="form-field"><th scope="row" colspan="2"><h2>' . esc_html__( 'SEO', 'bid-catalog' ) . '</h2></th></tr>';
		echo '<tr class="form-field"><th scope="row"><label for="bid_seo_title">' . esc_html__( 'SEO-Titel', 'bid-catalog' ) . '</label></th><td><input type="text" id="bid_seo_title" name="bid_seo_title" value="' . esc_attr( $title ) . '" data-bid-count="' . esc_attr( (string) Text::TITLE_MAX ) . '" data-bid-min="' . esc_attr( (string) Text::TITLE_MIN ) . '" /><p class="description">' . esc_html__( 'Leer: „Name – Welt | Marke“, gekürzt auf 60 Zeichen.', 'bid-catalog' ) . '</p></td></tr>';
		echo '<tr class="form-field"><th scope="row"><label for="bid_seo_description">' . esc_html__( 'Meta-Beschreibung', 'bid-catalog' ) . '</label></th><td><textarea rows="3" id="bid_seo_description" name="bid_seo_description" data-bid-count="' . esc_attr( (string) Text::DESCRIPTION_MAX ) . '" data-bid-min="' . esc_attr( (string) Text::DESCRIPTION_MIN ) . '">' . esc_textarea( $desc ) . '</textarea><p class="description">' . esc_html__( 'Leer: Beschreibung oben, sonst Text unten, gekürzt auf 155 Zeichen.', 'bid-catalog' ) . '</p></td></tr>';
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Suchmaschinen', 'bid-catalog' ) . '</th><td><label><input type="checkbox" name="bid_term_noindex" value="1" ' . checked( $noindex, true, false ) . ' style="width:auto" /> ' . esc_html__( 'Nicht in Suchmaschinen (noindex, nicht in der Sitemap)', 'bid-catalog' ) . '</label></td></tr>';
	}

	/**
	 * Felder an Kategorie und Format speichern.
	 *
	 * @param int $term_id Begriff.
	 */
	public static function save_term( int $term_id ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		foreach ( array(
			'bid_seo_title'       => Context::META_TITLE,
			'bid_seo_description' => Context::META_DESCRIPTION,
		) as $field => $key ) {
			$value = isset( $_POST[ $field ] ) ? self::clean( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() bereinigt.
			if ( '' === $value ) {
				delete_term_meta( $term_id, $key );
			} else {
				update_term_meta( $term_id, $key, $value );
			}
		}
		if ( ! empty( $_POST['bid_term_noindex'] ) ) {
			update_term_meta( $term_id, Context::TERM_NOINDEX, '1' );
		} else {
			delete_term_meta( $term_id, Context::TERM_NOINDEX );
		}
	}

	/**
	 * Zeichenzähler unter Feldern mit data-bid-count (grün im empfohlenen Bereich, sonst orange).
	 */
	public static function counter_script(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! in_array( $screen->base, array( 'post', 'term', 'edit-tags', 'brauchichdoch_page_' . Settings::PAGE ), true ) ) {
			return;
		}
		$label = esc_js( __( 'Zeichen, empfohlen', 'bid-catalog' ) );
		echo "<script>document.querySelectorAll('[data-bid-count]').forEach(function(f){var max=+f.dataset.bidCount,min=+(f.dataset.bidMin||0),o=document.createElement('span');o.className='description';o.style.display='block';f.insertAdjacentElement('afterend',o);function u(){var n=(f.value||'').length,ok=n===0||(n>=min&&n<=max);o.textContent=n+' {$label} '+(min?min+'–':'bis ')+max;o.style.color=ok?'#1a7f37':'#b35900';}f.addEventListener('input',u);u();});</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fester Code, Text mit esc_js.
	}
}
