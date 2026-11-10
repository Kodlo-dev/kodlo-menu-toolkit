<?php
/**
 * Portable JSON schema constants and bounded limits.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Portability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Schema {
	public const URL     = 'https://kodlo.dev/schemas/menu-toolkit/1';
	public const VERSION = 1;

	/**
	 * Maximum import file size in bytes.
	 *
	 * @return int
	 */
	public function maximum_file_size() {
		/**
		 * Filters the maximum portable JSON upload size.
		 *
		 * @param int $bytes Maximum bytes. Default 2 MiB.
		 */
		return max( 1024, (int) apply_filters( 'kodlo_menu_toolkit_import_maximum_file_size', 2 * MB_IN_BYTES ) );
	}

	/**
	 * @return int
	 */
	public function maximum_items() {
		/**
		 * Filters the maximum number of imported menu items.
		 *
		 * @param int $maximum_items Maximum items. Default 2000.
		 */
		return max( 1, (int) apply_filters( 'kodlo_menu_toolkit_import_maximum_items', 2000 ) );
	}

	/**
	 * @return int
	 */
	public function maximum_depth() {
		/**
		 * Filters the maximum imported hierarchy depth.
		 *
		 * @param int $maximum_depth Maximum zero-based depth. Default 50.
		 */
		return max( 0, (int) apply_filters( 'kodlo_menu_toolkit_import_maximum_depth', 50 ) );
	}
}
