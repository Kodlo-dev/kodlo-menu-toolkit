<?php
/**
 * Validated, deterministic menu tree operations.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

final class MenuTree {
	/**
	 * Validate nodes and calculate deterministic depths.
	 *
	 * Every node must contain a string `key`, a nullable string `parent`, and a
	 * positive integer `order`.
	 *
	 * @param array<int,array<string,mixed>> $nodes     Flat nodes.
	 * @param int                            $max_depth Maximum allowed depth.
	 * @return array<string,mixed>
	 */
	public function analyze( array $nodes, $max_depth = 50 ) {
		$by_key      = array();
		$order_keys  = array();
		$input_index = array();

		foreach ( $nodes as $index => $node ) {
			$key    = isset( $node['key'] ) && is_string( $node['key'] ) ? $node['key'] : '';
			$parent = array_key_exists( 'parent', $node ) ? $node['parent'] : null;
			$order  = isset( $node['order'] ) ? $node['order'] : null;

			if ( '' === $key ) {
				throw new InvalidArgumentException( 'Every menu node requires a non-empty key.' );
			}

			if ( isset( $by_key[ $key ] ) ) {
				throw new InvalidArgumentException( 'Duplicate menu node key: ' . $key );
			}

			if ( null !== $parent && ( ! is_string( $parent ) || '' === $parent ) ) {
				throw new InvalidArgumentException( 'Invalid parent reference for node: ' . $key );
			}

			if ( ! is_int( $order ) || $order < 1 ) {
				throw new InvalidArgumentException( 'Invalid order for node: ' . $key );
			}

			if ( isset( $order_keys[ $order ] ) ) {
				throw new InvalidArgumentException( 'Duplicate menu order: ' . $order );
			}

			$node['key']       = $key;
			$node['parent']    = $parent;
			$node['order']     = $order;
			$by_key[ $key ]    = $node;
			$order_keys[ $order ] = $key;
			$input_index[ $key ] = $index;
		}

		foreach ( $by_key as $key => $node ) {
			if ( null !== $node['parent'] && ! isset( $by_key[ $node['parent'] ] ) ) {
				throw new InvalidArgumentException( 'Missing parent for node: ' . $key );
			}
			if ( null !== $node['parent'] && $by_key[ $node['parent'] ]['order'] >= $node['order'] ) {
				throw new InvalidArgumentException( 'A parent must precede its child: ' . $key );
			}
		}

		$depths   = array();
		$visiting = array();
		$resolve_depth = function ( $key ) use ( &$resolve_depth, &$depths, &$visiting, $by_key, $max_depth ) {
			if ( isset( $depths[ $key ] ) ) {
				return $depths[ $key ];
			}

			if ( isset( $visiting[ $key ] ) ) {
				throw new InvalidArgumentException( 'Cycle detected at node: ' . $key );
			}

			$visiting[ $key ] = true;
			$parent            = $by_key[ $key ]['parent'];
			$depth             = null === $parent ? 0 : $resolve_depth( $parent ) + 1;

			unset( $visiting[ $key ] );

			if ( $depth > $max_depth ) {
				throw new InvalidArgumentException( 'Maximum menu depth exceeded at node: ' . $key );
			}

			$depths[ $key ] = $depth;

			return $depth;
		};

		foreach ( array_keys( $by_key ) as $key ) {
			$resolve_depth( $key );
		}

		$ordered = array_values( $by_key );
		usort(
			$ordered,
			static function ( $left, $right ) use ( $input_index ) {
				if ( $left['order'] === $right['order'] ) {
					return $input_index[ $left['key'] ] <=> $input_index[ $right['key'] ];
				}

				return $left['order'] <=> $right['order'];
			}
		);

		foreach ( $ordered as &$node ) {
			$node['depth'] = $depths[ $node['key'] ];
		}
		unset( $node );

		$open_ancestors = array();
		foreach ( $ordered as $node ) {
			$depth = $node['depth'];
			if ( $depth > 0 && ( $open_ancestors[ $depth - 1 ] ?? null ) !== $node['parent'] ) {
				throw new InvalidArgumentException( 'A menu subtree is not contiguous: ' . $node['key'] );
			}

			$open_ancestors[ $depth ] = $node['key'];
			foreach ( array_keys( $open_ancestors ) as $ancestor_depth ) {
				if ( $ancestor_depth > $depth ) {
					unset( $open_ancestors[ $ancestor_depth ] );
				}
			}
		}

		return array(
			'ordered'   => $ordered,
			'by_key'    => $by_key,
			'depths'    => $depths,
			'max_depth' => empty( $depths ) ? 0 : max( $depths ),
		);
	}

}
