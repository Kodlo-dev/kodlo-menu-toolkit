<?php
/**
 * Read-only Resolve/Detach preview service.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Conversion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Integration\WpmlAdapter;
use Kodlo\MenuToolkit\Url\Resolver;
use WP_Error;

final class ConversionService {
	/** @var Resolver */
	private $resolver;

	/** @var WpmlAdapter */
	private $wpml;

	public function __construct( Resolver $resolver, WpmlAdapter $wpml ) {
		$this->resolver = $resolver;
		$this->wpml     = $wpml;
	}

	/**
	 * Preview conversion without mutating WordPress data.
	 *
	 * @param string                          $operation `resolve` or `detach`.
	 * @param array<int,array<string,mixed>> $items            Exact editor scope.
	 * @param int                            $menu_id          Target menu ID.
	 * @param bool                           $follow_redirects Whether one unresolved link may be checked over HTTP.
	 * @return array<string,mixed>
	 */
	public function preview( $operation, array $items, $menu_id, $follow_redirects = false ) {
		$operation = 'detach' === $operation ? 'detach' : 'resolve';
		$counts    = array(
			'selected'       => count( $items ),
			'eligible'       => 0,
			'will_change'    => 0,
			'unchanged'      => 0,
			'not_applicable' => 0,
			'external'       => 0,
			'unresolved'     => 0,
			'ambiguous'      => 0,
			'redirected'     => 0,
			'unsafe'         => 0,
			'unsupported'    => 0,
			'language_mismatch' => 0,
			'failed'         => 0,
		);
		$results = array();

		foreach ( $items as $raw_item ) {
			$item = $this->sanitize_item( $raw_item );
			if ( ! $item['id'] ) {
				++$counts['failed'];
				continue;
			}

			$result = 'detach' === $operation
				? $this->preview_detach( $item )
				: $this->preview_resolve( $item, $menu_id, $follow_redirects );

			$status = $result['status'];
			if ( isset( $counts[ $status ] ) ) {
				++$counts[ $status ];
			}
			if ( ! empty( $result['eligible'] ) ) {
				++$counts['eligible'];
			}

			$results[] = $result;
		}

		return array(
			'operation' => $operation,
			'counts'    => $counts,
			'items'     => $results,
		);
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @return array<string,mixed>
	 */
	private function preview_resolve( array $item, $menu_id, $follow_redirects = false ) {
		if ( 'custom' !== $item['type'] ) {
			return array(
				'id'       => $item['id'],
				'status'   => 'not_applicable',
				'eligible' => false,
				'reason'   => 'not_custom_link',
			);
		}

		$resolution = $this->resolver->resolve( $item['url'] );
		if ( $follow_redirects && 'unresolved' === $resolution['status'] ) {
			$resolution = $this->resolver->resolve_redirect( $item['url'] );
		}

		if ( 'redirected' === $resolution['status'] ) {
			$language_error = $this->wpml->validate_conversion_target( $menu_id, $resolution );
			if ( is_wp_error( $language_error ) ) {
				return $this->language_blocked_result( $item['id'], $language_error );
			}

			return array(
				'id'       => $item['id'],
				'status'   => 'redirected',
				'eligible' => true,
				'reason'   => $resolution['reason'],
				'redirect' => $resolution['redirect'],
				'update'   => array(
					'type'       => $resolution['menu_item_type'],
					'object'     => $resolution['object'],
					'object_id'  => $resolution['object_id'],
					'url'        => $resolution['url'],
					'type_label' => $resolution['type_label'],
				),
			);
		}
		if ( 'resolved' !== $resolution['status'] ) {
			$status = in_array( $resolution['status'], array( 'external', 'unresolved', 'ambiguous', 'unsafe', 'unsupported' ), true )
				? $resolution['status']
				: 'failed';

			return array(
				'id'       => $item['id'],
				'status'   => $status,
				'eligible' => true,
				'reason'   => $resolution['reason'] ?? 'resolution_failed',
			);
		}

		$language_error = $this->wpml->validate_conversion_target( $menu_id, $resolution );
		if ( is_wp_error( $language_error ) ) {
			return $this->language_blocked_result( $item['id'], $language_error );
		}

		return array(
			'id'       => $item['id'],
			'status'   => 'will_change',
			'eligible' => true,
			'update'   => array(
				'type'       => $resolution['menu_item_type'],
				'object'     => $resolution['object'],
				'object_id'  => $resolution['object_id'],
				'url'        => $resolution['url'],
				'type_label' => $resolution['type_label'],
			),
		);
	}

	/**
	 * @param int      $item_id Menu item ID.
	 * @param WP_Error $error   WPML compatibility failure.
	 * @return array<string,mixed>
	 */
	private function language_blocked_result( $item_id, WP_Error $error ) {
		return array(
			'id'       => $item_id,
			'status'   => 'language_mismatch',
			'eligible' => false,
			'reason'   => $error->get_error_code(),
			'message'  => $error->get_error_message(),
		);
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @return array<string,mixed>
	 */
	private function preview_detach( array $item ) {
		if ( ! in_array( $item['type'], array( 'post_type', 'taxonomy', 'post_type_archive' ), true ) ) {
			return array(
				'id'       => $item['id'],
				'status'   => 'not_applicable',
				'eligible' => false,
				'reason'   => 'not_supported_object',
			);
		}

		$resolution = $this->resolver->object_url( $item['type'], $item['object'], $item['object_id'] );
		if ( 'resolved' !== $resolution['status'] ) {
			$status = 'unsupported' === $resolution['status'] ? 'unsupported' : 'unresolved';

			return array(
				'id'       => $item['id'],
				'status'   => $status,
				'eligible' => true,
				'reason'   => $resolution['reason'] ?? 'missing_object_url',
			);
		}

		return array(
			'id'       => $item['id'],
			'status'   => 'will_change',
			'eligible' => true,
			'update'   => array(
				'type'       => 'custom',
				'object'     => 'custom',
				'object_id'  => 0,
				'url'        => $resolution['url'],
				'type_label' => __( 'Custom Link', 'kodlo-menu-toolkit' ),
			),
		);
	}

	/**
	 * @param array<string,mixed> $item Raw item.
	 * @return array<string,mixed>
	 */
	private function sanitize_item( array $item ) {
		return array(
			'id'        => isset( $item['id'] ) ? absint( $item['id'] ) : 0,
			'type'      => sanitize_key( $item['type'] ?? '' ),
			'object'    => sanitize_key( $item['object'] ?? '' ),
			'object_id' => isset( $item['object_id'] ) ? absint( $item['object_id'] ) : 0,
			'url'       => esc_url_raw( $item['url'] ?? '' ),
		);
	}
}
