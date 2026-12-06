<?php
/**
 * Tests für den Schnellcheck „Brauch ich das?“.
 *
 * @package BrauchIchDoch\Advisor\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Advisor\QuickCheck;
use BrauchIchDoch\Advisor\QuickCheckRender;
use PHPUnit\Framework\TestCase;

/**
 * Bereinigung, Startdaten und Ausgabe.
 */
final class QuickCheckTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( '__' )->returnArg();
		Functions\when( '_n' )->alias( static fn( string $one, string $many, int $n ): string => 1 === $n ? $one : $many );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Fragen als Text oder Liste, Schwelle begrenzt, Links nur sicher, Slugs bereinigt.
	 */
	public function test_clean(): void {
		$check = QuickCheck::clean(
			array(
				'questions' => "Frage eins?\n\n<b>Frage</b> zwei?\nFrage drei?",
				'threshold' => '9',
				'yes'       => array(
					'title'     => 'Team A',
					'link'      => '#bid-duel-a"><script>',
					'link_text' => 'Zu A',
				),
				'no'        => array(
					'title' => 'Team B',
					'link'  => 'javascript:alert(1)',
				),
				'posts'     => "Slim-Fit-oder-Straight-Fit\nkaputt!",
			)
		);
		$this->assertNotNull( $check );
		$this->assertSame( array( 'Frage eins?', 'Frage zwei?', 'Frage drei?' ), $check['questions'] );
		$this->assertSame( 3, $check['threshold'] );
		$this->assertSame( '#bid-duel-ascript', $check['yes']['link'] );
		$this->assertSame( '', $check['no']['link'] );
		$this->assertSame( array( 'slim-fit-oder-straight-fit', 'kaputt' ), $check['posts'] );

		$this->assertNull( QuickCheck::clean( array( 'questions' => 'Nur eine?' ) ) );
		$this->assertNull(
			QuickCheck::clean(
				array(
					'questions' => array( 'Eins?', 'Zwei?' ),
					'yes'       => array( 'title' => 'A' ),
				)
			)
		);
		$this->assertNull( QuickCheck::clean( 'kaputt' ) );
	}

	/**
	 * Startchecks: alle gültig, eindeutig, jeder Zielbeitrag existiert, keine Verkaufs- oder Testwörter.
	 */
	public function test_seed_data(): void {
		$data = QuickCheck::data();
		$this->assertNotSame( '', (string) ( $data['version'] ?? '' ) );
		$root  = dirname( __DIR__, 3 );
		$slugs = array();
		foreach ( (array) glob( $root . '/bid-core/data/posts/*.json' ) as $file ) {
			$posts = json_decode( (string) file_get_contents( (string) $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
			$slugs = array_merge( $slugs, array_column( (array) ( $posts['posts'] ?? array() ), 'slug' ) );
		}
		$seen = array();
		foreach ( (array) $data['checks'] as $row ) {
			$check = QuickCheck::clean( $row );
			$this->assertNotNull( $check, (string) $row['slug'] );
			$this->assertNotContains( $row['slug'], $seen );
			$seen[] = $row['slug'];
			foreach ( $check['posts'] as $slug ) {
				$this->assertContains( $slug, $slugs, (string) $row['slug'] );
			}
			$text = (string) json_encode( $row, JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test.
			$this->assertDoesNotMatchRegularExpression( '/getestet|Testsieger|Bestseller|empfehl|jetzt kaufen|garantiert|\d\s*(€|Euro)/iu', $text, (string) $row['slug'] );
		}
		$this->assertGreaterThanOrEqual( 11, count( $seen ) );
	}

	/**
	 * Ausgabe: Fragen als Ja/Nein-Paare, beide Ergebnisse mit Regel (ohne JavaScript lesbar), Anker markiert.
	 */
	public function test_html(): void {
		$check = QuickCheck::clean(
			array(
				'questions' => array( 'Eins?', 'Zwei?', 'Drei?' ),
				'threshold' => 2,
				'yes'       => array(
					'title'     => 'Team <b>A</b>',
					'text'      => 'Text A',
					'link'      => '#bid-duel-a',
					'link_text' => 'Zu A',
				),
				'no'        => array(
					'title'     => 'Team B',
					'link'      => '/kategorie/x/',
					'link_text' => 'Zu B',
				),
			)
		);
		$this->assertNotNull( $check );
		$html = QuickCheckRender::html( 7, 'Brauch ich das?', $check );
		$this->assertStringContainsString( 'data-threshold="2"', $html );
		$this->assertSame( 6, substr_count( $html, 'type="radio"' ) );
		$this->assertStringContainsString( 'name="bid-check-7-q3"', $html );
		$this->assertStringContainsString( 'Bei mindestens 2 × Ja:', $html );
		$this->assertStringContainsString( 'Team A', $html );
		$this->assertStringContainsString( '<a href="#bid-duel-a" data-bid-anchor>Zu A</a>', $html );
		$this->assertStringContainsString( '<a href="/kategorie/x/">Zu B</a>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}
}
