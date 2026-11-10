<?php
/**
 * Core-lifecycle item and subtree duplication.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class ItemDuplicator {
	/** @var MenuItemFields */
	private $fields;

	/** @var MetadataPolicy */
	private $metadata;

	public function __construct( MenuItemFields $fields, MetadataPolicy $metadata ) {
		$this->fields   = $fields;
		$this->metadata = $metadata;
	}

	/**
	 * Create orphan drafts for an editor-provided contiguous subtree.
	 *
	 * @param int                                 $menu_id Source editor menu ID.
	 * @param array<int,array<string,mixed>>      $items   Root-first subtree payload.
	 * @return array<string,mixed>|WP_Error
	 */
	public function duplicate( $menu_id, array $items ) {
		if ( empty( $items ) || count( $items ) > 2000 ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_duplicate_scope',
				__( 'The selected item subtree is invalid.', 'kodlo-menu-toolkit' )
			);
		}

		$created_ids   = array();
		$source_to_new = array();
		$menu_objects  = array();
		$menu_items    = wp_get_nav_menu_items(
			$menu_id,
			array( 'post_status' => 'any' )
		);
		if ( false === $menu_items || is_wp_error( $menu_items ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_duplicate_source_read_failed',
				__( 'The source menu items could not be read.', 'kodlo-menu-toolkit' )
			);
		}

		$attached_ids = array_fill_keys(
			array_map(
				static function ( $menu_item ) {
					return (int) $menu_item->ID;
				},
				$menu_items
			),
			true
		);

		foreach ( array_values( $items ) as $index => $item ) {
			$source_id = isset( $item['source_id'] ) ? absint( $item['source_id'] ) : 0;
			if (
				! $source_id
				|| ! is_nav_menu_item( $source_id )
				|| isset( $source_to_new[ $source_id ] )
				|| ! $this->belongs_to_editor( $source_id, $attached_ids )
			) {
				return $this->cleanup_after_failure( $created_ids, new WP_Error(
					'kodlo_menu_toolkit_invalid_duplicate_source',
					__( 'A source menu item is missing or invalid.', 'kodlo-menu-toolkit' )
				) );
			}

			$source_parent_id = isset( $item['source_parent_id'] ) ? absint( $item['source_parent_id'] ) : 0;
			if ( $index > 0 && ! isset( $source_to_new[ $source_parent_id ] ) ) {
				return $this->cleanup_after_failure( $created_ids, new WP_Error(
					'kodlo_menu_toolkit_invalid_duplicate_hierarchy',
					__( 'The selected items are not one complete parent-first subtree.', 'kodlo-menu-toolkit' )
				) );
			}

			$parent_id        = isset( $source_to_new[ $source_parent_id ] ) ? $source_to_new[ $source_parent_id ] : 0;
			$data             = $this->fields->from_editor_payload( $item, $index + 1, $parent_id, 'draft' );
			$new_item_id      = wp_update_nav_menu_item( 0, 0, $data );

			if ( is_wp_error( $new_item_id ) || ! $new_item_id ) {
				$failure = is_wp_error( $new_item_id )
					? $new_item_id
					: new WP_Error(
						'kodlo_menu_toolkit_duplicate_creation_failed',
						__( 'The duplicate could not be created.', 'kodlo-menu-toolkit' )
					);
				return $this->cleanup_after_failure( $created_ids, $failure );
			}

			$new_item_id                  = (int) $new_item_id;
			$created_ids[]                = $new_item_id;
			$source_to_new[ $source_id ]  = $new_item_id;
			try {
				$metadata_copied = $this->metadata->copy_post_meta(
					$source_id,
					$new_item_id,
					array(
						'operation' => 'duplicate_subtree',
						'menu_id'   => $menu_id,
					)
				);
			} catch ( \Throwable $throwable ) {
				return $this->cleanup_integration_failure( $created_ids );
			}
			if ( is_wp_error( $metadata_copied ) ) {
				return $this->cleanup_after_failure( $created_ids, $metadata_copied );
			}
		}

		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

		foreach ( $created_ids as $new_item_id ) {
			$menu_object = wp_setup_nav_menu_item( get_post( $new_item_id ) );
			if ( ! $menu_object || is_wp_error( $menu_object ) ) {
				return $this->cleanup_after_failure( $created_ids, new WP_Error(
					'kodlo_menu_toolkit_duplicate_render_failed',
					__( 'The duplicate was created but could not be rendered.', 'kodlo-menu-toolkit' )
				) );
			}

			$menu_object->title = empty( $menu_object->title ) ? __( 'Menu Item', 'kodlo-menu-toolkit' ) : $menu_object->title;
			$menu_object->label = $menu_object->title;
			$menu_objects[]     = $menu_object;
		}

		$walker_class = apply_filters( 'wp_edit_nav_menu_walker', 'Walker_Nav_Menu_Edit', $menu_id );
		if ( ! class_exists( $walker_class ) ) {
			return $this->cleanup_after_failure( $created_ids, new WP_Error(
				'kodlo_menu_toolkit_duplicate_walker_missing',
				__( 'The active menu editor walker is unavailable.', 'kodlo-menu-toolkit' )
			) );
		}

		$args = (object) array(
			'after'       => '',
			'before'      => '',
			'link_after'  => '',
			'link_before' => '',
			'walker'      => new $walker_class(),
		);
		$markup = walk_nav_menu_tree( $menu_objects, 0, $args );
		if ( ! $this->markup_contains_items( $markup, $created_ids ) ) {
			return $this->cleanup_after_failure( $created_ids, new WP_Error(
				'kodlo_menu_toolkit_duplicate_render_failed',
				__( 'The duplicate was created but could not be rendered.', 'kodlo-menu-toolkit' )
			) );
		}

		try {
			do_action( 'kodlo_menu_toolkit_after_duplicate_subtree', $source_to_new, $menu_id );
		} catch ( \Throwable $throwable ) {
			return $this->cleanup_integration_failure( $created_ids );
		}

		return array(
			'ids'            => $created_ids,
			'source_to_new'  => $source_to_new,
			'count'          => count( $created_ids ),
			'markup'         => $markup,
		);
	}

	/**
	 * @param array<int,int> $item_ids Item IDs.
	 * @return true|WP_Error
	 */
	private function delete_items( array $item_ids ) {
		foreach ( array_reverse( $item_ids ) as $item_id ) {
			if ( 'nav_menu_item' === get_post_type( $item_id ) ) {
				if ( ! wp_delete_post( $item_id, true ) ) {
					return new WP_Error(
						'kodlo_menu_toolkit_duplicate_cleanup_failed',
						__( 'Partially created duplicate menu items could not be removed. Manual cleanup may be required.', 'kodlo-menu-toolkit' )
					);
				}
			}
		}

		return true;
	}

	/**
	 * @param array<int,int> $item_ids Item IDs.
	 * @param WP_Error       $failure  Original failure.
	 * @return WP_Error
	 */
	private function cleanup_after_failure( array $item_ids, WP_Error $failure ) {
		$cleanup = $this->delete_items( $item_ids );
		return is_wp_error( $cleanup ) ? $cleanup : $failure;
	}

	/** @param array<int,int> $item_ids Item IDs. @return WP_Error */
	private function cleanup_integration_failure( array $item_ids ) {
		return $this->cleanup_after_failure(
			$item_ids,
			new WP_Error(
				'kodlo_menu_toolkit_duplicate_integration_failed',
				__( 'The duplicate could not be created.', 'kodlo-menu-toolkit' )
			)
		);
	}

	/**
	 * Confirm that the active editor walker rendered every created item.
	 *
	 * @param mixed          $markup   Walker result.
	 * @param array<int,int> $item_ids Expected item IDs.
	 * @return bool
	 */
	private function markup_contains_items( $markup, array $item_ids ) {
		if ( ! is_string( $markup ) || '' === trim( $markup ) ) {
			return false;
		}

		foreach ( $item_ids as $item_id ) {
			$double_quoted_id = 'id="menu-item-' . absint( $item_id ) . '"';
			$single_quoted_id = "id='menu-item-" . absint( $item_id ) . "'";
			if ( false === strpos( $markup, $double_quoted_id ) && false === strpos( $markup, $single_quoted_id ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Accept an item attached to the current menu or a Core-created orphan draft
	 * already visible in this unsaved editor session.
	 *
	 * @param int             $source_id   Source item ID.
	 * @param array<int,bool> $attached_ids Current menu item set.
	 * @return bool
	 */
	private function belongs_to_editor( $source_id, array $attached_ids ) {
		if ( isset( $attached_ids[ $source_id ] ) ) {
			return true;
		}

		$source_post = get_post( $source_id );
		if ( ! $source_post || 'draft' !== $source_post->post_status ) {
			return false;
		}

		$menu_terms = wp_get_object_terms( $source_id, 'nav_menu', array( 'fields' => 'ids' ) );
		return ! is_wp_error( $menu_terms ) && empty( $menu_terms );
	}
}
