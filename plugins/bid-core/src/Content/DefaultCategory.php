<?php
/**
 * WordPress-Standardkategorie stilllegen.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

/**
 * WordPress verlangt für jeden Beitrag eine Kategorie und setzt „Uncategorized“. Die Seite ordnet Beiträge aber über
 * die „Kategorien der Welten“ (bid_category). Die Standardkategorie wird deshalb:
 *
 * - einmalig in „Magazin“ (Slug `magazin`) umbenannt, solange sie noch den WordPress-Namen trägt,
 * - im Admin ausgeblendet (Menü, Spalte, Kasten im Editor),
 * - öffentlich nicht als Archiv ausgeliefert: /category/… leitet dauerhaft (301) zur Startseite, damit keine dünne
 *   Sammelseite mit allen Beiträgen im Index landet. In der Sitemap steht sie ohnehin nicht (bid-catalog).
 *
 * Abschaltbar mit dem Filter `bid_hide_default_category` (false).
 */
final class DefaultCategory {

	/**
	 * Merker: Umbenennung erledigt.
	 */
	public const OPTION = 'bid_default_category_renamed';

	/**
	 * Namen, die WordPress der Standardkategorie gibt (englisch und deutsch).
	 */
	private const WP_NAMES = array( 'uncategorized', 'unkategorisiert', 'allgemein' );

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		/**
		 * Standardkategorie stilllegen.
		 *
		 * @param bool $enabled Standard true.
		 */
		if ( ! apply_filters( 'bid_hide_default_category', true ) ) {
			return;
		}
		add_filter( 'register_taxonomy_args', array( self::class, 'taxonomy_args' ), 10, 2 );
		add_action( 'template_redirect', array( self::class, 'redirect_archive' ) );
		add_action( 'admin_init', array( self::class, 'maybe_rename' ) );
	}

	/**
	 * Kategorie im Admin und in Menüs ausblenden, Zuordnung bleibt technisch bestehen.
	 *
	 * @param array<string, mixed> $args     Argumente.
	 * @param string               $taxonomy Taxonomie.
	 * @return array<string, mixed>
	 */
	public static function taxonomy_args( array $args, string $taxonomy ): array {
		if ( 'category' !== $taxonomy ) {
			return $args;
		}
		$args['show_ui']            = false;
		$args['show_in_menu']       = false;
		$args['show_in_nav_menus']  = false;
		$args['show_admin_column']  = false;
		$args['show_tagcloud']      = false;
		$args['show_in_quick_edit'] = false;
		$args['meta_box_cb']        = false;
		return $args;
	}

	/**
	 * Kategoriearchive dauerhaft zur Startseite umleiten.
	 */
	public static function redirect_archive(): void {
		if ( is_category() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Trägt die Kategorie noch den Namen von WordPress?
	 *
	 * @param string $name Name.
	 */
	public static function has_wp_name( string $name ): bool {
		return in_array( strtolower( trim( $name ) ), self::WP_NAMES, true );
	}

	/**
	 * Einmalig in „Magazin“ umbenennen. Ein selbst vergebener Name bleibt.
	 */
	public static function maybe_rename(): void {
		if ( get_option( self::OPTION ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$term = get_term( (int) get_option( 'default_category' ), 'category' );
		if ( $term instanceof \WP_Term && self::has_wp_name( $term->name ) ) {
			$result = wp_update_term(
				$term->term_id,
				'category',
				array(
					'name' => __( 'Magazin', 'bid-core' ),
					'slug' => 'magazin',
				)
			);
			if ( is_wp_error( $result ) ) {
				return;
			}
		}
		update_option( self::OPTION, 1, false );
	}
}
