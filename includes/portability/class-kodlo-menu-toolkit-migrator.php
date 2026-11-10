<?php
/**
 * Central versioned portable schema migration boundary.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Portability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class Migrator {
	/**
	 * Migrate decoded data to the current internal schema.
	 *
	 * @param array<string,mixed> $document Decoded JSON document.
	 * @return array<string,mixed>|WP_Error
	 */
	public function migrate( array $document ) {
		$version = isset( $document['schema_version'] ) && is_int( $document['schema_version'] )
			? $document['schema_version']
			: 0;

		if ( Schema::VERSION === $version ) {
			return $document;
		}

		return new WP_Error(
			'kodlo_menu_toolkit_unsupported_schema',
			sprintf(
				/* translators: %d: JSON schema version. */
				__( 'Schema version %d is not supported.', 'kodlo-menu-toolkit' ),
				$version
			)
		);
	}
}
