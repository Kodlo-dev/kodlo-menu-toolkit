<?php
/**
 * Central authorization and nonce policy.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class RequestPolicy {
	public const CAPABILITY          = 'edit_theme_options';
	public const EDITOR_NONCE_ACTION = 'kodlo_menu_toolkit_editor';
	public const EDITOR_NONCE_FIELD  = 'nonce';

	/**
	 * Verify a shared editor AJAX request.
	 *
	 * @return true|WP_Error
	 */
	public function verify_editor_ajax() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_forbidden',
				__( 'You are not allowed to edit navigation menus.', 'kodlo-menu-toolkit' )
			);
		}

		$raw_nonce = $_POST[ self::EDITOR_NONCE_FIELD ] ?? '';
		$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::EDITOR_NONCE_ACTION ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_nonce',
				__( 'The security check failed. Refresh the page and try again.', 'kodlo-menu-toolkit' )
			);
		}

		return true;
	}

	/**
	 * Verify a regular admin POST request.
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Nonce field.
	 * @return true|WP_Error
	 */
	public function verify_admin_post( $action, $field = '_kodlo_menu_toolkit_nonce' ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_forbidden',
				__( 'You are not allowed to edit navigation menus.', 'kodlo-menu-toolkit' )
			);
		}

		$raw_nonce = $_REQUEST[ $field ] ?? '';
		$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';

		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_nonce',
				__( 'The security check failed. Refresh the page and try again.', 'kodlo-menu-toolkit' )
			);
		}

		return true;
	}

	/**
	 * Validate a selected menu.
	 *
	 * @param int $menu_id Menu term ID.
	 * @return true|WP_Error
	 */
	public function validate_menu( $menu_id ) {
		if ( $menu_id < 1 || ! is_nav_menu( $menu_id ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_menu',
				__( 'Select a valid menu and try again.', 'kodlo-menu-toolkit' )
			);
		}

		return true;
	}
}
