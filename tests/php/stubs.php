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
	public int $ID             = 0;
	public string $post_type   = 'post';
	public string $post_status = 'publish';
	public string $post_name   = '';
	public string $post_title  = '';
}

/**
 * Ersatz für WP_Term.
 */
class WP_Term {
	public int $term_id     = 0;
	public int $parent      = 0;
	public string $name     = '';
	public string $slug     = '';
	public string $taxonomy = 'bid_category';
}
