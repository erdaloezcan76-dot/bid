<?php
/**
 * Tests für getrennte Tabellen und Anfrage-Budget.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

use BrauchIchDoch\Sources\Budget;
use BrauchIchDoch\Sources\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Prüft ADR-0003 ohne Datenbank.
 */
final class SourcesTest extends TestCase {

	/**
	 * Zwei getrennte Tabellen; die Amazon-Tabelle kennt keine Preise.
	 */
	public function test_amazon_and_feeds_are_separate_and_amazon_has_no_price(): void {
		$sql = Schema::create_statements( 'wp_', '' );
		$this->assertCount( 2, $sql );
		$this->assertStringContainsString( 'wp_bid_amazon_items', $sql[ Schema::AMAZON ] );
		$this->assertStringContainsString( 'wp_bid_feed_items', $sql[ Schema::FEED ] );
		$this->assertDoesNotMatchRegularExpression( '/price|amount|saving/i', $sql[ Schema::AMAZON ] );
		$this->assertStringContainsString( 'content_expires_at', $sql[ Schema::AMAZON ] );
	}

	/**
	 * 60 % von 8.640 Anfragen, geteilt durch die Zahl der Websites.
	 */
	public function test_budget_keeps_reserve(): void {
		$budget = new Budget();
		$this->assertSame( 5184, $budget->refresh_requests_per_day() );
		$this->assertSame( 2160, $budget->max_products( 1 ) );
		$this->assertSame( 2592, ( new Budget( 8640, 0.6, 2 ) )->refresh_requests_per_day() );
	}

	/**
	 * Der Anteil ist auf 90 % gedeckelt, damit immer Reserve bleibt.
	 */
	public function test_budget_share_is_capped(): void {
		$this->assertSame( 7776, ( new Budget( 8640, 1.5 ) )->refresh_requests_per_day() );
		$this->assertSame( 0, ( new Budget( 8640, -1 ) )->refresh_requests_per_day() );
	}
}
