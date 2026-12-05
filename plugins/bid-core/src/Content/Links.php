<?php
/**
 * Verlinkung zwischen Beiträgen: Links im Text per Slug und „Passt auch dazu“.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Content;

use WP_Post;

/**
 * Startbeiträge verlinken einander über Slugs statt fester Adressen. Im Text steht
 * `<a href="#" data-bid-slug="slug">Text</a>`; bei der Ausgabe wird daraus der echte Link, solange
 * der Zielbeitrag veröffentlicht ist, sonst bleibt nur der Text. Verwandte Beiträge stehen als Slugs
 * im Feld `bid_related` und erscheinen im Kasten „Passt auch dazu“ des Themes vor den automatischen.
 */
final class Links {

	public const META  = 'bid_related';
	public const TYPES = array( 'post', 'bid_guide', 'bid_collection' );

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_filter( 'the_content', array( self::class, 'resolve' ), 20 );
		add_filter( 'bid_catalog_term_text', array( self::class, 'resolve' ), 20 );
	}

	/**
	 * Schreibweise `[[slug|Ankertext]]` (nach esc_html) in einen Platzhalter-Link umwandeln (ohne WordPress testbar).
	 *
	 * @param string $html Escapter Absatz.
	 */
	public static function markup( string $html ): string {
		return (string) preg_replace( '/\[\[([a-z0-9\-]+)\|([^\]\[]+)\]\]/', '<a href="#" data-bid-slug="$1">$2</a>', $html );
	}

	/**
	 * Ankertext ohne Link (für Auszug und Prüfungen, ohne WordPress testbar).
	 *
	 * @param string $text Text mit `[[slug|Ankertext]]`.
	 */
	public static function plain( string $text ): string {
		return (string) preg_replace( '/\[\[[a-z0-9\-]+\|([^\]\[]+)\]\]/', '$1', $text );
	}

	/**
	 * Slugs aus `[[slug|…]]` (ohne WordPress testbar).
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	public static function slugs( string $text ): array {
		preg_match_all( '/\[\[([a-z0-9\-]+)\|/', $text, $matches );
		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Platzhalter-Links bei der Ausgabe auflösen.
	 *
	 * @param mixed $content Inhalt.
	 */
	public static function resolve( mixed $content ): string {
		$content = is_string( $content ) ? $content : '';
		if ( ! str_contains( $content, 'data-bid-slug=' ) ) {
			return $content;
		}
		return (string) preg_replace_callback(
			'/<a href="#" data-bid-slug="([a-z0-9\-]+)">(.*?)<\/a>/s',
			static function ( array $m ): string {
				$post = self::find( (string) $m[1] );
				return null !== $post ? '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . $m[2] . '</a>' : $m[2];
			},
			$content
		);
	}

	/**
	 * Veröffentlichter Beitrag zu einem Slug.
	 *
	 * @param string $slug Slug.
	 */
	public static function find( string $slug ): ?WP_Post {
		static $cache = array();
		if ( ! array_key_exists( $slug, $cache ) ) {
			$post           = get_page_by_path( $slug, OBJECT, self::TYPES );
			$cache[ $slug ] = $post instanceof WP_Post && 'publish' === $post->post_status ? $post : null;
		}
		return $cache[ $slug ];
	}

	/**
	 * Gepflegte verwandte Beiträge, nur veröffentlichte.
	 *
	 * @param int $post_id Beitrag.
	 * @return list<WP_Post>
	 */
	public static function related( int $post_id ): array {
		$slugs = get_post_meta( $post_id, self::META, true );
		$posts = array();
		foreach ( is_array( $slugs ) ? $slugs : array() as $slug ) {
			$post = is_string( $slug ) ? self::find( $slug ) : null;
			if ( null !== $post && $post->ID !== $post_id ) {
				$posts[] = $post;
			}
		}
		return $posts;
	}
}
