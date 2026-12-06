<?php
/**
 * Gestaffelte Freigabe für Suchmaschinen (ADR-0012).
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Seo;

use BrauchIchDoch\Catalog\Domain\PublishCheck;
use BrauchIchDoch\Catalog\Domain\WorldRepository;
use BrauchIchDoch\Catalog\Registry;

/**
 * Hält redaktionelle Inhalte (Beiträge, Durchblicke, Kollektionen) zurück, bis sie in einer Charge
 * freigegeben werden. Zurückgehaltene Inhalte tragen „noindex, follow“ und fehlen in der Sitemap;
 * sie bleiben für Besucher erreichbar und verlinkt. Startseite, Seiten, Welten und Kategorien sind nie
 * betroffen, sie bilden das Gerüst, über das Suchmaschinen die freigegebenen Inhalte finden.
 *
 * Eine Charge nimmt die wichtigsten Inhalte nach einer festen, dokumentierten Rangfolge (score()):
 * Vorgezogene zuerst, dann reihum je Welt, innerhalb der Welt nach Punkten.
 */
final class Rollout {

	public const OPTION       = 'bid_rollout';
	public const OPTION_LOG   = 'bid_rollout_log';
	public const OPTION_LAST  = 'bid_rollout_last';
	public const META_RELEASE = 'bid_released';
	public const META_MANUAL  = 'bid_rollout';
	public const HOOK         = 'bid_rollout_tick';

	private const CACHE = 'bid_rollout_queue';
	private const NONCE = 'bid_rollout_box';

	/**
	 * Punkte je Inhaltstyp: Durchblicke sind die Säulenseiten eines Themas und verlinken in die Beiträge.
	 */
	private const TYPE_POINTS = array(
		Registry::GUIDE      => 30,
		Registry::COLLECTION => 20,
		'post'               => 10,
	);

	/**
	 * Standardwerte.
	 *
	 * @return array{enabled: bool, auto: bool, batch: int, interval: int}
	 */
	public static function defaults(): array {
		return array(
			'enabled'  => true,
			'auto'     => true,
			'batch'    => 200,
			'interval' => 3,
		);
	}

	/**
	 * Gespeicherte Einstellungen.
	 *
	 * @return array{enabled: bool, auto: bool, batch: int, interval: int}
	 */
	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		return self::merge( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Werte bereinigen.
	 *
	 * @param array<string, mixed> $raw Rohwerte.
	 * @return array{enabled: bool, auto: bool, batch: int, interval: int}
	 */
	public static function merge( array $raw ): array {
		$defaults = self::defaults();
		return array(
			'enabled'  => array_key_exists( 'enabled', $raw ) ? ! empty( $raw['enabled'] ) : $defaults['enabled'],
			'auto'     => array_key_exists( 'auto', $raw ) ? ! empty( $raw['auto'] ) : $defaults['auto'],
			'batch'    => min( 1000, max( 10, (int) ( $raw['batch'] ?? $defaults['batch'] ) ) ),
			'interval' => min( 30, max( 1, (int) ( $raw['interval'] ?? $defaults['interval'] ) ) ),
		);
	}

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'tick' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( 'init', array( self::class, 'register_meta' ) );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
			add_action( 'save_post', array( self::class, 'save_box' ), 10, 2 );
		}
	}

	/**
	 * Stündliche Prüfung einplanen; ob eine Charge fällig ist, entscheidet tick().
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/**
	 * Meta-Felder registrieren.
	 */
	public static function register_meta(): void {
		foreach ( Registry::CONTENT_TYPES as $type ) {
			foreach ( array( self::META_RELEASE, self::META_MANUAL ) as $key ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'          => 'string',
						'single'        => true,
						'show_in_rest'  => false,
						'auth_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
					)
				);
			}
		}
	}

	/**
	 * Wird dieser Inhaltstyp gestaffelt freigegeben?
	 *
	 * @param string $type Inhaltstyp.
	 */
	public static function applies_to( string $type ): bool {
		return in_array( $type, Registry::CONTENT_TYPES, true );
	}

	/**
	 * Entscheidung ohne Datenbank: zurückgehalten, solange die Staffelung an ist und keine Freigabe vorliegt.
	 *
	 * @param bool   $enabled  Staffelung an.
	 * @param string $type     Inhaltstyp.
	 * @param string $released Freigabezeitpunkt (leer = nicht freigegeben).
	 */
	public static function held( bool $enabled, string $type, string $released ): bool {
		return $enabled && self::applies_to( $type ) && '' === $released;
	}

	/**
	 * Ist der Inhalt noch nicht für Suchmaschinen freigegeben?
	 *
	 * @param \WP_Post $post Inhalt.
	 */
	public static function is_held( \WP_Post $post ): bool {
		if ( ! self::applies_to( (string) $post->post_type ) ) {
			return false;
		}
		return self::held( self::settings()['enabled'], (string) $post->post_type, (string) get_post_meta( $post->ID, self::META_RELEASE, true ) );
	}

	/**
	 * Sitemap-Abfrage: bei aktiver Staffelung nur freigegebene redaktionelle Inhalte.
	 *
	 * @param array<string, mixed> $args      Abfrage.
	 * @param string               $post_type Inhaltstyp.
	 * @return array<string, mixed>
	 */
	public static function filter_sitemap_query( array $args, string $post_type ): array {
		if ( ! self::applies_to( $post_type ) || ! self::settings()['enabled'] ) {
			return $args;
		}
		$existing           = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array( 'relation' => 'AND' );
		$existing[]         = array(
			'key'     => self::META_RELEASE,
			'compare' => 'EXISTS',
		);
		$args['meta_query'] = $existing; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap wird selten und gecacht abgerufen.
		return $args;
	}

	/**
	 * Punkte eines Inhalts. Die Regel ist bewusst einfach und nachvollziehbar (ADR-0012):
	 * Inhaltstyp (Durchblick 30, Kollektion 20, Beitrag 10), interne Links von anderen Inhalten
	 * (je 3, höchstens 30), Textumfang (je 150 Wörter 1, höchstens 15), häufige Fragen (5).
	 *
	 * @param array{type: string, inbound: int, words: int, faq: bool} $facts Merkmale.
	 */
	public static function score( array $facts ): int {
		$points  = self::TYPE_POINTS[ $facts['type'] ] ?? 10;
		$points += min( 30, 3 * max( 0, $facts['inbound'] ) );
		$points += min( 15, intdiv( max( 0, $facts['words'] ), 150 ) );
		$points += $facts['faq'] ? 5 : 0;
		return $points;
	}

	/**
	 * Interne Links zählen: wie viele andere Inhalte verlinken auf einen Inhalt (je Quelle einmal).
	 *
	 * @param array<int, string> $contents Inhalt je ID.
	 * @param array<int, string> $paths    Pfad je ID (ohne Schrägstriche am Rand).
	 * @return array<int, int> Anzahl je ID.
	 */
	public static function count_inbound( array $contents, array $paths ): array {
		$lookup = array();
		foreach ( $paths as $id => $path ) {
			if ( '' !== $path ) {
				$lookup[ $path ] = (int) $id;
			}
		}
		$counts = array_fill_keys( array_keys( $paths ), 0 );
		foreach ( $contents as $source => $html ) {
			if ( ! preg_match_all( '/href\s*=\s*["\']([^"\'#?]+)/i', $html, $matches ) ) {
				continue;
			}
			$targets = array();
			foreach ( $matches[1] as $href ) {
				$path = trim( (string) parse_url( $href, PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Funktion, auch in Tests.
				if ( isset( $lookup[ $path ] ) && $lookup[ $path ] !== (int) $source ) {
					$targets[ $lookup[ $path ] ] = true;
				}
			}
			foreach ( array_keys( $targets ) as $target ) {
				++$counts[ $target ];
			}
		}
		return $counts;
	}

	/**
	 * Reihenfolge der Warteschlange: Vorgezogene nach Punkten, dann reihum je Welt in Menüreihenfolge
	 * (Inhalte ohne Welt am Ende jeder Runde), innerhalb einer Welt nach Punkten, bei Gleichstand älteste zuerst.
	 *
	 * @param list<array{id: int, world: int, score: int, pin: bool, date: string}> $items       Kandidaten.
	 * @param int[]                                                                 $world_order Welten in Menüreihenfolge.
	 * @return list<int> IDs in Freigabereihenfolge.
	 */
	public static function order( array $items, array $world_order ): array {
		$sort   = static function ( array $a, array $b ): int {
			return array( $b['score'], $a['date'], $a['id'] ) <=> array( $a['score'], $b['date'], $b['id'] );
		};
		$pins   = array();
		$groups = array();
		foreach ( $items as $item ) {
			if ( $item['pin'] ) {
				$pins[] = $item;
				continue;
			}
			$groups[ $item['world'] ][] = $item;
		}
		usort( $pins, $sort );
		$keys = array_values( array_unique( array_merge( array_values( array_intersect( $world_order, array_keys( $groups ) ) ), array_diff( array_keys( $groups ), $world_order, array( 0 ) ) ) ) );
		if ( isset( $groups[0] ) ) {
			$keys[] = 0;
		}
		foreach ( $keys as $key ) {
			usort( $groups[ $key ], $sort );
		}
		$ids = array_map( static fn( array $item ): int => $item['id'], $pins );
		for ( $round = 0; ; $round++ ) {
			$added = false;
			foreach ( $keys as $key ) {
				if ( isset( $groups[ $key ][ $round ] ) ) {
					$ids[] = $groups[ $key ][ $round ]['id'];
					$added = true;
				}
			}
			if ( ! $added ) {
				break;
			}
		}
		return $ids;
	}

	/**
	 * Ist die nächste Charge fällig? Die erste sofort, danach nach dem eingestellten Abstand
	 * (eine Stunde Spielraum, damit die stündliche Prüfung nicht einen Tag verliert).
	 *
	 * @param int $last     Zeitpunkt der letzten Charge (0 = noch keine).
	 * @param int $now      Jetzt.
	 * @param int $interval Abstand in Tagen.
	 */
	public static function is_due( int $last, int $now, int $interval ): bool {
		return $last <= 0 || $now - $last >= $interval * 86400 - 3600;
	}

	/**
	 * Stündliche Prüfung: nur in der Produktion, nur bei aktiver Staffelung und Automatik.
	 */
	public static function tick(): void {
		$settings = self::settings();
		if ( ! $settings['enabled'] || ! $settings['auto'] || 'production' !== wp_get_environment_type() ) {
			return;
		}
		if ( ! self::is_due( (int) get_option( self::OPTION_LAST, 0 ), time(), $settings['interval'] ) ) {
			return;
		}
		self::release_batch( $settings['batch'], 'auto' );
	}

	/**
	 * Nächste Charge freigeben.
	 *
	 * @param int    $size Anzahl.
	 * @param string $mode auto oder manual.
	 * @return int Freigegebene Inhalte.
	 */
	public static function release_batch( int $size, string $mode ): int {
		$ids  = array_slice( self::queue()['ids'], 0, max( 0, $size ) );
		$now  = time();
		$date = gmdate( 'Y-m-d H:i:s', $now );
		foreach ( $ids as $id ) {
			update_post_meta( $id, self::META_RELEASE, $date );
			if ( 'pin' === (string) get_post_meta( $id, self::META_MANUAL, true ) ) {
				delete_post_meta( $id, self::META_MANUAL );
			}
			clean_post_cache( $id );
		}
		update_option( self::OPTION_LAST, $now, false );
		$log   = get_option( self::OPTION_LOG, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'time'  => $now,
			'count' => count( $ids ),
			'mode'  => 'auto' === $mode ? 'auto' : 'manual',
		);
		update_option( self::OPTION_LOG, array_slice( $log, -30 ), false );
		delete_transient( self::CACHE );
		/**
		 * Nach einer freigegebenen Charge, z. B. zum Leeren eines Seiten-Caches.
		 *
		 * @param int[] $ids Freigegebene Inhalte.
		 */
		do_action( 'bid_rollout_released', $ids );
		return count( $ids );
	}

	/**
	 * Alle Freigaben zurücknehmen (nur vor dem Start sinnvoll, z. B. nach Tests).
	 *
	 * @return int Zurückgesetzte Inhalte.
	 */
	public static function reset(): int {
		$ids = get_posts(
			array(
				'post_type'      => Registry::CONTENT_TYPES,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmaliger Admin-Vorgang.
				'meta_key'       => self::META_RELEASE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- einmaliger Admin-Vorgang.
			)
		);
		foreach ( $ids as $id ) {
			delete_post_meta( (int) $id, self::META_RELEASE );
		}
		delete_option( self::OPTION_LAST );
		delete_option( self::OPTION_LOG );
		delete_transient( self::CACHE );
		return count( $ids );
	}

	/**
	 * Warteschlange und Kennzahlen; eine Stunde gecacht, nach jeder Charge neu.
	 *
	 * @param bool $fresh Cache umgehen.
	 * @return array{ids: list<int>, scores: array<int, int>, released: int, held: int, waiting_world: int, excluded: int}
	 */
	public static function queue( bool $fresh = false ): array {
		$cached = $fresh ? false : get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['ids'] ) ) {
			/**
			 * Gecachte Warteschlange.
			 *
			 * @var array{ids: list<int>, scores: array<int, int>, released: int, held: int, waiting_world: int, excluded: int} $cached
			 */
			return $cached;
		}

		$repository = new WorldRepository();
		$worlds     = array_map( static fn( array $world ): int => $world['id'], $repository->all( true ) );
		$posts      = get_posts(
			array(
				'post_type'        => Registry::CONTENT_TYPES,
				'post_status'      => 'publish',
				'posts_per_page'   => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- wenige Tausend Inhalte, Ergebnis wird gecacht.
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		$contents = array();
		$paths    = array();
		foreach ( $posts as $post ) {
			$contents[ $post->ID ] = (string) $post->post_content;
			$paths[ $post->ID ]    = trim( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ), '/' );
		}
		$inbound = self::count_inbound( $contents, $paths );

		$items  = array();
		$scores = array();
		$stats  = array(
			'released'      => 0,
			'held'          => 0,
			'waiting_world' => 0,
			'excluded'      => 0,
		);
		foreach ( $posts as $post ) {
			if ( '' !== (string) get_post_meta( $post->ID, self::META_RELEASE, true ) ) {
				++$stats['released'];
				continue;
			}
			$manual = (string) get_post_meta( $post->ID, self::META_MANUAL, true );
			if ( 'hold' === $manual || Visibility::is_noindex( '1' === (string) get_post_meta( $post->ID, Visibility::META_NOINDEX, true ), '1' === (string) get_post_meta( $post->ID, Visibility::META_THIN, true ) ) ) {
				++$stats['excluded'];
				continue;
			}
			$world = $repository->world_id_of_post( $post->ID );
			if ( $world > 0 && ! in_array( $world, $worlds, true ) ) {
				++$stats['waiting_world'];
				continue;
			}
			$score = self::score(
				array(
					'type'    => (string) $post->post_type,
					'inbound' => $inbound[ $post->ID ] ?? 0,
					'words'   => PublishCheck::word_count( PublishCheck::plain( (string) $post->post_content ) ),
					'faq'     => array() !== Faq::extract( (string) $post->post_content ),
				)
			);
			/**
			 * Punkte eines Inhalts für die gestaffelte Freigabe anpassen, z. B. mit Suchnachfrage.
			 *
			 * @param int      $score Punkte.
			 * @param \WP_Post $post  Inhalt.
			 */
			$score               = (int) apply_filters( 'bid_rollout_score', $score, $post );
			$scores[ $post->ID ] = $score;
			$items[]             = array(
				'id'    => (int) $post->ID,
				'world' => $world,
				'score' => $score,
				'pin'   => 'pin' === $manual,
				'date'  => (string) $post->post_date_gmt,
			);
			++$stats['held'];
		}

		$queue = array_merge(
			array(
				'ids'    => self::order( $items, $worlds ),
				'scores' => $scores,
			),
			$stats
		);
		set_transient( self::CACHE, $queue, HOUR_IN_SECONDS );
		return $queue;
	}

	/**
	 * Kasten „Google-Freigabe“ im Editor.
	 */
	public static function add_box(): void {
		foreach ( Registry::CONTENT_TYPES as $type ) {
			add_meta_box( 'bid-rollout', __( 'Google-Freigabe', 'bid-catalog' ), array( self::class, 'render_box' ), $type, 'side' );
		}
	}

	/**
	 * Kasten ausgeben.
	 *
	 * @param \WP_Post $post Inhalt.
	 */
	public static function render_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		$released = (string) get_post_meta( $post->ID, self::META_RELEASE, true );
		$manual   = (string) get_post_meta( $post->ID, self::META_MANUAL, true );
		if ( ! self::settings()['enabled'] ) {
			echo '<p>' . esc_html__( 'Die gestaffelte Freigabe ist aus. Der Inhalt ist normal für Suchmaschinen sichtbar.', 'bid-catalog' ) . '</p>';
			return;
		}
		if ( '' !== $released ) {
			/* translators: %s: Datum. */
			echo '<p>' . esc_html( sprintf( __( 'Freigegeben am %s.', 'bid-catalog' ), get_date_from_gmt( $released, 'd.m.Y H:i' ) ) ) . '</p>';
			echo '<label><input type="checkbox" name="bid_rollout_revoke" value="1" /> ' . esc_html__( 'Freigabe zurücknehmen (wieder in die Warteschlange)', 'bid-catalog' ) . '</label>';
			return;
		}
		echo '<p>' . esc_html__( 'Noch nicht freigegeben: noindex, nicht in der Sitemap. Besucher sehen den Inhalt normal.', 'bid-catalog' ) . '</p>';
		$options = array(
			''     => __( 'Automatisch nach Rangfolge', 'bid-catalog' ),
			'pin'  => __( 'In der nächsten Charge zuerst', 'bid-catalog' ),
			'now'  => __( 'Sofort freigeben', 'bid-catalog' ),
			'hold' => __( 'Zurückhalten (nie automatisch)', 'bid-catalog' ),
		);
		echo '<select name="bid_rollout" style="width:100%">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $manual, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Kasten speichern.
	 *
	 * @param int      $post_id Inhalt.
	 * @param \WP_Post $post    Inhalt.
	 */
	public static function save_box( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( false !== wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		if ( ! empty( $_POST['bid_rollout_revoke'] ) ) {
			delete_post_meta( $post_id, self::META_RELEASE );
		}
		if ( isset( $_POST['bid_rollout'] ) ) {
			$choice = sanitize_key( wp_unslash( $_POST['bid_rollout'] ) );
			if ( 'now' === $choice ) {
				update_post_meta( $post_id, self::META_RELEASE, gmdate( 'Y-m-d H:i:s' ) );
				delete_post_meta( $post_id, self::META_MANUAL );
			} elseif ( in_array( $choice, array( 'pin', 'hold' ), true ) ) {
				update_post_meta( $post_id, self::META_MANUAL, $choice );
			} else {
				delete_post_meta( $post_id, self::META_MANUAL );
			}
		}
		delete_transient( self::CACHE );
	}
}
