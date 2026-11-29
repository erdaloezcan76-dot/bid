<?php
/**
 * Eigene Rechte der Plattform.
 *
 * @package BrauchIchDoch\Core
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core;

/**
 * Vergibt die Rechte beim Aktivieren.
 */
final class Capabilities {

	/**
	 * Darf Welten, Partner, Formate und Einstellungen verwalten.
	 */
	public const MANAGE = 'bid_manage';

	/**
	 * Darf Dashboard und Auswertungen sehen.
	 */
	public const VIEW_REPORTS = 'bid_view_reports';

	/**
	 * Rechte je Rolle.
	 *
	 * @return array<string, list<string>>
	 */
	public static function map(): array {
		return array(
			'administrator' => array( self::MANAGE, self::VIEW_REPORTS ),
			'editor'        => array( self::VIEW_REPORTS ),
		);
	}

	/**
	 * Rechte an die Rollen vergeben.
	 */
	public static function grant(): void {
		foreach ( self::map() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}
}
