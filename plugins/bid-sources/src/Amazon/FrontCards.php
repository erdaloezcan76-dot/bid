<?php
/**
 * Produktkarten für die Startseite („Frisch erschienen“), im Kartenformat der Beiträge.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Wenige Amazon-Produkte zwischen den Beitragskarten der Startseite, ohne Preise (ADR-0003).
 *
 * Quelle sind die Listen aus Extras („häufig gekauft“, „neu“, „gut bewertet“) der Kategorien veröffentlichter
 * Welten, in denen Amazon freigeschaltet ist (gleiche Prüfung wie das Welt-Regal). Reihum je Kategorie ein
 * Produkt; der Start wechselt täglich. Je Entdecken-Bereich eine passende Liste (AREAS). Ohne Daten: leer.
 */
final class FrontCards {

	/**
	 * Entdecken-Bereiche der Startseite: welche Amazon-Liste (Art aus Extras) aus welchen Welten.
	 * Leere Welten-Liste = alle Welten mit Amazon. Begriffe in der Karte nennen nur die Datenquelle
	 * („Neu bei Amazon“, „Bei Amazon gut bewertet“, „Bei Amazon häufig gekauft“), nie eine eigene Wertung.
	 */
	public const AREAS = array(
		'neu'              => array(
			'kind'   => 'neu',
			'worlds' => array(),
		),
		'fundstuecke'      => array(
			'kind'   => 'neu',
			'worlds' => array( 'gadgets' ),
		),
		'alltagshelfer'    => array(
			'kind'   => 'haeufig',
			'worlds' => array( 'alltag-haushalt', 'kueche' ),
		),
		'saison'           => array(
			'kind'   => 'haeufig',
			'worlds' => array(),
		),
		'goenn-ich-mir'    => array(
			'kind'   => 'bewertet',
			'worlds' => array(),
		),
		'beliebt'          => array(
			'kind'   => 'haeufig',
			'worlds' => array(),
		),
		'haeufig-geklickt' => array(
			'kind'   => 'haeufig',
			'worlds' => array(),
		),
		'markenwelten'     => array(
			'kind'   => 'haeufig',
			'worlds' => array(),
		),
		'kollektionen'     => array(
			'kind'   => 'bewertet',
			'worlds' => array(),
		),
	);

	/**
	 * Suchwörter je Jahreszeit für den Bereich „Saison“ (Abgleich mit Namen und Slugs der Kategorien).
	 */
	public const SEASON_WORDS = array(
		'winter' => array( 'winter', 'jacke', 'mantel', 'muetze', 'mütze', 'handschuh', 'schal', 'stiefel', 'thermo', 'warm', 'decke', 'funktion' ),
		'spring' => array( 'regen', 'uebergang', 'übergang', 'garten', 'fahrrad', 'rad', 'lauf', 'sneaker' ),
		'summer' => array( 'sommer', 'sonne', 'bade', 'sandal', 'reise', 'garten', 'trink', 'kuehl', 'kühl', 'outdoor' ),
		'autumn' => array( 'regen', 'herbst', 'jacke', 'wander', 'stiefel', 'licht', 'lampe', 'tee' ),
	);

	/**
	 * Jahreszeit zu einem Monat (1–12).
	 *
	 * @param int $month Monat.
	 */
	public static function season( int $month ): string {
		if ( in_array( $month, array( 12, 1, 2 ), true ) ) {
			return 'winter';
		}
		if ( in_array( $month, array( 3, 4, 5 ), true ) ) {
			return 'spring';
		}
		return in_array( $month, array( 6, 7, 8 ), true ) ? 'summer' : 'autumn';
	}

	/**
	 * Passt eine Kategorie zur Jahreszeit (ohne WordPress testbar)?
	 *
	 * @param string $text   Name und Slug der Kategorie.
	 * @param string $season Jahreszeit.
	 */
	public static function in_season( string $text, string $season ): bool {
		$text = mb_strtolower( $text );
		foreach ( self::SEASON_WORDS[ $season ] ?? array() as $word ) {
			if ( str_contains( $text, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fertige Karten (HTML, escaped), gemischt aus den Top-Listen aller Welten.
	 *
	 * @param int $count Höchstzahl (1–6).
	 * @return list<string>
	 */
	public static function cards( int $count = 3 ): array {
		return self::render( self::lists( 'haeufig', array(), '' ), $count );
	}

	/**
	 * Karten passend zu einem Entdecken-Bereich der Startseite. Unbekannter Bereich oder keine Daten:
	 * Rückfall auf „Bei Amazon häufig gekauft“ derselben Welten, dann aller Welten.
	 *
	 * @param string $slug  Bereich, z. B. `saison`.
	 * @param int    $count Höchstzahl (1–6).
	 * @return list<string>
	 */
	public static function area_cards( string $slug, int $count = 3 ): array {
		$area   = self::AREAS[ $slug ] ?? array(
			'kind'   => 'haeufig',
			'worlds' => array(),
		);
		$season = 'saison' === $slug ? self::season( (int) gmdate( 'n' ) ) : '';
		$lists  = self::lists( $area['kind'], $area['worlds'], $season, 'markenwelten' === $slug );
		if ( array() === $lists && 'haeufig' !== $area['kind'] ) {
			$lists = self::lists( 'haeufig', $area['worlds'], $season, 'markenwelten' === $slug );
		}
		if ( array() === $lists && '' !== $season ) {
			$lists = self::lists( 'haeufig', array( 'outdoor-sport' ), '' );
		}
		return self::render( array() !== $lists ? $lists : self::lists( 'haeufig', array(), '' ), $count );
	}

	/**
	 * Listen je Kategorie (Name der Welt, Zeilen, Beschriftung) aus Welten mit freigeschaltetem Amazon.
	 *
	 * @param string   $kind   Art aus Extras (haeufig, neu, bewertet).
	 * @param string[] $only   Nur diese Welten (Slugs), leer = alle.
	 * @param string   $season Nur Kategorien dieser Jahreszeit, leer = alle.
	 * @param bool     $brand  Nur Produkte mit Marke.
	 * @return list<array{name: string, rows: list<array<string, mixed>>, label: string}>
	 */
	private static function lists( string $kind, array $only, string $season, bool $brand = false ): array {
		$worlds = function_exists( 'bid_catalog_worlds' ) && function_exists( 'bid_catalog_categories' ) ? bid_catalog_worlds() : array();
		$label  = Extras::kinds()[ $kind ]['label'] ?? __( 'Bei Amazon häufig gekauft', 'bid-sources' );
		$lists  = array();
		foreach ( $worlds as $world ) {
			if ( array() !== $only && ! in_array( (string) $world['slug'], $only, true ) ) {
				continue;
			}
			$categories = bid_catalog_categories( (int) $world['id'] );
			if ( array() === $categories || ! Shelf::enabled( (int) $categories[0]['id'], (int) $world['id'] ) ) {
				continue;
			}
			foreach ( $categories as $category ) {
				if ( '' !== $season && ! self::in_season( $category['name'] . ' ' . $category['slug'], $season ) ) {
					continue;
				}
				$rows = 'haeufig' === $kind ? Extras::top_rows( array( (int) $category['id'] ) ) : Extras::kind_rows( $kind, (int) $category['id'] );
				if ( $brand ) {
					$rows = array_values( array_filter( $rows, static fn( array $row ): bool => '' !== (string) ( $row['brand'] ?? '' ) ) );
				}
				if ( array() !== $rows ) {
					$lists[] = array(
						'name'  => (string) $world['title'],
						'rows'  => $rows,
						'label' => $label,
					);
				}
			}
		}
		return $lists;
	}

	/**
	 * Auswahl reihum, merken, Karten bauen.
	 *
	 * @param list<array{name: string, rows: list<array<string, mixed>>, label: string}> $lists Listen.
	 * @param int                                                                        $count Höchstzahl.
	 * @return list<string>
	 */
	private static function render( array $lists, int $count ): array {
		$lists  = Popular::lists( $lists, 'products' );
		$picked = self::pick( $lists, max( 1, min( 6, $count ) ), (int) gmdate( 'z' ), Extras::used() );
		if ( array() === $picked ) {
			return array();
		}
		Extras::mark( array_map( static fn( array $p ): string => (string) $p['row']['asin'], $picked ) );
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		return array_map( static fn( array $p ): string => self::card( $p['row'], $p['name'], $images, $p['label'] ), $picked );
	}

	/**
	 * Reihum je Welt das nächste noch nicht gezeigte Produkt (ohne WordPress testbar).
	 *
	 * @param list<array{name: string, rows: list<array<string, mixed>>, label?: string}> $lists Listen mit Zeilen in Rangfolge.
	 * @param int                                                                         $count Höchstzahl.
	 * @param int                                                                         $start Versatz für die erste Liste (z. B. Tag des Jahres).
	 * @param string[]                                                                    $skip  Schon gezeigte ASINs.
	 * @return list<array{name: string, row: array<string, mixed>, label: string}>
	 */
	public static function pick( array $lists, int $count, int $start, array $skip ): array {
		$total = count( $lists );
		if ( 0 === $total ) {
			return array();
		}
		$picked = array();
		$seen   = array_flip( $skip );
		$pos    = array_fill( 0, $total, 0 );
		$found  = 0;
		for ( $round = 0; $round < 10 && $found < $count; $round++ ) {
			for ( $i = 0; $i < $total && $found < $count; $i++ ) {
				$w    = ( $start + $i ) % $total;
				$rows = $lists[ $w ]['rows'];
				while ( isset( $rows[ $pos[ $w ] ] ) ) {
					$row = $rows[ $pos[ $w ] ];
					++$pos[ $w ];
					$asin = (string) ( $row['asin'] ?? '' );
					if ( '' !== $asin && ! isset( $seen[ $asin ] ) ) {
						$seen[ $asin ] = true;
						$picked[]      = array(
							'name'  => $lists[ $w ]['name'],
							'row'   => $row,
							'label' => $lists[ $w ]['label'] ?? '',
						);
						++$found;
						break;
					}
				}
			}
		}
		return $picked;
	}

	/**
	 * Eine Karte im Format der Beitragskarten. Kein Link um die ganze Karte (Platzhalter enthält Buttons).
	 *
	 * @param array<string, mixed> $row    Zeile.
	 * @param string               $world  Name der Welt.
	 * @param bool                 $images Bild direkt zeigen.
	 * @param string               $label  Datenquelle, z. B. „Neu bei Amazon“ (leer = „Bei Amazon häufig gekauft“).
	 */
	public static function card( array $row, string $world, bool $images, string $label = '' ): string {
		$url   = Parser::https_url( $row['detail_url'] ?? '' );
		$brand = (string) ( $row['brand'] ?? '' );
		$attrs = ' href="' . esc_url( $url ) . '" rel="sponsored nofollow noopener" target="_blank"';
		$meta  = ( '' !== $label ? $label : __( 'Bei Amazon häufig gekauft', 'bid-sources' ) ) . ( '' !== $world ? ' · ' . $world : '' );
		$media = Shelf::media( $row, $images, 'bid-product__image', 'span' );
		$html  = '<li class="bid-card bid-card--product" data-bid-partner="amazon" data-bid-item="' . esc_attr( Popular::key( $row ) ) . '"><div class="bid-card__inner">';
		$html .= '<span class="bid-card__media bid-tile bid-tile--product"><span class="bid-tile__format">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>' . $media . '</span>';
		$html .= '<span class="bid-card__body">';
		$html .= '' !== $brand ? '<span class="bid-card__brand">' . esc_html( $brand ) . '</span>' : '';
		$html .= '<a class="bid-card__title"' . $attrs . ' title="' . esc_attr( (string) ( $row['title'] ?? '' ) ) . '">' . esc_html( Shelf::short_title( (string) ( $row['title'] ?? '' ), $brand ) ) . '</a>';
		$html .= '<span class="bid-card__meta">' . esc_html( $meta ) . '</span>';
		$html .= '<a class="bid-card__cta"' . $attrs . ' tabindex="-1" aria-hidden="true">' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '<sup class="bid-shelf__mark">*</sup></a>';
		return $html . '</span></div></li>';
	}
}
