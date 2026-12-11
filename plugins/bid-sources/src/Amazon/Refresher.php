<?php
/**
 * Regelmäßige Aktualisierung der Amazon-Daten.
 *
 * @package BrauchIchDoch\Sources
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Amazon;

use BrauchIchDoch\Sources\Budget;

/**
 * Stündlicher Lauf (und bald nach Seitenaufrufen mit fehlenden Daten): abgelaufene Inhalte leeren, dann nur die
 * ASINs nachladen, die angesehene Boxen brauchen (siehe candidates()).
 *
 * Je Lauf höchstens ein Vierundzwanzigstel des Aktualisierungsbudgets (Option `bid_amazon_refresh_share`,
 * Standard 0,6 des Tageskontingents), höchstens eine Anfrage pro Sekunde.
 */
final class Refresher {

	public const HOOK         = 'bid_amazon_refresh';
	public const SHARE_OPTION = 'bid_amazon_refresh_share';
	public const MAX_PER_RUN  = 10;
	public const PAUSE_MICROS = 1100000;
	public const LOG_OPTION   = 'bid_amazon_refresh_log';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, RunLog::wrap( self::HOOK, array( self::class, 'run' ) ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Stündlichen Lauf einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/**
	 * Plan beim Deaktivieren entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Anfragen je Lauf.
	 *
	 * @param int   $daily_limit Tageskontingent.
	 * @param float $share       Anteil für die Aktualisierung.
	 */
	public static function requests_per_run( int $daily_limit, float $share ): int {
		$per_day = ( new Budget( $daily_limit, $share ) )->refresh_requests_per_day();
		return max( 0, min( self::MAX_PER_RUN, intdiv( $per_day, 24 ) ) );
	}

	/**
	 * Welche ASINs dieser Lauf per getItems lädt (ohne WordPress testbar):
	 *
	 * 1. ASINs, die auf Besucherseiten ohne gültige Daten auffielen (zuletzt gesehene zuerst), sofern ihre Daten
	 *    wirklich fehlen oder abgelaufen sind. Kürzlich von Amazon nicht gelieferte ASINs tragen eine Ablaufzeit
	 *    in der Zukunft und warten so 6 Stunden.
	 * 2. Fest gewählte Produkte angesehener Regale, deren Daten in der nächsten Stunde ablaufen.
	 *
	 * Alles andere erneuert die tägliche Suche der Box, die die Produktdaten gleich mitliefert.
	 *
	 * @param string[]                   $pending  Fehlende ASINs aus Seitenaufrufen.
	 * @param array<string, string|null> $expiries ASIN => content_expires_at.
	 * @param string[]                   $pinned   Fest gewählte ASINs angesehener Regale.
	 * @param int                        $now      Jetzt.
	 * @param int                        $max      Höchstzahl.
	 * @param int                        $margin   Vorlauf für feste Produkte in Sekunden.
	 * @return list<string>
	 */
	public static function candidates( array $pending, array $expiries, array $pinned, int $now, int $max, int $margin = 3600 ): array {
		$list = array();
		foreach ( $pending as $asin ) {
			$asin = (string) $asin;
			if ( self::expires( $expiries, $asin ) <= $now ) {
				$list[ $asin ] = $asin;
			}
		}
		foreach ( $pinned as $asin ) {
			$asin = (string) $asin;
			if ( self::expires( $expiries, $asin ) - $margin <= $now ) {
				$list[ $asin ] = $asin;
			}
		}
		return array_slice( array_values( $list ), 0, max( 0, $max ) );
	}

	/**
	 * Ablaufzeit einer ASIN als Unix-Zeit, 0 wenn nie geladen.
	 *
	 * @param array<string, string|null> $expiries Ablaufzeiten.
	 * @param string|int                 $asin     ASIN.
	 */
	private static function expires( array $expiries, string|int $asin ): int {
		$value = $expiries[ (string) $asin ] ?? null;
		$time  = null === $value ? false : strtotime( $value . ' UTC' );
		return false === $time ? 0 : $time;
	}

	/**
	 * Fest gewählte Produkte der Regale, die in den letzten 7 Tagen jemand gesehen hat.
	 *
	 * @return list<string>
	 */
	public static function pinned(): array {
		if ( ! taxonomy_exists( Shelf::TAXONOMY ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => Shelf::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => Shelf::META_PINNED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- im Hintergrund, wenige Kategorien.
			)
		);
		$boxes = Demand::current()['boxes'];
		$now   = time();
		$list  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
			$seen = $boxes[ 'term:' . (int) $term_id ]['seen'] ?? 0;
			if ( $now - $seen < Demand::MAX_AGE ) {
				$list = array_merge( $list, Shelf::get_list( (int) $term_id, Shelf::META_PINNED ) );
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Ein Lauf: nur, was angesehene Boxen wirklich brauchen, gebündelt zu je zehn ASINs.
	 */
	public static function run(): void {
		Store::purge_expired();
		if ( ! Credentials::configured() || Client::paused() ) {
			return;
		}
		$share    = get_option( self::SHARE_OPTION, 0.6 );
		$requests = self::requests_per_run( Client::daily_limit(), is_numeric( $share ) ? (float) $share : 0.6 );
		$pending  = Demand::pending_asins( time() );
		$due      = self::candidates( $pending, Store::expiries(), self::pinned(), time(), $requests * Request::MAX_ITEMS );
		// Inzwischen gültige ASINs (z. B. durch eine Suche) brauchen keine eigene Anfrage mehr.
		Demand::resolved( array_values( array_diff( $pending, Store::missing( $pending ) ) ) );
		$saved    = 0;
		$messages = array();
		foreach ( self::batches( $due ) as $index => $batch ) {
			if ( $index > 0 ) {
				usleep( self::PAUSE_MICROS );
			}
			$result = Client::get_items( $batch );
			if ( ! $result['ok'] ) {
				$messages[] = $result['message'];
				break;
			}
			foreach ( $result['items'] as $item ) {
				Store::save( $item );
				++$saved;
			}
			Store::invalidate( $result['failed'] );
			Demand::resolved( $batch );
		}
		if ( count( $due ) > $saved && array() === $messages ) {
			Demand::soon( Demand::follow_up() );
		}
		update_option(
			self::LOG_OPTION,
			array(
				'time'    => gmdate( 'c' ),
				'due'     => count( $due ),
				'saved'   => $saved,
				'message' => implode( ' ', array_unique( $messages ) ),
			),
			false
		);
	}

	/**
	 * ASINs in Anfragen zu je höchstens zehn teilen, jede ASIN nur einmal (ohne WordPress testbar).
	 *
	 * @param array<int, mixed> $asins ASINs.
	 * @return list<list<string>>
	 */
	public static function batches( array $asins ): array {
		return array_chunk( Shelf::asin_list( $asins ), Request::MAX_ITEMS );
	}
}
