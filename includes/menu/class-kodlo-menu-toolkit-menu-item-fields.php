<?php
/**
 * Standard nav menu item field mapping.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MenuItemFields {
	/**
	 * Convert a prepared WordPress menu item object to wp_update_nav_menu_item() data.
	 *
	 * @param object   $item       Menu item object.
	 * @param int|null $parent_id   Optional replacement parent ID.
	 * @param int|null $position    Optional replacement position.
	 * @param string   $post_status Resulting post status.
	 * @return array<string,mixed>
	 */
	public function from_object( $item, $parent_id = null, $position = null, $post_status = 'draft' ) {
		$parent_id = null === $parent_id ? (int) $item->menu_item_parent : (int) $parent_id;
		$position  = null === $position ? (int) $item->menu_order : (int) $position;

		return array(
			'menu-item-db-id'       => 0,
			'menu-item-object-id'   => (int) $item->object_id,
			'menu-item-object'      => sanitize_key( $item->object ),
			'menu-item-parent-id'   => $parent_id,
			'menu-item-position'    => max( 1, $position ),
			'menu-item-type'        => sanitize_key( $item->type ),
			'menu-item-title'       => wp_slash( sanitize_text_field( $item->title ) ),
			'menu-item-url'         => esc_url_raw( $item->url ),
			'menu-item-description' => wp_slash( sanitize_textarea_field( $item->description ) ),
			'menu-item-attr-title'  => wp_slash( sanitize_text_field( $item->attr_title ) ),
			'menu-item-target'      => '_blank' === $item->target ? '_blank' : '',
			'menu-item-classes'     => implode( ' ', $this->sanitize_classes( $item->classes ) ),
			'menu-item-xfn'         => sanitize_text_field( $item->xfn ),
			'menu-item-status'      => 'publish' === $post_status ? 'publish' : 'draft',
		);
	}

	/**
	 * Sanitize browser-provided item state.
	 *
	 * @param array<string,mixed> $item Browser item data.
	 * @param int                 $position New item position.
	 * @param int                 $parent_id New parent item ID.
	 * @param string              $post_status Resulting status.
	 * @return array<string,mixed>
	 */
	public function from_editor_payload( array $item, $position, $parent_id, $post_status = 'draft' ) {
		$type   = isset( $item['type'] ) ? sanitize_key( $item['type'] ) : 'custom';
		$object = isset( $item['object'] ) ? sanitize_key( $item['object'] ) : 'custom';

		if ( ! in_array( $type, array( 'custom', 'post_type', 'taxonomy', 'post_type_archive' ), true ) ) {
			$type = 'custom';
		}

		return array(
			'menu-item-db-id'       => 0,
			'menu-item-object-id'   => isset( $item['object_id'] ) ? absint( $item['object_id'] ) : 0,
			'menu-item-object'      => $object,
			'menu-item-parent-id'   => absint( $parent_id ),
			'menu-item-position'    => max( 1, absint( $position ) ),
			'menu-item-type'        => $type,
			'menu-item-title'       => wp_slash( sanitize_text_field( $item['title'] ?? '' ) ),
			'menu-item-url'         => esc_url_raw( $item['url'] ?? '' ),
			'menu-item-description' => wp_slash( sanitize_textarea_field( $item['description'] ?? '' ) ),
			'menu-item-attr-title'  => wp_slash( sanitize_text_field( $item['attr_title'] ?? '' ) ),
			'menu-item-target'      => isset( $item['target'] ) && '_blank' === $item['target'] ? '_blank' : '',
			'menu-item-classes'     => implode( ' ', $this->sanitize_classes( $item['classes'] ?? array() ) ),
			'menu-item-xfn'         => sanitize_text_field( $item['xfn'] ?? '' ),
			'menu-item-status'      => 'publish' === $post_status ? 'publish' : 'draft',
		);
	}

	/**
	 * Convert a validated portable item and resolution result into WordPress data.
	 *
	 * @param array<string,mixed> $item       Portable item.
	 * @param array<string,mixed> $resolution Prepared destination resolution.
	 * @param int                 $position   Position.
	 * @param int                 $parent_id  Parent ID.
	 * @param string              $post_status Status.
	 * @return array<string,mixed>
	 */
	public function from_portable_item( array $item, array $resolution, $position, $parent_id, $post_status = 'publish' ) {
		$type      = $resolution['menu_item_type'] ?? 'custom';
		$object    = $resolution['object'] ?? 'custom';
		$object_id = isset( $resolution['object_id'] ) ? absint( $resolution['object_id'] ) : 0;
		$url       = isset( $resolution['url'] ) ? $resolution['url'] : $item['url'];

		return $this->from_editor_payload(
			array(
				'type'        => $type,
				'object'      => $object,
				'object_id'   => $object_id,
				'title'       => $item['title'],
				'url'         => $url,
				'description' => $item['description'],
				'attr_title'  => $item['attr_title'],
				'target'      => $item['target'],
				'classes'     => $item['classes'],
				'xfn'         => $item['xfn'],
			),
			$position,
			$parent_id,
			$post_status
		);
	}

	/**
	 * Convert an item object to the portable schema fields.
	 *
	 * @param object      $item       Prepared menu item.
	 * @param string      $key        File-local key.
	 * @param string|null $parent_key Parent key.
	 * @param int         $order      Stable order.
	 * @return array<string,mixed>
	 */
	public function to_portable_item( $item, $key, $parent_key, $order ) {
		return array(
			'key'              => $key,
			'parent'           => $parent_key,
			'order'            => $order,
			'type'             => sanitize_key( $item->type ),
			'object'           => sanitize_key( $item->object ),
			'source_object_id' => (int) $item->object_id,
			'title'            => (string) $item->title,
			'url'              => (string) $item->url,
			'target'           => '_blank' === $item->target ? '_blank' : '',
			'attr_title'       => (string) $item->attr_title,
			'description'      => (string) $item->description,
			'classes'          => $this->sanitize_classes( $item->classes ),
			'xfn'              => (string) $item->xfn,
		);
	}

	/**
	 * @param mixed $classes CSS classes as an array or string.
	 * @return array<int,string>
	 */
	private function sanitize_classes( $classes ) {
		if ( is_string( $classes ) ) {
			$classes = preg_split( '/\s+/', trim( $classes ) );
		}

		if ( ! is_array( $classes ) ) {
			return array();
		}

		$sanitized = array();
		foreach ( $classes as $class_name ) {
			if ( ! is_string( $class_name ) && ! is_numeric( $class_name ) ) {
				continue;
			}
			$class_name = sanitize_html_class( (string) $class_name );
			if ( '' !== $class_name ) {
				$sanitized[] = $class_name;
			}
		}

		return array_values( array_unique( $sanitized ) );
	}
}
