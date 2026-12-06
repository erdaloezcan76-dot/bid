<?php
/**
 * Tests für die stillgelegte Standardkategorie.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use BrauchIchDoch\Core\Content\DefaultCategory;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Namen und Taxonomie-Argumente.
 */
final class DefaultCategoryTest extends TestCase {

	/**
	 * Nur die WordPress-Namen werden ersetzt.
	 */
	public function test_wp_names(): void {
		$this->assertTrue( DefaultCategory::has_wp_name( 'Uncategorized' ) );
		$this->assertTrue( DefaultCategory::has_wp_name( ' Allgemein ' ) );
		$this->assertFalse( DefaultCategory::has_wp_name( 'Magazin' ) );
	}

	/**
	 * Nur „category“ wird ausgeblendet, öffentlich abrufbar bleibt sie für die Umleitung.
	 */
	public function test_taxonomy_args(): void {
		$args = DefaultCategory::taxonomy_args( array( 'public' => true ), 'category' );
		$this->assertFalse( $args['show_ui'] );
		$this->assertFalse( $args['show_admin_column'] );
		$this->assertTrue( $args['public'] );
		$this->assertSame( array( 'show_ui' => true ), DefaultCategory::taxonomy_args( array( 'show_ui' => true ), 'post_tag' ) );
	}
}
