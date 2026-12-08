<?php
/**
 * Zusammenarbeit mit dem Plugin LiteSpeed Cache (Hostinger).
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Performance;

/**
 * Stellt LiteSpeed Cache reproduzierbar ein (ADR-0009) und sagt dem Cache, wann Seiten neu entstehen müssen.
 *
 * Nur Hooks der offiziellen LiteSpeed-API, kein Aufruf von Klassen des Plugins. Ohne LiteSpeed Cache bleibt alles
 * wirkungslos. Ganz abschaltbar mit `define( 'BID_LITESPEED', false );` in der wp-config.php.
 *
 * 1. Datenschutz-Sperren (bei jedem Aufruf erzwungen): keine Dienste über fremde Server (QUIC.cloud-CDN,
 *    Bildoptimierung, kritisches/ungenutztes CSS, Gastmodus, Neuigkeiten), kein Cache für Angemeldete, REST und
 *    Anmeldeseite. Freigabe nur mit `define( 'BID_LITESPEED_EXTERNAL', true );` nach Zustimmung des Inhabers.
 * 2. Grundeinstellung (einmal je Profilversion gespeichert, danach im LiteSpeed-Menü änderbar).
 * 3. Regeln je Aufruf: Seiten mit Amazon-Daten bekommen das Etikett `bid_amazon` und höchstens 6 Stunden Laufzeit.
 * 4. Leeren: Amazon-Daten geändert → Etikett leeren. KI-Bild gesetzt oder BrauchIchDoch-Einstellung gespeichert →
 *    alles leeren. Beiträge, Kategorien, Menüs und Theme leert LiteSpeed Cache selbst.
 */
final class LiteSpeed {

	public const PROFILE_OPTION  = 'bid_litespeed_profile';
	public const PROFILE_VERSION = 1;
	public const TAG_AMAZON      = 'bid_amazon';
	public const AMAZON_TTL      = 21600;
	public const FALLBACK_TTL    = 900;

	/**
	 * Optionen, die nie ein Leeren auslösen (Zähler, Sperren, Protokolle, Fortschritt).
	 */
	private const QUIET_OPTION = '/(_lock|_log|_last_error|_error|_errors|_progress|_state|_queue|_spent|_seen|_notice|_cursor|_stats|_version|_profile)$/';

	/**
	 * Merker, damit ein Aufruf das Leeren nur einmal anstößt.
	 *
	 * @var array<string, bool>
	 */
	private static array $queued = array();

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'litespeed_init', array( self::class, 'force' ) );
		add_action( 'admin_init', array( self::class, 'apply_profile' ) );
		add_action( 'template_redirect', array( self::class, 'request_rules' ), 1 );
		add_action( 'bid_amazon_rendered', array( self::class, 'tag_amazon' ) );
		add_action( 'bid_amazon_fallback_rendered', array( self::class, 'tag_fallback' ) );
		add_action( 'bid_amazon_data_changed', array( self::class, 'purge_amazon' ) );
		add_action( 'bid_ai_image_set', array( self::class, 'purge_all' ) );
		add_action( 'updated_option', array( self::class, 'option_changed' ) );
		add_action( 'added_option', array( self::class, 'option_changed' ) );
		add_action( 'deleted_option', array( self::class, 'option_changed' ) );
	}

	/**
	 * Modul aktiv?
	 */
	public static function enabled(): bool {
		return ! defined( 'BID_LITESPEED' ) || false !== constant( 'BID_LITESPEED' );
	}

	/**
	 * Dürfen Dienste über fremde Server laufen? Nur nach ausdrücklicher Freigabe in der wp-config.php.
	 */
	public static function external_allowed(): bool {
		return defined( 'BID_LITESPEED_EXTERNAL' ) && true === constant( 'BID_LITESPEED_EXTERNAL' );
	}

	/**
	 * Einstellungen, die immer gelten (Datenschutz und Zugangsschutz).
	 *
	 * @param bool $external Fremde Dienste freigegeben.
	 * @return array<string, bool|int>
	 */
	public static function forced( bool $external ): array {
		$forced = array(
			'cache-priv'         => false, // Angemeldete (Redaktion, Testumgebung) sehen nie eine zwischengespeicherte Seite.
			'cache-commenter'    => false,
			'cache-rest'         => false, // REST nur frisch: Zugangsschutz und Klicksignal.
			'cache-page_login'   => false,
			'esi'                => false,
			'crawler'            => false, // Kein Selbstaufruf aller Seiten, schont das Hosting.
			'util-instant_click' => false,
		);
		if ( $external ) {
			return $forced;
		}
		return $forced + array(
			'cdn-quic'       => false,
			'cdn'            => false,
			'guest'          => false,
			'guest_optm'     => false,
			'optm-ucss'      => false,
			'optm-css_async' => false,
			'optm-localize'  => false,
			'media-lqip'     => false,
			'media-vpi'      => false,
			'img_optm-auto'  => false,
			'img_optm-webp'  => 0,
			'news'           => false,
		);
	}

	/**
	 * Grundeinstellung, einmal gespeichert. Bewusst vorsichtig: Seiten-Cache an, nur CSS verkleinern,
	 * kein Zusammenfassen oder Verzögern von Skripten (Farbschema, Einwilligung und Klicksignal müssen sofort laufen).
	 *
	 * @return array<string, bool|int|string[]>
	 */
	public static function profile(): array {
		return array(
			'cache'                   => true,
			'cache-resources'         => true,
			'cache-mobile'            => false, // Theme ist responsiv, eine Fassung für alle Geräte.
			'cache-browser'           => true,
			'cache-ttl_pub'           => 604800,
			'cache-ttl_frontpage'     => 604800,
			'cache-ttl_feed'          => 86400,
			'cache-exc_qs'            => array( 'kontakt' ),
			'purge-upgrade'           => true,
			'optm-css_min'            => true,
			'optm-css_comb'           => false,
			'optm-js_min'             => false,
			'optm-js_comb'            => false,
			'optm-js_defer'           => 0,
			'optm-html_min'           => false,
			'optm-qs_rm'              => false,
			'optm-emoji_rm'           => true,
			'optm-guest_only'         => true,
			'media-lazy'              => false, // WordPress setzt loading="lazy" selbst, ohne zusätzliches Skript.
			'media-iframe_lazy'       => false,
			'media-add_missing_sizes' => true,
			'object'                  => false,
			'auto_upgrade'            => false,
		) + self::forced( self::external_allowed() );
	}

	/**
	 * Datenschutz-Sperren bei jedem Aufruf durchsetzen (Hook `litespeed_init`).
	 */
	public static function force(): void {
		foreach ( self::forced( self::external_allowed() ) as $key => $value ) {
			do_action( 'litespeed_conf_force', $key, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
		}
	}

	/**
	 * Grundeinstellung speichern, wenn eine neue Profilversion vorliegt. Schreibt auch die .htaccess-Regeln.
	 */
	public static function apply_profile(): void {
		if ( ! has_action( 'litespeed_save_conf' ) || ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		if ( (int) get_option( self::PROFILE_OPTION, 0 ) >= self::PROFILE_VERSION ) {
			return;
		}
		do_action( 'litespeed_save_conf', self::profile() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
		update_option( self::PROFILE_OPTION, self::PROFILE_VERSION, false );
	}

	/**
	 * Regeln für den aktuellen Aufruf.
	 */
	public static function request_rules(): void {
		// Rückmeldung des Kontaktformulars (?kontakt=…) nie zwischenspeichern.
		if ( isset( $_GET['kontakt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Lesen, keine Aktion.
			do_action( 'litespeed_control_set_nocache', 'bid contact form result' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
		}
	}

	/**
	 * Seite zeigt Amazon-Daten: Etikett setzen und Laufzeit begrenzen.
	 */
	public static function tag_amazon(): void {
		do_action( 'litespeed_tag_add', self::TAG_AMAZON ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
		$ttl = isset( self::$queued['fallback'] ) ? self::FALLBACK_TTL : self::AMAZON_TTL;
		do_action( 'litespeed_control_set_ttl', $ttl, 'bid amazon data' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
	}

	/**
	 * Seite mit Ersatzkacheln: höchstens 15 Minuten zwischenspeichern, damit echte Produkte bald wieder erscheinen.
	 */
	public static function tag_fallback(): void {
		self::$queued['fallback'] = true;
		do_action( 'litespeed_control_set_ttl', self::FALLBACK_TTL, 'bid amazon fallback tiles' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
	}

	/**
	 * Amazon-Daten geändert: alle Seiten mit Amazon-Daten neu erzeugen lassen.
	 */
	public static function purge_amazon(): void {
		if ( isset( self::$queued['amazon'] ) ) {
			return;
		}
		self::$queued['amazon'] = true;
		do_action( 'litespeed_purge', self::TAG_AMAZON ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
	}

	/**
	 * Alles leeren (einmal je Aufruf).
	 */
	public static function purge_all(): void {
		if ( isset( self::$queued['all'] ) ) {
			return;
		}
		self::$queued['all'] = true;
		do_action( 'litespeed_purge_all', 'bid content changed' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- API von LiteSpeed Cache.
	}

	/**
	 * Löst eine geänderte Option ein Leeren aus? Nur BrauchIchDoch-Einstellungen, die jemand im Admin speichert.
	 *
	 * @param string $option Name der Option.
	 * @param bool   $admin  Aufruf im Admin, ohne Cron und AJAX.
	 */
	public static function purges_on( string $option, bool $admin ): bool {
		if ( ! $admin || ! str_starts_with( $option, 'bid_' ) || 1 === preg_match( self::QUIET_OPTION, $option ) ) {
			return false;
		}
		/**
		 * Entscheidet, ob eine geänderte BrauchIchDoch-Option den Seiten-Cache leert.
		 *
		 * @param bool   $purge  Leeren.
		 * @param string $option Name der Option.
		 */
		return (bool) apply_filters( 'bid_litespeed_purge_option', true, $option );
	}

	/**
	 * Hook für geänderte Optionen.
	 *
	 * @param mixed $option Name der Option.
	 */
	public static function option_changed( mixed $option ): void {
		if ( ! is_string( $option ) ) {
			return;
		}
		if ( self::purges_on( $option, is_admin() && ! wp_doing_cron() && ! wp_doing_ajax() ) ) {
			self::purge_all();
		}
	}

	/**
	 * Merker zurücksetzen (Tests).
	 */
	public static function reset(): void {
		self::$queued = array();
	}
}
