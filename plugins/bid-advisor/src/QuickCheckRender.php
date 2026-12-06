<?php
/**
 * Schnellcheck „Brauch ich das?“: Ausgabe.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor;

/**
 * Formular mit Ja/Nein-Fragen und beiden Ergebnissen. Ohne JavaScript stehen beide Ergebnisse mit ihrer
 * Regel da („Bei mindestens 3 × Ja“ / „Sonst“), mit JavaScript erscheint nach „Auswerten“ nur das passende.
 * Nichts verlässt den Browser.
 */
final class QuickCheckRender {

	public const SHORTCODE = 'bid_schnellcheck';
	public const HANDLE    = 'bid-quick-check';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_filter( 'the_content', array( self::class, 'filter' ), 21 );
	}

	/**
	 * Kurzcode `[bid_schnellcheck slug="…"]`.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts  = shortcode_atts( array( 'slug' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$check = get_page_by_path( sanitize_title( (string) $atts['slug'] ), OBJECT, QuickCheck::TYPE );
		return $check instanceof \WP_Post && 'publish' === $check->post_status ? self::render( $check->ID ) : '';
	}

	/**
	 * Den zugeordneten Check vor „Häufige Fragen“ einsetzen, sonst ans Ende.
	 *
	 * @param mixed $content Inhalt.
	 */
	public static function filter( mixed $content ): string {
		$content = is_string( $content ) ? $content : '';
		if ( is_feed() || ! is_singular() || ! in_the_loop() || ! is_main_query() || str_contains( $content, 'data-bid-check' ) ) {
			return $content;
		}
		$check = QuickCheck::for_slug( (string) get_post_field( 'post_name', (int) get_the_ID() ) );
		$html  = $check > 0 ? self::render( $check ) : '';
		if ( '' === $html ) {
			return $content;
		}
		if ( 1 === preg_match( '/<h2[^>]*>\s*Häufige Fragen\s*<\/h2>/u', $content, $match, PREG_OFFSET_CAPTURE ) ) {
			$offset = (int) $match[0][1];
			return substr( $content, 0, $offset ) . $html . substr( $content, $offset );
		}
		return $content . $html;
	}

	/**
	 * Check ausgeben, leer wenn ungültig oder nicht veröffentlicht.
	 *
	 * @param int $check_id Check.
	 */
	public static function render( int $check_id ): string {
		$data = 'publish' === get_post_status( $check_id ) ? QuickCheck::get( $check_id ) : null;
		if ( null === $data ) {
			return '';
		}
		self::enqueue();
		return self::html( $check_id, (string) get_the_title( $check_id ), $data );
	}

	/**
	 * Skript und Gestaltung einbinden (auch während des Renderns eines Block-Themes).
	 */
	private static function enqueue(): void {
		$base = dirname( PLUGIN_FILE ) . '/assets/';
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/quick-check.css', PLUGIN_FILE ), array(), VERSION . '.' . (string) ( file_exists( $base . 'quick-check.css' ) ? filemtime( $base . 'quick-check.css' ) : 0 ) );
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/quick-check.js', PLUGIN_FILE ),
			array(),
			VERSION . '.' . (string) ( file_exists( $base . 'quick-check.js' ) ? filemtime( $base . 'quick-check.js' ) : 0 ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * HTML des Checks (ohne Datenbank testbar).
	 *
	 * @param int                                                                                                                                                                                                                    $id    Check.
	 * @param string                                                                                                                                                                                                                 $title Überschrift.
	 * @param array{questions: list<string>, threshold: int, yes: array{title: string, text: string, link: string, link_text: string}, no: array{title: string, text: string, link: string, link_text: string}, posts: list<string>} $data  Werte.
	 */
	public static function html( int $id, string $title, array $data ): string {
		$key   = 'bid-check-' . $id;
		$html  = '<section class="bid-check" data-bid-check data-threshold="' . esc_attr( (string) $data['threshold'] ) . '" aria-labelledby="' . esc_attr( $key ) . '-title">';
		$html .= '<p class="bid-check__eyebrow">' . esc_html__( 'Schnellcheck', 'bid-advisor' ) . '</p>';
		$html .= '<h2 class="bid-check__title" id="' . esc_attr( $key ) . '-title">' . esc_html( $title ) . '</h2>';
		$html .= '<p class="bid-check__intro">' . esc_html__( 'Kurz ehrlich antworten. Ausgewertet wird nur hier in deinem Browser, nichts wird gespeichert oder gesendet.', 'bid-advisor' ) . '</p>';
		$html .= '<form class="bid-check__form" action="#" novalidate><ol class="bid-check__questions">';
		foreach ( $data['questions'] as $i => $question ) {
			$name  = $key . '-q' . ( $i + 1 );
			$html .= '<li><fieldset class="bid-check__question"><legend>' . esc_html( $question ) . '</legend>';
			$html .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="1" /> ' . esc_html__( 'Ja', 'bid-advisor' ) . '</label>';
			$html .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="0" /> ' . esc_html__( 'Nein', 'bid-advisor' ) . '</label>';
			$html .= '</fieldset></li>';
		}
		$html .= '</ol><p class="bid-check__missing" hidden>' . esc_html__( 'Beantworte bitte noch alle Fragen.', 'bid-advisor' ) . '</p>';
		$html .= '<button type="submit" class="bid-check__submit">' . esc_html__( 'Auswerten', 'bid-advisor' ) . '</button></form>';
		$html .= '<div class="bid-check__results" aria-live="polite">';
		$rules = array(
			/* translators: %d: Mindestzahl an Ja-Antworten. */
			'yes' => sprintf( _n( 'Bei mindestens %d × Ja:', 'Bei mindestens %d × Ja:', $data['threshold'], 'bid-advisor' ), $data['threshold'] ),
			'no'  => __( 'Sonst:', 'bid-advisor' ),
		);
		foreach ( $rules as $kind => $rule ) {
			$result = $data[ $kind ];
			$html  .= '<div class="bid-check__result bid-check__result--' . esc_attr( $kind ) . '" data-result="' . esc_attr( $kind ) . '" tabindex="-1">';
			$html  .= '<p class="bid-check__rule">' . esc_html( $rule ) . '</p>';
			$html  .= '<p class="bid-check__answer">' . esc_html( $result['title'] ) . '</p>';
			$html  .= '' !== $result['text'] ? '<p class="bid-check__text">' . esc_html( $result['text'] ) . '</p>' : '';
			if ( '' !== $result['link'] && '' !== $result['link_text'] ) {
				$html .= '<p class="bid-check__more"><a href="' . esc_url( $result['link'] ) . '"' . ( str_starts_with( $result['link'], '#' ) ? ' data-bid-anchor' : '' ) . '>' . esc_html( $result['link_text'] ) . '</a></p>';
			}
			$html .= '</div>';
		}
		$html .= '</div><button type="button" class="bid-check__again" hidden>' . esc_html__( 'Noch mal', 'bid-advisor' ) . '</button>';
		return $html . '</section>';
	}
}
