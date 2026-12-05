<?php
/**
 * Produktregale je Kategorie (nur Amazon).
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use WP_Term;

/**
 * Ein Regal zeigt „Passende Produkte“ zu einer Kategorie (`bid_category`).
 *
 * Inhalt eines Regals: fest gewählte Produkte zuerst, danach die Treffer der automatischen Suche
 * (Suchbegriffe je Kategorie, täglich neu). Ausgeblendete Produkte kommen nicht wieder.
 * Eigene Vorlage nur für Amazon, ohne Preis, Link direkt zu Amazon (ADR-0003). Ohne gültige Daten
 * oder wenn Amazon nicht freigegeben ist, wird nichts ausgegeben.
 */
final class Shelf {

	public const TAXONOMY      = 'bid_category';
	public const META_PINNED   = 'bid_amazon_shelf';
	public const META_AUTO     = 'bid_amazon_shelf_auto';
	public const META_HIDDEN   = 'bid_amazon_shelf_hidden';
	public const META_KEYWORDS = 'bid_amazon_shelf_keywords';
	public const META_FILLED   = 'bid_amazon_shelf_filled';
	public const SHORTCODE     = 'bid_amazon_regal';
	public const HOOK          = 'bid_amazon_shelves';
	public const MAX_STORED    = 24;
	public const MAX_SHOWN     = 8;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( self::HOOK, array( self::class, 'refresh_all' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Tägliche Suche einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 900, 'daily', self::HOOK );
		}
	}

	/**
	 * Tägliche Suche entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Bereinigte ASIN-Liste aus einem gespeicherten Wert, ohne Doppelte.
	 *
	 * @param mixed $value Liste oder Text mit Kommas.
	 * @return list<string>
	 */
	public static function asin_list( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		$list = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			$asin = Parser::asin( $item );
			if ( '' !== $asin ) {
				$list[ $asin ] = $asin;
			}
		}
		return array_values( $list );
	}

	/**
	 * Reihenfolge im Regal: feste zuerst, dann automatische, ohne ausgeblendete und Doppelte.
	 *
	 * @param string[] $pinned Feste Produkte.
	 * @param string[] $auto   Automatische Treffer.
	 * @param string[] $hidden Ausgeblendet.
	 * @param int      $max    Höchstzahl.
	 * @return list<string>
	 */
	public static function combine( array $pinned, array $auto, array $hidden, int $max ): array {
		$list = array();
		foreach ( array_merge( $pinned, $auto ) as $asin ) {
			if ( ! in_array( $asin, $hidden, true ) || in_array( $asin, $pinned, true ) ) {
				$list[ $asin ] = $asin;
			}
		}
		return array_slice( array_values( $list ), 0, max( 0, $max ) );
	}

	/**
	 * Suchbegriffe bereinigen (eine Zeile, höchstens 120 Zeichen).
	 *
	 * @param mixed $keywords Eingabe.
	 */
	public static function clean_keywords( mixed $keywords ): string {
		$keywords = is_string( $keywords ) ? wp_strip_all_tags( $keywords ) : '';
		return mb_substr( trim( (string) preg_replace( '/\s+/', ' ', $keywords ) ), 0, 120 );
	}

	/**
	 * Liste aus Term-Meta.
	 *
	 * @param int    $term_id Kategorie.
	 * @param string $key     Schlüssel.
	 * @return list<string>
	 */
	public static function get_list( int $term_id, string $key ): array {
		return self::asin_list( get_term_meta( $term_id, $key, true ) );
	}

	/**
	 * Liste in Term-Meta speichern.
	 *
	 * @param int      $term_id Kategorie.
	 * @param string   $key     Schlüssel.
	 * @param string[] $asins   ASINs.
	 */
	public static function set_list( int $term_id, string $key, array $asins ): void {
		update_term_meta( $term_id, $key, array_slice( self::asin_list( $asins ), 0, self::MAX_STORED ) );
	}

	/**
	 * Suchbegriffe einer Kategorie.
	 *
	 * @param int $term_id Kategorie.
	 */
	public static function keywords( int $term_id ): string {
		return self::clean_keywords( get_term_meta( $term_id, self::META_KEYWORDS, true ) );
	}

	/**
	 * ASINs eines Regals in Anzeigereihenfolge.
	 *
	 * @param int $term_id Kategorie.
	 * @param int $max     Höchstzahl.
	 * @return list<string>
	 */
	public static function asins( int $term_id, int $max = self::MAX_STORED ): array {
		return self::combine(
			self::get_list( $term_id, self::META_PINNED ),
			self::get_list( $term_id, self::META_AUTO ),
			self::get_list( $term_id, self::META_HIDDEN ),
			$max
		);
	}

	/**
	 * Produkt fest ins Regal legen.
	 *
	 * @param int    $term_id Kategorie.
	 * @param string $asin    ASIN.
	 */
	public static function pin( int $term_id, string $asin ): bool {
		$asin = Parser::asin( $asin );
		if ( '' === $asin ) {
			return false;
		}
		$pinned   = self::get_list( $term_id, self::META_PINNED );
		$pinned[] = $asin;
		self::set_list( $term_id, self::META_PINNED, $pinned );
		self::set_list( $term_id, self::META_HIDDEN, array_diff( self::get_list( $term_id, self::META_HIDDEN ), array( $asin ) ) );
		Store::track( $asin );
		return true;
	}

	/**
	 * Produkt aus dem Regal nehmen. Automatische Treffer bleiben dauerhaft ausgeblendet.
	 *
	 * @param int    $term_id Kategorie.
	 * @param string $asin    ASIN.
	 */
	public static function remove( int $term_id, string $asin ): void {
		$asin = Parser::asin( $asin );
		self::set_list( $term_id, self::META_PINNED, array_diff( self::get_list( $term_id, self::META_PINNED ), array( $asin ) ) );
		if ( in_array( $asin, self::get_list( $term_id, self::META_AUTO ), true ) ) {
			$hidden   = self::get_list( $term_id, self::META_HIDDEN );
			$hidden[] = $asin;
			self::set_list( $term_id, self::META_HIDDEN, $hidden );
		}
	}

	/**
	 * Automatische Treffer einer Kategorie neu suchen. Eine Anfrage an Amazon.
	 *
	 * @param int $term_id Kategorie.
	 * @return array{ok: bool, count: int, message: string}
	 */
	public static function fill( int $term_id ): array {
		$keywords = self::keywords( $term_id );
		if ( '' === $keywords ) {
			return array(
				'ok'      => false,
				'count'   => 0,
				'message' => __( 'Für diese Kategorie sind keine Suchbegriffe hinterlegt.', 'bid-sources' ),
			);
		}
		$result = Client::search_items(
			array(
				'keywords' => $keywords,
				'count'    => Request::MAX_ITEMS,
			)
		);
		if ( ! $result['ok'] ) {
			return array(
				'ok'      => false,
				'count'   => 0,
				'message' => $result['message'],
			);
		}
		$asins = array();
		foreach ( $result['items'] as $item ) {
			Store::save( $item );
			$asins[] = (string) $item['asin'];
		}
		self::set_list( $term_id, self::META_AUTO, $asins );
		update_term_meta( $term_id, self::META_FILLED, gmdate( 'c' ) );
		return array(
			'ok'      => true,
			'count'   => count( $asins ),
			'message' => '',
		);
	}

	/**
	 * Täglicher Lauf: alle Kategorien mit Suchbegriffen neu suchen.
	 */
	public static function refresh_all(): void {
		if ( ! Credentials::configured() || ! taxonomy_exists( self::TAXONOMY ) ) {
			return;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => self::META_KEYWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- einmal täglich.
			)
		);
		foreach ( is_array( $terms ) ? array_values( $terms ) : array() as $index => $term_id ) {
			if ( $index > 0 ) {
				usleep( Refresher::PAUSE_MICROS );
			}
			$result = self::fill( (int) $term_id );
			if ( ! $result['ok'] && Client::paused() ) {
				break;
			}
		}
	}

	/**
	 * Kategorie eines Inhalts, deren Regal etwas enthält (sonst die Elternkategorie). 0 ohne Regal.
	 *
	 * @param int $post_id Inhalt.
	 */
	public static function term_for_post( int $post_id ): int {
		$terms = taxonomy_exists( self::TAXONOMY ) ? get_the_terms( $post_id, self::TAXONOMY ) : false;
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			for ( $depth = 0; $depth < 6 && $term instanceof WP_Term; $depth++ ) {
				if ( array() !== self::asins( $term->term_id, 1 ) ) {
					return $term->term_id;
				}
				$term = $term->parent > 0 ? get_term( $term->parent, self::TAXONOMY ) : null;
			}
		}
		return 0;
	}

	/**
	 * Ist Amazon für diese Seite oder Kategorie freigegeben? Ohne bid-affiliate: nein.
	 *
	 * @param int $term_id Kategorie.
	 * @param int $post_id Inhalt (0 auf Kategorieseiten).
	 */
	public static function enabled( int $term_id, int $post_id ): bool {
		if ( ! function_exists( 'bid_affiliate_partners' ) ) {
			return false;
		}
		foreach ( bid_affiliate_partners() as $partner ) {
			if ( 'amazon' !== ( $partner['network'] ?? '' ) || empty( $partner['enabled'] ) ) {
				continue;
			}
			$slug = (string) $partner['slug'];
			if ( $post_id > 0 ) {
				if ( ! function_exists( 'bid_affiliate_partner_active' ) || bid_affiliate_partner_active( $slug, $post_id ) ) {
					return true;
				}
				continue;
			}
			$world = function_exists( 'bid_catalog_world_partners_for_term' ) ? bid_catalog_world_partners_for_term( $term_id ) : null;
			if ( null === $world || in_array( $slug, $world, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Shortcode `[bid_amazon_regal kategorie="slug"]`.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts = shortcode_atts( array( 'kategorie' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$term = get_term_by( 'slug', sanitize_title( (string) $atts['kategorie'] ), self::TAXONOMY );
		return $term instanceof WP_Term ? self::render( $term->term_id, (int) get_the_ID() ) : '';
	}

	/**
	 * Regal ausgeben. Mit Inhalt und ohne Kategorie wird die Kategorie des Inhalts genutzt.
	 *
	 * @param int $term_id Kategorie oder 0.
	 * @param int $post_id Inhalt oder 0.
	 */
	public static function render( int $term_id, int $post_id = 0 ): string {
		if ( $term_id <= 0 && $post_id > 0 ) {
			$term_id = self::term_for_post( $post_id );
		}
		if ( $term_id <= 0 ) {
			return '';
		}
		if ( ! self::enabled( $term_id, $post_id ) ) {
			return 0 === $post_id ? self::admin_hint( $term_id ) : '';
		}
		$rows = array();
		foreach ( self::asins( $term_id ) as $asin ) {
			$row = Store::get( $asin );
			if ( null !== $row && '' !== Parser::https_url( $row['detail_url'] ?? '' ) ) {
				$rows[] = $row;
			}
			if ( count( $rows ) >= self::MAX_SHOWN ) {
				break;
			}
		}
		if ( array() === $rows ) {
			return 0 === $post_id ? self::admin_hint( $term_id ) : '';
		}
		$term = get_term( $term_id, self::TAXONOMY );
		// Externe Bilder erst nach Einwilligung (Filter `bid_external_images_allowed`).
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		return self::html( $rows, $term instanceof WP_Term ? $term->name : '', $images );
	}

	/**
	 * Was fehlt, damit an dieser Stelle Amazon-Produkte erscheinen? Nur Namen von Schritten, nie Zugangswerte.
	 *
	 * @param bool                 $credentials Zugang in wp-config.php vorhanden.
	 * @param array<string, mixed> $partner     Amazon-Partner (leer, wenn es keinen gibt oder bid-affiliate fehlt).
	 * @param string[]|null        $world       In der Welt freigegebene Partner, null ohne Welt.
	 * @param bool                 $keywords    Suchbegriffe oder feste Produkte vorhanden (bei Welten: true).
	 * @param bool                 $products    Gültige Produkte im Speicher.
	 * @return list<string>
	 */
	public static function missing_steps( bool $credentials, array $partner, ?array $world, bool $keywords, bool $products ): array {
		$steps = array();
		if ( ! $credentials ) {
			$steps[] = __( 'Amazon-Zugang in wp-config.php eintragen (BID_AMAZON_CREDENTIAL_ID, BID_AMAZON_CREDENTIAL_SECRET, BID_AMAZON_PARTNER_TAG).', 'bid-sources' );
		}
		if ( array() === $partner || empty( $partner['enabled'] ) ) {
			$steps[] = __( 'BrauchIchDoch → Partner: Amazon einschalten.', 'bid-sources' );
		} elseif ( null !== $world && ! in_array( (string) ( $partner['slug'] ?? '' ), $world, true ) ) {
			$steps[] = __( 'Produktwelt bearbeiten: unter „Einstellungen der Produktwelt“ bei „Partner in dieser Welt“ Amazon anhaken.', 'bid-sources' );
		}
		if ( ! $keywords ) {
			$steps[] = __( 'BrauchIchDoch → Produkte → Regale je Kategorie: Suchbegriffe eintragen.', 'bid-sources' );
		}
		if ( array() === $steps && ! $products ) {
			$steps[] = __( 'Noch keine Produkte geladen. Die erste Suche läuft kurz nach dem Eintragen des Zugangs im Hintergrund, sofort geht es unter BrauchIchDoch → Produkte mit „Speichern und jetzt suchen“.', 'bid-sources' );
		}
		return $steps;
	}

	/**
	 * Hinweis an Stelle eines leeren Regals, nur für Administratoren sichtbar.
	 *
	 * @param int  $term_id Kategorie (bei Welten: ihre erste Kategorie).
	 * @param bool $world   Regal einer Welt.
	 */
	public static function admin_hint( int $term_id, bool $world = false ): string {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$partner = array();
		foreach ( function_exists( 'bid_affiliate_partners' ) ? bid_affiliate_partners() : array() as $row ) {
			if ( 'amazon' === ( $row['network'] ?? '' ) ) {
				$partner = $row;
				break;
			}
		}
		$steps = self::missing_steps(
			Credentials::configured(),
			$partner,
			function_exists( 'bid_catalog_world_partners_for_term' ) ? bid_catalog_world_partners_for_term( $term_id ) : null,
			$world || '' !== self::keywords( $term_id ) || array() !== self::get_list( $term_id, self::META_PINNED ),
			false
		);
		$html  = '<aside class="bid-shelf-hint" style="margin:32px auto;max-width:var(--wp--style--global--wide-size,1200px);padding:16px 20px;border:1px dashed var(--bid-line-strong,#b9b3a8);border-radius:14px;background:var(--wp--preset--color--paper,#fff);color:var(--wp--preset--color--ink,#111);font-size:14px;line-height:1.5">';
		$html .= '<strong>' . esc_html__( 'Nur für dich sichtbar: Hier erscheinen „Passende Produkte“ von Amazon, sobald Folgendes erledigt ist:', 'bid-sources' ) . '</strong><ol style="margin:8px 0 0 20px;padding:0">';
		foreach ( $steps as $step ) {
			$html .= '<li>' . esc_html( $step ) . '</li>';
		}
		return $html . '</ol></aside>';
	}

	/**
	 * Regal einer Produktwelt: abwechselnd aus den Regalen ihrer Kategorien, ohne Doppelte.
	 *
	 * @param int $world_id Produktwelt.
	 */
	public static function render_world( int $world_id ): string {
		$categories = function_exists( 'bid_catalog_categories' ) ? bid_catalog_categories( $world_id ) : array();
		if ( array() === $categories ) {
			return '';
		}
		if ( ! self::enabled( (int) $categories[0]['id'], $world_id ) ) {
			return self::admin_hint( (int) $categories[0]['id'], true );
		}
		$lists = array();
		foreach ( $categories as $category ) {
			$lists[] = self::asins( (int) $category['id'], self::MAX_SHOWN );
		}
		$rows = array();
		foreach ( self::interleave( $lists, self::MAX_STORED ) as $asin ) {
			$row = Store::get( $asin );
			if ( null !== $row && '' !== Parser::https_url( $row['detail_url'] ?? '' ) ) {
				$rows[] = $row;
			}
			if ( count( $rows ) >= self::MAX_SHOWN ) {
				break;
			}
		}
		if ( array() === $rows ) {
			return self::admin_hint( (int) $categories[0]['id'], true );
		}
		$images = (bool) apply_filters( 'bid_external_images_allowed', false );
		return self::html( $rows, get_the_title( $world_id ), $images );
	}

	/**
	 * Listen im Reißverschluss mischen (erste aus jeder Liste, dann die zweiten …), ohne Doppelte.
	 *
	 * @param string[][] $lists Listen.
	 * @param int        $max   Höchstzahl.
	 * @return list<string>
	 */
	public static function interleave( array $lists, int $max ): array {
		$result = array();
		$depth  = array() === $lists ? 0 : max( array_map( 'count', $lists ) );
		for ( $i = 0; $i < $depth; $i++ ) {
			if ( count( $result ) >= $max ) {
				break;
			}
			foreach ( $lists as $list ) {
				if ( isset( $list[ $i ] ) && ! isset( $result[ $list[ $i ] ] ) ) {
					$result[ $list[ $i ] ] = $list[ $i ];
				}
			}
		}
		return array_slice( array_values( $result ), 0, max( 0, $max ) );
	}

	/**
	 * HTML des Regals.
	 *
	 * @param list<array<string, mixed>> $rows   Gültige Zeilen aus dem Speicher.
	 * @param string                     $name   Name der Kategorie.
	 * @param bool                       $images Bilder direkt zeigen.
	 */
	public static function html( array $rows, string $name, bool $images = false ): string {
		$html  = '<section class="bid-shelf" data-bid-source="amazon" aria-labelledby="bid-shelf-title">';
		$html .= '<div class="bid-shelf__head">';
		$html .= '<span class="bid-shelf__ad">' . esc_html__( 'Anzeige', 'bid-sources' ) . '</span>';
		$html .= '<h2 class="bid-shelf__title" id="bid-shelf-title">' . esc_html__( 'Passende Produkte', 'bid-sources' ) . '</h2>';
		$html .= '<p class="bid-shelf__note">' . esc_html(
			'' !== $name
				/* translators: %s: Name der Kategorie. */
				? sprintf( __( 'Passend zu „%s“. Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' ), $name )
				: __( 'Preis und Lieferzeit siehst du bei Amazon.', 'bid-sources' )
		) . '</p>';
		if ( ! $images && function_exists( 'bid_core_external_image' ) ) {
			$html .= '<p class="bid-shelf__consent" data-bid-ext-hint>' . esc_html__( 'Produktbilder kommen von Amazon. Beim Laden geht deine IP-Adresse an Amazon.', 'bid-sources' )
				. ' <button type="button" class="bid-shelf__load" data-bid-ext-always>' . esc_html__( 'Bilder immer laden', 'bid-sources' ) . '</button></p>';
		}
		$html .= '</div><ul class="bid-shelf__list">';
		foreach ( $rows as $row ) {
			$html .= self::item( $row, $images );
		}
		return $html . '</ul></section>';
	}

	/**
	 * Eine Produktkarte im Regal.
	 *
	 * @param array<string, mixed> $row    Zeile.
	 * @param bool                 $images Bild direkt zeigen.
	 */
	private static function item( array $row, bool $images ): string {
		$url   = Parser::https_url( $row['detail_url'] ?? '' );
		$title = (string) ( $row['title'] ?? '' );
		$brand = (string) ( $row['brand'] ?? '' );
		$image = Parser::https_url( $row['image_url'] ?? '' );
		$link  = sprintf( ' href="%s" rel="sponsored nofollow noopener" target="_blank" data-bid-partner="amazon"', esc_url( $url ) );
		$media = '<div class="bid-shelf__image bid-shelf__image--empty" aria-hidden="true"></div>';
		if ( $images && '' !== $image ) {
			$media = '<div class="bid-shelf__image"><img src="' . esc_url( $image ) . '" alt="" loading="lazy" /></div>';
		} elseif ( '' !== $image && function_exists( 'bid_core_external_image' ) ) {
			// Ohne Einwilligung ein Platzhalter, der das Bild erst nach Klick lädt (bid-core).
			$holder = bid_core_external_image( $image, $title, 'Amazon' );
			$media  = '' === $holder ? $media : '<div class="bid-shelf__image">' . $holder . '</div>';
		}
		$html  = '<li class="bid-shelf__item">' . $media;
		$html .= '' !== $brand ? '<span class="bid-shelf__brand">' . esc_html( $brand ) . '</span>' : '';
		$html .= '<a class="bid-shelf__name"' . $link . '>' . esc_html( $title ) . '</a>';
		$html .= '<a class="bid-shelf__button"' . $link . ' aria-hidden="true" tabindex="-1">' . esc_html__( 'Bei Amazon ansehen', 'bid-sources' ) . '</a>';
		return $html . '</li>';
	}
}
