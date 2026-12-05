<?php
/**
 * KI-Bilder über die OpenAI-Bild-API erzeugen, mit Budgetsperre.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\AiImages;

use WP_Error;

/**
 * Erzeugt Entwürfe über die OpenAI-API und speichert sie als WebP in der Mediathek.
 *
 * Der API-Schlüssel kommt nur aus wp-config.php (`BID_OPENAI_KEY`), nie aus der Datenbank oder dem Repository.
 * Jeder Aufruf wird vor dem Senden gegen das Monatsbudget geprüft.
 */
final class Generator {

	/**
	 * Adresse der Bild-API.
	 */
	public const ENDPOINT = 'https://api.openai.com/v1/images/generations';

	/**
	 * Standardmodell (änderbar mit `BID_KI_BILD_MODELL`).
	 */
	public const DEFAULT_MODEL = 'gpt-image-2';

	/**
	 * Bildgröße (Querformat 3:2).
	 */
	public const SIZE = '1536x1024';

	/**
	 * Monatsbudget in Cent, wenn `BID_KI_BUDGET_CENT` fehlt (Vorschlag 10 €).
	 */
	public const DEFAULT_BUDGET_CENT = 1000;

	/**
	 * Option mit dem Verbrauch des laufenden Monats.
	 */
	public const OPTION_SPENT = 'bid_ki_spent';

	/**
	 * Geschätzte Kosten je Bild in Cent (aufgerundet, Querformat, Stand 28.11.2026).
	 *
	 * Mittel ≈ 0,04 US-Dollar, hoch ≈ 0,17 US-Dollar. Bewusst etwas höher angesetzt,
	 * damit die Sperre eher zu früh als zu spät greift.
	 *
	 * @var array<string, int>
	 */
	public const COST_CENT = array(
		'medium' => 5,
		'high'   => 20,
	);

	/**
	 * Anzahl Entwürfe je Klick: eins, weitere nur auf erneuten Klick.
	 */
	public const DRAFTS = 1;

	/**
	 * Höchstzahl wartender Entwürfe je Seite.
	 */
	public const MAX_PENDING = 5;

	/**
	 * Hooks registrieren.
	 */
	public static function hooks(): void {
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'mark_subsizes' ), 20, 2 );
	}

	/**
	 * API-Schlüssel aus wp-config.php oder null.
	 */
	public static function key(): ?string {
		$key = defined( 'BID_OPENAI_KEY' ) ? constant( 'BID_OPENAI_KEY' ) : '';
		return is_string( $key ) && '' !== trim( $key ) ? trim( $key ) : null;
	}

	/**
	 * Modellname.
	 */
	public static function model(): string {
		$model = defined( 'BID_KI_BILD_MODELL' ) ? constant( 'BID_KI_BILD_MODELL' ) : '';
		return is_string( $model ) && 1 === preg_match( '/^[a-z0-9][a-z0-9.\-]{1,60}$/', $model ) ? $model : self::DEFAULT_MODEL;
	}

	/**
	 * Monatsbudget in Cent.
	 */
	public static function budget_cent(): int {
		$value = defined( 'BID_KI_BUDGET_CENT' ) ? (int) constant( 'BID_KI_BUDGET_CENT' ) : self::DEFAULT_BUDGET_CENT;
		return max( 0, $value );
	}

	/**
	 * Verbrauch des laufenden Monats in Cent.
	 */
	public static function spent_cent(): int {
		$stored = get_option( self::OPTION_SPENT, array() );
		if ( ! is_array( $stored ) || ( $stored['monat'] ?? '' ) !== gmdate( 'Y-m' ) ) {
			return 0;
		}
		return max( 0, (int) ( $stored['cent'] ?? 0 ) );
	}

	/**
	 * Verbrauch erhöhen.
	 *
	 * @param int $cent Betrag.
	 */
	public static function add_spent( int $cent ): void {
		update_option(
			self::OPTION_SPENT,
			array(
				'monat' => gmdate( 'Y-m' ),
				'cent'  => self::spent_cent() + max( 0, $cent ),
			),
			false
		);
	}

	/**
	 * Bereinigt die Qualitätsstufe.
	 *
	 * @param mixed $quality Eingabe.
	 */
	public static function sanitize_quality( mixed $quality ): string {
		return 'high' === $quality ? 'high' : 'medium';
	}

	/**
	 * Geschätzte Kosten eines Aufrufs in Cent.
	 *
	 * @param int    $count   Anzahl Bilder.
	 * @param string $quality Qualität.
	 */
	public static function cost( int $count, string $quality ): int {
		return max( 0, $count ) * self::COST_CENT[ self::sanitize_quality( $quality ) ];
	}

	/**
	 * Ob ein Aufruf ins Budget passt.
	 *
	 * @param int    $count   Anzahl Bilder.
	 * @param string $quality Qualität.
	 */
	public static function within_budget( int $count, string $quality ): bool {
		return self::spent_cent() + self::cost( $count, $quality ) <= self::budget_cent();
	}

	/**
	 * Vollständiger Prompt aus Stil-Leitfaden und Motiv.
	 *
	 * @param string $motif Motiv (englisch).
	 * @param string $free  Seite mit ruhiger Fläche: `left` oder `right`.
	 */
	public static function prompt( string $motif, string $free = 'left' ): string {
		$motif = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $motif ) ) ?? '' );
		$free  = 'right' === $free ? 'right' : 'left';
		return 'Editorial lifestyle photograph, photorealistic, natural soft daylight, calm and warm mood, 3:2 landscape. '
			. 'Subject: ' . $motif . '. Contemporary everyday setting in Germany. '
			. 'Muted natural palette (warm off-white, sand, stone, charcoal) with at most one small accent in bright yellow (#FFD400). '
			. 'Leave calm negative space on the ' . $free . ' third of the image. '
			. 'Objects look generic and unbranded; this is a mood image, not a product photo or advertisement. '
			. 'No text, no letters, no logos, no brand names, no recognizable human faces.';
	}

	/**
	 * Erzeugt Entwürfe für ein Ziel und legt sie in der Mediathek ab.
	 *
	 * @param Target $target  Ziel.
	 * @param string $quality Qualität `medium` oder `high`.
	 * @return list<int>|WP_Error IDs der neuen Anhänge.
	 */
	public static function generate( Target $target, string $quality ): array|WP_Error {
		$result = self::request( $target, $quality );
		// Fehler am Bildplatz merken, damit die Liste den Grund zeigt; Erfolg löscht ihn.
		Images::set_error( $target, is_wp_error( $result ) ? $result->get_error_message() : '' );
		return $result;
	}

	/**
	 * Ob ein Fehler vorübergehend ist (Netz, Ratenbegrenzung, Serverfehler der API) und ein zweiter Versuch lohnt.
	 *
	 * @param WP_Error $error Fehler.
	 */
	public static function is_temporary( WP_Error $error ): bool {
		if ( 'bid_ki_http' === $error->get_error_code() ) {
			return true;
		}
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
		return 'bid_ki_api' === $error->get_error_code() && ( 429 === $status || $status >= 500 );
	}

	/**
	 * Anfrage an die Bild-API und Ablage der Entwürfe.
	 *
	 * @param Target $target  Ziel.
	 * @param string $quality Qualität.
	 * @return list<int>|WP_Error
	 */
	private static function request( Target $target, string $quality ): array|WP_Error {
		$key = self::key();
		if ( null === $key ) {
			return new WP_Error( 'bid_ki_key', __( 'Der OpenAI-Schlüssel fehlt in wp-config.php (BID_OPENAI_KEY).', 'bid-core' ) );
		}
		$quality = self::sanitize_quality( $quality );
		$count   = self::DRAFTS;
		if ( ! self::within_budget( $count, $quality ) ) {
			return new WP_Error( 'bid_ki_budget', __( 'Das Monatsbudget für KI-Bilder ist erreicht. Neue Bilder sind ab dem nächsten Monat oder nach Anheben des Budgets möglich.', 'bid-core' ) );
		}
		if ( count( Images::drafts( $target ) ) >= self::MAX_PENDING ) {
			return new WP_Error( 'bid_ki_pending', __( 'Es warten schon fünf Entwürfe. Bitte erst einen freigeben oder verwerfen.', 'bid-core' ) );
		}
		$motif = Images::motif( $target );
		if ( '' === $motif ) {
			return new WP_Error( 'bid_ki_motiv', __( 'Für dieses Ziel ist noch kein Motiv hinterlegt.', 'bid-core' ) );
		}
		$prompt = self::prompt( $motif );
		$alt    = $target->title;

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 240,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'    => (string) wp_json_encode(
					array(
						'model'              => self::model(),
						'prompt'             => $prompt,
						'n'                  => $count,
						'size'               => self::SIZE,
						'quality'            => $quality,
						'output_format'      => 'webp',
						'output_compression' => 82,
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: technischer Grund, z. B. Zeitüberschreitung. */
			return new WP_Error( 'bid_ki_http', sprintf( __( 'Die Bild-API war nicht erreichbar (%s). Bitte später erneut versuchen.', 'bid-core' ), sanitize_text_field( $response->get_error_message() ) ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			$message = is_array( $body ) && isset( $body['error']['message'] ) && is_string( $body['error']['message'] ) ? $body['error']['message'] : (string) $code;
			return new WP_Error( 'bid_ki_api', sprintf( /* translators: %s: Fehlermeldung der API. */ __( 'Die Bild-API meldet einen Fehler: %s', 'bid-core' ), sanitize_text_field( $message ) ), array( 'status' => $code ) );
		}

		$ids = array();
		foreach ( $body['data'] as $index => $item ) {
			$raw = is_array( $item ) && isset( $item['b64_json'] ) && is_string( $item['b64_json'] ) ? base64_decode( $item['b64_json'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Bilddaten der API.
			if ( false === $raw || '' === $raw ) {
				continue;
			}
			$saved = self::save( Optimizer::shrink_bytes( self::to_webp( $raw ) ), $target, $prompt, $alt, (int) $index + 1 );
			if ( $saved > 0 ) {
				$ids[] = $saved;
			}
		}
		// Abgerechnet wird, was die API geliefert hat.
		self::add_spent( self::cost( count( $body['data'] ), $quality ) );

		if ( array() === $ids ) {
			return new WP_Error( 'bid_ki_save', __( 'Die Bilder konnten nicht gespeichert werden.', 'bid-core' ) );
		}
		return $ids;
	}

	/**
	 * Wandelt PNG oder JPEG in WebP um; WebP bleibt unverändert.
	 *
	 * @param string $raw Bilddaten.
	 */
	public static function to_webp( string $raw ): string {
		if ( 'RIFF' === substr( $raw, 0, 4 ) && 'WEBP' === substr( $raw, 8, 4 ) ) {
			return $raw;
		}
		if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagewebp' ) ) {
			return $raw;
		}
		$image = @imagecreatefromstring( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- ungültige Daten werden unten behandelt.
		if ( false === $image ) {
			return $raw;
		}
		ob_start();
		imagewebp( $image, null, 82 );
		$webp = (string) ob_get_clean();
		return '' !== $webp ? $webp : $raw;
	}

	/**
	 * Speichert ein Bild als Entwurf in der Mediathek.
	 *
	 * @param string $data   WebP-Daten.
	 * @param Target $target Ziel.
	 * @param string $prompt Prompt.
	 * @param string $alt    Alt-Text-Vorschlag.
	 * @param int    $number Nummer des Entwurfs.
	 * @return int Anhang-ID oder 0.
	 */
	private static function save( string $data, Target $target, string $prompt, string $alt, int $number ): int {
		$is_webp = 'RIFF' === substr( $data, 0, 4 );
		$name    = sanitize_file_name( 'ki-' . ( '' !== $target->slug ? $target->slug : $target->type . '-' . $target->id ) . '-' . gmdate( 'Ymd-His' ) . '-' . $number ) . ( $is_webp ? '.webp' : '.png' );
		if ( $is_webp ) {
			$data = Xmp::add( $data );
		}
		$upload = wp_upload_bits( $name, null, $data );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $is_webp ? 'image/webp' : 'image/png',
				'post_title'     => '' !== $alt ? $alt : __( 'KI-Bild', 'bid-core' ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		if ( $attachment_id <= 0 ) {
			return 0;
		}
		update_post_meta( $attachment_id, Images::META_AI, '1' );
		update_post_meta( $attachment_id, Images::META_PROMPT, $prompt );
		update_post_meta( $attachment_id, Images::META_DRAFT_FOR, $target->key() );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$meta = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
		wp_update_attachment_metadata( $attachment_id, $meta );
		return $attachment_id;
	}

	/**
	 * Schreibt die KI-Markierung auch in alle verkleinerten Fassungen.
	 *
	 * @param mixed $metadata      Metadaten des Anhangs.
	 * @param mixed $attachment_id Anhang.
	 * @return mixed
	 */
	public static function mark_subsizes( mixed $metadata, mixed $attachment_id ): mixed {
		if ( ! is_array( $metadata ) || ! Images::is_ai( (int) $attachment_id ) ) {
			return $metadata;
		}
		$file = get_attached_file( (int) $attachment_id );
		if ( ! is_string( $file ) || '' === $file ) {
			return $metadata;
		}
		$dir = dirname( $file );
		foreach ( (array) ( $metadata['sizes'] ?? array() ) as $size ) {
			if ( is_array( $size ) && isset( $size['file'], $size['mime-type'] ) && 'image/webp' === $size['mime-type'] ) {
				Xmp::mark_file( $dir . '/' . basename( (string) $size['file'] ) );
			}
		}
		return $metadata;
	}
}
