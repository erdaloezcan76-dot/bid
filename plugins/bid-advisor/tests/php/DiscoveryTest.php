<?php
/**
 * Tests für die Entdeckungsbereiche.
 *
 * @package BrauchIchDoch\Advisor\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Advisor\Discovery\AdminPage;
use BrauchIchDoch\Advisor\Discovery\Areas;
use BrauchIchDoch\Advisor\Discovery\Query;
use BrauchIchDoch\Advisor\Discovery\Render;
use PHPUnit\Framework\TestCase;

/**
 * Bereiche als Daten, nur mit belegten Treffern sichtbar, Karten für die lokale Sortierung.
 */
final class DiscoveryTest extends TestCase {

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( $t ): string => trim( strip_tags( (string) $t ) ) );
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( static fn( $t ): string => htmlspecialchars( (string) $t, ENT_QUOTES ) );
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Treffer für Tests.
	 *
	 * @param int $count Anzahl.
	 * @return list<array<string, mixed>>
	 */
	private function items( int $count ): array {
		$items = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$items[] = array(
				'id'      => $i,
				'title'   => 'Artikel ' . $i,
				'url'     => 'https://brauchichdoch.de/artikel-' . $i . '/',
				'excerpt' => 'Kurz',
				'world'   => 1 === $i % 2 ? 'mode' : 'gadgets',
				'format'  => 'Gönn ich mir',
			);
		}
		return $items;
	}

	/**
	 * Alle elf freigegebenen Bereiche sind gültig und eindeutig; die beiden Markenformate stehen vorn.
	 */
	public function test_defaults(): void {
		$areas = Areas::all( Areas::defaults() );
		$this->assertSame(
			array( 'brauch-ich-doch', 'brauch-ich-nicht', 'neu', 'fundstuecke', 'alltagshelfer', 'saison', 'goenn-ich-mir', 'beliebt', 'haeufig-geklickt', 'markenwelten', 'kollektionen' ),
			array_column( $areas, 'slug' )
		);
		foreach ( $areas as $area ) {
			$this->assertTrue( $area['active'] );
			$this->assertGreaterThanOrEqual( 1, $area['min'] );
			$this->assertSame( Areas::SHOW, $area['show'] );
		}
		$by_slug = array_column( $areas, null, 'slug' );
		$this->assertCount( 4, $by_slug['saison']['seasons'] );
		$this->assertSame( array( 'brauch-ich-wirklich-nicht' ), $by_slug['brauch-ich-nicht']['formats'] );
	}

	/**
	 * Unbekannte Kriterien fallen weg, Werte werden begrenzt, doppelte Schlüssel ignoriert.
	 */
	public function test_sanitize(): void {
		$this->assertNull( Areas::sanitize( array( 'slug' => 'x', 'criterion' => 'zufall' ) ) );
		$this->assertNull( Areas::sanitize( array( 'slug' => '', 'criterion' => 'latest' ) ) );
		$area = Areas::sanitize( array( 'slug' => 'Neu Heute!', 'label' => '<b>Neu</b>', 'criterion' => 'latest', 'min' => 99, 'days' => 0, 'active' => '' ) );
		$this->assertNotNull( $area );
		$this->assertSame( 'neuheute', $area['slug'] );
		$this->assertSame( 'Neu', $area['label'] );
		$this->assertSame( Areas::MAX_ITEMS, $area['min'] );
		$this->assertSame( 1, $area['days'] );
		$this->assertFalse( $area['active'] );
		$this->assertCount( 1, Areas::all( array( array( 'slug' => 'a', 'criterion' => 'latest' ), array( 'slug' => 'a', 'criterion' => 'formats' ) ) ) );
	}

	/**
	 * Kriterium Inhaltstypen: Schlüssel bereinigt, doppelte entfernt; Kollektionen nutzen es ab Start.
	 */
	public function test_types_criterion(): void {
		$area = Areas::sanitize( array( 'slug' => 'k', 'criterion' => 'types', 'types' => array( 'BID_Collection', 'bid_collection', '', 'bid guide' ) ) );
		$this->assertNotNull( $area );
		$this->assertSame( array( 'bid_collection', 'bidguide' ), $area['types'] );
		$by_slug = array_column( Areas::all( Areas::defaults() ), null, 'slug' );
		$this->assertSame( 'types', $by_slug['kollektionen']['criterion'] );
		$this->assertSame( array( 'bid_collection' ), $by_slug['kollektionen']['types'] );
	}

	/**
	 * Gespeicherte Listen bekommen neue Bereiche vorn dazu, einmal je Stand; vorhandene bleiben unverändert.
	 */
	public function test_upgrade_adds_new_areas_once(): void {
		$stored = array( array( 'slug' => 'neu', 'label' => 'Neu', 'criterion' => 'latest' ) );
		$up     = Areas::upgrade( $stored, 1 );
		$this->assertSame( array( 'brauch-ich-doch', 'brauch-ich-nicht', 'neu' ), array_column( $up, 'slug' ) );
		$this->assertSame( $stored, Areas::upgrade( $stored, Areas::REV ) );
		$this->assertSame( $up, Areas::upgrade( $up, 1 ) );
	}

	/**
	 * „Zeigen“ wird begrenzt und schneidet die Karten eines Bereichs ab.
	 */
	public function test_show_limits_cards(): void {
		$area = Areas::sanitize( array( 'slug' => 'x', 'criterion' => 'latest', 'show' => 99 ) );
		$this->assertSame( Areas::MAX_ITEMS, $area['show'] ?? 0 );
		$areas = Areas::all( array( array( 'slug' => 'neu', 'label' => 'Neu', 'criterion' => 'latest', 'min' => 1, 'show' => 2 ) ) );
		$html  = Render::all( $areas, fn( array $area ): array => array( 'label' => 'Neu', 'items' => $this->items( 5 ) ) );
		$this->assertSame( 2, substr_count( $html, '<li ' ) );
	}

	/**
	 * Saison nach Monat.
	 */
	public function test_season(): void {
		$seasons = array_column( Areas::all( Areas::defaults() ), null, 'slug' )['saison']['seasons'];
		$this->assertSame( 'saison-winter', Areas::season( $seasons, 1795939200 + 3 * 86400 )['tag'] ?? '' ); // 2. Dezember 2026.
		$this->assertSame( 'saison-herbst', Areas::season( $seasons, 1795939200 )['tag'] ?? '' ); // 29. November 2026.
		$this->assertSame( 'saison-sommer', Areas::season( $seasons, 1783000000 )['tag'] ?? '' ); // Juli 2026.
		$this->assertNull( Areas::season( array(), 1795939200 ) );
	}

	/**
	 * Bereiche unter der Mindestzahl oder ausgeschaltet erscheinen nicht.
	 */
	public function test_render_hides_unbacked_areas(): void {
		$areas   = Areas::all(
			array(
				array( 'slug' => 'beliebt', 'label' => 'Beliebt', 'criterion' => 'clicks', 'min' => 4 ),
				array( 'slug' => 'aus', 'label' => 'Aus', 'criterion' => 'latest', 'active' => false ),
				array( 'slug' => 'neu', 'label' => 'Neu bei uns', 'criterion' => 'latest', 'min' => 3 ),
			)
		);
		$counts  = array( 'beliebt' => 3, 'aus' => 5, 'neu' => 3 );
		$resolve = fn( array $area ): array => array( 'label' => $area['label'], 'items' => $this->items( $counts[ $area['slug'] ] ) );
		$html    = Render::all( $areas, $resolve );
		$this->assertStringNotContainsString( 'Beliebt', $html );
		$this->assertStringNotContainsString( 'data-bid-area="aus"', $html );
		$this->assertStringContainsString( 'data-bid-area="neu"', $html );
		$this->assertSame( '', Render::all( $areas, static fn(): array => array( 'label' => 'x', 'items' => array() ) ) );
	}

	/**
	 * Karten tragen die Welt für die lokale Sortierung und werden escaped.
	 */
	public function test_card(): void {
		$html = Render::area( 'neu', 'Neu & frisch', array( array( 'title' => 'Jacke <script>', 'url' => 'https://brauchichdoch.de/jacke/', 'world' => 'mode', 'format' => '', 'excerpt' => '' ) ) );
		$this->assertStringContainsString( 'data-bid-world-list', $html );
		$this->assertStringContainsString( '<li class="bid-card" data-bid-world="mode">', $html );
		$this->assertStringContainsString( 'Jacke &lt;script&gt;', $html );
		$this->assertStringContainsString( 'Neu &amp; frisch', $html );
		$this->assertStringNotContainsString( 'bid-card__format', $html );
		$this->assertStringContainsString( 'bid-card__media--empty', $html );
	}

	/**
	 * Sortierung nach Beliebtheit über den Filter von bid-affiliate; ohne Filter bleibt die Reihenfolge.
	 */
	public function test_by_popularity(): void {
		$items = array(
			array( 'id' => 1, 'title' => 'A' ),
			array( 'id' => 0, 'title' => 'Fremd' ),
			array( 'id' => 2, 'title' => 'B' ),
			array( 'id' => 3, 'title' => 'C' ),
		);
		$this->assertSame( $items, Render::by_popularity( $items ) );
		Monkey\Filters\expectApplied( 'bid_popularity_order' )
			->once()
			->with( array( 'p1', 'p2', 'p3' ), 'discover' )
			->andReturn( array( 'p3', 'p1' ) );
		$this->assertSame( array( 'C', 'A', 'B', 'Fremd' ), array_column( Render::by_popularity( $items ), 'title' ) );
	}

	/**
	 * Karten mit Inhalts-ID tragen den Schlüssel für die eigene Statistik, Bereiche ihren Namen.
	 */
	public function test_tracking_attributes(): void {
		$html = Render::area( 'fundstuecke', 'Fundstücke', array( array( 'id' => 12, 'title' => 'Jacke', 'url' => '/jacke/', 'world' => 'mode' ) ) );
		$this->assertStringContainsString( 'data-bid-box="discover-fundstuecke"', $html );
		$this->assertStringContainsString( 'data-bid-item="p12"', $html );
	}

	/**
	 * Fremde Karten (z. B. Produktkarten) lassen sich je Bereich einstreuen; Nicht-Text fällt weg.
	 */
	public function test_area_cards_filter(): void {
		Monkey\Filters\expectApplied( 'bid_advisor_area_cards' )
			->once()
			->andReturnUsing( static fn( array $cards, string $slug ): array => array( $cards[0], '<li class="bid-card bid-card--product">' . $slug . '</li>', 42 ) );
		$html = Render::area( 'saison', 'Jetzt im Winter', array( array( 'title' => 'Jacke', 'url' => '/jacke/', 'world' => 'mode' ) ) );
		$this->assertStringContainsString( '<li class="bid-card bid-card--product">saison</li></ul>', $html );
		$this->assertStringNotContainsString( '42', $html );
	}

	/**
	 * Einträge von Plugins: ohne Titel oder mit fremdem Schema fallen weg.
	 */
	public function test_clean_items(): void {
		$items = Query::clean_items(
			array(
				array( 'title' => 'Marke A', 'url' => '/marke/a/' ),
				array( 'title' => '', 'url' => '/leer/' ),
				array( 'title' => 'Böse', 'url' => 'javascript:alert(1)' ),
				'kein array',
			)
		);
		$this->assertCount( 1, $items );
		$this->assertSame( 'Marke A', $items[0]['title'] );
	}

	/**
	 * Saisons als Text hin und zurück.
	 */
	public function test_seasons_text(): void {
		$text    = "saison-winter | Jetzt im Winter | 12,1,2\nkaputt\nsaison-sommer|Sommer|6,7";
		$seasons = AdminPage::text_to_seasons( $text );
		$this->assertCount( 2, $seasons );
		$area = Areas::sanitize( array( 'slug' => 's', 'criterion' => 'season', 'seasons' => $seasons ) );
		$this->assertNotNull( $area );
		$this->assertSame( array( 12, 1, 2 ), $area['seasons'][0]['months'] );
		$this->assertSame( "saison-winter | Jetzt im Winter | 12,1,2\nsaison-sommer | Sommer | 6,7", AdminPage::seasons_to_text( $area['seasons'] ) );
	}
}
