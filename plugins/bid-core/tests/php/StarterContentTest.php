<?php
/**
 * Tests für die Startinhalte.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Content\StarterContent;
use PHPUnit\Framework\TestCase;

/**
 * Daten und Blockaufbau ohne Datenbank.
 */
final class StarterContentTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'sanitize_title' )->alias( static fn( $value ): string => strtolower( (string) $value ) );
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $t ): string => strip_tags( $t ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Ersatz für WordPress im Test.
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Absätze und Überschriften werden zu Blöcken, HTML wird escaped.
	 */
	public function test_blocks(): void {
		$html = StarterContent::blocks( array( 'h2:Titel', 'Text <b>fett</b>', '' ) );
		$this->assertStringContainsString( '<!-- wp:heading -->', $html );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Titel</h2>', $html );
		$this->assertStringContainsString( '&lt;b&gt;', $html );
		$this->assertSame( 2, substr_count( $html, '<!-- /wp:' ) );
	}

	/**
	 * Der Fingerabdruck hängt nur am sichtbaren Text.
	 */
	public function test_fingerprint(): void {
		$a = StarterContent::fingerprint( StarterContent::blocks( array( 'h2:Titel', 'Ein „Text“ & mehr' ) ) );
		$b = StarterContent::fingerprint( "<h2>Titel</h2>\n\n<p>Ein „Text“ &amp; mehr</p>" );
		$this->assertSame( $a, $b );
		$this->assertNotSame( $a, StarterContent::fingerprint( '<p>Titel Ein anderer Text</p>' ) );
	}

	/**
	 * Nur unbearbeitete Beiträge werden ersetzt.
	 */
	public function test_refresh_action(): void {
		$this->assertSame( 'current', StarterContent::refresh_action( 'neu', '', array(), 'neu' ) );
		$this->assertSame( 'update', StarterContent::refresh_action( 'alt', 'alt', array(), 'neu' ) );
		$this->assertSame( 'update', StarterContent::refresh_action( 'alt', '', array( 'alt' ), 'neu' ) );
		$this->assertSame( 'skip', StarterContent::refresh_action( 'handarbeit', '', array( 'alt' ), 'neu' ) );
		$this->assertSame( 'skip', StarterContent::refresh_action( 'handarbeit', 'alt', array( 'alt' ), 'neu' ) );
	}

	/**
	 * Die Datei ist gültig: genug Inhalte, keine Produktdaten, keine Preise, keine unbelegten Superlative.
	 */
	public function test_data_file(): void {
		$data  = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/starter-content.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Testdatei.
		$posts = StarterContent::posts( is_array( $data ) ? $data : array() );
		$this->assertCount( 40, $posts );
		$worlds = StarterContent::worlds( is_array( $data ) ? $data : array() );
		$this->assertCount( 11, $worlds );
		foreach ( $posts as $post ) {
			$this->assertContains( $post['world'], $worlds, $post['slug'] );
		}
		foreach ( $posts as $post ) {
			$this->assertNotSame( '', StarterContent::motif_for( is_array( $data ) ? $data : array(), $post['type'], $post['slug'] ), $post['slug'] );
		}
		foreach ( $worlds as $world ) {
			$this->assertNotSame( '', StarterContent::motif_for( is_array( $data ) ? $data : array(), 'bid_world', $world ), $world );
		}
		// Jede Welt aus bid-catalog hat ein Motiv, auch die intern vorbereiteten (Auto, Freizeit, Kaffee, Küche, Wohnen).
		$catalog = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/bid-catalog/data/worlds.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Testdatei.
		$this->assertGreaterThanOrEqual( 11, count( (array) ( is_array( $catalog ) ? $catalog['worlds'] : array() ) ) );
		foreach ( (array) ( is_array( $catalog ) ? $catalog['worlds'] : array() ) as $world ) {
			$this->assertNotSame( '', StarterContent::motif_for( is_array( $data ) ? $data : array(), 'bid_world', (string) $world['slug'] ), (string) $world['slug'] );
		}
		$categories = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/bid-catalog/data/categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Testdatei.
		foreach ( (array) ( is_array( $categories ) ? $categories['worlds'] : array() ) as $world ) {
			foreach ( (array) $world['categories'] as $name ) {
				$this->assertNotSame( '', StarterContent::motif_for( is_array( $data ) ? $data : array(), 'bid_category', (string) $name ), (string) $name );
			}
		}
		$this->assertGreaterThanOrEqual( 5, count( array_filter( $posts, static fn( array $post ): bool => 'mode' === $post['world'] ) ) );
		$text = implode( ' ', array_column( $posts, 'content' ) );
		$this->assertDoesNotMatchRegularExpression( '/\d\s*(€|EUR|Euro)|\[bid_|amazon\.|amzn\./i', $text );
		$this->assertDoesNotMatchRegularExpression( '/Testsieger|Bestseller|meistverkauft|Nr\. 1|beliebteste|unschlagbar|garantiert|Kaufberatung|Kaufempfehlung|wir empfehlen|unsere Empfehlung|jetzt kaufen/i', $text );
		$this->assertSame( array( 'post', 'bid_guide', 'bid_collection' ), array_values( array_unique( array_column( $posts, 'type' ) ) ) );
		foreach ( $posts as $post ) {
			$this->assertNotContains( StarterContent::fingerprint( $post['content'] ), $post['previous'], $post['slug'] );
		}
		$this->assertGreaterThanOrEqual( 3, count( array_filter( array_column( $posts, 'format' ), static fn( string $format ): bool => 'brauch-ich-wirklich-nicht' === $format ) ) );
	}

	/**
	 * Jede Startkategorie hat mindestens einen Startbeitrag, jeder Beitrag einen Kernsatz, Slugs sind eindeutig.
	 */
	public function test_every_category_has_post_with_kernsatz(): void {
		$root  = dirname( __DIR__, 3 );
		$posts = StarterContent::posts( StarterContent::load( $root . '/bid-core/data/starter-content.json' ) );
		$this->assertSame( count( $posts ), count( array_unique( array_column( $posts, 'slug' ) ) ) );
		$used = array_column( $posts, 'category' );
		$cats = json_decode( (string) file_get_contents( $root . '/bid-catalog/data/categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		foreach ( (array) ( is_array( $cats ) ? $cats['worlds'] : array() ) as $world ) {
			foreach ( (array) $world['categories'] as $name ) {
				$this->assertContains( $name, $used, (string) $name );
			}
		}
		$formats = json_decode( (string) file_get_contents( $root . '/bid-catalog/data/formats.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$known   = array_column( (array) ( is_array( $formats ) ? $formats['formats'] : array() ), 'slug' );
		foreach ( $posts as $post ) {
			$this->assertNotSame( '', $post['kernsatz'], $post['slug'] );
			$this->assertLessThanOrEqual( 120, mb_strlen( $post['kernsatz'] ), $post['slug'] );
			if ( '' !== $post['format'] ) {
				$this->assertContains( $post['format'], $known, $post['slug'] );
			}
			$short = $post['title'] . ' ' . $post['excerpt'] . ' ' . $post['kernsatz'];
			$this->assertDoesNotMatchRegularExpression( '/\d\s*(€|EUR|Euro)|Testsieger|Bestseller|meistverkauft|beliebteste|garantiert|getestet|im Test|Kaufempfehlung|wir empfehlen/i', $short, $post['slug'] );
		}
	}
	/**
	 * Kategorie-Motive werden auch gefunden, wenn WordPress „&“ als „&amp;“ speichert oder nur der Slug bekannt ist.
	 */
	public function test_category_motif_with_ampersand(): void {
		$data = array( 'category_motifs' => array( 'Taschen & Rucksäcke' => 'bags', 'Camping' => 'tent' ) );
		$this->assertSame( 'bags', StarterContent::motif_for( $data, 'bid_category', 'Taschen & Rucksäcke' ) );
		$this->assertSame( 'bags', StarterContent::motif_for( $data, 'bid_category', 'Taschen &amp; Rucksäcke' ) );
		$this->assertSame( 'bags', StarterContent::motif_for( $data, 'bid_category', 'taschen & rucksäcke' ) );
		$this->assertSame( 'tent', StarterContent::motif_for( $data, 'bid_category', 'camping' ) );
		$this->assertSame( '', StarterContent::motif_for( $data, 'bid_category', '' ) );
		$this->assertSame( '', StarterContent::motif_for( $data, 'bid_category', 'Socken' ) );
	}

	/**
	 * Jede Startkategorie und jede Welt aus bid-catalog hat ein Standardmotiv.
	 */
	public function test_every_catalog_target_has_motif(): void {
		$root    = dirname( __DIR__, 3 );
		$data    = json_decode( (string) file_get_contents( $root . '/bid-core/data/starter-content.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$cats    = json_decode( (string) file_get_contents( $root . '/bid-catalog/data/categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$worlds  = json_decode( (string) file_get_contents( $root . '/bid-catalog/data/worlds.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Testdaten.
		$missing = array();
		foreach ( (array) ( $cats['worlds'] ?? array() ) as $world ) {
			foreach ( (array) ( $world['categories'] ?? array() ) as $name ) {
				if ( '' === StarterContent::motif_for( $data, 'bid_category', htmlspecialchars( (string) $name ) ) ) {
					$missing[] = $name;
				}
			}
		}
		foreach ( (array) ( $worlds['worlds'] ?? $worlds ) as $world ) {
			if ( is_array( $world ) && '' === StarterContent::motif_for( $data, 'bid_world', (string) ( $world['slug'] ?? '' ) ) ) {
				$missing[] = $world['slug'] ?? '?';
			}
		}
		$this->assertSame( array(), $missing );
	}

	/**
	 * Tabellen aus „table:“: Kopf, Zeilen, fehlende Zellen aufgefüllt, Text escaped; ohne Zeilen nichts.
	 */
	public function test_table(): void {
		$html = StarterContent::blocks( array( "table:Was|A|B\nGewicht|leicht|<schwer>\nNur eine Zelle|x" ) );
		$this->assertStringContainsString( '<!-- wp:table -->', $html );
		$this->assertStringContainsString( '<thead><tr><th>Was</th><th>A</th><th>B</th></tr></thead>', $html );
		$this->assertStringContainsString( '<td>&lt;schwer&gt;</td>', $html );
		$this->assertStringContainsString( '<tr><td>Nur eine Zelle</td><td>x</td><td></td></tr>', $html );
		$this->assertSame( '', StarterContent::table( 'Nur|Kopf' ) );
		$this->assertSame( '', StarterContent::blocks( array( 'table:ohne Trenner' ) ) );
	}

	/**
	 * „Dies oder das?“-Startbeiträge: Format gesetzt, Tabelle und beide „Nimm …, wenn“-Abschnitte vorhanden.
	 */
	public function test_duel_posts(): void {
		$posts = array_values( array_filter( StarterContent::posts( StarterContent::load( dirname( __DIR__, 2 ) . '/data/starter-content.json' ) ), static fn( array $post ): bool => 'dies-oder-das' === $post['format'] ) );
		$this->assertGreaterThanOrEqual( 11, count( $posts ) );
		$this->assertCount( 11, array_unique( array_column( $posts, 'world' ) ) );
		foreach ( $posts as $post ) {
			$this->assertStringContainsString( '<!-- wp:table -->', $post['content'], $post['slug'] );
			$this->assertSame( 2, preg_match_all( '/<h2 class="wp-block-heading">Nimm /', $post['content'] ), $post['slug'] );
			$this->assertDoesNotMatchRegularExpression( '/Vergleichssieger|getestet|im Test|empfehl/i', $post['content'], $post['slug'] );
		}
	}

	/**
	 * Links per Slug und FAQ-Blöcke.
	 */
	public function test_links_and_faq(): void {
		$html = StarterContent::blocks( array( 'Siehe [[jeans-waschen|Jeans richtig waschen]] & mehr' ) );
		$this->assertStringContainsString( '<a href="#" data-bid-slug="jeans-waschen">Jeans richtig waschen</a>', $html );
		$this->assertSame( array( 'a', 'b-c' ), \BrauchIchDoch\Core\Content\Links::slugs( 'x [[a|A]] y [[b-c|B]] [[a|A2]]' ) );
		$this->assertSame( 'x A y', \BrauchIchDoch\Core\Content\Links::plain( 'x [[a|A]] y' ) );
		$faq = StarterContent::faq(
			array(
				array(
					'q' => 'Frage?',
					'a' => 'Antwort <b>',
				),
				array( 'q' => 'Ohne Antwort?' ),
				'kaputt',
			)
		);
		$this->assertCount( 1, $faq );
		$blocks = StarterContent::faq_blocks( $faq );
		$this->assertStringContainsString( '<!-- wp:details -->', $blocks );
		$this->assertStringContainsString( '<summary>Frage?</summary>', $blocks );
		$this->assertStringContainsString( 'Antwort &lt;b&gt;', $blocks );
		$this->assertStringContainsString( '<details class="wp-block-details"><summary>Frage?</summary><p>', StarterContent::faq_html( $faq ) );
		$this->assertSame( '', StarterContent::faq_blocks( array() ) );
	}

	/**
	 * Alle Startbeiträge aus Hauptdatei und Weltdateien: je Kategorie 30, höchstens drei Links, Ziele existieren.
	 */
	public function test_all_world_files(): void {
		$posts = StarterContent::posts( StarterContent::load( dirname( __DIR__, 2 ) . '/data/starter-content.json' ) );
		$this->assertGreaterThanOrEqual( 1080, count( $posts ) );
		$slugs = array_column( $posts, 'slug' );
		$this->assertSame( count( $slugs ), count( array_unique( $slugs ) ) );
		$count = array_count_values( array_column( $posts, 'category' ) );
		foreach ( $count as $category => $n ) {
			$this->assertGreaterThanOrEqual( 30, $n, (string) $category );
		}
		foreach ( $posts as $post ) {
			preg_match_all( '/data-bid-slug="([a-z0-9\-]+)"/', explode( 'Häufige Fragen</h2>', $post['content'] )[0], $m );
			$this->assertLessThanOrEqual( 3, count( $m[1] ), $post['slug'] );
			foreach ( array_merge( $m[1], $post['related'] ) as $target ) {
				$this->assertContains( $target, $slugs, $post['slug'] . ' → ' . $target );
			}
		}
	}

	/**
	 * SEO-Titel aus den Daten: optional, höchstens 60 Zeichen, nie mit Formatnamen vorn.
	 */
	public function test_seo_titles(): void {
		$posts = StarterContent::posts(
			array(
				'posts' => array(
					array(
						'slug'      => 'a',
						'title'     => 'A',
						'seo_title' => '  Titel für Google  ',
					),
					array(
						'slug'  => 'b',
						'title' => 'B',
					),
				),
			)
		);
		$this->assertSame( 'Titel für Google', $posts[0]['seo_title'] );
		$this->assertSame( '', $posts[1]['seo_title'] );
		$all  = StarterContent::posts( StarterContent::load( dirname( __DIR__, 2 ) . '/data/starter-content.json' ) );
		$with = array_filter( $all, static fn( array $post ): bool => '' !== $post['seo_title'] );
		$this->assertGreaterThanOrEqual( 10, count( $with ) );
		foreach ( $with as $post ) {
			$this->assertLessThanOrEqual( 60, mb_strlen( $post['seo_title'] ), $post['slug'] );
			$this->assertDoesNotMatchRegularExpression( '/^(Brauch ich|Kleines Geld|Ein Problem)/', $post['seo_title'], $post['slug'] );
		}
	}
}
