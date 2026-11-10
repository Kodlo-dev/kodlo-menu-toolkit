<?php
/**
 * Remove plugin-owned temporary data without deleting navigation menus.
 *
 * @package KodloMenuToolkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Clean one site's plugin-owned options and metadata. @return void */
function kodlo_menu_toolkit_uninstall_site_data() {
	global $wpdb;

	$kodlo_menu_toolkit_option_patterns = array(
		$wpdb->esc_like( 'kodlo_menu_toolkit_' ) . '%',
		$wpdb->esc_like( '_transient_kodlo_menu_toolkit_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_kodlo_menu_toolkit_' ) . '%',
	);

	foreach ( $kodlo_menu_toolkit_option_patterns as $kodlo_menu_toolkit_pattern ) {
		$kodlo_menu_toolkit_option_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$kodlo_menu_toolkit_pattern
			)
		);
		foreach ( $kodlo_menu_toolkit_option_names as $kodlo_menu_toolkit_option_name ) {
			delete_option( $kodlo_menu_toolkit_option_name );
		}
	}

	$kodlo_menu_toolkit_meta_pattern = $wpdb->esc_like( '_kodlo_menu_toolkit_' ) . '%';
	$kodlo_menu_toolkit_meta_keys    = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$kodlo_menu_toolkit_meta_pattern
		)
	);
	foreach ( $kodlo_menu_toolkit_meta_keys as $kodlo_menu_toolkit_meta_key ) {
		delete_metadata( 'post', 0, $kodlo_menu_toolkit_meta_key, '', true );
	}

	delete_metadata( 'user', 0, '_kodlo_menu_toolkit_notices', '', true );
}

if ( is_multisite() ) {
	$kodlo_menu_toolkit_offset = 0;
	$kodlo_menu_toolkit_limit  = 100;

	do {
		$kodlo_menu_toolkit_site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => $kodlo_menu_toolkit_limit,
				'offset' => $kodlo_menu_toolkit_offset,
			)
		);

		foreach ( $kodlo_menu_toolkit_site_ids as $kodlo_menu_toolkit_site_id ) {
			switch_to_blog( $kodlo_menu_toolkit_site_id );
			kodlo_menu_toolkit_uninstall_site_data();
			restore_current_blog();
		}

		$kodlo_menu_toolkit_offset += $kodlo_menu_toolkit_limit;
	} while ( count( $kodlo_menu_toolkit_site_ids ) === $kodlo_menu_toolkit_limit );
} else {
	kodlo_menu_toolkit_uninstall_site_data();
}
