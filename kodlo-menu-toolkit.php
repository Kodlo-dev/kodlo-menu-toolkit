<?php
/**
 * Plugin Name: Kodlo Menu Toolkit
 * Plugin URI:  https://kodlo.dev/
 * Description: Add precise insertion, duplication, conversion, export, and import tools to the classic WordPress menu editor.
 * Version:     1.1.8
 * Author:      Kodlo
 * Author URI:  https://kodlo.dev/
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kodlo-menu-toolkit
 * Domain Path: /languages
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Tested up to:      7.1
 *
 * ==============================================================================
 * Main loader for Kodlo Menu Toolkit.
 *
 * Defines plugin constants, resolves namespaced components to Kodlo-standard
 * filenames, and starts the administration integration after plugins load.
 * ==============================================================================
 *
 * @package KodloMenuToolkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KODLO_MENU_TOOLKIT_VERSION', '1.1.8' );
define( 'KODLO_MENU_TOOLKIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'KODLO_MENU_TOOLKIT_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		$namespace_prefix = 'Kodlo\\MenuToolkit\\';

		if ( 0 !== strpos( $class_name, $namespace_prefix ) ) {
			return;
		}

		$relative_class = substr( $class_name, strlen( $namespace_prefix ) );
		$class_parts    = explode( '\\', $relative_class );
		$short_name     = array_pop( $class_parts );
		$directory      = empty( $class_parts ) ? '' : strtolower( implode( '/', $class_parts ) ) . '/';
		$filename       = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $short_name ) );
		$file_path      = KODLO_MENU_TOOLKIT_DIR . 'includes/' . $directory . 'class-kodlo-menu-toolkit-' . $filename . '.php';

		if ( is_readable( $file_path ) ) {
			require_once $file_path;
		}
	}
);

add_action( 'plugins_loaded', array( 'Kodlo\\MenuToolkit\\Plugin', 'boot' ) );
