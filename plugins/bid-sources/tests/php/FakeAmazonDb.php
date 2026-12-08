<?php
/**
 * Nachbildung von $wpdb für Amazon-Tests.
 *
 * @package BrauchIchDoch\Sources\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Sources\Tests;

/**
 * Sehr kleine Nachbildung von $wpdb für die Tabelle bid_amazon_items (nur die Abfragen des Store).
 */
final class FakeAmazonDb {

	/**
	 * Tabellenpräfix.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';

	/**
	 * Zeilen als Liste (bewusst nicht nach ASIN geschlüsselt).
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $rows = array();

	/**
	 * Platzhalter ersetzen, ohne SQL wirklich zu bauen: Abfrage und Werte bleiben getrennt.
	 *
	 * @param string $sql  SQL.
	 * @param mixed  ...$args Werte.
	 */
	public function prepare( string $sql, ...$args ): string {
		return (string) json_encode( array( $sql, $args ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test.
	}

	/**
	 * Zeile ersetzen.
	 *
	 * @param string               $table Tabelle.
	 * @param array<string, mixed> $row   Zeile.
	 */
	public function replace( string $table, array $row ): int {
		unset( $table );
		$this->rows   = array_values( array_filter( $this->rows, static fn( array $r ): bool => $r['asin'] !== $row['asin'] ) );
		$this->rows[] = $row;
		return 1;
	}

	/**
	 * INSERT/UPDATE.
	 *
	 * @param string $query Vorbereitete Abfrage.
	 */
	public function query( string $query ): int {
		[ $sql, $args ] = $this->parse( $query );
		if ( str_starts_with( $sql, 'INSERT IGNORE' ) ) {
			foreach ( $this->rows as $row ) {
				if ( $row['asin'] === $args[0] ) {
					return 0;
				}
			}
			$this->rows[] = array(
				'asin'               => $args[0],
				'content_expires_at' => null,
			);
			return 1;
		}
		$count = 0;
		foreach ( $this->rows as $i => $row ) {
			if ( str_contains( $sql, 'WHERE asin = %s' ) && $row['asin'] === $args[1] ) {
				$this->rows[ $i ] = array_merge(
					$row,
					array(
						'title'              => null,
						'detail_url'         => null,
						'content_expires_at' => $args[0],
					)
				);
				++$count;
			} elseif ( str_contains( $sql, 'content_expires_at <= %s' ) && null !== $row['content_expires_at'] && $row['content_expires_at'] <= $args[0] ) {
				$this->rows[ $i ] = array_merge( $row, array( 'title' => null, 'detail_url' => null ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Eine Zeile nach ASIN.
	 *
	 * @param string $query  Vorbereitete Abfrage.
	 * @param string $output Format.
	 * @return array<string, mixed>|null
	 */
	public function get_row( string $query, string $output = 'ARRAY_A' ): ?array {
		unset( $output );
		[ , $args ] = $this->parse( $query );
		foreach ( $this->rows as $row ) {
			if ( $row['asin'] === $args[0] ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Alle ASINs mit Ablaufzeit.
	 *
	 * @param string $query  Abfrage.
	 * @param string $output Format.
	 * @return list<array<string, mixed>>
	 */
	public function get_results( string $query, string $output = 'ARRAY_A' ): array {
		unset( $query, $output );
		return array_map(
			static fn( array $row ): array => array(
				'asin'               => (string) $row['asin'],
				'content_expires_at' => $row['content_expires_at'] ?? null,
			),
			$this->rows
		);
	}

	/**
	 * Vorbereitete Abfrage zerlegen (unvorbereitete SQL ohne Werte).
	 *
	 * @param string $query Abfrage.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function parse( string $query ): array {
		$data = json_decode( $query, true );
		return is_array( $data ) ? array( (string) $data[0], (array) $data[1] ) : array( $query, array() );
	}
}
