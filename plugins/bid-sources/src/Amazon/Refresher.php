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
 * Stündlicher Lauf: abgelaufene Inhalte leeren, dann die fälligsten ASINs nachladen.
 *
 * Je Lauf höchstens ein Vierundzwanzigstel des Aktualisierungsbudgets (Option `bid_amazon_refresh_share`,
 * Standard 0,6 des Tageskontingents), höchstens eine Anfrage pro Sekunde.
 */
final class Refresher {

	public const HOOK          = 'bid_amazon_refresh';
	public const SHARE_OPTION  = 'bid_amazon_refresh_share';
	public const MAX_PER_RUN   = 30;
	public const PAUSE_MICROS  = 1100000;
	public const LOG_OPTION    = 'bid_amazon_refresh_log';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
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
	 * Ein Lauf.
	 */
	public static function run(): void {
		Store::purge_expired();
		if ( ! Credentials::configured() || Client::paused() ) {
			return;
		}
		$share    = get_option( self::SHARE_OPTION, 0.6 );
		$requests = self::requests_per_run( Client::daily_limit(), is_numeric( $share ) ? (float) $share : 0.6 );
		$due      = Freshness::due( Store::expiries(), time(), $requests * Request::MAX_ITEMS );
		$saved    = 0;
		$messages = array();
		foreach ( array_chunk( $due, Request::MAX_ITEMS ) as $index => $batch ) {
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
}
