<?php
/**
 * Resolve portable/internal URLs to destination WordPress objects.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class Resolver {
	private const MAXIMUM_REDIRECTS = 5;
	private const REDIRECT_TIMEOUT  = 5;

	/** @var UrlNormalizer */
	private $normalizer;

	public function __construct( UrlNormalizer $normalizer ) {
		$this->normalizer = $normalizer;
	}

	/**
	 * Classify a URL without querying content objects.
	 *
	 * @param string $url URL.
	 * @return array<string,mixed>
	 */
	public function classify( $url ) {
		/**
		 * Filters trusted aliases for this WordPress installation.
		 *
		 * @param array<int,string> $aliases Host or URL aliases.
		 */
		$aliases = apply_filters( 'kodlo_menu_toolkit_internal_host_aliases', array() );

		$ignored_parameters = array(
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_term',
			'utm_content',
			'gclid',
			'fbclid',
		);

		/**
		 * Filters query parameters that may be discarded during object resolution.
		 *
		 * @param array<int,string> $ignored_parameters Parameter names.
		 */
		$ignored_parameters = apply_filters(
			'kodlo_menu_toolkit_ignorable_query_parameters',
			$ignored_parameters
		);

		return $this->normalizer->analyze(
			$url,
			home_url( '/' ),
			site_url( '/' ),
			array_values( array_filter( array_map( 'strval', (array) $aliases ) ) ),
			array_values( array_filter( array_map( 'sanitize_key', (array) $ignored_parameters ) ) )
		);
	}

	/**
	 * Resolve an internal URL to a unique supported WordPress object.
	 *
	 * @param string              $url  Candidate URL.
	 * @param array<string,mixed> $hint Optional portable type/object hint.
	 * @return array<string,mixed>
	 */
	public function resolve( $url, array $hint = array() ) {
		$classification = $this->classify( $url );
		if ( 'internal' !== $classification['status'] ) {
			return array(
				'status' => $classification['status'],
				'reason' => $classification['reason'],
				'url'    => $classification['normalized_url'],
			);
		}

		$candidates = array();
		$hint_type  = isset( $hint['type'] ) ? sanitize_key( $hint['type'] ) : '';
		$hint_object = isset( $hint['object'] ) ? sanitize_key( $hint['object'] ) : '';

		if ( 'taxonomy' === $hint_type && taxonomy_exists( $hint_object ) ) {
			$term_candidate = $this->resolve_term_candidate( $classification, $hint_object );
			if ( null !== $term_candidate ) {
				$candidates[] = $term_candidate;
			}
		} elseif ( 'post_type_archive' === $hint_type ) {
			$archive_candidate = $this->resolve_archive_candidate( $classification, $hint_object );
			if ( null !== $archive_candidate ) {
				$candidates[] = $archive_candidate;
			}
		} elseif ( 'post_type' === $hint_type ) {
			$post_candidate = $this->resolve_post_candidate( $classification, $hint_object );
			if ( null !== $post_candidate ) {
				$candidates[] = $post_candidate;
			}
		} else {
			$post_candidate = $this->resolve_post_candidate( $classification, '' );
			if ( null !== $post_candidate ) {
				$candidates[] = $post_candidate;
			}

			$candidates = array_merge( $candidates, $this->resolve_generic_term_candidates( $classification ) );
			$candidates = array_merge( $candidates, $this->resolve_generic_archive_candidates( $classification ) );
		}

		/**
		 * Filters candidate destination objects for a normalized internal URL.
		 *
		 * Each candidate must contain `menu_item_type`, `object`, `object_id`, and
		 * `url`. Multiple distinct accepted candidates produce an ambiguous result.
		 *
		 * @param array<int,array<string,mixed>> $candidates     Candidates.
		 * @param string                         $normalized_url Normalized URL.
		 * @param array<string,mixed>            $hint           Resolution hint.
		 * @param array<string,mixed>            $classification Classification data.
		 */
		$candidates = apply_filters(
			'kodlo_menu_toolkit_url_resolution_candidates',
			$candidates,
			$classification['normalized_url'],
			$hint,
			$classification
		);

		$accepted = array();
		foreach ( (array) $candidates as $candidate ) {
			$candidate = $this->validate_candidate( $candidate, $classification['normalized_url'] );
			if ( null !== $candidate ) {
				$key              = $candidate['menu_item_type'] . ':' . $candidate['object'] . ':' . $candidate['object_id'];
				$accepted[ $key ] = $candidate;
			}
		}

		if ( empty( $accepted ) ) {
			return array(
				'status' => 'unresolved',
				'reason' => 'no_unique_object',
				'url'    => $classification['normalized_url'],
			);
		}

		if ( count( $accepted ) > 1 ) {
			return array(
				'status'     => 'ambiguous',
				'reason'     => 'multiple_objects',
				'url'        => $classification['normalized_url'],
				'candidates' => array_values( $accepted ),
			);
		}

		$result           = reset( $accepted );
		$result['status'] = 'resolved';
		$result['reason'] = '';

		/**
		 * Filters final acceptance of a resolved destination object.
		 *
		 * Return false to reject the candidate without weakening earlier checks.
		 *
		 * @param bool                $accepted Whether the object is accepted.
		 * @param array<string,mixed> $result   Resolution result.
		 * @param array<string,mixed> $hint     Resolution hint.
		 */
		if ( ! apply_filters( 'kodlo_menu_toolkit_accept_url_resolution', true, $result, $hint ) ) {
			return array(
				'status' => 'unsupported',
				'reason' => 'rejected_by_policy',
				'url'    => $classification['normalized_url'],
			);
		}

		return $result;
	}

	/**
	 * Resolve an otherwise unmatched internal URL through a verified HTTP redirect chain.
	 *
	 * This opt-in path is intentionally separate from normal resolution so imports and
	 * bulk operations never perform unexpected network requests.
	 *
	 * @param string              $url  Candidate URL.
	 * @param array<string,mixed> $hint Optional portable type/object hint.
	 * @return array<string,mixed>
	 */
	public function resolve_redirect( $url, array $hint = array() ) {
		$classification = $this->classify( $url );
		if ( 'internal' !== $classification['status'] ) {
			return array(
				'status' => $classification['status'],
				'reason' => $classification['reason'],
				'url'    => $classification['normalized_url'],
			);
		}

		$trace = $this->trace_internal_redirects( $classification['request_url'] );
		if ( 'redirected' !== $trace['status'] ) {
			return array(
				'status' => $trace['status'],
				'reason' => $trace['reason'],
				'url'    => $classification['normalized_url'],
			);
		}

		$target = $this->resolve( $trace['final_url'], $hint );
		if ( 'resolved' !== $target['status'] ) {
			$target['reason']   = 'redirect_target_' . ( $target['reason'] ?? 'unresolved' );
			$target['redirect'] = $trace;
			return $target;
		}

		$target['status']   = 'redirected';
		$target['reason']   = 'http_redirect';
		$target['redirect'] = array(
			'original_url' => $classification['request_url'],
			'final_url'    => $target['url'],
			'hops'         => $trace['hops'],
		);

		return $target;
	}

	/**
	 * Return a canonical URL for an existing object-backed menu item.
	 *
	 * @param string $type      Menu item type.
	 * @param string $object    Object type/taxonomy.
	 * @param int    $object_id Object ID.
	 * @return array<string,mixed>
	 */
	public function object_url( $type, $object, $object_id ) {
		$type      = sanitize_key( $type );
		$object    = sanitize_key( $object );
		$object_id = absint( $object_id );

		if ( 'post_type' === $type ) {
			$post = get_post( $object_id );
			$post_type = $post ? get_post_type_object( $post->post_type ) : null;
			if (
				! $post
				|| $object !== $post->post_type
				|| ! is_post_publicly_viewable( $post )
				|| ! $post_type
				|| ! $post_type->public
				|| ! $post_type->show_in_nav_menus
				|| ! in_array( $object, $this->supported_post_types(), true )
			) {
				return array( 'status' => 'unsupported', 'reason' => 'invalid_post' );
			}

			$url = get_permalink( $post );
			return $url ? array( 'status' => 'resolved', 'url' => $url ) : array( 'status' => 'unresolved', 'reason' => 'missing_permalink' );
		}

		if ( 'taxonomy' === $type && taxonomy_exists( $object ) ) {
			$taxonomy = get_taxonomy( $object );
			$term = get_term( $object_id, $object );
			if ( ! $taxonomy || ! $taxonomy->public || ! $taxonomy->show_in_nav_menus || ! $term || is_wp_error( $term ) ) {
				return array( 'status' => 'unsupported', 'reason' => 'invalid_term' );
			}

			$url = get_term_link( $term );
			return is_wp_error( $url ) ? array( 'status' => 'unresolved', 'reason' => 'missing_term_link' ) : array( 'status' => 'resolved', 'url' => $url );
		}

		if ( 'post_type_archive' === $type ) {
			$post_type = get_post_type_object( $object );
			if (
				! $post_type
				|| ! $post_type->public
				|| ! $post_type->show_in_nav_menus
				|| ! $post_type->has_archive
				|| ! in_array( $object, $this->supported_post_types(), true )
			) {
				return array( 'status' => 'unsupported', 'reason' => 'invalid_post_type_archive' );
			}

			$url = get_post_type_archive_link( $object );
			return $url ? array( 'status' => 'resolved', 'url' => $url ) : array( 'status' => 'unresolved', 'reason' => 'missing_archive_link' );
		}

		return array( 'status' => 'unsupported', 'reason' => 'unsupported_type' );
	}

	/**
	 * @param array<string,mixed> $classification URL classification.
	 * @param string              $hint_post_type Optional expected post type.
	 * @return array<string,mixed>|null
	 */
	private function resolve_post_candidate( array $classification, $hint_post_type ) {
		$post_id = url_to_postid( $classification['normalized_url'] );
		if ( ! $post_id ) {
			return null;
		}

		$post = get_post( $post_id );
		if ( ! $post || ! is_post_publicly_viewable( $post ) ) {
			return null;
		}

		$post_type_object = get_post_type_object( $post->post_type );
		if ( ! $post_type_object || ! $post_type_object->public || ! $post_type_object->show_in_nav_menus ) {
			return null;
		}

		if ( ! in_array( $post->post_type, $this->supported_post_types(), true ) ) {
			return null;
		}

		if ( '' !== $hint_post_type && $hint_post_type !== $post->post_type ) {
			return null;
		}

		$url = get_permalink( $post );
		if ( ! $url ) {
			return null;
		}

		$type_label = $post_type_object->labels->singular_name;
		if ( function_exists( 'get_post_states' ) ) {
			$post_states = get_post_states( $post );
			if ( $post_states ) {
				$type_label = wp_strip_all_tags( implode( ', ', $post_states ) );
			}
		}

		return array(
			'menu_item_type' => 'post_type',
			'object'         => $post->post_type,
			'object_id'      => (int) $post->ID,
			'url'            => $url,
			'type_label'     => $type_label,
		);
	}

	/**
	 * @param array<string,mixed> $classification URL classification.
	 * @param string              $taxonomy      Taxonomy name.
	 * @return array<string,mixed>|null
	 */
	private function resolve_term_candidate( array $classification, $taxonomy ) {
		$taxonomy_object = get_taxonomy( $taxonomy );
		if ( ! $taxonomy_object || ! $taxonomy_object->public || ! $taxonomy_object->show_in_nav_menus ) {
			return null;
		}

		$slug = rawurldecode( basename( untrailingslashit( $classification['path'] ) ) );
		$term = get_term_by( 'slug', $slug, $taxonomy );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}

		$url = get_term_link( $term );
		if ( is_wp_error( $url ) ) {
			return null;
		}

		$term_url = $this->classify( $url );
		if ( 'internal' !== $term_url['status'] || $term_url['path'] !== $classification['path'] ) {
			return null;
		}

		return array(
			'menu_item_type' => 'taxonomy',
			'object'         => $taxonomy,
			'object_id'      => (int) $term->term_id,
			'url'            => $url,
			'type_label'     => $taxonomy_object->labels->singular_name,
		);
	}

	/**
	 * Resolve a URL across all public menu taxonomies in one term query.
	 *
	 * @param array<string,mixed> $classification URL classification.
	 * @return array<int,array<string,mixed>>
	 */
	private function resolve_generic_term_candidates( array $classification ) {
		$taxonomies = get_taxonomies(
			array(
				'public'            => true,
				'show_in_nav_menus' => true,
			),
			'names'
		);
		if ( empty( $taxonomies ) ) {
			return array();
		}

		$slug  = rawurldecode( basename( untrailingslashit( $classification['path'] ) ) );
		$terms = get_terms(
			array(
				'taxonomy'   => array_values( $taxonomies ),
				'hide_empty' => false,
				'slug'       => $slug,
				'number'     => 20,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$candidates = array();
		foreach ( $terms as $term ) {
			$taxonomy_object = get_taxonomy( $term->taxonomy );
			$url             = get_term_link( $term );
			if ( ! $taxonomy_object || is_wp_error( $url ) ) {
				continue;
			}

			$term_url = $this->classify( $url );
			if ( 'internal' !== $term_url['status'] || $term_url['path'] !== $classification['path'] ) {
				continue;
			}

			$candidates[] = array(
				'menu_item_type' => 'taxonomy',
				'object'         => $term->taxonomy,
				'object_id'      => (int) $term->term_id,
				'url'            => $url,
				'type_label'     => $taxonomy_object->labels->singular_name,
			);
		}

		return $candidates;
	}

	/**
	 * @param array<string,mixed> $classification URL classification.
	 * @param string              $post_type      Post type name.
	 * @return array<string,mixed>|null
	 */
	private function resolve_archive_candidate( array $classification, $post_type ) {
		$post_type_object = get_post_type_object( $post_type );
		if (
			! $post_type_object
			|| ! $post_type_object->public
			|| ! $post_type_object->show_in_nav_menus
			|| ! $post_type_object->has_archive
			|| ! in_array( $post_type, $this->supported_post_types(), true )
		) {
			return null;
		}

		$url = get_post_type_archive_link( $post_type );
		if ( ! $url ) {
			return null;
		}

		$archive_url = $this->classify( $url );
		if ( 'internal' !== $archive_url['status'] || $archive_url['path'] !== $classification['path'] ) {
			return null;
		}

		return array(
			'menu_item_type' => 'post_type_archive',
			'object'         => $post_type,
			'object_id'      => 0,
			'url'            => $url,
			'type_label'     => $post_type_object->labels->archives,
		);
	}

	/**
	 * Resolve matching public post type archives without content queries.
	 *
	 * @param array<string,mixed> $classification URL classification.
	 * @return array<int,array<string,mixed>>
	 */
	private function resolve_generic_archive_candidates( array $classification ) {
		$candidates = array();
		foreach ( $this->supported_post_types() as $post_type ) {
			$candidate = $this->resolve_archive_candidate( $classification, $post_type );
			if ( null !== $candidate ) {
				$candidates[] = $candidate;
			}
		}

		return $candidates;
	}

	/** @return array<int,string> */
	private function supported_post_types() {
		/**
		 * Filters post types supported by URL resolution.
		 *
		 * @param array<int,string> $post_types Public post type names.
		 */
		$post_types = apply_filters(
			'kodlo_menu_toolkit_supported_post_types',
			array_values( get_post_types( array( 'show_in_nav_menus' => true ), 'names' ) )
		);

		return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) ) );
	}

	/**
	 * @param mixed  $candidate               Candidate value.
	 * @param string $expected_normalized_url Normalized URL being resolved.
	 * @return array<string,mixed>|null
	 */
	private function validate_candidate( $candidate, $expected_normalized_url ) {
		if ( ! is_array( $candidate ) ) {
			return null;
		}

		$type      = isset( $candidate['menu_item_type'] ) ? sanitize_key( $candidate['menu_item_type'] ) : '';
		$object    = isset( $candidate['object'] ) ? sanitize_key( $candidate['object'] ) : '';
		$object_id = $candidate['object_id'] ?? 0;
		$raw_url   = isset( $candidate['url'] ) && is_string( $candidate['url'] ) ? $candidate['url'] : '';
		$url       = esc_url_raw( $raw_url );

		if (
			! in_array( $type, array( 'post_type', 'taxonomy', 'post_type_archive' ), true )
			|| '' === $object
			|| '' === $url
			|| $url !== $raw_url
		) {
			return null;
		}

		$object_id = absint( $object_id );
		$candidate_url = $this->classify( $url );
		if ( 'internal' !== $candidate_url['status'] ) {
			return null;
		}

		$canonical_url = '';
		if ( 'post_type' === $type ) {
			$post             = $object_id ? get_post( $object_id ) : null;
			$post_type_object = get_post_type_object( $object );
			if (
				! $post
				|| $object !== $post->post_type
				|| ! is_post_publicly_viewable( $post )
				|| ! $post_type_object
				|| ! $post_type_object->public
				|| ! $post_type_object->show_in_nav_menus
				|| ! in_array( $object, $this->supported_post_types(), true )
			) {
				return null;
			}
			$canonical_url = get_permalink( $post );
		} elseif ( 'taxonomy' === $type ) {
			$taxonomy = get_taxonomy( $object );
			$term     = $object_id ? get_term( $object_id, $object ) : null;
			if ( ! $taxonomy || ! $taxonomy->public || ! $taxonomy->show_in_nav_menus || ! $term || is_wp_error( $term ) ) {
				return null;
			}
			$canonical_url = get_term_link( $term );
			if ( is_wp_error( $canonical_url ) ) {
				return null;
			}
		} else {
			$post_type = get_post_type_object( $object );
			if (
				! $post_type
				|| ! $post_type->public
				|| ! $post_type->show_in_nav_menus
				|| ! $post_type->has_archive
				|| ! in_array( $object, $this->supported_post_types(), true )
			) {
				return null;
			}
			$object_id     = 0;
			$canonical_url = get_post_type_archive_link( $object );
		}

		if ( ! is_string( $canonical_url ) || '' === $canonical_url ) {
			return null;
		}

		$canonical_classification = $this->classify( $canonical_url );
		if (
			'internal' !== $canonical_classification['status']
			|| $canonical_classification['normalized_url'] !== $candidate_url['normalized_url']
			|| $canonical_classification['normalized_url'] !== $expected_normalized_url
		) {
			return null;
		}

		return array(
			'menu_item_type' => $type,
			'object'         => $object,
			'object_id'      => $object_id,
			'url'            => $canonical_url,
			'type_label'     => sanitize_text_field( $candidate['type_label'] ?? $object ),
		);
	}

	/**
	 * Follow a small redirect chain while requiring every destination to remain internal.
	 *
	 * @param string $initial_url Absolute internal URL.
	 * @return array<string,mixed>
	 */
	private function trace_internal_redirects( $initial_url ) {
		$current_url = esc_url_raw( $initial_url );
		$visited     = array();
		$hops        = array();
		$redirect_codes = array( 301, 302, 303, 307, 308 );

		for ( $redirect_count = 0; $redirect_count <= self::MAXIMUM_REDIRECTS; ++$redirect_count ) {
			$visited_key = strtolower( $current_url );
			if ( isset( $visited[ $visited_key ] ) ) {
				return array( 'status' => 'unsafe', 'reason' => 'redirect_loop' );
			}
			$visited[ $visited_key ] = true;

			$response = wp_safe_remote_get(
				$current_url,
				array(
					'timeout'             => self::REDIRECT_TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => 1,
				)
			);
			if ( is_wp_error( $response ) ) {
				return array( 'status' => 'unresolved', 'reason' => 'redirect_request_failed' );
			}

			$status_code = (int) wp_remote_retrieve_response_code( $response );
			if ( in_array( $status_code, $redirect_codes, true ) ) {
				if ( self::MAXIMUM_REDIRECTS === $redirect_count ) {
					return array( 'status' => 'unsafe', 'reason' => 'redirect_limit_exceeded' );
				}

				$location = wp_remote_retrieve_header( $response, 'location' );
				$location = is_array( $location ) ? reset( $location ) : $location;
				$next_url = is_string( $location )
					? esc_url_raw( \WP_Http::make_absolute_url( $location, $current_url ) )
					: '';
				if ( '' === $next_url ) {
					return array( 'status' => 'unresolved', 'reason' => 'redirect_location_missing' );
				}

				$next_classification = $this->classify( $next_url );
				if ( 'internal' !== $next_classification['status'] ) {
					return array( 'status' => 'unsafe', 'reason' => 'redirect_left_site' );
				}

				$hops[] = array(
					'status' => $status_code,
					'from'   => $current_url,
					'to'     => $next_url,
				);
				$current_url = $next_url;
				continue;
			}

			if ( $status_code >= 200 && $status_code < 300 && ! empty( $hops ) ) {
				return array(
					'status'    => 'redirected',
					'reason'    => 'http_redirect',
					'final_url' => $current_url,
					'hops'      => $hops,
				);
			}

			return array(
				'status' => 'unresolved',
				'reason' => empty( $hops ) ? 'no_redirect' : 'redirect_target_unavailable',
			);
		}

		return array( 'status' => 'unsafe', 'reason' => 'redirect_limit_exceeded' );
	}
}
