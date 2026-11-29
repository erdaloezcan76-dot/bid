<?php
/**
 * Öffentliche Sichtbarkeit von Produktwelten.
 *
 * @package BrauchIchDoch\Catalog
 */

declare(strict_types=1);

namespace BrauchIchDoch\Catalog\Domain;

/**
 * Unfertige Welten erscheinen nie öffentlich, auch nicht als „bald“ (ADR-0001).
 */
final class Visibility {

	/**
	 * Darf die Welt öffentlich (Menü, Startseite, Entdecken) erscheinen?
	 *
	 * @param string $post_status Status des Datensatzes.
	 */
	public static function is_public( string $post_status ): bool {
		return 'publish' === $post_status;
	}

	/**
	 * Öffentliche Welten aus einer Liste filtern und nach Reihenfolge sortieren.
	 *
	 * @param list<array{status: string, order: int}&array<string, mixed>> $worlds Welten.
	 * @return list<array<string, mixed>>
	 */
	public static function public_sorted( array $worlds ): array {
		$public = array_values( array_filter( $worlds, static fn( array $w ): bool => self::is_public( (string) $w['status'] ) ) );
		usort( $public, static fn( array $a, array $b ): int => (int) $a['order'] <=> (int) $b['order'] );
		return $public;
	}
}
