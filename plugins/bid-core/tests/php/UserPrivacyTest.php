<?php
/**
 * Unit-Tests für das Verbergen von Benutzernamen.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use BrauchIchDoch\Core\Privacy\UserPrivacy;

/**
 * UserPrivacy.
 */
final class UserPrivacyTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'sanitize_user' )->returnArg();
		Functions\when( 'sanitize_title' )->alias( static fn( string $s ): string => trim( (string) preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( $s ) ), '-' ) );
		Functions\when( 'wp_salt' )->justReturn( 'salz' );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'get_bloginfo' )->justReturn( 'Brauch ich doch!' );
		Functions\when( 'wp_strip_all_tags' )->returnArg();
		Functions\when( 'esc_html__' )->returnArg();
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Benutzer-Endpunkte fehlen für Besucher, bleiben für Angemeldete.
	 */
	public function test_rest_users_hidden_for_visitors(): void {
		$endpoints = array(
			'/wp/v2/posts'               => array(),
			'/wp/v2/users'               => array(),
			'/wp/v2/users/(?P<id>[\d]+)' => array(),
			'/wp/v2/users/me'            => array(),
		);
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		$this->assertSame( array( '/wp/v2/posts' ), array_keys( UserPrivacy::rest_endpoints( $endpoints ) ) );

		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$this->assertCount( 4, UserPrivacy::rest_endpoints( $endpoints ) );
	}

	/**
	 * Einbettungen (oEmbed) nennen die Website.
	 */
	public function test_oembed_uses_site_name(): void {
		$data = UserPrivacy::oembed_data(
			array(
				'title'       => 'Ratgeber',
				'author_name' => 'brauchichdoch-admin',
				'author_url'  => 'https://example.test/author/brauchichdoch-admin/',
			)
		);
		$this->assertSame( 'Brauch ich doch! Redaktion', $data['author_name'] );
		$this->assertSame( 'https://example.test/', $data['author_url'] );
		$this->assertSame( array( 'title' => 'x' ), UserPrivacy::oembed_data( array( 'title' => 'x' ) ) );
	}

	/**
	 * Feeds nennen die Website, sonst bleibt der Name.
	 */
	public function test_feed_author(): void {
		Functions\when( 'is_feed' )->justReturn( true );
		$this->assertSame( 'Brauch ich doch! Redaktion', UserPrivacy::feed_author( 'brauchichdoch-admin' ) );
		Functions\when( 'is_feed' )->justReturn( false );
		$this->assertSame( 'Erika M.', UserPrivacy::feed_author( 'Erika M.' ) );
	}

	/**
	 * Autorenlinks zeigen auf die Startseite.
	 */
	public function test_author_link(): void {
		$this->assertSame( 'https://example.test/', UserPrivacy::author_link( 'https://example.test/author/brauchichdoch-admin/' ) );
	}

	/**
	 * CSS-Klassen mit Benutzernamen entfallen.
	 */
	public function test_strip_classes(): void {
		$this->assertSame(
			array( 'archive', 'author', 'comment', 'comment-author', 'byuser' ),
			UserPrivacy::strip_classes( array( 'archive', 'author', 'author-brauchichdoch-admin', 'author-1', 'comment', 'comment-author', 'comment-author-brauchichdoch-admin', 'byuser' ) )
		);
		$this->assertSame( array( 'author' ), UserPrivacy::strip_classes( array( 'author' ) ) );
		$this->assertSame( array(), UserPrivacy::strip_classes( null ) );
	}

	/**
	 * Anmeldefehler sind einheitlich.
	 */
	public function test_login_errors(): void {
		$this->assertStringNotContainsString( 'brauchichdoch-admin', UserPrivacy::login_errors( 'Das Passwort für den Benutzernamen brauchichdoch-admin ist nicht korrekt.' ) );
	}

	/**
	 * Erkennt Adressnamen, die aus dem Anmeldenamen stammen.
	 */
	public function test_derived_from_login(): void {
		$this->assertTrue( UserPrivacy::derived_from_login( 'brauchichdoch-admin', 'brauchichdoch-admin' ) );
		$this->assertTrue( UserPrivacy::derived_from_login( 'brauchichdoch-admin-2', 'brauchichdoch-admin' ) );
		$this->assertTrue( UserPrivacy::derived_from_login( '', 'brauchichdoch-admin' ) );
		$this->assertFalse( UserPrivacy::derived_from_login( 'autor-1a2b3c4d5e', 'brauchichdoch-admin' ) );
		$this->assertFalse( UserPrivacy::derived_from_login( 'brauchichdoch-admin-x', 'brauchichdoch-admin' ) );
	}

	/**
	 * Neuer Adressname enthält den Anmeldenamen nicht und ist stabil.
	 */
	public function test_neutral_nicename(): void {
		$a = UserPrivacy::neutral_nicename( 'brauchichdoch-admin', 1 );
		$this->assertMatchesRegularExpression( '/^autor-[0-9a-f]{10}$/', $a );
		$this->assertStringNotContainsString( 'admin', $a );
		$this->assertSame( $a, UserPrivacy::neutral_nicename( 'brauchichdoch-admin', 1 ) );
		$this->assertNotSame( $a, UserPrivacy::neutral_nicename( 'brauchichdoch-admin', 2 ) );
	}

	/**
	 * Beim Speichern wird ein abgeleiteter Adressname ersetzt, ein gewählter bleibt.
	 */
	public function test_user_data(): void {
		$data = UserPrivacy::user_data(
			array(
				'user_login'    => 'neuer-nutzer',
				'user_nicename' => 'neuer-nutzer',
			),
			false,
			null
		);
		$this->assertStringStartsWith( 'autor-', (string) $data['user_nicename'] );

		$data = UserPrivacy::user_data(
			array(
				'user_login'    => 'neuer-nutzer',
				'user_nicename' => 'redaktion',
			),
			true,
			3
		);
		$this->assertSame( 'redaktion', $data['user_nicename'] );
	}

	/**
	 * Umstellung: nur Namen, die dem Anmeldenamen entsprechen.
	 */
	public function test_migration_changes(): void {
		$changes = UserPrivacy::migration_changes( 'brauchichdoch-admin', 'brauchichdoch-admin', 'brauchichdoch-admin', 'brauchichdoch-admin', 'Brauch ich doch! Redaktion', 1 );
		$this->assertSame( 'Brauch ich doch! Redaktion', $changes['display_name'] );
		$this->assertSame( 'Brauch ich doch! Redaktion', $changes['nickname'] );
		$this->assertStringStartsWith( 'autor-', $changes['user_nicename'] );

		// Bewusst gewählte Namen bleiben.
		$this->assertSame( array(), UserPrivacy::migration_changes( 'brauchichdoch-admin', 'autor-abc', 'Erika M.', 'Erika', 'Brauch ich doch! Redaktion', 1 ) );
	}

	/**
	 * Öffentlicher Name ist „<Website> Redaktion“, per Filter änderbar.
	 */
	public function test_public_name(): void {
		$this->assertSame( 'Brauch ich doch! Redaktion', UserPrivacy::public_name() );
		Monkey\Filters\expectApplied( 'bid_public_author_name' )->once()->andReturn( 'Team BID' );
		$this->assertSame( 'Team BID', UserPrivacy::public_name() );
	}

	/**
	 * Namen, die den Anmeldenamen enthalten oder leer sind, verraten ihn.
	 */
	public function test_reveals_login(): void {
		$this->assertTrue( UserPrivacy::reveals_login( 'brauchichdoch-admin', 'brauchichdoch-admin' ) );
		$this->assertTrue( UserPrivacy::reveals_login( 'BrauchIchDoch-Admin ', 'brauchichdoch-admin' ) );
		$this->assertTrue( UserPrivacy::reveals_login( 'Chef brauchichdoch-admin', 'brauchichdoch-admin' ) );
		$this->assertTrue( UserPrivacy::reveals_login( '', 'brauchichdoch-admin' ) );
		$this->assertFalse( UserPrivacy::reveals_login( 'Brauch ich doch! Redaktion', 'brauchichdoch-admin' ) );
	}

	/**
	 * Neue Konten: öffentlicher Name und Spitzname werden neutral.
	 */
	public function test_new_user_names(): void {
		$data = UserPrivacy::user_data(
			array(
				'user_login'    => 'neuer-nutzer',
				'user_nicename' => 'neuer-nutzer',
				'display_name'  => 'neuer-nutzer',
			),
			false,
			null
		);
		$this->assertSame( 'Brauch ich doch! Redaktion', $data['display_name'] );

		$user             = new \WP_User();
		$user->user_login = 'neuer-nutzer';
		$meta             = UserPrivacy::user_meta(
			array(
				'nickname'   => 'neuer-nutzer',
				'first_name' => '',
			),
			$user
		);
		$this->assertSame( 'Brauch ich doch! Redaktion', $meta['nickname'] );
		$this->assertSame( array( 'nickname' => 'Redaktion' ), UserPrivacy::user_meta( array( 'nickname' => 'Redaktion' ), $user ) );
	}
}
