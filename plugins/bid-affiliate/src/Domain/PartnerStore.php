<?php
/**
 * Speicher für Partner und Vergütungssätze (WordPress-Optionen).
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Domain;

/**
 * Partner und Sätze als Optionen; Zugangsdaten gehören nie hierher, sondern in wp-config.php.
 */
final class PartnerStore {

	public const OPTION_PARTNERS = 'bid_partners';
	public const OPTION_RATES    = 'bid_rates';

	/**
	 * Alle Partner.
	 *
	 * @return list<Partner>
	 */
	public function all(): array {
		$partners = array();
		foreach ( (array) get_option( self::OPTION_PARTNERS, array() ) as $row ) {
			$partner = is_array( $row ) ? Partner::from_array( $row ) : null;
			if ( null !== $partner ) {
				$partners[ $partner->slug ] = $partner;
			}
		}
		return array_values( $partners );
	}

	/**
	 * Partner nach Schlüssel.
	 *
	 * @param string $slug Schlüssel.
	 */
	public function get( string $slug ): ?Partner {
		foreach ( $this->all() as $partner ) {
			if ( $partner->slug === $slug ) {
				return $partner;
			}
		}
		return null;
	}

	/**
	 * Partner anlegen oder ersetzen.
	 *
	 * @param Partner $partner Partner.
	 */
	public function save( Partner $partner ): void {
		$rows = array();
		foreach ( $this->all() as $existing ) {
			$rows[ $existing->slug ] = $existing->to_array();
		}
		$rows[ $partner->slug ] = $partner->to_array();
		update_option( self::OPTION_PARTNERS, array_values( $rows ), false );
	}

	/**
	 * Partner entfernen.
	 *
	 * @param string $slug Schlüssel.
	 */
	public function delete( string $slug ): void {
		$rows = array();
		foreach ( $this->all() as $existing ) {
			if ( $existing->slug !== $slug ) {
				$rows[] = $existing->to_array();
			}
		}
		update_option( self::OPTION_PARTNERS, $rows, false );
	}

	/**
	 * Standardpartner anlegen, ausgeschaltet.
	 */
	public function seed_defaults(): void {
		if ( array() !== $this->all() ) {
			return;
		}
		$this->save( new Partner( 'amazon', 'Amazon', 'amazon', false, false ) );
		$this->save( new Partner( 'awin', 'Awin', 'awin', false, false ) );
	}

	/**
	 * Vergütungssätze.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function rates(): array {
		$rates = array();
		foreach ( (array) get_option( self::OPTION_RATES, array() ) as $row ) {
			$rate = is_array( $row ) ? Rate::sanitize( $row ) : null;
			if ( null !== $rate ) {
				$rates[] = $rate;
			}
		}
		return $rates;
	}

	/**
	 * Satz hinzufügen.
	 *
	 * @param array<mixed> $raw Eingabe.
	 */
	public function add_rate( array $raw ): bool {
		$rate = Rate::sanitize( $raw );
		if ( null === $rate ) {
			return false;
		}
		$rates   = $this->rates();
		$rates[] = $rate;
		update_option( self::OPTION_RATES, $rates, false );
		return true;
	}

	/**
	 * Satz entfernen.
	 *
	 * @param int $index Position.
	 */
	public function delete_rate( int $index ): void {
		$rates = $this->rates();
		unset( $rates[ $index ] );
		update_option( self::OPTION_RATES, array_values( $rates ), false );
	}
}
