<?php
/**
 * Minimale WordPress-Klassen für Tests ohne WordPress.
 *
 * @package BrauchIchDoch\Tests
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound, Squiz.Commenting.VariableComment.Missing -- Ersatzklassen für Tests.

/**
 * Ersatz für WP_Post.
 */
class WP_Post {
	public int $ID              = 0;
	public string $post_type    = 'post';
	public string $post_status  = 'publish';
	public string $post_name    = '';
	public string $post_title   = '';
	public string $post_content = '';
	public string $post_excerpt = '';
}

/**
 * Ersatz für WP_Term.
 */
class WP_Term {
	public int $term_id        = 0;
	public int $parent         = 0;
	public string $name        = '';
	public string $slug        = '';
	public string $taxonomy    = 'bid_category';
	public string $description = '';
}

/**
 * Ersatz für WP_User.
 */
class WP_User {
	public int $ID               = 0;
	public string $user_login    = '';
	public string $user_nicename = '';
	public string $display_name  = '';
}

/**
 * Ersatz für WP_Error.
 */
class WP_Error {
	/**
	 * Fehler anlegen.
	 *
	 * @param string $code    Code.
	 * @param string $message Meldung.
	 * @param mixed  $data    Zusatzdaten.
	 */
	public function __construct( private string $code = '', private string $message = '', private mixed $data = '' ) {}

	/**
	 * Code.
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Meldung.
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Zusatzdaten.
	 */
	public function get_error_data(): mixed {
		return $this->data;
	}
}
