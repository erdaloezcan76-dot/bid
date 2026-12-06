<?php
/**
 * Amazon-Textlinks im Fließtext von Beiträgen, ohne Aufruf der Schnittstelle.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

/**
 * Reine Logik der Textlinks (ADR-0017), ohne WordPress testbar.
 *
 * Bis zu drei Wörter oder Wortpaare im Fließtext eines Beitrags werden zu einem Link auf die
 * Amazon-Suche (amazon.de/s?k=…&tag=…) oder, wenn die Redaktion es so einträgt, auf eine ASIN.
 * Die Links brauchen keine Produktdaten und keinen API-Aufruf; sie funktionieren also auch, wenn die
 * Creators API drosselt oder ausfällt. Nie ein Preis, nie ein Produktname aus Amazon-Daten.
 *
 * Woher die Wörter kommen (Rang 0 zuerst):
 * 0. Suchbegriffe des Beitrags selbst (Kasten „Amazon-Produkte zu diesem Beitrag“): jedes Wort und Wortpaar.
 * 1. Suchbegriffe seiner Kategorie (und der Elternkategorie): jedes Wort und Wortpaar.
 * 2. Wortschatz aller anderen Beiträge und Kategorien: nur das erste Wort bzw. Wortpaar (das Produkt),
 *    und gesucht wird genau dieses Wort, damit der Link hält, was der Text verspricht.
 *
 * Verlinkt werden nur Hauptwörter (Großschreibung im Text), nur in Absätzen und Listenpunkten, nie in
 * Überschriften, Links, FAQ, Tabellen, Zitaten oder Boxen, höchstens ein Link je Absatz, jeder Suchbegriff
 * und jedes Wort nur einmal.
 */
final class TextLinks {

	public const MAX_LINKS = 3;
	public const OPTION    = 'bid_amazon_textlinks';
	public const META_OFF  = 'bid_amazon_textlinks_off';
	public const META_OWN  = 'bid_amazon_textlinks';
	public const BOX       = 'textlink';

	/**
	 * Wörter, die allein nie ein Link werden (zu allgemein, Zielgruppe, Material oder Technik statt Produkt).
	 */
	public const STOP = array(
		'damen',
		'herren',
		'kinder',
		'unisex',
		'erwachsene',
		'mädchen',
		'jungen',
		'baby',
		'groß',
		'große',
		'klein',
		'kleine',
		'set',
		'sets',
		'mit',
		'ohne',
		'für',
		'und',
		'oder',
		'holz',
		'leder',
		'baumwolle',
		'edelstahl',
		'silber',
		'wolle',
		'gummi',
		'glas',
		'küche',
		'haushalt',
		'reise',
		'reisen',
		'outdoor',
		'winter',
		'sommer',
		'geschenk',
		'zubehör',
		'elektrisch',
		'bluetooth',
		'smart',
		'smarte',
		'wasserdicht',
		'auto',
		'fahrrad',
		'wandern',
		'camping',
		'akku',
		'zuhause',
		'alltag',
		'qualität',
		'marke',
		'modell',
		'größe',
		'farbe',
		'material',
		'jugendliche',
		'teenager',
		'frauen',
		'männer',
		'senioren',
		'anfänger',
		'getönte',
		'leichte',
		'warme',
		'weiche',
		'dünne',
		'dicke',
		'flache',
		'lange',
		'kurze',
		'schwarz',
		'schwarze',
		'weiße',
		'bequem',
		'bequeme',
		'robust',
		'robuste',
		'günstig',
		'hochwertig',
		'langanhaltend',
		'sensible',
		'empfindliche',
		'trockene',
		'fettige',
		'milde',
		'erste',
		'neue',
		'elektrische',
		'manuell',
		'manuelle',
		'digitale',
		'kunstleder',
		'wildleder',
		'gusseisen',
		'kupfer',
		'keramik',
		'bambus',
		'aluminium',
		'kunststoff',
		'silikon',
		'mikrofaser',
		'kaschmir',
		'leinen',
		'viskose',
		'polyester',
		'fleece',
		'merino',
		'kopfhaut',
		'gesicht',
		'rücken',
		'kofferraum',
		'uhrmacher',
		'fußbett',
		'zonen',
		'technik',
		'sport',
		'handy',
	);

	/**
	 * Wörter, nach denen nur noch Zusätze folgen („Putzkorb mit Griff“).
	 */
	public const BREAK = array( 'mit', 'für', 'fürs', 'ohne', 'zum', 'zur', 'und', 'oder', 'aus', 'gegen', 'als' );

	/**
	 * Mindestlänge eines einzelnen Wortes aus dem Wortschatz anderer Beiträge (kurze Wörter sind zu allgemein).
	 */
	public const VOCAB_MIN = 8;

	/**
	 * Elemente, in denen nie ein Link entsteht.
	 */
	public const SKIP = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'script', 'style', 'code', 'pre', 'button', 'summary', 'details', 'figure', 'figcaption', 'table', 'aside', 'blockquote', 'sup', 'sub', 'label', 'nav', 'form', 'select', 'textarea', 'cite', 'dl' );

	/**
	 * Elemente mit Fließtext.
	 */
	public const TEXT = array( 'p', 'li' );

	/**
	 * Wörter eines Suchbegriffs (klein, in Originalreihenfolge).
	 *
	 * @param string $keywords Suchbegriffe.
	 * @return list<string>
	 */
	public static function words( string $keywords ): array {
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $keywords ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_map( 'strval', is_array( $parts ) ? $parts : array() ) );
	}

	/**
	 * Taugt das Wort allein als Link?
	 *
	 * @param string $word Wort (klein).
	 */
	public static function single_ok( string $word ): bool {
		return mb_strlen( $word ) >= 5 && ! preg_match( '/\d/', $word ) && ! in_array( $word, self::STOP, true )
			&& ! preg_match( '/(ig|isch|bar|los|lich|fest|dicht|frei)(e|er|es|en)?$/u', $word );
	}

	/**
	 * Taugt das Wortpaar als Link?
	 *
	 * @param string $first  Erstes Wort (klein).
	 * @param string $second Zweites Wort (klein).
	 */
	public static function pair_ok( string $first, string $second ): bool {
		return mb_strlen( $first ) >= 2 && mb_strlen( $second ) >= 3 && ! preg_match( '/^\d+$/', $first . $second )
			&& ( self::single_ok( $first ) || self::single_ok( $second ) );
	}

	/**
	 * Schlüssel (einzelne Wörter und Wortpaare) eines Suchbegriffs mit dem, wonach gesucht wird.
	 *
	 * @param string $keywords Suchbegriffe.
	 * @param bool   $own      Eigene Begriffe (Beitrag/Kategorie): alle Wörter, Suche nach dem ganzen Begriff.
	 *                         Sonst nur das Produkt am Anfang, Suche nach genau diesem Wort.
	 * @return array<string, string> Schlüssel => Suchbegriff.
	 */
	public static function keys( string $keywords, bool $own ): array {
		$keywords = trim( (string) preg_replace( '/\s+/u', ' ', $keywords ) );
		$words    = self::words( $keywords );
		$keys     = array();
		if ( array() === $words ) {
			return $keys;
		}
		$original = preg_split( '/[^\p{L}\p{N}]+/u', $keywords, -1, PREG_SPLIT_NO_EMPTY );
		$original = is_array( $original ) ? array_values( $original ) : array();
		// Nur der Kern vor Zusätzen wie „mit Griff“ oder „für Kinder“.
		foreach ( $words as $i => $word ) {
			if ( in_array( $word, self::BREAK, true ) ) {
				$words = array_slice( $words, 0, $i );
				break;
			}
		}
		$count = count( $words );
		if ( $own ) {
			$singles = 0;
			for ( $i = 0; $i < $count; $i++ ) {
				if ( $i + 1 < $count && self::pair_ok( $words[ $i ], $words[ $i + 1 ] ) ) {
					$keys[ $words[ $i ] . ' ' . $words[ $i + 1 ] ] = $keywords;
				}
				if ( $singles < 2 && self::single_ok( $words[ $i ] ) ) {
					$keys[ $words[ $i ] ] = $keywords;
					++$singles;
				}
			}
			return $keys;
		}
		if ( $count > 1 && isset( $original[1] ) && self::pair_ok( $words[0], $words[1] ) ) {
			$keys[ $words[0] . ' ' . $words[1] ] = $original[0] . ' ' . $original[1];
		}
		if ( $count > 0 && isset( $original[0] ) && self::single_ok( $words[0] ) && mb_strlen( $words[0] ) >= self::VOCAB_MIN ) {
			$keys[ $words[0] ] = (string) $original[0];
		}
		return $keys;
	}

	/**
	 * Verzeichnis aller Schlüssel; der beste Rang gewinnt.
	 *
	 * @param list<array{0: string, 1: int, 2: bool}> $sources Liste aus [Suchbegriffe, Rang, eigene Begriffe].
	 * @return array<string, array{0: string, 1: int}> Schlüssel => [Suchbegriff, Rang].
	 */
	public static function index( array $sources ): array {
		$index = array();
		foreach ( $sources as $source ) {
			foreach ( self::keys( $source[0], $source[2] ) as $key => $query ) {
				if ( ! isset( $index[ $key ] ) || $index[ $key ][1] > $source[1] ) {
					$index[ $key ] = array( $query, $source[1] );
				}
			}
		}
		return $index;
	}

	/**
	 * Schreibweisen eines Wortes für den Abgleich (Einzahl/Mehrzahl, Fälle).
	 *
	 * @param string $word Wort (klein).
	 * @return list<string>
	 */
	public static function variants( string $word ): array {
		$list = mb_strlen( $word ) >= 5 ? array( $word, $word . 'e', $word . 'n', $word . 'en', $word . 's', $word . 'es' ) : array( $word );
		foreach ( array( 'es', 'en', 'e', 'n', 's' ) as $end ) {
			if ( str_ends_with( $word, $end ) && mb_strlen( $word ) - mb_strlen( $end ) >= 4 ) {
				$list[] = mb_substr( $word, 0, mb_strlen( $word ) - mb_strlen( $end ) );
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Eintrag im Verzeichnis für ein Wort oder Wortpaar (Schreibweisen des letzten Wortes werden geprüft).
	 *
	 * @param array<string, array{0: string, 1: int}> $index Verzeichnis.
	 * @param string                                  $head  Erstes Wort eines Paars (klein) oder leer.
	 * @param string                                  $last  Letztes Wort (klein).
	 * @return array{0: string, 1: int, 2: string}|null [Suchbegriff, Rang, Schlüssel].
	 */
	public static function lookup( array $index, string $head, string $last ): ?array {
		foreach ( self::variants( $last ) as $variant ) {
			$key = '' !== $head ? $head . ' ' . $variant : $variant;
			if ( isset( $index[ $key ] ) ) {
				return array( $index[ $key ][0], $index[ $key ][1], $key );
			}
		}
		return null;
	}

	/**
	 * Beginnt das Wort mit einem Großbuchstaben (Hauptwort im deutschen Text)?
	 *
	 * @param string $word Wort.
	 */
	public static function capitalized( string $word ): bool {
		$first = mb_substr( $word, 0, 1 );
		return '' !== $first && mb_strtoupper( $first ) === $first && mb_strtolower( $first ) !== $first;
	}

	/**
	 * Steht die Stelle am Satzanfang (Anfang des Abschnitts oder nach . ! ? : oder Anführungszeichen)?
	 *
	 * @param string $text  Text.
	 * @param int    $start Byte-Position.
	 */
	public static function sentence_start( string $text, int $start ): bool {
		$before = rtrim( substr( $text, 0, $start ) );
		return '' === $before || 1 === preg_match( '/(?:[.!?:„“"»«(]|&quot;|&bdquo;|&ldquo;)$/u', $before );
	}

	/**
	 * HTML in Abschnitte zerlegen: Tags und Text, mit Angabe, ob der Text verlinkt werden darf.
	 *
	 * @param string $html HTML.
	 * @return list<array{0: string, 1: int}> [Abschnitt, Absatznummer] (Absatznummer 0 = nicht verlinkbar oder Tag).
	 */
	public static function segments( string $html ): array {
		$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$parts = is_array( $parts ) ? $parts : array( $html );
		$skip  = 0;
		$text  = 0;
		$para  = 0;
		$out   = array();
		foreach ( $parts as $part ) {
			$part = (string) $part;
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^<(/?)([a-z][a-z0-9]*)\b[^>]*?(/?)>$#i', $part, $m ) && '/' !== $m[3] ) {
					$tag   = strtolower( $m[2] );
					$close = '/' === $m[1];
					if ( in_array( $tag, self::SKIP, true ) ) {
						$skip = max( 0, $skip + ( $close ? -1 : 1 ) );
					} elseif ( in_array( $tag, self::TEXT, true ) ) {
						$text = max( 0, $text + ( $close ? -1 : 1 ) );
						$para = $close ? $para : $para + 1;
					}
				}
				$out[] = array( $part, 0 );
				continue;
			}
			$out[] = array( $part, $skip > 0 || $text <= 0 ? 0 : $para );
		}
		return $out;
	}

	/**
	 * Alle möglichen Stellen für Links im HTML.
	 *
	 * @param list<array{0: string, 1: int}>          $segments Abschnitte aus segments().
	 * @param array<string, array{0: string, 1: int}> $index    Verzeichnis.
	 * @param list<string>                            $exclude  Wörter, die nie verlinkt werden (klein).
	 * @return list<array{seg: int, start: int, length: int, para: int, key: string, query: string, rank: int}>
	 */
	public static function matches( array $segments, array $index, array $exclude = array() ): array {
		$found = array();
		foreach ( $segments as $seg => $segment ) {
			if ( 0 === $segment[1] || ! preg_match_all( '/[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*/u', $segment[0], $words, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$list  = $words[0];
			$count = count( $list );
			for ( $i = 0; $i < $count; $i++ ) {
				$word  = (string) $list[ $i ][0];
				$start = (int) $list[ $i ][1];
				if ( ! self::capitalized( $word ) ) {
					continue;
				}
				$lower = mb_strtolower( $word );
				$hit   = null;
				$len   = strlen( $word );
				// Wortpaar mit Leerzeichen: „Akku Staubsauger“.
				if ( $i + 1 < $count && ! str_contains( $word, '-' ) && ' ' === substr( $segment[0], $start + $len, (int) $list[ $i + 1 ][1] - $start - $len ) ) {
					$next = mb_strtolower( (string) $list[ $i + 1 ][0] );
					$hit  = str_contains( $next, '-' ) ? null : self::lookup( $index, $lower, $next );
					if ( null !== $hit ) {
						$len = (int) $list[ $i + 1 ][1] + strlen( (string) $list[ $i + 1 ][0] ) - $start;
					}
				}
				// Bindestrich: „Akku-Staubsauger“ als Paar, sonst „Fahrrad-Regenjacke“ über das letzte Wort.
				if ( null === $hit && str_contains( $word, '-' ) ) {
					$bits = explode( '-', $lower );
					$hit  = 2 === count( $bits ) ? self::lookup( $index, $bits[0], $bits[1] ) : null;
					$hit  = $hit ?? self::lookup( $index, '', (string) end( $bits ) );
				}
				$hit = $hit ?? ( str_contains( $word, '-' ) ? null : self::lookup( $index, '', $lower ) );
				if ( null === $hit || in_array( $hit[2], $exclude, true ) || in_array( $lower, $exclude, true ) ) {
					continue;
				}
				// Wortschatz anderer Beiträge nie am Satzanfang (dort sind auch Eigenschaftswörter groß geschrieben).
				if ( $hit[1] >= 2 && self::sentence_start( $segment[0], $start ) ) {
					continue;
				}
				$found[] = array(
					'seg'    => $seg,
					'start'  => $start,
					'length' => $len,
					'para'   => $segment[1],
					'key'    => $hit[2],
					'query'  => $hit[0],
					'rank'   => $hit[1],
				);
			}
		}
		return $found;
	}

	/**
	 * Stellen für feste Begriffe der Redaktion (Wortlaut, Groß-/Kleinschreibung egal).
	 *
	 * @param list<array{0: string, 1: int}>              $segments Abschnitte.
	 * @param list<array{phrase: string, target: string}> $manual   Feste Begriffe.
	 * @return list<array{seg: int, start: int, length: int, para: int, key: string, query: string, rank: int}>
	 */
	public static function manual_matches( array $segments, array $manual ): array {
		$found = array();
		foreach ( $manual as $rank => $entry ) {
			$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( $entry['phrase'], '/' ) . '(?![\p{L}\p{N}])/iu';
			foreach ( $segments as $seg => $segment ) {
				if ( 0 !== $segment[1] && preg_match( $pattern, $segment[0], $m, PREG_OFFSET_CAPTURE ) ) {
					$found[] = array(
						'seg'    => $seg,
						'start'  => (int) $m[0][1],
						'length' => strlen( (string) $m[0][0] ),
						'para'   => $segment[1],
						'key'    => mb_strtolower( $entry['phrase'] ),
						'query'  => $entry['target'],
						'rank'   => (int) $rank,
					);
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Auswahl: bester Rang zuerst, dann früheste Stelle; je Absatz, Wort und Suchbegriff höchstens einmal.
	 *
	 * @param list<array{seg: int, start: int, length: int, para: int, key: string, query: string, rank: int}> $found Stellen.
	 * @param int                                                                                              $max   Höchstzahl.
	 * @return list<array{seg: int, start: int, length: int, para: int, key: string, query: string, rank: int}>
	 */
	public static function pick( array $found, int $max ): array {
		usort(
			$found,
			static fn( array $a, array $b ): int => array( $a['rank'], $a['seg'], $a['start'] ) <=> array( $b['rank'], $b['seg'], $b['start'] )
		);
		$picked = array();
		$paras  = array();
		$keys   = array();
		$query  = array();
		foreach ( $found as $hit ) {
			if ( count( $picked ) >= $max ) {
				break;
			}
			$q = mb_strtolower( $hit['query'] );
			if ( isset( $paras[ $hit['para'] ] ) || isset( $keys[ $hit['key'] ] ) || isset( $query[ $q ] ) ) {
				continue;
			}
			$paras[ $hit['para'] ] = true;
			$keys[ $hit['key'] ]   = true;
			$query[ $q ]           = true;
			$picked[]              = $hit;
		}
		return $picked;
	}

	/**
	 * Feste Begriffe aus dem Editor: eine Zeile je Link, „Begriff im Text | Suchbegriff oder ASIN“.
	 * Ohne „|“ wird nach dem Begriff selbst gesucht.
	 *
	 * @param string $raw Eingabe.
	 * @return list<array{phrase: string, target: string}>
	 */
	public static function parse_manual( string $raw ): array {
		$list = array();
		$lines = preg_split( '/\R/u', $raw );
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$bits   = array_map( 'trim', explode( '|', (string) $line, 2 ) );
			$phrase = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $bits[0] ) ) );
			$target = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $bits[1] ?? '' ) ) );
			if ( mb_strlen( $phrase ) < 2 ) {
				continue;
			}
			$list[] = array(
				'phrase' => mb_substr( $phrase, 0, 80 ),
				'target' => mb_substr( '' !== $target ? $target : $phrase, 0, 120 ),
			);
			if ( count( $list ) >= self::MAX_LINKS ) {
				break;
			}
		}
		return $list;
	}

	/**
	 * Feste Begriffe wieder als Text für das Eingabefeld.
	 *
	 * @param list<array{phrase: string, target: string}> $list Begriffe.
	 */
	public static function manual_text( array $list ): string {
		return implode(
			"\n",
			array_map(
				static fn( array $e ): string => $e['phrase'] === $e['target'] ? $e['phrase'] : $e['phrase'] . ' | ' . $e['target'],
				$list
			)
		);
	}

	/**
	 * Ist der Wert eine ASIN?
	 *
	 * @param string $value Wert.
	 */
	public static function is_asin( string $value ): bool {
		return 1 === preg_match( '/^(B0[A-Z0-9]{8}|\d{9}[\dX])$/', strtoupper( trim( $value ) ) );
	}

	/**
	 * Zieladresse: Amazon-Suche oder Produktseite einer ASIN, immer mit Partner-Tag.
	 *
	 * @param string $target Suchbegriff oder ASIN.
	 * @param string $tag    Partner-Tag.
	 */
	public static function url( string $target, string $tag ): string {
		$base = 'https://' . Request::MARKETPLACE;
		if ( self::is_asin( $target ) ) {
			return $base . '/dp/' . rawurlencode( strtoupper( trim( $target ) ) ) . '?tag=' . rawurlencode( $tag );
		}
		return $base . '/s?k=' . rawurlencode( $target ) . '&tag=' . rawurlencode( $tag );
	}

	/**
	 * Link im Text: Sternchen als Kennzeichnung (Erklärung im Werbehinweis der Seite), rel="sponsored nofollow".
	 *
	 * @param string $text Ankertext (schon escaped, aus dem HTML).
	 * @param string $url  Zieladresse.
	 */
	public static function link( string $text, string $url ): string {
		return '<a class="bid-textlink" href="' . esc_url( $url ) . '" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon" data-bid-box="' . self::BOX . '" data-bid-no-label title="' . esc_attr__( 'Anzeige: Partnerlink zu Amazon', 'bid-sources' ) . '">'
			. $text . '<sup class="bid-textlink__mark">*</sup><span class="screen-reader-text"> ' . esc_html__( '(Anzeige, Partnerlink zu Amazon)', 'bid-sources' ) . '</span></a>';
	}

	/**
	 * Gewählte Links ins HTML setzen.
	 *
	 * @param list<array{0: string, 1: int}>                                                                    $segments Abschnitte.
	 * @param list<array{seg: int, start: int, length: int, para: int, key: string, query: string, rank: int}> $picked   Auswahl.
	 * @param string                                                                                            $tag      Partner-Tag.
	 */
	public static function apply( array $segments, array $picked, string $tag ): string {
		usort( $picked, static fn( array $a, array $b ): int => array( $b['seg'], $b['start'] ) <=> array( $a['seg'], $a['start'] ) );
		foreach ( $picked as $hit ) {
			$text   = $segments[ $hit['seg'] ][0];
			$anchor = substr( $text, $hit['start'], $hit['length'] );
			$linked = substr( $text, 0, $hit['start'] ) . self::link( $anchor, self::url( $hit['query'], $tag ) ) . substr( $text, $hit['start'] + $hit['length'] );

			$segments[ $hit['seg'] ][0] = $linked;
		}
		return implode( '', array_column( $segments, 0 ) );
	}

	/**
	 * Alles in einem Schritt: Stellen suchen, auswählen, einsetzen.
	 *
	 * @param string                                      $html    HTML.
	 * @param array<string, array{0: string, 1: int}>     $index   Verzeichnis (automatische Auswahl).
	 * @param list<array{phrase: string, target: string}> $manual  Feste Begriffe (ersetzen die automatische Auswahl).
	 * @param string                                      $tag     Partner-Tag.
	 * @param int                                         $max     Höchstzahl.
	 * @param list<string>                                $exclude Ausgeschlossene Wörter.
	 * @return array{html: string, links: list<array{text: string, query: string, rank: int}>}
	 */
	public static function run( string $html, array $index, array $manual, string $tag, int $max, array $exclude = array() ): array {
		$max = max( 0, min( self::MAX_LINKS, $max ) );
		if ( '' === $tag || 0 === $max || '' === trim( $html ) ) {
			return array(
				'html'  => $html,
				'links' => array(),
			);
		}
		$segments = self::segments( $html );
		$found    = array() !== $manual ? self::manual_matches( $segments, $manual ) : self::matches( $segments, $index, $exclude );
		$picked   = self::pick( $found, $max );
		$links    = array();
		foreach ( $picked as $hit ) {
			$links[] = array(
				'text'  => html_entity_decode( substr( $segments[ $hit['seg'] ][0], $hit['start'], $hit['length'] ), ENT_QUOTES, 'UTF-8' ),
				'query' => $hit['query'],
				'rank'  => array() !== $manual ? -1 : $hit['rank'],
			);
		}
		return array(
			'html'  => array() === $picked ? $html : self::apply( $segments, $picked, $tag ),
			'links' => $links,
		);
	}

	/**
	 * Ausgeschlossene Wörter aus einer Eingabe (Komma oder Zeile getrennt, klein).
	 *
	 * @param string $raw Eingabe.
	 * @return list<string>
	 */
	public static function parse_exclude( string $raw ): array {
		$parts = preg_split( '/[,\n\r]+/u', mb_strtolower( $raw ), -1, PREG_SPLIT_NO_EMPTY );
		$parts = array_map( static fn( string $p ): string => trim( (string) preg_replace( '/\s+/u', ' ', $p ) ), is_array( $parts ) ? $parts : array() );
		return array_values( array_unique( array_filter( $parts, static fn( string $p ): bool => '' !== $p ) ) );
	}

	/**
	 * Einstellungen aus dem gespeicherten Wert, mit Standardwerten (an, 3 Links, Format „Brauch ich wirklich nicht“ ohne Links).
	 *
	 * @param mixed $stored Gespeicherter Wert.
	 * @return array{enabled: bool, max: int, exclude: list<string>, formats: list<string>}
	 */
	public static function settings( mixed $stored ): array {
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'enabled' => ! array_key_exists( 'enabled', $stored ) || ! empty( $stored['enabled'] ),
			'max'     => isset( $stored['max'] ) ? max( 0, min( self::MAX_LINKS, (int) $stored['max'] ) ) : self::MAX_LINKS,
			'exclude' => isset( $stored['exclude'] ) && is_array( $stored['exclude'] ) ? array_values( array_map( 'strval', $stored['exclude'] ) ) : array(),
			'formats' => isset( $stored['formats'] ) && is_array( $stored['formats'] ) ? array_values( array_map( 'strval', $stored['formats'] ) ) : array( 'brauch-ich-wirklich-nicht' ),
		);
	}
}
