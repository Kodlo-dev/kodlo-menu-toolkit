<?php
/**
 * Recoverable WordPress menu item writer for portable imports.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Url\Resolver;
use WP_Error;

final class MenuWriter {
	/** @var MenuItemFields */
	private $fields;

	/** @var Resolver */
	private $resolver;

	public function __construct( MenuItemFields $fields, Resolver $resolver ) {
		$this->fields   = $fields;
		$this->resolver = $resolver;
	}

	/**
	 * Resolve every validated portable item without mutating WordPress data.
	 *
	 * @param array<int,array<string,mixed>> $items Validated portable items.
	 * @return array<string,mixed>
	 */
	public function prepare( array $items ) {
		usort(
			$items,
			static function ( $left, $right ) {
				return $left['order'] <=> $right['order'];
			}
		);

		$counts = array(
			'total'       => count( $items ),
			'resolvable'  => 0,
			'resolved'    => 0,
			'fallback'    => 0,
			'external'    => 0,
			'unresolved'  => 0,
			'ambiguous'   => 0,
			'unsafe'      => 0,
			'unsupported' => 0,
			'custom'      => 0,
			'cross_language_custom' => 0,
			'skipped'     => 0,
			'failed'      => 0,
		);
		$prepared            = array();
		$classification_cache = array();
		$resolution_cache     = array();

		foreach ( $items as $item ) {
			if ( 'custom' === $item['type'] ) {
				$cache_key = (string) $item['url'];
				if ( ! isset( $classification_cache[ $cache_key ] ) ) {
					$classification_cache[ $cache_key ] = $this->resolver->classify( $item['url'] );
				}
				$classification = $classification_cache[ $cache_key ];
				if ( isset( $counts[ $classification['status'] ] ) ) {
					++$counts[ $classification['status'] ];
				}
				++$counts['custom'];
				$resolution = array(
					'status'         => 'custom',
					'menu_item_type' => 'custom',
					'object'         => 'custom',
					'object_id'      => 0,
					'url'            => $item['url'],
				);
			} else {
				++$counts['resolvable'];
				$cache_key = $item['type'] . '|' . $item['object'] . '|' . $item['url'];
				if ( ! isset( $resolution_cache[ $cache_key ] ) ) {
					$resolution_cache[ $cache_key ] = $this->resolver->resolve(
						$item['url'],
						array(
							'type'   => $item['type'],
							'object' => $item['object'],
						)
					);
				}
				$resolved = $resolution_cache[ $cache_key ];

				if ( 'resolved' === $resolved['status'] ) {
					++$counts['resolved'];
					$resolution = $resolved;
				} else {
					++$counts['fallback'];
					if ( isset( $counts[ $resolved['status'] ] ) ) {
						++$counts[ $resolved['status'] ];
					} else {
						++$counts['unsupported'];
					}

					$resolution = array(
						'status'         => 'fallback',
						'fallback_reason' => $resolved['status'],
						'menu_item_type' => 'custom',
						'object'         => 'custom',
						'object_id'      => 0,
						'url'            => $item['url'],
					);
				}
			}

			$prepared[] = array(
				'item'       => $item,
				'resolution' => $resolution,
			);
		}

		return array(
			'items'  => $prepared,
			'counts' => $counts,
		);
	}

	/**
	 * Create prepared items in a menu or as Core-style orphan drafts.
	 *
	 * @param int                 $menu_id      Destination menu; zero creates orphans.
	 * @param array<string,mixed> $prepared     Prepared import.
	 * @param string              $post_status  `publish` or `draft`.
	 * @return array<string,mixed>|WP_Error
	 */
	public function write( $menu_id, array $prepared, $post_status = 'publish' ) {
		$created_ids  = array();
		$key_to_id    = array();
		$data_by_key  = array();
		$ordered_keys = array();
		$counts       = $prepared['counts'];
		$validated_resolution_cache = array();

		foreach ( $prepared['items'] as $index => $prepared_item ) {
			$item       = $prepared_item['item'];
			$prepared_resolution = $prepared_item['resolution'];
			$resolution_cache_key = implode(
				'|',
				array(
					(string) ( $prepared_resolution['menu_item_type'] ?? '' ),
					(string) ( $prepared_resolution['object'] ?? '' ),
					(string) ( $prepared_resolution['object_id'] ?? 0 ),
					(string) $item['url'],
				)
			);
			if ( ! isset( $validated_resolution_cache[ $resolution_cache_key ] ) ) {
				$validated_resolution_cache[ $resolution_cache_key ] = $this->validate_prepared_resolution( $prepared_resolution, $item );
			}
			$resolution = $validated_resolution_cache[ $resolution_cache_key ];
			if ( 'resolved' === ( $prepared_resolution['status'] ?? '' ) && 'fallback' === ( $resolution['status'] ?? '' ) ) {
				$counts['resolved'] = max( 0, (int) ( $counts['resolved'] ?? 0 ) - 1 );
				$counts['fallback'] = (int) ( $counts['fallback'] ?? 0 ) + 1;
			}
			$data       = $this->fields->from_portable_item(
				$item,
				$resolution,
				$index + 1,
				0,
				$post_status
			);

			$item_id = wp_update_nav_menu_item( $menu_id, 0, $data );
			if ( is_wp_error( $item_id ) || ! $item_id ) {
				$cleanup = $this->delete_items( $created_ids );
				if ( is_wp_error( $cleanup ) ) {
					return $cleanup;
				}
				return is_wp_error( $item_id )
					? $item_id
					: new WP_Error(
						'kodlo_menu_toolkit_item_creation_failed',
						__( 'A menu item could not be created.', 'kodlo-menu-toolkit' )
					);
			}

			$item_id                  = (int) $item_id;
			$created_ids[]            = $item_id;
			$key_to_id[ $item['key'] ] = $item_id;
			$data_by_key[ $item['key'] ] = $data;
			$ordered_keys[]           = $item['key'];
		}

		foreach ( $prepared['items'] as $index => $prepared_item ) {
			$item      = $prepared_item['item'];
			$item_id   = $key_to_id[ $item['key'] ];
			$parent_id = null === $item['parent'] ? 0 : ( $key_to_id[ $item['parent'] ] ?? 0 );
			$data      = $data_by_key[ $item['key'] ];
			$data['menu-item-db-id']     = $item_id;
			$data['menu-item-parent-id'] = $parent_id;
			$data['menu-item-position']  = $index + 1;

			$updated_id = wp_update_nav_menu_item( $menu_id, $item_id, $data );
			if ( is_wp_error( $updated_id ) || ! $updated_id ) {
				$cleanup = $this->delete_items( $created_ids );
				if ( is_wp_error( $cleanup ) ) {
					return $cleanup;
				}
				return is_wp_error( $updated_id )
					? $updated_id
					: new WP_Error(
						'kodlo_menu_toolkit_item_parent_failed',
						__( 'A menu hierarchy relationship could not be created.', 'kodlo-menu-toolkit' )
					);
			}

			$data_by_key[ $item['key'] ] = $data;
		}

		return array(
			'ids'          => $created_ids,
			'key_to_id'    => $key_to_id,
			'data_by_key'  => $data_by_key,
			'ordered_keys' => $ordered_keys,
			'counts'       => $counts,
		);
	}

	/**
	 * Attach previously prepared orphan drafts to an existing menu.
	 *
	 * @param int                 $menu_id Destination menu ID.
	 * @param array<string,mixed> $write   Result from write( 0, ... ).
	 * @return true|WP_Error
	 */
	public function promote_drafts( $menu_id, array $write ) {
		foreach ( $write['ordered_keys'] as $index => $key ) {
			$item_id = (int) $write['key_to_id'][ $key ];
			$data    = $write['data_by_key'][ $key ];
			$data['menu-item-db-id']    = $item_id;
			$data['menu-item-position'] = $index + 1;
			$data['menu-item-status']   = 'publish';

			$updated_id = wp_update_nav_menu_item( $menu_id, $item_id, $data );
			if ( is_wp_error( $updated_id ) || ! $updated_id ) {
				return is_wp_error( $updated_id )
					? $updated_id
					: new WP_Error(
						'kodlo_menu_toolkit_draft_promotion_failed',
						__( 'An imported menu item could not be attached to the menu.', 'kodlo-menu-toolkit' )
					);
			}
		}

		return true;
	}

	/**
	 * Delete newly created records during rollback.
	 *
	 * @param array<int,int> $item_ids Item IDs.
	 * @return true|WP_Error
	 */
	public function delete_items( array $item_ids ) {
		foreach ( array_reverse( array_map( 'absint', $item_ids ) ) as $item_id ) {
			if ( $item_id > 0 && 'nav_menu_item' === get_post_type( $item_id ) ) {
				if ( ! wp_delete_post( $item_id, true ) ) {
					return new WP_Error(
						'kodlo_menu_toolkit_item_cleanup_failed',
						__( 'A partial imported menu item could not be removed.', 'kodlo-menu-toolkit' )
					);
				}
			}
		}

		return true;
	}

	/**
	 * @param array<string,mixed> $resolution Prepared resolution.
	 * @param array<string,mixed> $item       Portable item.
	 * @return array<string,mixed>
	 */
	private function validate_prepared_resolution( array $resolution, array $item ) {
		$type = (string) ( $resolution['menu_item_type'] ?? '' );
		if ( ! in_array( $type, array( 'post_type', 'taxonomy', 'post_type_archive' ), true ) ) {
			return $resolution;
		}

		$fresh = $this->resolver->resolve(
			$item['url'],
			array(
				'type'   => $type,
				'object' => (string) ( $resolution['object'] ?? '' ),
			)
		);
		if (
			'resolved' !== ( $fresh['status'] ?? '' )
			|| $type !== ( $fresh['menu_item_type'] ?? '' )
			|| (string) ( $resolution['object'] ?? '' ) !== ( $fresh['object'] ?? '' )
			|| absint( $resolution['object_id'] ?? 0 ) !== absint( $fresh['object_id'] ?? 0 )
		) {
			return $this->fallback_resolution( $item, 'destination_changed' );
		}

		return $fresh;
	}

	/**
	 * @param array<string,mixed> $item   Portable item.
	 * @param string              $reason Fallback reason.
	 * @return array<string,mixed>
	 */
	private function fallback_resolution( array $item, $reason ) {
		return array(
			'status'          => 'fallback',
			'fallback_reason' => $reason,
			'menu_item_type'  => 'custom',
			'object'          => 'custom',
			'object_id'       => 0,
			'url'             => $item['url'],
		);
	}
}
