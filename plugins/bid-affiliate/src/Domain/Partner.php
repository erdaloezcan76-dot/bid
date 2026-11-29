<?php
/**
 * Ein Affiliate-Partner.
 *
 * @package BrauchIchDoch\Affiliate
 */

declare(strict_types=1);

namespace BrauchIchDoch\Affiliate\Domain;

/**
 * Unveränderliches Partnerobjekt. Amazon zeigt nie Preise (ADR-0003).
 */
final class Partner {

	public const NETWORKS = array( 'amazon', 'awin', 'adcell', 'direct', 'other' );

	/**
	 * Konstruktor.
	 *
	 * @param string $slug        Eindeutiger Schlüssel.
	 * @param string $name        Anzeigename.
	 * @param string $network     Netzwerk.
	 * @param bool   $enabled     Global aktiv.
	 * @param bool   $show_prices Preise anzeigen (bei Amazon immer false).
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $name,
		public readonly string $network,
		public readonly bool $enabled,
		public readonly bool $show_prices,
	) {}

	/**
	 * Aus ungeprüften Daten erzeugen.
	 *
	 * @param array<mixed> $data Rohdaten.
	 */
	public static function from_array( array $data ): ?self {
		$slug = sanitize_key( (string) ( $data['slug'] ?? '' ) );
		if ( '' === $slug ) {
			return null;
		}
		$network = sanitize_key( (string) ( $data['network'] ?? 'other' ) );
		if ( ! in_array( $network, self::NETWORKS, true ) ) {
			$network = 'other';
		}
		$name = sanitize_text_field( (string) ( $data['name'] ?? $slug ) );
		return new self(
			$slug,
			'' === $name ? $slug : $name,
			$network,
			! empty( $data['enabled'] ),
			'amazon' !== $network && ! empty( $data['show_prices'] )
		);
	}

	/**
	 * Ist das Amazon?
	 */
	public function is_amazon(): bool {
		return 'amazon' === $this->network;
	}

	/**
	 * Als Array.
	 *
	 * @return array{slug: string, name: string, network: string, enabled: bool, show_prices: bool}
	 */
	public function to_array(): array {
		return array(
			'slug'        => $this->slug,
			'name'        => $this->name,
			'network'     => $this->network,
			'enabled'     => $this->enabled,
			'show_prices' => $this->show_prices,
		);
	}
}
