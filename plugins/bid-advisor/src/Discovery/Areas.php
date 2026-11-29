<?php
/**
 * Entdeckungsbereiche als Einstellung.
 *
 * @package BrauchIchDoch\Advisor
 */

declare(strict_types=1);

namespace BrauchIchDoch\Advisor\Discovery;

/**
 * Bereiche sind Daten (Name, Reihenfolge, an/aus, Kriterium, Mindestzahl), die Kriterien sind Code.
 *
 * Ein Bereich erscheint nur, wenn sein Kriterium mindestens die eingestellte Zahl an Treffern liefert.
 * So steht „Beliebt“ oder „Neu“ nur dort, wo Daten es belegen (Vorgabe des Inhabers).
 */
final class Areas {

	public const OPTION = 'bid_discovery_areas';

	public const CRITERIA = array( 'latest', 'formats', 'types', 'season', 'clicks', 'provider' );

	public const MAX_ITEMS = 12;

	/**
	 * Bezeichnung je Kriterium für den Admin.
	 *
	 * @return array<string, string>
	 */
	public static function criteria_labels(): array {
		return array(
			'latest'   => __( 'Neu veröffentlicht (Tage)', 'bid-advisor' ),
			'formats'  => __( 'Formate', 'bid-advisor' ),
			'types'    => __( 'Inhaltstypen (z. B. Kollektionen)', 'bid-advisor' ),
			'season'   => __( 'Saison (Monate und Schlagwort)', 'bid-advisor' ),
			'clicks'   => __( 'Klicks auf Partnerlinks, letzte 30 Tage', 'bid-advisor' ),
			'provider' => __( 'Von einem Plugin geliefert', 'bid-advisor' ),
		);
	}

	/**
	 * Freigegebene Bereiche mit Startwerten.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function defaults(): array {
		return array(
			array(
				'slug'      => 'neu',
				'label'     => 'Neu bei uns',
				'criterion' => 'latest',
				'days'      => 30,
				'min'       => 3,
			),
			array(
				'slug'      => 'fundstuecke',
				'label'     => 'Fundstücke',
				'criterion' => 'formats',
				'formats'   => array( 'kennst-du-das-schon', 'neu-entdeckt' ),
				'min'       => 3,
			),
			array(
				'slug'      => 'alltagshelfer',
				'label'     => 'Alltagshelfer',
				'criterion' => 'formats',
				'formats'   => array( 'ein-problem-eine-loesung', 'kleines-geld', 'frueher-gebraucht' ),
				'min'       => 3,
			),
			array(
				'slug'      => 'saison',
				'label'     => 'Jetzt gerade',
				'criterion' => 'season',
				'seasons'   => array(
					array(
						'tag'    => 'saison-winter',
						'label'  => 'Jetzt im Winter',
						'months' => array( 12, 1, 2 ),
					),
					array(
						'tag'    => 'saison-fruehling',
						'label'  => 'Jetzt im Frühling',
						'months' => array( 3, 4, 5 ),
					),
					array(
						'tag'    => 'saison-sommer',
						'label'  => 'Jetzt im Sommer',
						'months' => array( 6, 7, 8 ),
					),
					array(
						'tag'    => 'saison-herbst',
						'label'  => 'Jetzt im Herbst',
						'months' => array( 9, 10, 11 ),
					),
				),
				'min'       => 3,
			),
			array(
				'slug'      => 'goenn-ich-mir',
				'label'     => 'Gönn ich mir',
				'criterion' => 'formats',
				'formats'   => array( 'goenn-ich-mir' ),
				'min'       => 3,
			),
			array(
				'slug'      => 'beliebt',
				'label'     => 'Beliebt',
				'criterion' => 'clicks',
				'min'       => 4,
			),
			array(
				'slug'      => 'haeufig-geklickt',
				'label'     => 'Häufig geklickt',
				'criterion' => 'clicks',
				'min'       => 4,
			),
			array(
				'slug'      => 'markenwelten',
				'label'     => 'Markenwelten',
				'criterion' => 'provider',
				'min'       => 3,
			),
			array(
				'slug'      => 'kollektionen',
				'label'     => 'Kollektionen',
				'criterion' => 'types',
				'types'     => array( 'bid_collection' ),
				'min'       => 3,
			),
		);
	}

	/**
	 * Einen Bereich bereinigen; unbekannte Kriterien führen zu null.
	 *
	 * @param array<mixed> $raw Eingabe.
	 * @return array{slug: string, label: string, criterion: string, active: bool, min: int, days: int, formats: string[], types: string[], seasons: list<array{tag: string, label: string, months: int[]}>}|null
	 */
	public static function sanitize( array $raw ): ?array {
		$slug      = self::key( (string) ( $raw['slug'] ?? '' ) );
		$criterion = (string) ( $raw['criterion'] ?? '' );
		if ( '' === $slug || ! in_array( $criterion, self::CRITERIA, true ) ) {
			return null;
		}
		$label   = trim( wp_strip_all_tags( (string) ( $raw['label'] ?? $slug ) ) );
		$formats = array();
		foreach ( (array) ( $raw['formats'] ?? array() ) as $format ) {
			$format = self::key( (string) $format );
			if ( '' !== $format && ! in_array( $format, $formats, true ) ) {
				$formats[] = $format;
			}
		}
		$types = array();
		foreach ( (array) ( $raw['types'] ?? array() ) as $type ) {
			$type = self::key( (string) $type );
			if ( '' !== $type && ! in_array( $type, $types, true ) ) {
				$types[] = $type;
			}
		}
		$seasons = array();
		foreach ( (array) ( $raw['seasons'] ?? array() ) as $season ) {
			if ( ! is_array( $season ) ) {
				continue;
			}
			$months = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $season['months'] ?? array() ) ), static fn( int $m ): bool => $m >= 1 && $m <= 12 ) ) );
			$tag    = self::key( (string) ( $season['tag'] ?? '' ) );
			if ( '' !== $tag && array() !== $months ) {
				$seasons[] = array(
					'tag'    => $tag,
					'label'  => mb_substr( trim( wp_strip_all_tags( (string) ( $season['label'] ?? '' ) ) ), 0, 60 ),
					'months' => $months,
				);
			}
		}
		return array(
			'slug'      => $slug,
			'label'     => mb_substr( '' === $label ? $slug : $label, 0, 60 ),
			'criterion' => $criterion,
			'active'    => ! array_key_exists( 'active', $raw ) || ! empty( $raw['active'] ),
			'min'       => max( 1, min( self::MAX_ITEMS, (int) ( $raw['min'] ?? 3 ) ) ),
			'days'      => max( 1, min( 365, (int) ( $raw['days'] ?? 30 ) ) ),
			'formats'   => $formats,
			'types'     => $types,
			'seasons'   => $seasons,
		);
	}

	/**
	 * Schlüssel wie sanitize_key, ohne WordPress testbar.
	 *
	 * @param string $value Rohwert.
	 */
	public static function key( string $value ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
	}

	/**
	 * Alle Bereiche in gespeicherter Reihenfolge; ohne Speicherung die Startwerte.
	 *
	 * @param array<mixed>|null $stored Gespeicherte Liste (null = aus der Option lesen).
	 * @return list<array{slug: string, label: string, criterion: string, active: bool, min: int, days: int, formats: string[], types: string[], seasons: list<array{tag: string, label: string, months: int[]}>}>
	 */
	public static function all( ?array $stored = null ): array {
		if ( null === $stored ) {
			$option = function_exists( 'get_option' ) ? get_option( self::OPTION, null ) : null;
			$stored = is_array( $option ) ? $option : self::defaults();
		}
		$areas = array();
		foreach ( $stored as $row ) {
			$area = is_array( $row ) ? self::sanitize( $row ) : null;
			if ( null !== $area && ! isset( $areas[ $area['slug'] ] ) ) {
				$areas[ $area['slug'] ] = $area;
			}
		}
		return array_values( $areas );
	}

	/**
	 * Aktive Saison zu einem Zeitpunkt, sonst null.
	 *
	 * @param array<int, array<string, mixed>> $seasons Saisons (tag, label, months).
	 * @param int                              $now     Zeitpunkt (Unix).
	 * @return array{tag: string, label: string, months: int[]}|null
	 */
	public static function season( array $seasons, int $now ): ?array {
		$month = (int) gmdate( 'n', $now );
		foreach ( $seasons as $season ) {
			if ( in_array( $month, (array) ( $season['months'] ?? array() ), true ) ) {
				return array(
					'tag'    => (string) ( $season['tag'] ?? '' ),
					'label'  => (string) ( $season['label'] ?? '' ),
					'months' => array_map( 'intval', (array) $season['months'] ),
				);
			}
		}
		return null;
	}
}
