<?php
/**
 * Independent whole-menu duplication.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Integration\WpmlAdapter;
use WP_Error;

final class MenuDuplicator {
	/** @var MenuItemFields */
	private $fields;

	/** @var MetadataPolicy */
	private $metadata;

	/** @var WpmlAdapter */
	private $wpml;

	public function __construct( MenuItemFields $fields, MetadataPolicy $metadata, WpmlAdapter $wpml ) {
		$this->fields   = $fields;
		$this->metadata = $metadata;
		$this->wpml     = $wpml;
	}

	/**
	 * Duplicate a complete menu without assigning locations.
	 *
	 * @param int $source_menu_id Source menu term ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function duplicate( $source_menu_id ) {
		$source_menu = wp_get_nav_menu_object( $source_menu_id );
		if ( ! $source_menu || is_wp_error( $source_menu ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_source_menu_missing',
				__( 'The source menu no longer exists.', 'kodlo-menu-toolkit' )
			);
		}

		$new_name    = $this->unique_copy_name( $source_menu->name );
		$new_menu_id = wp_create_nav_menu( $new_name );
		if ( is_wp_error( $new_menu_id ) ) {
			return $new_menu_id;
		}

		$new_menu_id = (int) $new_menu_id;
		$menu_updated = wp_update_nav_menu_object(
			$new_menu_id,
			array(
				'menu-name'   => $new_name,
				'description' => $source_menu->description,
			)
		);
		if ( is_wp_error( $menu_updated ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $menu_updated );
		}

		$source_items = wp_get_nav_menu_items(
			$source_menu_id,
			array(
				'order'       => 'ASC',
				'orderby'     => 'menu_order',
				'post_status' => 'publish',
			)
		);

		if ( false === $source_items || is_wp_error( $source_items ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, new WP_Error(
				'kodlo_menu_toolkit_source_items_failed',
				__( 'The source menu items could not be read.', 'kodlo-menu-toolkit' )
			) );
		}

		$source_to_new = array();
		foreach ( array_values( $source_items ) as $index => $source_item ) {
			$source_parent = (int) $source_item->menu_item_parent;
			$new_parent    = $source_to_new[ $source_parent ] ?? 0;
			$data          = $this->fields->from_object( $source_item, $new_parent, $index + 1, 'publish' );
			$new_item_id   = wp_update_nav_menu_item( $new_menu_id, 0, $data );

			if ( is_wp_error( $new_item_id ) || ! $new_item_id ) {
				$failure = is_wp_error( $new_item_id )
					? $new_item_id
					: new WP_Error(
						'kodlo_menu_toolkit_menu_duplicate_item_failed',
						__( 'A copied menu item could not be created.', 'kodlo-menu-toolkit' )
					);
				return $this->cleanup_partial_menu( $new_menu_id, $failure );
			}

			$new_item_id = (int) $new_item_id;
			$source_to_new[ (int) $source_item->ID ] = $new_item_id;
			try {
				$metadata_copied = $this->metadata->copy_post_meta(
					(int) $source_item->ID,
					$new_item_id,
					array(
						'operation'      => 'duplicate_menu',
						'source_menu_id' => $source_menu_id,
						'target_menu_id' => $new_menu_id,
					)
				);
			} catch ( \Throwable $throwable ) {
				return $this->cleanup_integration_failure( $new_menu_id );
			}
			if ( is_wp_error( $metadata_copied ) ) {
				return $this->cleanup_partial_menu( $new_menu_id, $metadata_copied );
			}
		}

		try {
			$term_metadata_copied = $this->metadata->copy_term_meta(
				$source_menu_id,
				$new_menu_id,
				array(
					'operation'      => 'duplicate_menu',
					'source_menu_id' => $source_menu_id,
					'target_menu_id' => $new_menu_id,
				)
			);
		} catch ( \Throwable $throwable ) {
			return $this->cleanup_integration_failure( $new_menu_id );
		}
		if ( is_wp_error( $term_metadata_copied ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $term_metadata_copied );
		}

		try {
			$source_language = $this->wpml->language_for_menu( $source_menu_id );
			$language_result = $this->wpml->assign_new_menu_language( $new_menu_id, $source_language['code'] );
		} catch ( \Throwable $throwable ) {
			return $this->cleanup_integration_failure( $new_menu_id );
		}
		if ( is_wp_error( $language_result ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $language_result );
		}

		try {
			do_action( 'kodlo_menu_toolkit_after_duplicate_menu', $source_menu_id, $new_menu_id, $source_to_new );
		} catch ( \Throwable $throwable ) {
			return $this->cleanup_integration_failure( $new_menu_id );
		}

		return array(
			'menu_id'         => $new_menu_id,
			'name'            => $new_name,
			'count'           => count( $source_to_new ),
			'source_to_new'   => $source_to_new,
			'language'        => $language_result,
			'locations_copied' => false,
		);
	}

	/**
	 * @param int      $menu_id Failed copied menu ID.
	 * @param WP_Error $failure Original operation failure.
	 * @return WP_Error
	 */
	private function cleanup_partial_menu( $menu_id, WP_Error $failure ) {
		$deleted = wp_delete_nav_menu( $menu_id );
		if ( $deleted && ! is_wp_error( $deleted ) ) {
			return $failure;
		}

		return new WP_Error(
			'kodlo_menu_toolkit_partial_menu_cleanup_failed',
			__( 'A partially created menu could not be removed. Manual cleanup may be required.', 'kodlo-menu-toolkit' ),
			array(
				'menu_id'       => absint( $menu_id ),
				'failure_code'  => $failure->get_error_code(),
				'cleanup_error' => is_wp_error( $deleted ) ? $deleted->get_error_message() : '',
			)
		);
	}

	/** @param int $menu_id Failed copied menu ID. @return WP_Error */
	private function cleanup_integration_failure( $menu_id ) {
		return $this->cleanup_partial_menu(
			$menu_id,
			new WP_Error(
				'kodlo_menu_toolkit_menu_duplicate_integration_failed',
				__( 'The menu could not be duplicated.', 'kodlo-menu-toolkit' )
			)
		);
	}

	/**
	 * Generate a localized unique copy name.
	 *
	 * @param string $source_name Source menu name.
	 * @return string
	 */
	public function unique_copy_name( $source_name ) {
		$candidate = sprintf(
			/* translators: %s: Source menu name. */
			_x( '%s — Copy', 'duplicated menu name', 'kodlo-menu-toolkit' ),
			$source_name
		);
		$number = 2;

		while ( term_exists( $candidate, 'nav_menu' ) ) {
			$candidate = sprintf(
				/* translators: 1: Source menu name, 2: Copy number. */
				_x( '%1$s — Copy %2$d', 'duplicated menu name', 'kodlo-menu-toolkit' ),
				$source_name,
				$number
			);
			++$number;
		}

		return $candidate;
	}
}
