<?php
/**
 * Tests für das Abschalten von Kommentaren und Avataren.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Privacy\Discussion;
use PHPUnit\Framework\TestCase;

/**
 * Discussion.
 */
final class DiscussionTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Eingeschaltet hängen alle wichtigen Hooks.
	 */
	public function test_registers_hooks(): void {
		Discussion::register();
		$this->assertNotFalse( has_filter( 'comments_open', '__return_false' ) );
		$this->assertNotFalse( has_filter( 'pings_open', '__return_false' ) );
		$this->assertNotFalse( has_filter( 'pre_option_show_avatars', '__return_zero' ) );
		$this->assertNotFalse( has_filter( 'pre_option_default_comment_status', array( Discussion::class, 'closed' ) ) );
		$this->assertNotFalse( has_filter( 'get_avatar', '__return_empty_string' ) );
		$this->assertNotFalse( has_filter( 'pre_get_avatar_data', array( Discussion::class, 'no_avatar_data' ) ) );
		$this->assertNotFalse( has_filter( 'feed_links_show_comments_feed', '__return_false' ) );
		$this->assertNotFalse( has_filter( 'rest_endpoints', array( Discussion::class, 'filter_rest_endpoints' ) ) );
		$this->assertNotFalse( has_filter( 'xmlrpc_methods', array( Discussion::class, 'filter_xmlrpc_methods' ) ) );
		$this->assertNotFalse( has_action( 'admin_menu', array( Discussion::class, 'remove_menus' ) ) );
		$this->assertNotFalse( has_action( 'init', array( Discussion::class, 'remove_post_type_support' ) ) );
		$this->assertNotFalse( has_action( 'init', array( Discussion::class, 'unregister_blocks' ) ) );
	}

	/**
	 * Der Filter lässt Kommentare wieder zu.
	 */
	public function test_can_be_disabled(): void {
		Monkey\Filters\expectApplied( 'bid_disable_comments' )->once()->andReturn( false );
		Discussion::register();
		$this->assertFalse( has_filter( 'comments_open', '__return_false' ) );
	}

	/**
	 * Kommentar-Routen fehlen, auch für Angemeldete; andere bleiben.
	 */
	public function test_rest_comment_routes_removed(): void {
		$endpoints = array(
			'/wp/v2/posts'                  => array(),
			'/wp/v2/comments'               => array(),
			'/wp/v2/comments/(?P<id>[\d]+)' => array(),
			'/bid/v1/click'                 => array(),
		);
		$this->assertSame( array( '/wp/v2/posts', '/bid/v1/click' ), array_keys( Discussion::filter_rest_endpoints( $endpoints ) ) );
	}

	/**
	 * XML-RPC ohne Kommentar- und Pingback-Methoden.
	 */
	public function test_xmlrpc_methods(): void {
		$methods = array(
			'wp.getPosts'    => 'x',
			'wp.newComment'  => 'x',
			'pingback.ping'  => 'x',
			'wp.getComments' => 'x',
		);
		$this->assertSame( array( 'wp.getPosts' ), array_keys( Discussion::filter_xmlrpc_methods( $methods ) ) );
	}

	/**
	 * Kein Kopf X-Pingback.
	 */
	public function test_pingback_header_removed(): void {
		$this->assertSame(
			array( 'Content-Type' => 'text/html' ),
			Discussion::without_pingback_header(
				array(
					'Content-Type' => 'text/html',
					'X-Pingback'   => 'https://example.de/xmlrpc.php',
				)
			)
		);
	}

	/**
	 * Avatar-Daten ohne Adresse.
	 */
	public function test_no_avatar_data(): void {
		$data = Discussion::no_avatar_data(
			array(
				'url'  => 'https://secure.gravatar.com/avatar/abc',
				'size' => 96,
			)
		);
		$this->assertSame( '', $data['url'] );
		$this->assertFalse( $data['found_avatar'] );
		$this->assertSame( 96, $data['size'] );
	}

	/**
	 * Beim Speichern bleibt die Diskussion zu.
	 */
	public function test_close_on_save(): void {
		$data = Discussion::close_on_save(
			array(
				'post_title'     => 'X',
				'comment_status' => 'open',
				'ping_status'    => 'open',
			)
		);
		$this->assertSame( 'closed', $data['comment_status'] );
		$this->assertSame( 'closed', $data['ping_status'] );
		$this->assertSame( 'closed', Discussion::closed() );
	}

	/**
	 * Editor-Skript nennt alle Kommentar- und Avatar-Blöcke.
	 */
	public function test_editor_js(): void {
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		$js = Discussion::editor_js();
		$this->assertStringContainsString( 'unregisterBlockType', $js );
		$this->assertStringContainsString( 'core\/comments', $js );
		$this->assertStringContainsString( 'core\/avatar', $js );
		$this->assertStringContainsString( 'core\/latest-comments', $js );
	}
}
