<?php
/**
 * Kommentare, Pingbacks und Avatare vollständig abschalten.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Privacy;

/**
 * Die Website hat keine Kommentarfunktion und zeigt keine Avatare (Entscheidung des Inhabers, 06.12.2026).
 *
 * Nicht nur geschlossen, sondern überall entfernt:
 *
 * - Diskussion: Kommentare und Pingbacks sind zu, für alle Inhaltstypen ohne Unterstützung „comments“ und
 *   „trackbacks“ (damit fallen Kasten „Diskussion“ im Editor und die Kommentarspalte in den Listen weg).
 *   Die Optionen der Diskussion sind fest auf „geschlossen“ gestellt.
 * - Admin: Menüs „Kommentare“ und „Einstellungen → Diskussion“, Kommentar-Zähler in der Werkzeugleiste,
 *   Dashboard-Kasten „Letzte Kommentare“ und Widget „Neueste Kommentare“ entfallen. Wer die Seiten direkt aufruft,
 *   landet im Dashboard.
 * - Besucherseite: keine Kommentarlisten, kein Formular, kein Kommentar-Feed (Link im Kopf entfällt, Aufruf leitet zur
 *   Startseite), kein Kopf `X-Pingback`, `wp-comments-post.php` antwortet mit 403.
 * - Schnittstellen: REST-Routen `/wp/v2/comments` entfallen, XML-RPC ohne Kommentar- und Pingback-Methoden.
 * - Blöcke: Kommentar-Blöcke, „Neueste Kommentare“ und „Avatar“ sind serverseitig und im Editor abgemeldet.
 * - Avatare: `show_avatars` ist aus, `get_avatar()` liefert nichts, Avatar-Adressen sind leer. So entsteht nie eine
 *   Verbindung zu gravatar.com.
 *
 * Abschaltbar mit dem Filter `bid_disable_comments` (false).
 */
final class Discussion {

	/**
	 * Blöcke, die Kommentare oder Avatare zeigen.
	 */
	public const BLOCKS = array(
		'core/comments',
		'core/comment-template',
		'core/comments-title',
		'core/comment-author-avatar',
		'core/comment-author-name',
		'core/comment-content',
		'core/comment-date',
		'core/comment-edit-link',
		'core/comment-reply-link',
		'core/comments-pagination',
		'core/comments-pagination-next',
		'core/comments-pagination-previous',
		'core/comments-pagination-numbers',
		'core/post-comments-form',
		'core/post-comments-count',
		'core/post-comments-link',
		'core/latest-comments',
		'core/avatar',
	);

	/**
	 * XML-RPC-Methoden für Kommentare und Pingbacks.
	 */
	public const XMLRPC_METHODS = array(
		'wp.getCommentCount',
		'wp.getComment',
		'wp.getComments',
		'wp.deleteComment',
		'wp.editComment',
		'wp.newComment',
		'wp.getCommentStatusList',
		'pingback.ping',
		'pingback.extensions.getPingbacks',
	);

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		/**
		 * Kommentare und Avatare wieder zulassen.
		 *
		 * @param bool $disabled Standard true.
		 */
		if ( ! apply_filters( 'bid_disable_comments', true ) ) {
			return;
		}

		// Diskussion zu, Optionen fest.
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );
		add_filter( 'comments_array', '__return_empty_array', 20 );
		add_filter( 'get_comments_number', '__return_zero', 20 );
		foreach ( array( 'default_comment_status', 'default_ping_status' ) as $option ) {
			add_filter( 'pre_option_' . $option, array( self::class, 'closed' ) );
		}
		add_filter( 'pre_option_default_pingback_flag', '__return_zero' );
		add_filter( 'pre_option_show_avatars', '__return_zero' );
		add_action( 'init', array( self::class, 'remove_post_type_support' ), 100 );
		add_filter( 'wp_insert_post_data', array( self::class, 'close_on_save' ) );

		// Avatare.
		add_filter( 'get_avatar', '__return_empty_string', 99 );
		add_filter( 'get_avatar_url', '__return_empty_string', 99 );
		add_filter( 'pre_get_avatar_data', array( self::class, 'no_avatar_data' ), 99 );

		// Besucherseite, Feeds, Schnittstellen.
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
		add_filter( 'post_comments_feed_link', '__return_empty_string' );
		add_action( 'template_redirect', array( self::class, 'redirect_comment_feed' ), 0 );
		add_action( 'pre_comment_on_post', array( self::class, 'reject_comment' ) );
		add_filter( 'wp_headers', array( self::class, 'without_pingback_header' ) );
		add_filter( 'xmlrpc_methods', array( self::class, 'filter_xmlrpc_methods' ) );
		add_filter( 'rest_endpoints', array( self::class, 'filter_rest_endpoints' ) );
		add_action( 'init', array( self::class, 'unregister_blocks' ), 100 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_script' ) );
		add_action( 'widgets_init', array( self::class, 'unregister_widget' ), 100 );

		// Admin.
		add_action( 'admin_menu', array( self::class, 'remove_menus' ), 999 );
		add_action( 'admin_init', array( self::class, 'redirect_admin_pages' ) );
		add_action( 'wp_dashboard_setup', array( self::class, 'remove_dashboard_widget' ), 100 );
		add_action( 'admin_bar_menu', array( self::class, 'remove_admin_bar_node' ), 999 );
	}

	/**
	 * Wert für geschlossene Diskussion.
	 */
	public static function closed(): string {
		return 'closed';
	}

	/**
	 * Unterstützung für Kommentare und Trackbacks bei allen Inhaltstypen entfernen.
	 */
	public static function remove_post_type_support(): void {
		foreach ( get_post_types() as $type ) {
			remove_post_type_support( (string) $type, 'comments' );
			remove_post_type_support( (string) $type, 'trackbacks' );
		}
	}

	/**
	 * Beim Speichern bleibt die Diskussion jedes Inhalts geschlossen.
	 *
	 * @param array<string, mixed> $data Zu speichernde Daten.
	 * @return array<string, mixed>
	 */
	public static function close_on_save( array $data ): array {
		$data['comment_status'] = 'closed';
		$data['ping_status']    = 'closed';
		return $data;
	}

	/**
	 * Avatar-Daten ohne Adresse, damit nie ein Bild von gravatar.com angefragt wird.
	 *
	 * @param array<string, mixed> $args Avatar-Daten.
	 * @return array<string, mixed>
	 */
	public static function no_avatar_data( array $args ): array {
		$args['url']           = '';
		$args['found_avatar']  = false;
		$args['force_display'] = false;
		return $args;
	}

	/**
	 * Kommentar-Feeds leiten zur Startseite.
	 */
	public static function redirect_comment_feed(): void {
		if ( is_comment_feed() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Direkte Aufrufe von wp-comments-post.php abweisen.
	 */
	public static function reject_comment(): void {
		wp_die( esc_html__( 'Kommentare sind auf dieser Website abgeschaltet.', 'bid-core' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Kopf `X-Pingback` entfernen.
	 *
	 * @param array<string, string> $headers Köpfe.
	 * @return array<string, string>
	 */
	public static function without_pingback_header( array $headers ): array {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Kommentar- und Pingback-Methoden aus XML-RPC entfernen.
	 *
	 * @param array<string, mixed> $methods Methoden.
	 * @return array<string, mixed>
	 */
	public static function filter_xmlrpc_methods( array $methods ): array {
		foreach ( self::XMLRPC_METHODS as $method ) {
			unset( $methods[ $method ] );
		}
		return $methods;
	}

	/**
	 * REST-Routen `/wp/v2/comments` entfernen, auch für Angemeldete.
	 *
	 * @param array<string, mixed> $endpoints Endpunkte.
	 * @return array<string, mixed>
	 */
	public static function filter_rest_endpoints( array $endpoints ): array {
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( str_starts_with( (string) $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Kommentar- und Avatar-Blöcke serverseitig abmelden (sie geben dann nichts mehr aus).
	 */
	public static function unregister_blocks(): void {
		if ( ! class_exists( '\WP_Block_Type_Registry' ) ) {
			return;
		}
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( self::BLOCKS as $name ) {
			if ( $registry->is_registered( $name ) ) {
				unregister_block_type( $name );
			}
		}
	}

	/**
	 * Kommentar- und Avatar-Blöcke auch im Block- und Website-Editor abmelden.
	 */
	public static function editor_script(): void {
		$handle = 'bid-no-comment-blocks';
		wp_register_script( $handle, false, array( 'wp-blocks', 'wp-dom-ready' ), '1', true );
		wp_enqueue_script( $handle );
		wp_add_inline_script( $handle, self::editor_js() );
	}

	/**
	 * JavaScript für den Editor.
	 */
	public static function editor_js(): string {
		return 'wp.domReady(function(){' . (string) wp_json_encode( self::BLOCKS ) . '.forEach(function(n){if(wp.blocks.getBlockType(n)){wp.blocks.unregisterBlockType(n);}});});';
	}

	/**
	 * Klassisches Widget „Neueste Kommentare“ abmelden.
	 */
	public static function unregister_widget(): void {
		unregister_widget( 'WP_Widget_Recent_Comments' );
	}

	/**
	 * Admin-Menüs „Kommentare“ und „Diskussion“ entfernen.
	 */
	public static function remove_menus(): void {
		remove_menu_page( 'edit-comments.php' );
		remove_submenu_page( 'options-general.php', 'options-discussion.php' );
	}

	/**
	 * Direkte Aufrufe der Kommentar- und Diskussionsseiten ins Dashboard umleiten.
	 */
	public static function redirect_admin_pages(): void {
		global $pagenow;
		if ( in_array( $pagenow, array( 'edit-comments.php', 'comment.php', 'options-discussion.php' ), true ) ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	/**
	 * Dashboard-Kasten „Letzte Kommentare“ entfernen.
	 */
	public static function remove_dashboard_widget(): void {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}

	/**
	 * Kommentar-Zähler in der Werkzeugleiste entfernen.
	 *
	 * @param \WP_Admin_Bar $bar Werkzeugleiste.
	 */
	public static function remove_admin_bar_node( \WP_Admin_Bar $bar ): void {
		$bar->remove_node( 'comments' );
	}
}
