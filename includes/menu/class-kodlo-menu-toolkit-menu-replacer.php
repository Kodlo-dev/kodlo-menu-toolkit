<?php
/**
 * Destructive replacement of an existing menu's items.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Domain\Canonicalizer;
use Kodlo\MenuToolkit\Integration\WpmlAdapter;
use WP_Error;

final class MenuReplacer {
	/** @var MenuWriter */
	private $writer;

	/** @var MetadataPolicy */
	private $metadata;

	/** @var Canonicalizer */
	private $canonicalizer;

	/** @var WpmlAdapter */
	private $wpml;

	public function __construct(
		MenuWriter $writer,
		MetadataPolicy $metadata,
		Canonicalizer $canonicalizer,
		WpmlAdapter $wpml
	) {
		$this->writer        = $writer;
		$this->metadata      = $metadata;
		$this->canonicalizer = $canonicalizer;
		$this->wpml          = $wpml;
	}

	/**
	 * Replace every current item while preserving the menu term and assignments.
	 *
	 * @param int                 $menu_id             Target menu ID.
	 * @param array<string,mixed> $prepared            Prepared import data.
	 * @param string              $expected_fingerprint State captured during validation.
	 * @return array<string,mixed>|WP_Error
	 */
	public function replace( $menu_id, array $prepared, $expected_fingerprint = '' ) {
		$menu = wp_get_nav_menu_object( $menu_id );
		if ( ! $menu || is_wp_error( $menu ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_overwrite_menu_missing',
				__( 'The target menu no longer exists.', 'kodlo-menu-toolkit' )
			);
		}

		$drafts = $this->writer->write( 0, $prepared, 'draft' );
		if ( is_wp_error( $drafts ) ) {
			return $drafts;
		}

		$current_fingerprint = $this->fingerprint_menu( $menu_id );
		if ( is_wp_error( $current_fingerprint ) ) {
			return $this->discard_drafts( $drafts, $current_fingerprint );
		}

		if ( '' !== $expected_fingerprint && ! hash_equals( $expected_fingerprint, $current_fingerprint ) ) {
			return $this->discard_drafts(
				$drafts,
				new WP_Error(
					'kodlo_menu_toolkit_menu_changed_after_preview',
					__( 'The target menu changed after the import was checked. Start the import again.', 'kodlo-menu-toolkit' )
				)
			);
		}

		$current_items = wp_get_nav_menu_items(
			$menu_id,
			array(
				'order'       => 'ASC',
				'orderby'     => 'menu_order',
				'post_status' => 'any',
			)
		);
		if ( false === $current_items || is_wp_error( $current_items ) ) {
			return $this->discard_drafts(
				$drafts,
				new WP_Error(
					'kodlo_menu_toolkit_overwrite_items_unavailable',
					__( 'The current menu items could not be loaded.', 'kodlo-menu-toolkit' )
				)
			);
		}

		foreach ( $current_items as $item ) {
			if ( ! wp_delete_post( (int) $item->ID, true ) ) {
				$this->writer->delete_items( $drafts['ids'] );
				return new WP_Error(
					'kodlo_menu_toolkit_overwrite_delete_failed',
					__( 'A current menu item could not be removed, so the menu was not fully replaced.', 'kodlo-menu-toolkit' )
				);
			}
		}

		$promoted = $this->writer->promote_drafts( $menu_id, $drafts );
		if ( is_wp_error( $promoted ) ) {
			$this->writer->delete_items( $drafts['ids'] );
			return new WP_Error(
				'kodlo_menu_toolkit_overwrite_promotion_failed',
				__( 'The replacement could not be completed. Restore the menu from the downloaded backup if needed.', 'kodlo-menu-toolkit' ),
				array( 'failure_code' => $promoted->get_error_code() )
			);
		}

		return array(
			'mode'             => 'overwrite',
			'menu_id'          => (int) $menu_id,
			'item_count'       => count( $drafts['ids'] ),
			'counts'           => $drafts['counts'],
			'item_ids'         => $drafts['ids'],
			'locations_copied' => false,
		);
	}

	/**
	 * Create a stable fingerprint used to reject stale confirmations.
	 *
	 * @param int $menu_id Menu ID.
	 * @return string|WP_Error
	 */
	public function fingerprint_menu( $menu_id ) {
		$menu = wp_get_nav_menu_object( $menu_id );
		if ( ! $menu || is_wp_error( $menu ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_fingerprint_menu_missing',
				__( 'The target menu no longer exists.', 'kodlo-menu-toolkit' )
			);
		}

		$items = wp_get_nav_menu_items(
			$menu_id,
			array(
				'order'       => 'ASC',
				'orderby'     => 'menu_order',
				'post_status' => 'any',
			)
		);
		if ( false === $items || is_wp_error( $items ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_fingerprint_items_failed',
				__( 'The current menu items could not be loaded.', 'kodlo-menu-toolkit' )
			);
		}

		$item_state = array();
		foreach ( $items as $item ) {
			$post = get_post( (int) $item->ID, ARRAY_A, 'raw' );
			if ( ! is_array( $post ) ) {
				return new WP_Error(
					'kodlo_menu_toolkit_fingerprint_item_missing',
					__( 'A menu item changed while the import was being checked.', 'kodlo-menu-toolkit' )
				);
			}

			$item_state[] = array(
				'post' => $post,
				'meta' => $this->metadata->capture_post_meta( (int) $item->ID ),
			);
		}

		$language = $this->wpml->language_for_menu( $menu_id );
		if ( 'wpml' !== ( $language['source'] ?? '' ) ) {
			$language = array( 'code' => '', 'source' => 'none' );
		}

		try {
			return $this->canonicalizer->fingerprint(
				array(
					'menu' => array(
						'term_id'          => (int) $menu->term_id,
						'term_taxonomy_id' => (int) $menu->term_taxonomy_id,
						'name'             => (string) $menu->name,
						'slug'             => (string) $menu->slug,
						'description'      => (string) $menu->description,
					),
					'items'     => $item_state,
					'term_meta' => $this->metadata->capture_term_meta( $menu_id ),
					'locations' => get_nav_menu_locations(),
					'language'  => $language,
				)
			);
		} catch ( \RuntimeException $exception ) {
			return new WP_Error(
				'kodlo_menu_toolkit_fingerprint_failed',
				__( 'The menu state could not be checked.', 'kodlo-menu-toolkit' )
			);
		}
	}

	/**
	 * @param array<string,mixed> $drafts  Draft write result.
	 * @param WP_Error            $failure Original failure.
	 * @return WP_Error
	 */
	private function discard_drafts( array $drafts, WP_Error $failure ) {
		$cleanup = $this->writer->delete_items( $drafts['ids'] );
		return is_wp_error( $cleanup ) ? $cleanup : $failure;
	}
}
