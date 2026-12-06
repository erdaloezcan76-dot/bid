<?php
/**
 * Eigene Besucherstatistik ohne Personenbezug (ADR-0014): reine Logik ohne Datenbank.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Stats;

/**
 * Einstellungen, Herkunft, Geräteklasse und Prüfung der gemeldeten Werte.
 *
 * Gespeichert werden nur Tagessummen: Seite, Herkunftsart, Geräteklasse, Anzahl; dazu getrennt
 * Tagessummen je Merkmal (Suchmaschine, verweisende Domain, Kampagne, Bildschirmklasse) und je
 * Bereich und Eintrag (gesehen, geklickt). Keine IP-Adresse, keine Uhrzeit, kein Cookie, keine Kennung.
 */
final class Stats {

	public const OPTION       = 'bid_stats';
	public const OPTION_DB    = 'bid_stats_db_version';
	public const DB_VERSION   = '1';
	public const TABLE_PAGES  = 'bid_stats_pages';
	public const TABLE_DIMS   = 'bid_stats_dims';
	public const TABLE_ITEMS  = 'bid_stats_items';
	public const RETAIN_DAYS  = 400;
	public const ROUTE        = '/stats';
	public const SCRIPT       = 'bid-stats';
	public const PURGE_HOOK   = 'bid_stats_purge';
	public const MAX_EVENTS   = 80;
	public const MAX_BODY     = 8192;
	public const ROWS_PER_DAY = 20000;
	public const OPEN_VALUES  = 300;

	/**
	 * Herkunftsarten in der Reihenfolge der Auswertung.
	 */
	public const SOURCES = array( 'direct', 'search', 'ai', 'social', 'referral', 'campaign', 'internal' );

	/**
	 * Geräteklassen nach Fensterbreite.
	 */
	public const DEVICES = array( 'mobile', 'tablet', 'desktop' );

	/**
	 * Bildschirmklassen nach Bildschirmbreite.
	 */
	public const SCREENS = array( 'xs', 's', 'm', 'l', 'xl' );

	/**
	 * Merkmale der Merkmalstabelle.
	 */
	public const DIMS = array( 'engine', 'ai', 'social', 'referrer', 'campaign', 'campaign_source', 'screen' );

	/**
	 * Seitenarten (Präfix der Bereichsschlüssel).
	 */
	public const PAGE_TYPES = array( 'front', 'post', 'world', 'term', 'archive', 'search', 'other' );

	/**
	 * Suchmaschinen: Teil des Hostnamens => Name.
	 */
	private const ENGINES = array(
		'google.'          => 'Google',
		'bing.'            => 'Bing',
		'duckduckgo.'      => 'DuckDuckGo',
		'ecosia.'          => 'Ecosia',
		'search.yahoo.'    => 'Yahoo',
		'yahoo.'           => 'Yahoo',
		'qwant.'           => 'Qwant',
		'startpage.'       => 'Startpage',
		'search.brave.'    => 'Brave Search',
		'yandex.'          => 'Yandex',
		'baidu.'           => 'Baidu',
		'web.de'           => 'WEB.DE',
		'gmx.'             => 'GMX',
		't-online.de'      => 't-online',
		'metager.'         => 'MetaGer',
		'search.aol.'      => 'AOL',
		'kagi.com'         => 'Kagi',
		'mojeek.'          => 'Mojeek',
		'swisscows.'       => 'Swisscows',
		'presearch.'       => 'Presearch',
		'search.seznam.'   => 'Seznam',
		'sogou.'           => 'Sogou',
		'naver.'           => 'Naver',
		'you.com'          => 'You.com',
		'search.lycos.'    => 'Lycos',
		'search.ask.'      => 'Ask',
		'ask.com'          => 'Ask',
		'search.norton.'   => 'Norton',
		'search.avast.'    => 'Avast',
		'searchencrypt.'   => 'Search Encrypt',
		'suche.t-online.'  => 't-online',
		'suche.web.de'     => 'WEB.DE',
		'suche.gmx.'       => 'GMX',
		'search.mail.com'  => 'mail.com',
		'search.becovi.'   => 'Becovi',
		'oscobo.'          => 'Oscobo',
		'fireball.'        => 'Fireball',
		'marginalia.'      => 'Marginalia',
	);

	/**
	 * KI-Assistenten: Teil des Hostnamens => Name.
	 */
	private const AI = array(
		'chatgpt.com'         => 'ChatGPT',
		'chat.openai.com'     => 'ChatGPT',
		'perplexity.ai'       => 'Perplexity',
		'copilot.microsoft.'  => 'Copilot',
		'gemini.google.'      => 'Gemini',
		'claude.ai'           => 'Claude',
		'chat.mistral.ai'     => 'Le Chat',
		'poe.com'             => 'Poe',
		'meta.ai'             => 'Meta AI',
		'deepseek.com'        => 'DeepSeek',
		'grok.com'            => 'Grok',
	);

	/**
	 * Soziale Netzwerke und Messenger: Teil des Hostnamens => Name.
	 */
	private const SOCIAL = array(
		'facebook.'      => 'Facebook',
		'fb.me'          => 'Facebook',
		'instagram.'     => 'Instagram',
		'pinterest.'     => 'Pinterest',
		'pin.it'         => 'Pinterest',
		't.co'           => 'X',
		'x.com'          => 'X',
		'twitter.'       => 'X',
		'linkedin.'      => 'LinkedIn',
		'lnkd.in'        => 'LinkedIn',
		'reddit.'        => 'Reddit',
		'youtube.'       => 'YouTube',
		'youtu.be'       => 'YouTube',
		'tiktok.'        => 'TikTok',
		'whatsapp.'      => 'WhatsApp',
		'telegram.'      => 'Telegram',
		't.me'           => 'Telegram',
		'threads.'       => 'Threads',
		'bsky.'          => 'Bluesky',
		'mastodon.'      => 'Mastodon',
		'xing.'          => 'XING',
		'snapchat.'      => 'Snapchat',
		'flipboard.'     => 'Flipboard',
		'news.google.'   => 'Google News',
	);

	/**
	 * Startwerte.
	 *
	 * @return array{enabled: bool, view_cap: int, sort: bool, contexts: list<string>, half_life: int, window: int, prior: int, min_item: int, min_total: int, explore_every: int}
	 */
	public static function defaults(): array {
		return array(
			'enabled'       => true,
			'view_cap'      => 50000,
			'sort'          => true,
			'contexts'      => array_keys( self::contexts() ),
			'half_life'     => 7,
			'window'        => 60,
			'prior'         => 30,
			'min_item'      => 30,
			'min_total'     => 300,
			'explore_every' => 4,
		);
	}

	/**
	 * Stellen, an denen die Sortierung nach Beliebtheit greifen kann.
	 *
	 * @return array<string, string>
	 */
	public static function contexts(): array {
		return array(
			'hero'     => __( 'Startseite: Aufmacher (aus den 12 neuesten Inhalten)', 'bid-affiliate' ),
			'worlds'   => __( 'Startseite: Reihenfolge der Produktwelten', 'bid-affiliate' ),
			'discover' => __( 'Entdecken: Beiträge in den Bereichen (nicht „Neu“ und nicht „Häufig geklickt“)', 'bid-affiliate' ),
			'products' => __( 'Produktkarten auf Startseite und in Entdecken', 'bid-affiliate' ),
			'shelves'  => __( 'Produktregale ohne Rangnummern (Top-Listen nach Amazon-Rang bleiben unverändert)', 'bid-affiliate' ),
		);
	}

	/**
	 * Einstellungen bereinigen.
	 *
	 * @param array<mixed> $raw Eingabe.
	 * @return array{enabled: bool, view_cap: int, sort: bool, contexts: list<string>, half_life: int, window: int, prior: int, min_item: int, min_total: int, explore_every: int}
	 */
	public static function settings( array $raw ): array {
		$d        = self::defaults();
		$contexts = array_key_exists( 'contexts', $raw ) && is_array( $raw['contexts'] )
			? array_values( array_intersect( array_keys( self::contexts() ), array_map( 'strval', $raw['contexts'] ) ) )
			: $d['contexts'];
		$int      = static fn( string $key, int $min, int $max ): int => max( $min, min( $max, (int) ( $raw[ $key ] ?? $d[ $key ] ) ) );
		return array(
			'enabled'       => array_key_exists( 'enabled', $raw ) ? ! empty( $raw['enabled'] ) : $d['enabled'],
			'view_cap'      => $int( 'view_cap', 1, 10000000 ),
			'sort'          => array_key_exists( 'sort', $raw ) ? ! empty( $raw['sort'] ) : $d['sort'],
			'contexts'      => $contexts,
			'half_life'     => $int( 'half_life', 1, 90 ),
			'window'        => $int( 'window', 7, self::RETAIN_DAYS ),
			'prior'         => $int( 'prior', 1, 10000 ),
			'min_item'      => $int( 'min_item', 1, 100000 ),
			'min_total'     => $int( 'min_total', 0, 1000000 ),
			'explore_every' => $int( 'explore_every', 0, 20 ),
		);
	}

	/**
	 * Hostname bereinigen: klein, ohne www., nur erlaubte Zeichen. Leer bei Unsinn.
	 *
	 * @param string $host Rohwert (nur Hostname, nie die volle Adresse).
	 */
	public static function host( string $host ): string {
		$host = strtolower( trim( $host ) );
		$host = (string) preg_replace( '/^www\./', '', $host );
		if ( strlen( $host ) > 80 || 1 !== preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host ) ) {
			return '';
		}
		return $host;
	}

	/**
	 * Kampagnenwert bereinigen (utm_*): klein, kurz, nur einfache Zeichen.
	 *
	 * @param string $value Rohwert.
	 */
	public static function token( string $value ): string {
		$value = strtolower( trim( $value ) );
		$value = (string) preg_replace( '/[^a-z0-9._\-]/', '-', $value );
		$value = trim( (string) preg_replace( '/-+/', '-', $value ), '-' );
		return substr( $value, 0, 40 );
	}

	/**
	 * Name aus einer Liste „Teil des Hostnamens => Name“.
	 *
	 * @param string                $host Hostname.
	 * @param array<string, string> $list Liste.
	 */
	private static function match( string $host, array $list ): string {
		foreach ( $list as $part => $name ) {
			$part = (string) $part;
			$hit  = str_ends_with( $part, '.' )
				? str_starts_with( $host, $part ) || str_contains( $host, '.' . $part )
				: $host === $part || str_ends_with( $host, '.' . $part );
			if ( $hit ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Herkunft eines Aufrufs bestimmen.
	 *
	 * @param string $ref_host  Hostname der vorherigen Seite (vom Browser gekürzt) oder leer.
	 * @param string $site_host Eigener Hostname.
	 * @param string $utm_source  utm_source oder leer.
	 * @param string $utm_medium  utm_medium oder leer.
	 * @param string $utm_campaign utm_campaign oder leer.
	 * @return array{source: string, dims: array<string, string>}
	 */
	public static function classify( string $ref_host, string $site_host, string $utm_source = '', string $utm_medium = '', string $utm_campaign = '' ): array {
		$ref      = self::host( $ref_host );
		$site     = self::host( $site_host );
		$source   = self::token( $utm_source );
		$campaign = self::token( $utm_campaign );
		$medium   = self::token( $utm_medium );
		if ( '' !== $source || '' !== $campaign ) {
			$dims = array( 'campaign_source' => '' !== $source ? $source : '-' );
			if ( '' !== $campaign ) {
				$dims['campaign'] = $campaign . ( '' !== $medium ? ' (' . $medium . ')' : '' );
			}
			return array(
				'source' => 'campaign',
				'dims'   => $dims,
			);
		}
		if ( '' === $ref ) {
			return array(
				'source' => 'direct',
				'dims'   => array(),
			);
		}
		if ( '' !== $site && ( $ref === $site || str_ends_with( $ref, '.' . $site ) ) ) {
			return array(
				'source' => 'internal',
				'dims'   => array(),
			);
		}
		foreach ( array(
			'ai'     => self::AI,
			'social' => self::SOCIAL,
			'search' => self::ENGINES,
		) as $kind => $list ) {
			$name = self::match( $ref, $list );
			if ( '' !== $name ) {
				return array(
					'source' => $kind,
					'dims'   => array( 'search' === $kind ? 'engine' : $kind => $name ),
				);
			}
		}
		return array(
			'source' => 'referral',
			'dims'   => array( 'referrer' => $ref ),
		);
	}

	/**
	 * Geräteklasse aus der Fensterbreite (CSS-Pixel).
	 *
	 * @param int $width Breite.
	 */
	public static function device( int $width ): string {
		if ( $width <= 0 ) {
			return 'desktop';
		}
		if ( $width < 600 ) {
			return 'mobile';
		}
		return $width < 1024 ? 'tablet' : 'desktop';
	}

	/**
	 * Bildschirmklasse aus der Bildschirmbreite (CSS-Pixel).
	 *
	 * @param int $width Breite.
	 */
	public static function screen( int $width ): string {
		if ( $width <= 0 ) {
			return '';
		}
		if ( $width < 400 ) {
			return 'xs';
		}
		if ( $width < 600 ) {
			return 's';
		}
		if ( $width < 1024 ) {
			return 'm';
		}
		return $width < 1440 ? 'l' : 'xl';
	}

	/**
	 * Seitenschlüssel prüfen: front, search, other, p123 (Inhalt), t45 (Begriff), a-bid_guide (Archiv).
	 *
	 * @param string $page Rohwert.
	 */
	public static function page_key( string $page ): string {
		return 1 === preg_match( '/^(front|search|other|404|p[1-9][0-9]{0,18}|t[1-9][0-9]{0,18}|a-[a-z0-9_]{1,20})$/', $page ) ? $page : '';
	}

	/**
	 * Bereichsschlüssel prüfen: Seitenart/Bereich, z. B. front/latest oder term/shelf-main.
	 *
	 * @param string $box Rohwert.
	 */
	public static function box_key( string $box ): string {
		if ( 1 !== preg_match( '#^([a-z]{3,8})/([a-z0-9][a-z0-9-]{0,47})$#', $box, $m ) ) {
			return '';
		}
		return in_array( $m[1], self::PAGE_TYPES, true ) ? $box : '';
	}

	/**
	 * Eintragsschlüssel prüfen: p123 (Inhalt), a + ASIN (Amazon-Produkt) oder leer (ganzer Bereich).
	 *
	 * @param string $item Rohwert.
	 * @return string|null Schlüssel, '' für den Bereich, null bei Unsinn.
	 */
	public static function item_key( string $item ): ?string {
		if ( '' === $item ) {
			return '';
		}
		return 1 === preg_match( '/^(p[1-9][0-9]{0,18}|a[A-Z0-9]{10})$/', $item ) ? $item : null;
	}

	/**
	 * Gemeldete Ereignisse zusammenfassen: je Bereich und Eintrag gesehen und geklickt.
	 *
	 * Ein Klick auf einen Eintrag zählt auch für den Bereich. Höchstens MAX_EVENTS Ereignisse.
	 *
	 * @param array<mixed> $events Rohdaten: Listen mit b (Bereich), i (Eintrag), c (1 = Klick, sonst gesehen).
	 * @return array<string, array{box: string, item: string, seen: int, clicks: int}>
	 */
	public static function aggregate( array $events ): array {
		$out = array();
		foreach ( array_slice( array_values( $events ), 0, self::MAX_EVENTS ) as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$box  = self::box_key( (string) ( $event['b'] ?? '' ) );
			$item = self::item_key( (string) ( $event['i'] ?? '' ) );
			if ( '' === $box || null === $item ) {
				continue;
			}
			$click = 1 === (int) ( $event['c'] ?? 0 );
			$keys  = $click && '' !== $item ? array( $item, '' ) : array( $item );
			foreach ( $keys as $key ) {
				$id = $box . '|' . $key;
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = array(
						'box'    => $box,
						'item'   => $key,
						'seen'   => 0,
						'clicks' => 0,
					);
				}
				if ( $click ) {
					$out[ $id ]['clicks'] = 1; // Ein Klick je Meldung und Eintrag; mehr wäre Spielerei mit der Maus.
				} else {
					$out[ $id ]['seen'] = 1; // Gesehen zählt einmal je Seitenaufruf.
				}
			}
		}
		return $out;
	}

	/**
	 * Inhalts-IDs aus Eintragsschlüsseln (p123 => 123).
	 *
	 * @param string[] $items Schlüssel.
	 * @return int[]
	 */
	public static function post_ids( array $items ): array {
		$ids = array();
		foreach ( $items as $item ) {
			if ( str_starts_with( $item, 'p' ) ) {
				$ids[] = (int) substr( $item, 1 );
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Bezeichnung einer Herkunftsart.
	 *
	 * @param string $source Art.
	 */
	public static function source_label( string $source ): string {
		$labels = array(
			'direct'   => __( 'Direkt / ohne Angabe', 'bid-affiliate' ),
			'search'   => __( 'Suchmaschinen', 'bid-affiliate' ),
			'ai'       => __( 'KI-Assistenten', 'bid-affiliate' ),
			'social'   => __( 'Soziale Netzwerke und Messenger', 'bid-affiliate' ),
			'referral' => __( 'Andere Websites', 'bid-affiliate' ),
			'campaign' => __( 'Kampagnen (utm-Parameter)', 'bid-affiliate' ),
			'internal' => __( 'Innerhalb der Seite', 'bid-affiliate' ),
		);
		return $labels[ $source ] ?? $source;
	}

	/**
	 * Bezeichnung einer Geräte- oder Bildschirmklasse.
	 *
	 * @param string $value Klasse.
	 */
	public static function class_label( string $value ): string {
		$labels = array(
			'mobile'  => __( 'Handy (Fenster unter 600 px)', 'bid-affiliate' ),
			'tablet'  => __( 'Tablet (600–1023 px)', 'bid-affiliate' ),
			'desktop' => __( 'Computer (ab 1024 px)', 'bid-affiliate' ),
			'xs'      => __( 'unter 400 px', 'bid-affiliate' ),
			's'       => __( '400–599 px', 'bid-affiliate' ),
			'm'       => __( '600–1023 px', 'bid-affiliate' ),
			'l'       => __( '1024–1439 px', 'bid-affiliate' ),
			'xl'      => __( 'ab 1440 px', 'bid-affiliate' ),
		);
		return $labels[ $value ] ?? $value;
	}

	/**
	 * CREATE-Anweisungen für dbDelta.
	 *
	 * @param string $prefix  Tabellenpräfix.
	 * @param string $collate Zeichensatz.
	 * @return string[]
	 */
	public static function create_statements( string $prefix, string $collate ): array {
		$pages = $prefix . self::TABLE_PAGES;
		$dims  = $prefix . self::TABLE_DIMS;
		$items = $prefix . self::TABLE_ITEMS;
		return array(
			"CREATE TABLE {$pages} (
  day date NOT NULL,
  page varchar(40) NOT NULL,
  source varchar(16) NOT NULL,
  device varchar(8) NOT NULL,
  views int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day, page, source, device),
  KEY page_day (page, day)
) {$collate};",
			"CREATE TABLE {$dims} (
  day date NOT NULL,
  dim varchar(16) NOT NULL,
  value varchar(100) NOT NULL,
  hits int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day, dim, value)
) {$collate};",
			"CREATE TABLE {$items} (
  day date NOT NULL,
  box varchar(60) NOT NULL,
  item varchar(20) NOT NULL DEFAULT '',
  seen int unsigned NOT NULL DEFAULT 0,
  clicks int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day, box, item),
  KEY item_day (item, day)
) {$collate};",
		);
	}
}
