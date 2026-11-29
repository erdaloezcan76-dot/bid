<?php
/**
 * Test-Bootstrap: Autoloader und WordPress-Konstanten ohne WordPress.
 *
 * @package BrauchIchDoch\Tests
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress-Konstante für Tests.
}

if ( ! class_exists( 'WP_Post' ) ) {
	require_once __DIR__ . '/stubs.php';
}
