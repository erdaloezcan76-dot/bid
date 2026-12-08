<?php
/**
 * Ersatzkacheln für Amazon-Boxen ohne gültige Daten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Damit eine Box nie leer wirkt: Plätze ohne gültige Amazon-Daten (Ausfall, Pause, Daten älter als erlaubt,
 * noch nicht geladen) bekommen eigene Kacheln. Echte Karten bleiben stehen, Anzahl und Raster der Box bleiben gleich.
 *
 * - Titel kommen nur aus der eigenen Wortliste (ProductTypes), nie aus Amazon-Texten. Kein Titel doppelt auf einer Seite.
 * - Links: zur Produktseite (`/dp/ASIN?tag=…`), wenn die Produktart der ASIN bekannt ist, sonst zur Amazon-Suche
 *   nach der Produktart (`/s?k=…&tag=…`). Amazon-Seiten werden nie ausgelesen.
 * - Bild: eigenes Linien-Symbol auf Pastellfläche mit Abzeichen „Symbolbild“. Keine Preise, keine Ränge,
 *   keine strukturierten Daten.
 *
 * Abschaltbar mit der Option `bid_amazon_fallback_tiles` ('0'), Standard: an.
 */
final class Tiles {

	public const OPTION = 'bid_amazon_fallback_tiles';

	/**
	 * Auf dieser Seite schon vergebene Titel (klein geschrieben).
	 *
	 * @var array<string, true>
	 */
	private static array $titles = array();

	/**
	 * Laufende Nummer der Kachel auf der Seite (für Farben und Kurztexte).
	 *
	 * @var int
	 */
	private static int $tile = 0;

	/**
	 * Laufende Nummer der Ersatzbox auf der Seite (für Überschriften).
	 *
	 * @var int
	 */
	private static int $box = 0;

	/**
	 * Sind Ersatzkacheln eingeschaltet?
	 */
	public static function enabled(): bool {
		return '0' !== (string) get_option( self::OPTION, '1' );
	}

	/**
	 * Kurztexte, im Wechsel mit der Produktart. Ohne Zusagen, Preise oder Bewertungen.
	 *
	 * @return list<string>
	 */
	public static function texts(): array {
		return array(
			/* translators: %s: Produktart. */
			__( 'Zu „%s“ zeigt Amazon verschiedene Ausführungen, Größen und aktuelle Angaben.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( 'Bei „%s“ lohnt ein Vergleich von Material, Maßen und Lieferumfang.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( '„%s“ gibt es in vielen Varianten. Details und Lieferzeit stehen bei Amazon.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( 'Für „%s“ findest du bei Amazon Modelle in unterschiedlichen Größen und Farben.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( 'Schau bei „%s“ auf Maße, Gewicht und Pflegehinweise.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( 'Zu „%s“ stehen Beschreibung und Lieferumfang direkt bei Amazon.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( 'Bei „%s“ unterscheiden sich die Ausführungen oft im Detail. Ein Blick auf die Angaben hilft.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( '„%s“: Größen, Farben und Varianten siehst du bei Amazon.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( 'Bei „%s“ lohnt ein Blick auf Material und Verarbeitung.', 'bid-sources' ),
			/* translators: %s: Produktart. */
			__( 'Zu „%s“ zeigt Amazon Ausführungen verschiedener Hersteller.', 'bid-sources' ),
		);
	}

	/**
	 * Neutrale Überschriften für reine Ersatzboxen (keine Rangliste, kein „Bestseller“, kein „beliebt“).
	 *
	 * @return list<string>
	 */
	public static function headings(): array {
		return array(
			/* translators: %s: Name der Kategorie, Welt oder des Themas. */
			__( 'Passende Auswahl: %s', 'bid-sources' ),
			/* translators: %s: Name der Kategorie, Welt oder des Themas. */
			__( 'Ideen zum Thema: %s', 'bid-sources' ),
			/* translators: %s: Name der Kategorie, Welt oder des Themas. */
			__( 'Rund ums Thema: %s', 'bid-sources' ),
			/* translators: %s: Name der Kategorie, Welt oder des Themas. */
			__( 'Auswahl bei Amazon: %s', 'bid-sources' ),
		);
	}

	/**
	 * Kacheln planen (ohne WordPress testbar).
	 *
	 * @param int                                                                                                                                         $need     Zahl der fehlenden Plätze.
	 * @param string[]                                                                                                                                    $asins    ASINs der Box ohne gültige Daten, in Box-Reihenfolge.
	 * @param array<string, string>                                                                                                                       $kinds    Bekannte Produktart je ASIN.
	 * @param array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}|null  $theme    Thema der Box.
	 * @param list<array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}> $related  Verwandte Themen (Reserve).
	 * @param string                                                                                                                                      $keywords Suchbegriff der Box.
	 * @param array<string, true>                                                                                                                         $used     Schon vergebene Titel (klein), wird ergänzt.
	 * @param int                                                                                                                                         $seed     Je Box andere Reihenfolge.
	 * @return list<array{title: string, icon: string, asin: string, search: string}>
	 */
	public static function plan( int $need, array $asins, array $kinds, ?array $theme, array $related, string $keywords, array &$used, int $seed ): array {
		$tiles = array();
		if ( $need <= 0 ) {
			return $tiles;
		}
		$icons = array();
		foreach ( array_merge( null === $theme ? array() : array( $theme ), $related ) as $data ) {
			foreach ( $data['types'] as $type ) {
				$icons[ $type['name'] ] = $icons[ $type['name'] ] ?? $type['icon'];
			}
		}
		// 1. ASINs mit bekannter Produktart: Kachel mit Link zur Produktseite.
		foreach ( $asins as $asin ) {
			$kind = trim( $kinds[ $asin ] ?? '' );
			if ( count( $tiles ) >= $need || '' === $kind || isset( $used[ mb_strtolower( $kind ) ] ) ) {
				continue;
			}
			$used[ mb_strtolower( $kind ) ] = true;
			$tiles[]                        = array(
				'title'  => $kind,
				'icon'   => $icons[ $kind ] ?? ProductTypes::icon( $kind ),
				'asin'   => $asin,
				'search' => '',
			);
		}
		// 2. Weitere Produktarten des Themas: zuerst die aus dem Suchbegriff, dann je Box in anderer Reihenfolge, dann verwandte Themen.
		$text = ProductTypes::normalize( $keywords );
		foreach ( self::ordered_types( $theme, $related, $text, $seed ) as $type ) {
			if ( count( $tiles ) >= $need ) {
				break;
			}
			if ( isset( $used[ mb_strtolower( $type['name'] ) ] ) ) {
				continue;
			}
			$used[ mb_strtolower( $type['name'] ) ] = true;
			$tiles[]                                = array(
				'title'  => $type['name'],
				'icon'   => $type['icon'],
				'asin'   => '',
				'search' => $type['name'],
			);
		}
		// 3. Nur ohne Wortliste: Kachel zur Suche der Box.
		if ( null === $theme && count( $tiles ) < $need ) {
			$title = trim( $keywords );
			if ( '' !== $title && ! isset( $used[ mb_strtolower( $title ) ] ) ) {
				$used[ mb_strtolower( $title ) ] = true;
				$tiles[]                         = array(
					'title'  => $title,
					'icon'   => 'tag',
					'asin'   => '',
					'search' => $title,
				);
			}
		}
		return $tiles;
	}

	/**
	 * Reihenfolge der Produktarten: im Suchbegriff genannte zuerst, Rest gedreht nach `$seed`, dann verwandte Themen.
	 *
	 * @param array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}|null  $theme   Thema.
	 * @param list<array{label: string, match: list<string>, related: list<string>, types: list<array{name: string, icon: string, match: list<string>}>}> $related Verwandte Themen.
	 * @param string                                                                                                                                      $text    Normalisierter Suchbegriff.
	 * @param int                                                                                                                                         $seed    Drehung.
	 * @return list<array{name: string, icon: string, match: list<string>}>
	 */
	private static function ordered_types( ?array $theme, array $related, string $text, int $seed ): array {
		$first = array();
		$rest  = array();
		foreach ( null === $theme ? array() : $theme['types'] as $type ) {
			$hit = false;
			foreach ( $type['match'] as $word ) {
				$hit = $hit || ProductTypes::contains( $word, $text );
			}
			if ( $hit ) {
				$first[] = $type;
			} else {
				$rest[] = $type;
			}
		}
		$list = array_merge( $first, self::rotate( $rest, $seed ) );
		foreach ( $related as $index => $data ) {
			$list = array_merge( $list, self::rotate( $data['types'], $seed + $index + 1 ) );
		}
		return $list;
	}

	/**
	 * Liste drehen (ohne WordPress testbar).
	 *
	 * @template T
	 * @param T[] $items Liste.
	 * @param int $by   Drehung.
	 * @return list<T>
	 */
	public static function rotate( array $items, int $by ): array {
		$items = array_values( $items );
		$count = count( $items );
		if ( $count < 2 ) {
			return $items;
		}
		$by = ( ( $by % $count ) + $count ) % $count;
		return array_merge( array_slice( $items, $by ), array_slice( $items, 0, $by ) );
	}

	/**
	 * Kacheln für eine Box mit WordPress-Daten. Leer, wenn ausgeschaltet, ohne Partner-Tag oder ohne Bedarf.
	 *
	 * @param string   $box      Schlüssel der Box (z. B. `term:12-shelf`), bestimmt die Reihenfolge.
	 * @param int      $need     Fehlende Plätze.
	 * @param string[] $asins    ASINs der Box ohne gültige Daten.
	 * @param string   $keywords Suchbegriff der Box.
	 * @param string   $heading  Überschrift oder Name der Kategorie (für die Themenwahl).
	 * @return list<array{title: string, icon: string, asin: string, search: string}>
	 */
	public static function for_box( string $box, int $need, array $asins, string $keywords, string $heading ): array {
		if ( $need <= 0 || ! self::enabled() || '' === Credentials::get( Credentials::TAG ) ) {
			return array();
		}
		$themes  = ProductTypes::themes();
		$key     = ProductTypes::theme_for( $keywords . ' ' . $heading );
		$theme   = '' !== $key ? $themes[ $key ] : null;
		$related = array();
		foreach ( null === $theme ? array() : $theme['related'] as $other ) {
			if ( isset( $themes[ $other ] ) ) {
				$related[] = $themes[ $other ];
			}
		}
		return self::plan( $need, $asins, Store::kinds( $asins ), $theme, $related, $keywords, self::$titles, (int) crc32( $box ) );
	}

	/**
	 * Zieladresse einer Kachel, immer mit Partner-Tag.
	 *
	 * @param array{title: string, icon: string, asin: string, search: string} $tile Kachel.
	 * @param string                                                           $tag  Partner-Tag.
	 */
	public static function url( array $tile, string $tag ): string {
		return TextLinks::url( '' !== $tile['asin'] ? $tile['asin'] : $tile['search'], $tag );
	}

	/**
	 * Überschrift einer reinen Ersatzbox (wechselt je Box auf der Seite).
	 *
	 * @param string $name Name der Kategorie, Welt oder des Themas.
	 */
	public static function heading( string $name ): string {
		$list = self::headings();
		$text = $list[ self::$box % count( $list ) ];
		++self::$box;
		return sprintf( $text, '' !== $name ? $name : __( 'Fundstücke', 'bid-sources' ) );
	}

	/**
	 * Kurztext einer Kachel.
	 *
	 * @param string $title Produktart.
	 * @param int    $index Laufende Nummer der Kachel.
	 */
	public static function text( string $title, int $index ): string {
		$list = self::texts();
		return sprintf( $list[ abs( $index ) % count( $list ) ], $title );
	}

	/**
	 * Eine Kachel als Listeneintrag, so groß wie eine Produktkarte.
	 *
	 * @param array{title: string, icon: string, asin: string, search: string} $tile Kachel.
	 */
	public static function item( array $tile ): string {
		$index = self::$tile++;
		$url   = self::url( $tile, Credentials::get( Credentials::TAG ) );
		$link  = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon"', esc_url( $url ) );
		$html  = '<li class="bid-shelf__item bid-shelf__item--tile" data-bid-item="' . esc_attr( 't' . substr( md5( mb_strtolower( $tile['title'] ) ), 0, 10 ) ) . '">';
		$html .= '<div class="bid-shelf__image bid-tile__media" style="background:' . esc_attr( Icons::pastel( $index ) ) . '">' . Icons::svg( $tile['icon'] );
		$html .= '<span class="bid-tile__badge">' . esc_html__( 'Symbolbild', 'bid-sources' ) . '</span></div>';
		$html .= '<a class="bid-shelf__name"' . $link . '>' . esc_html( $tile['title'] ) . '</a>';
		$html .= '<p class="bid-tile__text">' . esc_html( self::text( $tile['title'], $index ) ) . '</p>';
		$html .= '<a class="bid-shelf__button"' . $link . ' aria-hidden="true" tabindex="-1">' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '<sup class="bid-shelf__mark">*</sup></a>';
		return $html . '</li>';
	}

	/**
	 * Hinweis über reinen Ersatzboxen.
	 */
	public static function notice(): string {
		return __( 'Produktbilder und Details sind gerade nicht abrufbar. Die Kacheln führen direkt zu Amazon.', 'bid-sources' );
	}

	/**
	 * Zusatz in der Fußzeile einer Box mit Kacheln.
	 */
	public static function footnote(): string {
		return __( 'Symbolbilder zeigen nicht das verlinkte Produkt. Die Reihenfolge ist keine Bewertung.', 'bid-sources' );
	}

	/**
	 * Zustand der Seite zurücksetzen (Tests).
	 */
	public static function reset(): void {
		self::$titles = array();
		self::$tile   = 0;
		self::$box    = 0;
	}
}
