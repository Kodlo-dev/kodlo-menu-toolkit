<?php
/**
 * URL-aware search for the native Pages menu metabox.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Url\Resolver;
use Walker_Nav_Menu_Checklist;
use WP_Query;

final class PageUrlSearch {
	private const RESULT_LIMIT = 50;

	/** @var Resolver */
	private $resolver;

	public function __construct( Resolver $resolver ) {
		$this->resolver = $resolver;
	}

	/** Register the pre-Core AJAX handler. @return void */
	public function register_hooks() {
		add_action( 'wp_ajax_menu-quick-search', array( $this, 'maybe_render_results' ), 0 );
	}

	/**
	 * Render native checklist markup for a page URL search and stop Core handling.
	 *
	 * Ordinary title searches and searches for other object types continue through
	 * the standard WordPress callback.
	 *
	 * @return void
	 */
	public function maybe_render_results() {
		$request_type = isset( $_POST['type'] ) && is_string( $_POST['type'] )
			? sanitize_key( wp_unslash( $_POST['type'] ) )
			: '';
		$search_query = isset( $_POST['q'] ) && is_string( $_POST['q'] )
			? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) )
			: '';
		$response_format = isset( $_POST['response-format'] ) && is_string( $_POST['response-format'] )
			? sanitize_key( wp_unslash( $_POST['response-format'] ) )
			: '';

		if (
			'quick-search-posttype-page' !== $request_type
			|| 'markup' !== $response_format
			|| ! $this->looks_like_url( $search_query )
		) {
			return;
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( -1 );
		}
		check_ajax_referer( 'add-menu_item', 'menu-settings-column-nonce' );

		$page_ids = $this->matching_page_ids( $search_query );
		if ( empty( $page_ids ) ) {
			wp_die();
		}

		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
		$query_args = array(
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'posts_per_page'         => self::RESULT_LIMIT,
			'post_type'              => 'page',
			'post_status'            => 'publish',
			'post__in'               => $page_ids,
			'orderby'                => 'post__in',
		);
		$results = new WP_Query( $query_args );
		$walker  = new Walker_Nav_Menu_Checklist();

		while ( $results->have_posts() ) {
			$page = $results->next_post();
			echo walk_nav_menu_tree(
				array_map( 'wp_setup_nav_menu_item', array( get_post( $page->ID ) ) ),
				0,
				(object) array( 'walker' => $walker )
			);
		}

		wp_die();
	}

	/**
	 * Resolve the path anchor and collect its descendants breadth-first.
	 *
	 * @param string $search_query Full or relative local URL.
	 * @return array<int,int>
	 */
	private function matching_page_ids( $search_query ) {
		if ( strlen( $search_query ) > 2048 ) {
			return array();
		}

		$resolved = $this->resolver->resolve(
			$search_query,
			array(
				'type'   => 'post_type',
				'object' => 'page',
			)
		);
		if ( 'resolved' !== ( $resolved['status'] ?? '' ) || 'page' !== ( $resolved['object'] ?? '' ) ) {
			return array();
		}

		$root_id  = absint( $resolved['object_id'] ?? 0 );
		$page_ids = $root_id > 0 ? array( $root_id ) : array();
		$frontier = $page_ids;

		while ( ! empty( $frontier ) && count( $page_ids ) < self::RESULT_LIMIT ) {
			$remaining = self::RESULT_LIMIT - count( $page_ids );
			$children  = get_posts(
				array(
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'posts_per_page'         => $remaining,
					'post_type'              => 'page',
					'post_status'            => 'publish',
					'post_parent__in'        => $frontier,
					'fields'                 => 'ids',
					'orderby'                => 'menu_order title',
					'order'                  => 'ASC',
					'suppress_filters'       => false,
				)
			);
			$known_ids = array_fill_keys( $page_ids, true );
			$frontier  = array_values(
				array_filter(
					array_unique( array_filter( array_map( 'absint', $children ) ) ),
					static function ( $page_id ) use ( $known_ids ) {
						return ! isset( $known_ids[ $page_id ] );
					}
				)
			);
			$page_ids = array_values( array_unique( array_merge( $page_ids, $frontier ) ) );
		}

		return array_slice( $page_ids, 0, self::RESULT_LIMIT );
	}

	/** @param string $query Search query. @return bool */
	private function looks_like_url( $query ) {
		return 0 === strpos( $query, '/' )
			|| 0 === stripos( $query, 'http://' )
			|| 0 === stripos( $query, 'https://' );
	}
}
