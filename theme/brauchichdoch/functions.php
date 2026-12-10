<?php
/**
 * Theme-Funktionen: nur Darstellung, keine Geschäftslogik (ADR-0002).
 *
 * @package BrauchIchDoch\Theme
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Das Theme zeigt den Werbehinweis selbst im Fuß (Muster brauchichdoch/disclosure); bid-affiliate setzt dann keinen zweiten.
 */
add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'bid-disclosure' );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$version = (string) wp_get_theme()->get( 'Version' );
		wp_enqueue_style( 'brauchichdoch', get_stylesheet_uri(), array(), $version );
		wp_enqueue_script(
			'brauchichdoch-header',
			get_theme_file_uri( 'assets/js/header.js' ),
			array(),
			$version,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}
);

/**
 * Farbschema vor dem ersten Zeichnen setzen, damit die Seite nicht hell aufblitzt.
 *
 * Liest nur die lokale Auswahl des Browsers (localStorage `bid_color_scheme`: light oder dark).
 * Ohne Auswahl gilt „Automatisch“ nach der Geräteeinstellung. Kein Cookie, nichts geht an den Server.
 */
function brauchichdoch_color_scheme_script(): string {
	return "(function(){var d=document.documentElement,c='auto';try{c=localStorage.getItem('bid_color_scheme')||'auto';}catch(e){}"
		. "if(c!=='light'&&c!=='dark'){c='auto';}var m=window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches;"
		. "d.setAttribute('data-bid-scheme',c);d.setAttribute('data-bid-theme',c==='auto'?(m?'dark':'light'):c);d.classList.add('bid-js');})();";
}

add_action(
	'wp_head',
	static function (): void {
		wp_print_inline_script_tag( brauchichdoch_color_scheme_script() );
	},
	0
);

/**
 * Favicon und App-Icons aus dem Theme, solange im Customizer kein Website-Icon gesetzt ist.
 *
 * Auch auf der Anmeldeseite, damit der Browser-Tab dort das Markenzeichen zeigt.
 */
function brauchichdoch_print_icon_tags(): void {
	if ( has_site_icon() ) {
		return;
	}
	$base = get_theme_file_uri( 'assets/brand/' );
	// Google zeigt in den Suchergebnissen nur Icons, deren Kantenlänge ein Vielfaches von 48 px ist (oder SVG).
	printf( '<link rel="icon" href="%s" sizes="16x16 32x32 48x48" />' . "\n", esc_url( $base . 'favicon.ico' ) );
	foreach ( array( 48, 96, 192 ) as $size ) {
		printf( '<link rel="icon" href="%1$s" type="image/png" sizes="%2$dx%2$d" />' . "\n", esc_url( $base . 'icon-' . $size . '.png' ), (int) $size );
	}
	printf( '<link rel="icon" href="%s" type="image/svg+xml" />' . "\n", esc_url( $base . 'icon.svg' ) );
	printf( '<link rel="apple-touch-icon" href="%s" />' . "\n", esc_url( $base . 'apple-touch-icon.png' ) );
	printf( '<meta name="theme-color" content="%s" />' . "\n", esc_attr( '#FFD400' ) );
}
add_action( 'wp_head', 'brauchichdoch_print_icon_tags', 5 );
add_action( 'login_head', 'brauchichdoch_print_icon_tags', 5 );

/**
 * Anfragen an /favicon.ico, die WordPress beantwortet (keine Datei im Web-Root),
 * zeigen auf das Theme-Favicon statt auf das WordPress-Logo.
 */
add_action(
	'do_faviconico',
	static function (): void {
		if ( has_site_icon() ) {
			return;
		}
		wp_safe_redirect( get_theme_file_uri( 'assets/brand/favicon.ico' ) );
		exit;
	}
);

/**
 * Hinweis über Beiträgen mit Partnerlinks (Kennzeichnung als Werbung), nur Darstellung.
 *
 * Erkannt werden die Boxen aus bid-sources und Links mit rel="sponsored".
 *
 * @param string $content Inhalt.
 */
function brauchichdoch_has_partner_links( string $content ): bool {
	return str_contains( $content, 'data-bid-partner=' ) || 1 === preg_match( '/rel="[^"]*\bsponsored\b/', $content );
}

add_filter(
	'render_block_core/post-content',
	static function ( string $html ): string {
		if ( ! is_singular() || ! brauchichdoch_has_partner_links( $html ) ) {
			return $html;
		}
		// Textlinks tragen nur ein Sternchen; der Hinweis erklärt es dort, wo es auftaucht (Entscheidung des Inhabers vom 10.12.2026).
		$text = str_contains( $html, 'bid-textlink__mark' )
			? __( 'Anzeige: Dieser Beitrag enthält Partnerlinks, im Text mit * markiert. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'brauchichdoch' )
			: __( 'Anzeige: Dieser Beitrag enthält Partnerlinks. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.', 'brauchichdoch' );
		$note = '<p class="bid-ad-note">' . esc_html( $text ) . '</p>';
		// Hinweis in den Inhalts-Container setzen, nicht davor: Auf Beitragsseiten ist der Container eine Zelle im Raster aus Text und Seitenleiste.
		$inside = preg_replace( '/^(\s*<[a-z][^>]*>)/i', '$1' . $note, $html, 1, $count );
		return 1 === $count && is_string( $inside ) ? $inside : $note . $html;
	}
);

/**
 * Geschätzte Lesezeit in Minuten (rund 200 Wörter je Minute).
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_reading_minutes( WP_Post $post ): int {
	$words = str_word_count( wp_strip_all_tags( $post->post_content ), 0, 'ÄÖÜäöüß' );
	return max( 1, (int) ceil( $words / 200 ) );
}

/**
 * Erste Kategorie eines Inhalts (Taxonomie aus bid-catalog), sonst null.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_category( WP_Post $post ): ?WP_Term {
	$terms = taxonomy_exists( 'bid_category' ) ? get_the_terms( $post, 'bid_category' ) : false;
	return is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ? $terms[0] : null;
}

/**
 * Erstes Format eines Inhalts (Taxonomie aus bid-catalog), sonst leer.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_format( WP_Post $post ): string {
	$terms = taxonomy_exists( 'bid_format' ) ? get_the_terms( $post, 'bid_format' ) : false;
	return is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ? $terms[0]->name : '';
}

/**
 * Strich-Symbol als Inline-SVG (dekorativ). Unbekannte Namen ergeben einen Punkt.
 *
 * @param string $name Name.
 * @param int    $size Größe in Pixeln.
 */
function brauchichdoch_icon( string $name, int $size = 18 ): string {
	$paths = array(
		'need'       => 'M5 12l5 5 9-10',
		'smallmoney' => 'M12 3v18M17 7H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
		'treat'      => 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z',
		'combo'      => 'M4 7h16M4 12h16M4 17h16',
		'problem'    => 'M9 18h6M10 22h4M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z',
		'known'      => 'M12 8v5M12 16h.01M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0',
		'compare'    => 'M8 3v18M16 3v18M3 8h5M16 16h5',
		'season'     => 'M12 3v2M12 19v2M5 5l1.5 1.5M17.5 17.5L19 19M3 12h2M19 12h2M5 19l1.5-1.5M17.5 6.5L19 5M8 12a4 4 0 1 0 8 0 4 4 0 0 0-8 0',
		'clock'      => 'M12 7v5l3 2M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0',
		'no'         => 'M6 6l12 12M18 6L6 18',
		'search'     => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-4-4',
		'spark'      => 'M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6',
		'list'       => 'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01',
		'arrow'      => 'M5 12h14M13 6l6 6-6 6',
		'check'      => 'M5 12l5 5 9-10',
		'dot'        => 'M12 12h.01',
		'sun'        => 'M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4M8 12a4 4 0 1 0 8 0 4 4 0 0 0-8 0',
		'moon'       => 'M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z',
		'auto'       => 'M12 3a9 9 0 1 0 0 18zM3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0',
		'menu'       => 'M4 7h16M4 12h16M4 17h16',
		'close'      => 'M6 6l12 12M18 6L6 18',
		'chevron'    => 'M6 9l6 6 6-6',
	);
	$path  = $paths[ $name ] ?? $paths['dot'];
	return sprintf( '<svg class="bid-icon" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="%2$s"/></svg>', $size, esc_attr( $path ) );
}

/**
 * Symbol eines Formats anhand des Slugs; unbekannte Formate bekommen ein Listen-Symbol.
 *
 * @param string $slug Format-Slug.
 */
function brauchichdoch_format_icon( string $slug ): string {
	$map = array(
		'brauch-ich-doch'           => 'need',
		'kennst-du-das-schon'       => 'known',
		'kleines-geld'              => 'smallmoney',
		'goenn-ich-mir'             => 'treat',
		'ein-problem-eine-loesung'  => 'problem',
		'frueher-gebraucht'         => 'clock',
		'clever-kombiniert'         => 'combo',
		'teuer-oder-guenstig'       => 'compare',
		'brauch-ich-wirklich-nicht' => 'no',
		'was-taugt-das'             => 'search',
		'neu-entdeckt'              => 'spark',
		'jetzt-gerade'              => 'season',
		'dies-oder-das'             => 'compare',
	);
	return $map[ $slug ] ?? 'list';
}

/**
 * Format-Begriff eines Inhalts, sonst null.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_format_term( WP_Post $post ): ?WP_Term {
	$terms = taxonomy_exists( 'bid_format' ) ? get_the_terms( $post, 'bid_format' ) : false;
	return is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ? $terms[0] : null;
}

/**
 * Slug der Produktwelt eines Inhalts (für die Farbe der Textkachel), sonst leer.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_world_slug( WP_Post $post ): string {
	if ( 'bid_world' === $post->post_type ) {
		return $post->post_name;
	}
	$world = function_exists( 'bid_catalog_world_of_post' ) ? bid_catalog_world_of_post( $post->ID ) : null;
	return is_array( $world ) ? (string) ( $world['slug'] ?? '' ) : '';
}

/**
 * Farbklasse einer Produktwelt: eine von sechs ruhigen Flächenfarben, fest aus dem Slug abgeleitet.
 *
 * @param string $world_slug Slug der Welt, leer für die neutrale Fläche.
 */
function brauchichdoch_tint( string $world_slug ): string {
	return '' === $world_slug ? 'bid-tint-0' : 'bid-tint-' . ( 1 + crc32( $world_slug ) % 6 );
}

/**
 * Kernsatz eines Inhalts: gepflegt (bid-core), sonst erster Satz des Auszugs, sonst der Titel. Reiner Text.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_kernsatz( WP_Post $post ): string {
	$text = function_exists( 'bid_core_kernsatz' ) ? bid_core_kernsatz( $post->ID ) : '';
	if ( '' === $text ) {
		$excerpt = trim( wp_strip_all_tags( get_the_excerpt( $post ) ) );
		$text    = 1 === preg_match( '/^(.+?[.!?])(\s|$)/u', $excerpt, $match ) ? $match[1] : $excerpt;
	}
	return '' !== $text ? $text : get_the_title( $post );
}

/**
 * Titel ohne vorangestellten Formatnamen (ohne WordPress testbar). Das Format steht schon als Etikett darüber,
 * „Dies oder das? Heißluftfritteuse oder einfach der Backofen“ wird so zu „Heißluftfritteuse oder einfach der Backofen?“.
 * Endet das Format mit „?“ und bleibt „A oder B“ übrig, wird daraus eine Frage. Der gespeicherte Titel (SEO-Titel, Browser-Tab) bleibt.
 *
 * @param string $title  Gespeicherter Titel.
 * @param string $format Name des Formats, z. B. „Dies oder das?“.
 */
function brauchichdoch_strip_format( string $title, string $format ): string {
	$format = trim( $format );
	if ( '' === $format ) {
		return $title;
	}
	$core = rtrim( $format, ' ?!:.' );
	if ( 1 !== preg_match( '/^' . preg_quote( $core, '/' ) . '[?!:.]*\s+(.{3,})$/iu', trim( $title ), $match ) ) {
		return $title;
	}
	$rest = trim( $match[1] );
	$rest = mb_strtoupper( mb_substr( $rest, 0, 1 ) ) . mb_substr( $rest, 1 );
	// Aus „A oder B“ wird wieder eine Frage, wie es das Format verspricht.
	if ( str_ends_with( $format, '?' ) && str_contains( $rest, ' oder ' ) && 1 !== preg_match( '/[?!.…]$/u', $rest ) ) {
		$rest .= '?';
	}
	return $rest;
}

/**
 * Titel für Karten, Zeilen und die Beitragsüberschrift: ohne den Formatnamen davor. Reiner Text.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_display_title( WP_Post $post ): string {
	return brauchichdoch_strip_format( get_the_title( $post ), brauchichdoch_format( $post ) );
}

/**
 * Fazit-Stempel eines Inhalts aus bid-core („Brauch ich doch!“, „Brauch ich nicht“, „Kommt drauf an“), sonst null.
 *
 * @param WP_Post $post Inhalt.
 * @return array{key: string, label: string}|null
 */
function brauchichdoch_verdict( WP_Post $post ): ?array {
	if ( ! function_exists( 'bid_core_verdict' ) ) {
		return null;
	}
	$verdict = bid_core_verdict( $post->ID );
	return is_array( $verdict ) ? $verdict : null;
}

/**
 * Stempel als kleines, gedrehtes Etikett (Karten). Ausgabe ist escaped, leer ohne Stempel.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_stamp( WP_Post $post ): string {
	$verdict = brauchichdoch_verdict( $post );
	if ( null === $verdict ) {
		return '';
	}
	return '<span class="bid-stamp bid-stamp--' . esc_attr( $verdict['key'] ) . '">'
		. '<span class="screen-reader-text">' . esc_html__( 'Fazit:', 'brauchichdoch' ) . ' </span>' . esc_html( $verdict['label'] ) . '</span>';
}

/**
 * Textkachel statt Bild: Format mit Symbol und Kernsatz auf der Farbe der Welt. Ausgabe ist escaped.
 *
 * @param WP_Post $post  Inhalt.
 * @param string  $extra Zusätzliche Klasse.
 */
function brauchichdoch_tile( WP_Post $post, string $extra = '' ): string {
	$format = brauchichdoch_format_term( $post );
	$world  = brauchichdoch_world_slug( $post );
	// Gestaltungsvariante 1–4 fest aus der Beitrags-ID: Lage von Symbol und gelbem Akzent wechseln, damit Kacheln nebeneinander nicht gleich aussehen.
	$class = trim( 'bid-tile bid-tile--v' . ( 1 + $post->ID % 4 ) . ' ' . brauchichdoch_tint( $world ) . ' ' . $extra );
	$deco  = '<span class="bid-tile__deco" aria-hidden="true"><span class="bid-tile__accent"></span>'
		. brauchichdoch_icon( null !== $format ? brauchichdoch_format_icon( $format->slug ) : 'spark', 160 ) . '</span>';
	$label = null !== $format
		? '<span class="bid-tile__format">' . brauchichdoch_icon( brauchichdoch_format_icon( $format->slug ) ) . esc_html( $format->name ) . '</span>'
		: '<span class="bid-tile__format"></span>';
	return '<span class="' . esc_attr( $class ) . '">' . $deco . $label
		/* translators: %s: Kernsatz des Beitrags. */
		. '<span class="bid-tile__quote">' . esc_html( sprintf( __( '„%s“', 'brauchichdoch' ), brauchichdoch_kernsatz( $post ) ) ) . '</span>'
		. brauchichdoch_stamp( $post ) . '</span>';
}

/**
 * Bild einer Produktwelt (eigenes Beitragsbild der Welt), sonst leer.
 *
 * @param int    $world_id Welt.
 * @param string $size     Bildgröße.
 * @param bool   $eager    Oben auf der Seite.
 */
function brauchichdoch_world_image( int $world_id, string $size = 'large', bool $eager = false ): string {
	if ( $world_id <= 0 || ! has_post_thumbnail( $world_id ) ) {
		return '';
	}
	return (string) get_the_post_thumbnail( $world_id, $size, $eager ? array( 'fetchpriority' => 'high' ) : array( 'loading' => 'lazy' ) );
}

/**
 * Anriss ohne den Satz, der schon als Kernsatz in der Kachel steht.
 *
 * @param string $text     Anriss.
 * @param string $sentence Kernsatz.
 */
function brauchichdoch_without_lead_sentence( string $text, string $sentence ): string {
	$sentence = trim( $sentence );
	if ( '' === $sentence || ! str_starts_with( $text, $sentence ) ) {
		return $text;
	}
	return trim( substr( $text, strlen( $sentence ) ) );
}

/**
 * Aufmacher-Karte: Bild der Welt (falls vorhanden) oder Textkachel, dazu Titel, Anriss und Meta-Zeile. Ausgabe ist escaped.
 *
 * Beiträge selbst haben kein Bild (Entscheidung vom 01.12.2026). Das Bild gehört zur Welt.
 *
 * @param WP_Post $post    Inhalt.
 * @param string  $eyebrow Überzeile.
 * @param bool    $image   Bild der Welt zeigen, wenn es eines gibt.
 */
function brauchichdoch_lead_card( WP_Post $post, string $eyebrow, bool $image = false ): string {
	$world = function_exists( 'bid_catalog_world_of_post' ) ? bid_catalog_world_of_post( $post->ID ) : null;
	$media = $image && is_array( $world ) ? brauchichdoch_world_image( (int) $world['id'], 'large', true ) : '';
	$text  = trim( wp_strip_all_tags( get_the_excerpt( $post ) ) );
	if ( '' === $media ) {
		// Ohne Bild: kompakte Textkachel, und der Kernsatz steht nicht noch einmal im Anriss.
		$text  = brauchichdoch_without_lead_sentence( $text, brauchichdoch_kernsatz( $post ) );
		$media = brauchichdoch_tile( $post, 'bid-card__media bid-tile--lead' );
	} else {
		$media = '<span class="bid-card__media bid-card__media--photo">' . wp_kses_post( $media ) . brauchichdoch_stamp( $post ) . '</span>';
	}
	$label = trim( $eyebrow . ( '' !== brauchichdoch_format( $post ) ? ' · ' . brauchichdoch_format( $post ) : '' ) );
	return '<a class="bid-lead-card" data-bid-item="p' . (int) $post->ID . '" href="' . esc_url( (string) get_permalink( $post ) ) . '">' . $media
		. '<span class="bid-card__body">'
		. '<span class="bid-eyebrow bid-eyebrow--ink">' . esc_html( $label ) . '</span>'
		. '<strong class="bid-lead-card__title">' . esc_html( brauchichdoch_display_title( $post ) ) . '</strong>'
		. ( '' !== $text ? '<span class="bid-card__excerpt">' . esc_html( wp_trim_words( $text, 26 ) ) . '</span>' : '' )
		. '<span class="bid-card__meta">' . esc_html( brauchichdoch_meta( $post ) ) . '</span>'
		. '</span></a>';
}

/**
 * Kopf eines Abschnitts: Überzeile, Überschrift, optional Text und Link. Ausgabe ist escaped.
 *
 * @param string $id      ID der Überschrift.
 * @param string $eyebrow Überzeile.
 * @param string $title   Überschrift.
 * @param string $lead    Text daneben.
 * @param string $url     Link.
 * @param string $label   Linktext.
 */
function brauchichdoch_section_head( string $id, string $eyebrow, string $title, string $lead = '', string $url = '', string $label = '' ): string {
	$html = '<div class="bid-section__head"><div class="bid-section__titles">'
		. ( '' !== $eyebrow ? '<p class="bid-eyebrow">' . esc_html( $eyebrow ) . '</p>' : '' )
		. '<h2 id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h2></div>';
	if ( '' !== $lead ) {
		$html .= '<p class="bid-section__lead">' . esc_html( $lead ) . '</p>';
	}
	if ( '' !== $url && '' !== $label ) {
		$html .= '<a class="bid-section__link" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}
	return $html . '</div>';
}

/**
 * Veröffentlichte Produktwelt einer Kategorie, sonst null.
 *
 * @param WP_Term $term Kategorie.
 * @return array{id: int, slug: string, title: string, tagline: string, url: string, status: string}|null
 */
function brauchichdoch_world_of_term( WP_Term $term ): ?array {
	if ( ! function_exists( 'bid_catalog_worlds' ) || ! function_exists( 'bid_catalog_categories' ) ) {
		return null;
	}
	foreach ( bid_catalog_worlds() as $world ) {
		foreach ( bid_catalog_categories( (int) $world['id'] ) as $category ) {
			if ( (int) $category['id'] === $term->term_id ) {
				return $world;
			}
		}
	}
	return null;
}

/**
 * Hauptkategorien einer Welt (ohne Unterkategorien).
 *
 * @param int $world_id Welt.
 * @return list<array{id: int, slug: string, name: string, parent: int, url: string}>
 */
function brauchichdoch_top_categories( int $world_id ): array {
	$all = function_exists( 'bid_catalog_categories' ) ? bid_catalog_categories( $world_id ) : array();
	return array_values( array_filter( $all, static fn( array $c ): bool => 0 === (int) $c['parent'] && '' !== $c['url'] ) );
}

/**
 * Meta-Zeile eines Inhalts: Kategorie und Lesezeit.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_meta( WP_Post $post ): string {
	$category = brauchichdoch_category( $post );
	$meta     = null !== $category ? array( $category->name ) : array();
	// Auf der Startseite ohne Lesezeit (Wunsch von E, 06.12.2026).
	if ( ! is_front_page() ) {
		/* translators: %d: Minuten. */
		$meta[] = sprintf( __( '%d Min.', 'brauchichdoch' ), brauchichdoch_reading_minutes( $post ) );
	}
	return implode( ' · ', $meta );
}

/**
 * Eine Beitragskarte: Textkachel (Beiträge haben kein Bild), Titel, Anriss, Meta-Zeile. Ausgabe ist escaped.
 *
 * @param WP_Post $post  Inhalt.
 * @param string  $extra Zusätzliche Klasse.
 */
function brauchichdoch_card( WP_Post $post, string $extra = '' ): string {
	return '<li class="' . esc_attr( trim( 'bid-card ' . $extra ) ) . '" data-bid-world="' . esc_attr( brauchichdoch_world_slug( $post ) ) . '" data-bid-item="p' . (int) $post->ID . '"><a href="' . esc_url( (string) get_permalink( $post ) ) . '">'
		. brauchichdoch_tile( $post, 'bid-card__media' )
		. '<span class="bid-card__body">'
		. '<strong class="bid-card__title">' . esc_html( brauchichdoch_display_title( $post ) ) . '</strong>'
		. '<span class="bid-card__excerpt">' . esc_html( wp_trim_words( get_the_excerpt( $post ), 20 ) ) . '</span>'
		. '<span class="bid-card__meta">' . esc_html( brauchichdoch_meta( $post ) ) . '</span>'
		. '</span></a></li>';
}

/**
 * Eine Listenzeile: Format, Titel, Meta-Zeile, Pfeil. Ausgabe ist escaped.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_row( WP_Post $post ): string {
	$format = brauchichdoch_format_term( $post );
	$icon   = brauchichdoch_icon( null !== $format ? brauchichdoch_format_icon( $format->slug ) : 'spark', 22 );
	return '<li class="bid-row" data-bid-item="p' . (int) $post->ID . '"><a href="' . esc_url( (string) get_permalink( $post ) ) . '">'
		. '<span class="bid-row__badge ' . esc_attr( brauchichdoch_tint( brauchichdoch_world_slug( $post ) ) ) . '" aria-hidden="true">' . $icon . '</span>'
		. '<span class="bid-row__text">'
		. ( null !== $format ? '<span class="bid-row__format">' . esc_html( $format->name ) . '</span>' : '' )
		. '<strong class="bid-row__title">' . esc_html( brauchichdoch_display_title( $post ) ) . '</strong>'
		. '<span class="bid-row__meta">' . esc_html( brauchichdoch_meta( $post ) ) . '</span>'
		. '</span><span class="bid-row__go">' . brauchichdoch_icon( 'arrow', 18 ) . '</span></a></li>';
}

/**
 * Beitragsliste: die ersten drei als Karten, die übrigen als Zeilen. Ausgabe ist escaped.
 *
 * @param WP_Post[] $posts Inhalte.
 * @param int       $cards Anzahl Karten.
 * @param string[]  $extra Weitere fertige, escapte Karten (li), die zwischen die Beitragskarten kommen.
 */
function brauchichdoch_post_list( array $posts, int $cards = 3, array $extra = array() ): string {
	if ( array() === $posts ) {
		return '';
	}
	$items = array();
	foreach ( array_slice( $posts, 0, $cards ) as $post ) {
		$items[] = brauchichdoch_card( $post );
	}
	// Fremde Karten (z. B. Produkt-Kacheln, als Anzeige gekennzeichnet) an versetzten Stellen einstreuen: Mitte der 1. Reihe, rechts in der 2., links in der 3.
	foreach ( array_values( $extra ) as $index => $card ) {
		array_splice( $items, min( count( $items ), array( 1, 5, 6, 10 )[ $index ] ?? count( $items ) ), 0, array( $card ) );
	}
	$html = '<ul class="bid-card-grid">' . implode( '', $items ) . '</ul>';
	$rest = array_slice( $posts, $cards );
	if ( array() !== $rest ) {
		$html .= '<ul class="bid-rows">';
		foreach ( $rest as $post ) {
			$html .= brauchichdoch_row( $post );
		}
		$html .= '</ul>';
	}
	return $html;
}

/**
 * Inhalte nach Beliebtheit ordnen, wenn bid-affiliate das anbietet (Filter `bid_popularity_order`, ADR-0015).
 * Ohne Plugin, ohne Daten oder abgeschaltet bleibt die Reihenfolge unverändert.
 *
 * @param WP_Post[] $posts   Inhalte in redaktioneller Reihenfolge.
 * @param string    $context Stelle, z. B. hero.
 * @return WP_Post[]
 */
function brauchichdoch_by_popularity( array $posts, string $context ): array {
	$by_key = array();
	foreach ( $posts as $post ) {
		$by_key[ 'p' . $post->ID ] = $post;
	}
	$order = apply_filters( 'bid_popularity_order', array_keys( $by_key ), $context );
	if ( ! is_array( $order ) ) {
		return array_values( $posts );
	}
	$sorted = array();
	foreach ( $order as $key ) {
		if ( is_string( $key ) && isset( $by_key[ $key ] ) ) {
			$sorted[] = $by_key[ $key ];
			unset( $by_key[ $key ] );
		}
	}
	return array_merge( $sorted, array_values( $by_key ) );
}

/**
 * Aufmacher der Startseite: der neueste Inhalt oder, wenn die Sortierung nach Beliebtheit dafür an ist und genug
 * Daten da sind, der meistgeklickte der 12 neuesten. „Neu bei uns“ lässt ihn aus.
 */
function brauchichdoch_front_lead(): ?WP_Post {
	static $lead = false;
	if ( false !== $lead ) {
		return $lead;
	}
	$candidates = array_values(
		array_filter(
			get_posts(
				array(
					'post_type'        => brauchichdoch_content_types(),
					'numberposts'      => 12,
					'suppress_filters' => false,
				)
			),
			'brauchichdoch_is_listable'
		)
	);
	$candidates = brauchichdoch_by_popularity( $candidates, 'hero' );
	$lead       = $candidates[0] ?? null;
	return $lead;
}

/**
 * Entdecken-Karten aus bid-advisor in der Theme-Darstellung (mit Textkachel).
 */
add_filter(
	'bid_advisor_card',
	static function ( mixed $html, mixed $item ): mixed {
		$post = is_array( $item ) ? get_post( (int) ( $item['id'] ?? 0 ) ) : null;
		return $post instanceof WP_Post ? brauchichdoch_card( $post ) : $html;
	},
	10,
	2
);

/**
 * Inhaltstypen für Listen (aus bid-catalog, sonst nur Beiträge).
 *
 * @return string[]
 */
function brauchichdoch_content_types(): array {
	return function_exists( 'bid_catalog_content_types' ) ? bid_catalog_content_types() : array( 'post' );
}

/**
 * Ob ein Inhalt öffentlich gezeigt werden darf: ohne Welt oder in einer veröffentlichten Welt.
 *
 * @param WP_Post $post Inhalt.
 */
function brauchichdoch_is_listable( WP_Post $post ): bool {
	if ( ! function_exists( 'bid_catalog_world_of_post' ) || ! function_exists( 'bid_catalog_world_partners' ) ) {
		return true;
	}
	// Ohne Welt (null) frei; mit Welt nur, wenn sie veröffentlicht ist.
	return null === bid_catalog_world_partners( $post->ID ) || null !== bid_catalog_world_of_post( $post->ID );
}

/**
 * Markenfläche für Köpfe ohne Bild (Unterkategorien, Welten ohne Bild): Fläche in der Farbe der Welt,
 * Punktraster, das Wort groß gesetzt und der gelbe „Brauch ich nicht doch!“-Sticker. Rein dekorativ (aria-hidden),
 * keine Fotos, keine externen Ressourcen. Ausgabe ist escaped.
 *
 * @param string $word       Großes Wort (Name der Kategorie oder Welt).
 * @param string $world_slug Slug der Welt für die Flächenfarbe, leer für neutral.
 */
function brauchichdoch_brand_panel( string $word, string $world_slug = '' ): string {
	return '<div class="bid-head__brand ' . esc_attr( brauchichdoch_tint( $world_slug ) ) . '" aria-hidden="true">'
		. '<span class="bid-head__sticker"><span>' . esc_html__( 'Brauch ich', 'brauchichdoch' ) . '</span>'
		. '<s>' . esc_html__( 'nicht', 'brauchichdoch' ) . '</s>'
		. '<strong>' . esc_html__( 'doch!', 'brauchichdoch' ) . '</strong></span>'
		. '<span class="bid-head__word">' . esc_html( $word ) . '</span>'
		. '</div>';
}

/**
 * Zwischenüberschriften (h2) eines Beitrags mit Sprungziel, für „In diesem Beitrag“.
 * Das Sprungziel ist eine vorhandene id oder der Text als Slug; brauchichdoch_heading_ids() setzt dieselben ids in den Text.
 *
 * @param WP_Post $post Inhalt.
 * @return array<int, array{id: string, text: string}>
 */
function brauchichdoch_headings( WP_Post $post ): array {
	if ( ! preg_match_all( '/<h2\b([^>]*)>(.*?)<\/h2>/is', $post->post_content, $matches, PREG_SET_ORDER ) ) {
		return array();
	}
	$seen = array();
	$list = array();
	foreach ( $matches as $hit ) {
		$text = trim( wp_strip_all_tags( $hit[2] ) );
		if ( '' === $text ) {
			continue;
		}
		$list[] = array(
			'id'   => brauchichdoch_heading_id( $hit[1], $text, $seen ),
			'text' => $text,
		);
	}
	return $list;
}

/**
 * Sprungziel einer Überschrift: vorhandene id, sonst eindeutiger Slug aus dem Text.
 *
 * @param string             $attrs Attribute des h2.
 * @param string             $text  Text der Überschrift.
 * @param array<string, int> $seen  Bereits vergebene ids (wird ergänzt).
 */
function brauchichdoch_heading_id( string $attrs, string $text, array &$seen ): string {
	if ( preg_match( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $attrs, $found ) ) {
		$id = $found[1];
	} else {
		$id = sanitize_title( $text );
		$id = '' === $id ? 'abschnitt' : $id;
	}
	$seen[ $id ] = ( $seen[ $id ] ?? 0 ) + 1;
	return $seen[ $id ] > 1 ? $id . '-' . $seen[ $id ] : $id;
}

/**
 * Gibt Zwischenüberschriften im Beitragstext ein Sprungziel, damit „In diesem Beitrag“ dorthin springt.
 * Nur im Hauptinhalt einzelner Beiträge; nur h2 ohne eigene id bekommen eine.
 *
 * @param string $content Beitragstext.
 */
function brauchichdoch_heading_ids( string $content ): string {
	if ( ! is_singular( brauchichdoch_content_types() ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$post = get_post();
	if ( ! $post instanceof WP_Post ) {
		return $content;
	}
	$ids = array();
	foreach ( brauchichdoch_headings( $post ) as $heading ) {
		$ids[ $heading['text'] ] = $heading['id'];
	}
	return (string) preg_replace_callback(
		'/<h2\b([^>]*)>(.*?)<\/h2>/is',
		static function ( array $hit ) use ( $ids ): string {
			$text = trim( wp_strip_all_tags( $hit[2] ) );
			if ( ! isset( $ids[ $text ] ) || preg_match( '/\bid\s*=/i', $hit[1] ) ) {
				return $hit[0];
			}
			return '<h2' . $hit[1] . ' id="' . esc_attr( $ids[ $text ] ) . '">' . $hit[2] . '</h2>';
		},
		$content
	);
}
add_filter( 'the_content', 'brauchichdoch_heading_ids', 30 );

/**
 * Langer Text unten auf der Startseite als Magazin-Strecke: Einleitung (h2 und erste Absätze) groß neben dem
 * „Brauch ich nicht doch!“-Stempel, jeder h3-Abschnitt als nummerierte Karte. Abschnitte mit Liste werden breit,
 * der letzte Abschnitt ist dunkel abgesetzt. Ohne h3 bleibt es beim schlichten Text. Erwartet bereits gefiltertes HTML.
 *
 * @param string $html Text (z. B. aus the_content oder wp_kses_post).
 */
function brauchichdoch_front_copy( string $html ): string {
	$parts = preg_split( '/(?=<h3\b)/i', trim( $html ) );
	if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
		return '<div class="bid-section bid-text">' . $html . '</div>';
	}
	$intro = (string) array_shift( $parts );
	$last  = count( $parts ) - 1;
	$cards = '';
	foreach ( $parts as $index => $part ) {
		$class  = 'bid-copy__card';
		$class .= 1 === preg_match( '/<(ul|ol)\b/i', $part ) ? ' bid-copy__card--wide' : '';
		$class .= $index === $last ? ' bid-copy__card--ink' : '';
		$cards .= '<li class="' . esc_attr( $class ) . '"><span class="bid-copy__num" aria-hidden="true">' . esc_html( sprintf( '%02d', $index + 1 ) ) . '</span>'
			. '<div class="bid-copy__body">' . $part . '</div></li>';
	}
	return '<div class="bid-section bid-copy">'
		. '<div class="bid-copy__intro"><div class="bid-copy__lead">' . $intro . '</div>'
		. '<div class="bid-copy__stamp" aria-hidden="true"><span>' . esc_html__( 'Brauch ich', 'brauchichdoch' ) . '</span>'
		. '<s>' . esc_html__( 'nicht', 'brauchichdoch' ) . '</s><strong>' . esc_html__( 'doch!', 'brauchichdoch' ) . '</strong></div></div>'
		. '<ol class="bid-copy__grid">' . $cards . '</ol></div>';
}

/**
 * Seite „Über uns“ als Magazin-Strecke: Einleitung groß, jeder h2-Abschnitt eine nummerierte Karte.
 * Abschnitte mit Liste und der letzte Abschnitt laufen über die ganze Breite, der letzte ist dunkel.
 * Ohne h2 bleibt der Text, wie er ist. Erwartet bereits gefiltertes HTML.
 *
 * @param string $html Text aus the_content.
 */
function brauchichdoch_about_copy( string $html ): string {
	$parts = preg_split( '/(?=<h2\b)/i', trim( $html ) );
	if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
		return $html;
	}
	$intro = trim( (string) array_shift( $parts ) );
	$last  = count( $parts ) - 1;
	$wide  = brauchichdoch_about_wide( $parts );
	$cards = '';
	foreach ( $parts as $index => $part ) {
		$class  = 'bid-copy__card';
		$class .= $wide[ $index ] ? ' bid-copy__card--wide' : '';
		$class .= $index === $last ? ' bid-copy__card--ink' : '';
		$cards .= '<li class="' . esc_attr( $class ) . '"><span class="bid-copy__num" aria-hidden="true">' . esc_html( sprintf( '%02d', $index + 1 ) ) . '</span>'
			. '<div class="bid-copy__body">' . $part . '</div></li>';
	}
	$lead = '' !== $intro ? '<div class="bid-copy__lead bid-about-copy__lead">' . $intro . '</div>' : '';
	return '<div class="bid-copy bid-about-copy">' . $lead . '<ol class="bid-copy__grid">' . $cards . '</ol></div>';
}

/**
 * Welche Karten der Über-uns-Strecke über die ganze Breite laufen: Abschnitte mit Liste, der letzte Abschnitt
 * und ein schmaler Abschnitt, der sonst allein in seiner Reihe stünde (ungerade Folge schmaler Karten).
 * So bleibt rechts nie eine leere halbe Reihe, egal in welcher Reihenfolge die Abschnitte im Editor stehen.
 *
 * @param string[] $parts Abschnitte (je ab einer h2).
 * @return bool[] Je Abschnitt: breit oder nicht.
 */
function brauchichdoch_about_wide( array $parts ): array {
	$last = count( $parts ) - 1;
	$wide = array();
	foreach ( array_values( $parts ) as $index => $part ) {
		$wide[] = $index === $last || 1 === preg_match( '/<(ul|ol)\b/i', $part );
	}
	$run = array();
	foreach ( $wide as $index => $is_wide ) {
		if ( ! $is_wide ) {
			$run[] = $index;
		}
		if ( ( $is_wide || $index === $last ) && array() !== $run ) {
			if ( 1 === count( $run ) % 2 ) {
				$wide[ (int) end( $run ) ] = true;
			}
			$run = array();
		}
	}
	return $wide;
}

add_filter(
	'render_block_core/post-content',
	static function ( string $html, array $block ): string {
		$class = (string) ( $block['attrs']['className'] ?? '' );
		if ( ! str_contains( $class, 'bid-about__body' ) ) {
			return $html;
		}
		// Inhalt im Container umbauen, der Container (mit Klasse) bleibt.
		if ( 1 !== preg_match( '/^(\s*<div\b[^>]*>)(.*)(<\/div>\s*)$/is', $html, $found ) ) {
			return $html;
		}
		return $found[1] . brauchichdoch_about_copy( $found[2] ) . $found[3];
	},
	20,
	2
);

/**
 * Eine gekennzeichnete Produktkarte (bid-sources) in einen Entdecken-Bereich mischen, an die zweite Stelle.
 * Damit die Reihen à 3 voll bleiben, fällt bei 3 oder 6 Beiträgen der letzte weg. Passend zum Bereich, wenn
 * bid-sources das anbietet, sonst aus den Top-Listen. Ohne Plugin oder Daten bleibt die Liste unverändert.
 * Redaktion bleibt die Hauptsache: höchstens eine Anzeige je Bereich (Design-Schärfung, 08.12.2026).
 *
 * @param string[] $cards Fertige Karten (li).
 * @param string   $slug  Bereich.
 * @return string[]
 */
function brauchichdoch_mix_area_products( array $cards, string $slug ): array {
	if ( count( $cards ) < 2 ) {
		return $cards;
	}
	if ( function_exists( 'bid_sources_amazon_area_cards' ) ) {
		$products = (array) bid_sources_amazon_area_cards( $slug, 1 );
	} elseif ( function_exists( 'bid_sources_amazon_front_cards' ) ) {
		$products = (array) bid_sources_amazon_front_cards( 1 );
	} else {
		$products = array();
	}
	$products = array_values( array_filter( $products, 'is_string' ) );
	if ( array() === $products ) {
		return $cards;
	}
	if ( 0 === count( $cards ) % 3 ) {
		array_pop( $cards );
	}
	array_splice( $cards, 1, 0, array( $products[0] ) );
	// Amazon-Hinweis direkt unter dem Bereich, über die ganze Breite.
	if ( function_exists( 'bid_sources_amazon_disclosure_text' ) ) {
		$cards[] = '<li class="bid-discover__note">' . bid_sources_amazon_disclosure_text() . '</li>';
	}
	return $cards;
}

/**
 * Auf der Startseite fehlt der Entdecken-Bereich „Neu bei uns“: „Frisch erschienen“ zeigt dieselben Beiträge.
 *
 * @param mixed $active Aktiv laut Einstellung.
 * @param mixed $slug   Schlüssel des Bereichs.
 */
function brauchichdoch_front_area_active( mixed $active, mixed $slug ): bool {
	return (bool) $active && 'neu' !== $slug;
}

/**
 * Reiter für Entdecken auf der Startseite (nur dort; ohne JavaScript stehen alle Bereiche untereinander).
 */
add_action(
	'wp_enqueue_scripts',
	static function (): void {
		if ( ! is_front_page() ) {
			return;
		}
		wp_enqueue_script(
			'brauchichdoch-front',
			get_theme_file_uri( 'assets/js/front.js' ),
			array(),
			(string) wp_get_theme()->get( 'Version' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}
);
