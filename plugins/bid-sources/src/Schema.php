<?php
/**
 * Getrennte Tabellen je Quelle (ADR-0003).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources;

/**
 * Amazon- und Partnerprodukte liegen nie in derselben Tabelle.
 */
final class Schema {

	public const VERSION = '5';

	public const AMAZON = 'bid_amazon_items';
	public const FEED   = 'bid_feed_items';

	/**
	 * CREATE-Anweisungen für dbDelta.
	 *
	 * Amazon: nur ASIN dauerhaft, Inhalte mit Ablaufzeit (höchstens 24 h), keine Preise, keine Bilder als Datei.
	 * `kind` ist ein eigenes Wort aus der Produktarten-Liste (z. B. „Skibrille“), nie ein Amazon-Text; es bleibt für Ersatzkacheln.
	 * Feeds: je Partner, Preis optional und nur genutzt, wenn der Partner Preise freigeschaltet hat.
	 *
	 * @param string $prefix  Tabellenpräfix.
	 * @param string $collate Zeichensatz.
	 * @return array<string, string>
	 */
	public static function create_statements( string $prefix, string $collate ): array {
		$amazon = $prefix . self::AMAZON;
		$feed   = $prefix . self::FEED;
		return array(
			self::AMAZON => "CREATE TABLE {$amazon} (
  asin varchar(16) NOT NULL,
  title text NULL,
  brand varchar(191) NULL,
  features longtext NULL,
  image_url varchar(500) NULL,
  detail_url varchar(500) NULL,
  sales_rank int unsigned NULL,
  available tinyint(1) NOT NULL DEFAULT 0,
  parent_asin varchar(16) NULL,
  specs longtext NULL,
  fetched_at datetime NULL,
  content_expires_at datetime NULL,
  offer_expires_at datetime NULL,
  kind varchar(60) NULL,
  PRIMARY KEY  (asin),
  KEY content_expires_at (content_expires_at)
) {$collate};",
			self::FEED   => "CREATE TABLE {$feed} (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  partner varchar(64) NOT NULL,
  product_id varchar(191) NOT NULL,
  ean varchar(20) NULL,
  title text NULL,
  brand varchar(191) NULL,
  category varchar(191) NULL,
  world varchar(64) NULL,
  image_url varchar(500) NULL,
  tracking_url text NULL,
  price_cents int unsigned NULL,
  shipping_cents int unsigned NULL,
  currency char(3) NULL,
  in_stock tinyint(1) NOT NULL DEFAULT 0,
  run_id varchar(32) NULL,
  imported_at datetime NULL,
  expires_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY partner_product (partner, product_id),
  KEY partner_run (partner, run_id),
  KEY world (world),
  KEY ean (ean),
  KEY expires_at (expires_at)
) {$collate};",
		);
	}
}
