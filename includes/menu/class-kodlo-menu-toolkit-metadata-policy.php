<?php
/**
 * Conservative, extensible metadata copy and capture policy.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class MetadataPolicy {
	/** @var array<int,string> */
	private $hard_denied_post_keys = array(
		'_menu_item_type',
		'_menu_item_menu_item_parent',
		'_menu_item_object_id',
		'_menu_item_object',
		'_menu_item_target',
		'_menu_item_classes',
		'_menu_item_xfn',
		'_menu_item_url',
		'_menu_item_orphaned',
		'_edit_lock',
		'_edit_last',
	);

	/**
	 * Copy safe third-party item metadata.
	 *
	 * @param int                 $source_id Source item ID.
	 * @param int                 $target_id Target item ID.
	 * @param array<string,mixed> $context   Copy context.
	 * @return array<string,int>|WP_Error
	 */
	public function copy_post_meta( $source_id, $target_id, array $context = array() ) {
		$all_meta = get_post_meta( $source_id );
		$result   = array(
			'copied'  => 0,
			'skipped' => 0,
		);

		foreach ( array_keys( $all_meta ) as $meta_key ) {
			if ( ! $this->should_copy_post_key( $meta_key, $context ) ) {
				++$result['skipped'];
				continue;
			}

			$values = get_post_meta( $source_id, $meta_key, false );
			foreach ( $values as $value ) {
				if ( ! $this->is_safe_serializable_value( $value ) ) {
					++$result['skipped'];
					continue;
				}

				/**
				 * Filters a same-site metadata value before it is copied.
				 *
				 * @param mixed               $value     Metadata value.
				 * @param string              $meta_key Metadata key.
				 * @param int                 $source_id Source item ID.
				 * @param int                 $target_id Target item ID.
				 * @param array<string,mixed> $context   Copy context.
				 */
				$value = apply_filters(
					'kodlo_menu_toolkit_copy_metadata_value',
					$value,
					$meta_key,
					$source_id,
					$target_id,
					$context
				);

				if ( ! $this->is_safe_serializable_value( $value ) ) {
					++$result['skipped'];
					continue;
				}

				if ( false === add_post_meta( $target_id, $meta_key, $value ) ) {
					return new WP_Error(
						'kodlo_menu_toolkit_copy_item_metadata_failed',
						__( 'Menu item metadata could not be copied.', 'kodlo-menu-toolkit' )
					);
				}
				++$result['copied'];
			}
		}

		/**
		 * Fires after safe same-site item metadata has been copied.
		 *
		 * @param int                 $source_id Source item ID.
		 * @param int                 $target_id Target item ID.
		 * @param array<string,int>   $result    Copy counts.
		 * @param array<string,mixed> $context   Copy context.
		 */
		do_action( 'kodlo_menu_toolkit_after_copy_item_metadata', $source_id, $target_id, $result, $context );

		return $result;
	}

	/**
	 * Copy safe menu term metadata for same-site duplication.
	 *
	 * @param int                 $source_term_id Source term ID.
	 * @param int                 $target_term_id Target term ID.
	 * @param array<string,mixed> $context        Copy context.
	 * @return array<string,int>|WP_Error
	 */
	public function copy_term_meta( $source_term_id, $target_term_id, array $context = array() ) {
		$all_meta = get_term_meta( $source_term_id );
		$result   = array(
			'copied'  => 0,
			'skipped' => 0,
		);

		$default_denied = array( '_edit_lock', '_edit_last' );
		/**
		 * Filters denied menu term metadata keys.
		 *
		 * @param array<int,string>   $default_denied Denied keys.
		 * @param array<string,mixed> $context        Copy context.
		 */
		$denied = (array) apply_filters( 'kodlo_menu_toolkit_denied_term_metadata_keys', $default_denied, $context );

		foreach ( array_keys( $all_meta ) as $meta_key ) {
			if ( in_array( $meta_key, $denied, true ) || 0 === strpos( $meta_key, '_kodlo_menu_toolkit_' ) ) {
				++$result['skipped'];
				continue;
			}

			foreach ( get_term_meta( $source_term_id, $meta_key, false ) as $value ) {
				if ( $this->is_safe_serializable_value( $value ) ) {
					if ( false === add_term_meta( $target_term_id, $meta_key, $value ) ) {
						return new WP_Error(
							'kodlo_menu_toolkit_copy_menu_metadata_failed',
							__( 'Menu metadata could not be copied.', 'kodlo-menu-toolkit' )
						);
					}
					++$result['copied'];
				} else {
					++$result['skipped'];
				}
			}
		}

		return $result;
	}

	/**
	 * Capture all item metadata for stale-confirmation protection.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,array<int,mixed>>
	 */
	public function capture_post_meta( $post_id ) {
		$captured = array();
		foreach ( array_keys( get_post_meta( $post_id ) ) as $meta_key ) {
			$captured[ $meta_key ] = get_post_meta( $post_id, $meta_key, false );
		}

		return $captured;
	}

	/**
	 * Capture all term metadata for stale-confirmation protection.
	 *
	 * @param int $term_id Term ID.
	 * @return array<string,array<int,mixed>>
	 */
	public function capture_term_meta( $term_id ) {
		$captured = array();
		foreach ( array_keys( get_term_meta( $term_id ) ) as $meta_key ) {
			$captured[ $meta_key ] = get_term_meta( $term_id, $meta_key, false );
		}

		return $captured;
	}

	/**
	 * @param string              $meta_key Metadata key.
	 * @param array<string,mixed> $context  Copy context.
	 * @return bool
	 */
	private function should_copy_post_key( $meta_key, array $context ) {
		if ( in_array( $meta_key, $this->hard_denied_post_keys, true ) ) {
			return false;
		}

		/**
		 * Filters metadata keys explicitly allowed for same-site copying.
		 *
		 * @param array<int,string>   $allowed Allowed keys.
		 * @param array<string,mixed> $context Copy context.
		 */
		$allowed = (array) apply_filters( 'kodlo_menu_toolkit_allowed_metadata_keys', array(), $context );

		$default_denied = array();
		if ( preg_match( '/^(?:_edit_|_wp_|_transient_|_kodlo_menu_toolkit_)/', $meta_key ) ) {
			$default_denied[] = $meta_key;
		}

		/**
		 * Filters metadata keys denied for same-site copying.
		 *
		 * @param array<int,string>   $default_denied Denied keys.
		 * @param array<string,mixed> $context        Copy context.
		 */
		$denied = (array) apply_filters( 'kodlo_menu_toolkit_denied_metadata_keys', $default_denied, $context );
		$copy   = in_array( $meta_key, $allowed, true ) || ! in_array( $meta_key, $denied, true );

		/**
		 * Filters whether one metadata key should be copied.
		 *
		 * @param bool                $copy     Whether to copy.
		 * @param string              $meta_key Metadata key.
		 * @param array<string,mixed> $context  Copy context.
		 */
		return (bool) apply_filters( 'kodlo_menu_toolkit_should_copy_metadata', $copy, $meta_key, $context );
	}

	/**
	 * @param mixed $value Value to inspect.
	 * @param int   $depth Current recursion depth.
	 * @return bool
	 */
	private function is_safe_serializable_value( $value, $depth = 0 ) {
		if ( $depth > 20 || is_object( $value ) || is_resource( $value ) ) {
			return false;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $child_value ) {
				if ( ! $this->is_safe_serializable_value( $child_value, $depth + 1 ) ) {
					return false;
				}
			}
		}

		return true;
	}
}
