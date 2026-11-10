<?php
/**
 * Optional, hook-only WPML language adapter.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class WpmlAdapter {
	/** @return bool */
	public function is_active() {
		return defined( 'ICL_SITEPRESS_VERSION' ) || has_filter( 'wpml_element_language_code' );
	}

	/**
	 * Get the normalized menu language or a locale fallback.
	 *
	 * @param int $menu_id Menu term ID.
	 * @return array<string,mixed>
	 */
	public function language_for_menu( $menu_id ) {
		if ( $this->is_active() ) {
			$term = get_term( $menu_id, 'nav_menu' );
			if ( $term && ! is_wp_error( $term ) ) {
				$language = $this->language_for_term( $term );
				if ( '' !== $language ) {
					return array(
						'code'   => $language,
						'source' => 'wpml',
					);
				}
			}
		}

		return array(
			'code'   => $this->site_language(),
			'source' => 'locale',
		);
	}

	/**
	 * Assign a valid WPML language to a newly created menu.
	 *
	 * @param int    $menu_id        Menu term ID.
	 * @param string $requested_code Requested code.
	 * @return array<string,mixed>|WP_Error
	 */
	public function assign_new_menu_language( $menu_id, $requested_code ) {
		$language_preview = $this->preview_language( $requested_code );
		$requested_code  = $language_preview['code'];
		$fallback        = $language_preview['fallback'];

		if ( ! $this->is_active() ) {
			$language_preview['assigned'] = false;
			return $language_preview;
		}

		$term = get_term( $menu_id, 'nav_menu' );
		if ( ! $term || is_wp_error( $term ) || '' === $requested_code ) {
			return new WP_Error(
				'kodlo_menu_toolkit_wpml_assignment_failed',
				__( 'The menu language could not be assigned.', 'kodlo-menu-toolkit' )
			);
		}
		$element_type = apply_filters( 'wpml_element_type', 'nav_menu' );
		if ( ! is_string( $element_type ) || '' === $element_type ) {
			return new WP_Error(
				'kodlo_menu_toolkit_wpml_assignment_failed',
				__( 'The menu language could not be assigned.', 'kodlo-menu-toolkit' )
			);
		}

		do_action(
			'wpml_set_element_language_details',
			array(
				'element_id'           => (int) $term->term_taxonomy_id,
				'element_type'         => $element_type,
				'trid'                 => false,
				'language_code'        => $requested_code,
				'source_language_code' => null,
			)
		);

		if ( $requested_code !== $this->language_for_term( $term ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_wpml_assignment_failed',
				__( 'The menu language could not be assigned.', 'kodlo-menu-toolkit' )
			);
		}

		return array(
			'code'     => $requested_code,
			'assigned' => true,
			'fallback' => $fallback,
			'available' => true,
		);
	}

	/**
	 * Preserve explicit cross-language destinations as stable Custom Links.
	 *
	 * @param array<string,mixed> $prepared      Prepared writer payload.
	 * @param string              $menu_language Destination menu language.
	 * @return array<string,mixed>
	 */
	public function convert_cross_language_objects_to_custom_links( array $prepared, $menu_language ) {
		$menu_language = $this->normalize_language( $menu_language );
		if ( ! $this->is_active() || '' === $menu_language || empty( $prepared['items'] ) ) {
			return $prepared;
		}

		foreach ( $prepared['items'] as &$prepared_item ) {
			$resolution = $prepared_item['resolution'] ?? array();
			if ( 'resolved' !== ( $resolution['status'] ?? '' ) ) {
				continue;
			}

			$object_language = $this->language_for_resolved_object( $resolution );
			if ( '' === $object_language || $menu_language === $object_language ) {
				continue;
			}

			$item = $prepared_item['item'];
			$prepared_item['resolution'] = array(
				'status'          => 'fallback',
				'fallback_reason' => 'cross_language_object',
				'menu_item_type'  => 'custom',
				'object'          => 'custom',
				'object_id'       => 0,
				'url'             => $item['url'],
			);
			$prepared['counts']['resolved'] = max( 0, (int) ( $prepared['counts']['resolved'] ?? 0 ) - 1 );
			$prepared['counts']['fallback'] = (int) ( $prepared['counts']['fallback'] ?? 0 ) + 1;
			$prepared['counts']['cross_language_custom'] = (int) ( $prepared['counts']['cross_language_custom'] ?? 0 ) + 1;
		}
		unset( $prepared_item );

		return $prepared;
	}

	/**
	 * Reject a Resolve target that WPML would remove from this menu on save.
	 *
	 * @param int                 $menu_id    Target menu ID.
	 * @param array<string,mixed> $resolution Resolved WordPress object.
	 * @return true|WP_Error
	 */
	public function validate_conversion_target( $menu_id, array $resolution ) {
		$type = (string) ( $resolution['menu_item_type'] ?? '' );
		if ( ! $this->is_active() || ! in_array( $type, array( 'post_type', 'taxonomy' ), true ) ) {
			return true;
		}

		$menu_language = $this->language_for_menu( $menu_id );
		if ( 'wpml' !== ( $menu_language['source'] ?? '' ) || '' === ( $menu_language['code'] ?? '' ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_wpml_menu_language_unknown',
				__( 'The WPML language of this menu could not be verified. The item was skipped to prevent it from disappearing after Save Menu.', 'kodlo-menu-toolkit' )
			);
		}

		$object_language = $this->language_for_resolved_object( $resolution );
		if ( '' === $object_language ) {
			return new WP_Error(
				'kodlo_menu_toolkit_wpml_object_language_unknown',
				__( 'The WPML language of the matched WordPress object could not be verified. The item was skipped to prevent it from disappearing after Save Menu.', 'kodlo-menu-toolkit' )
			);
		}

		if ( $menu_language['code'] !== $object_language ) {
			return new WP_Error(
				'kodlo_menu_toolkit_wpml_language_mismatch',
				__( 'The matched WordPress object belongs to a different WPML language than this menu. The item was skipped to prevent it from disappearing after Save Menu.', 'kodlo-menu-toolkit' )
			);
		}

		return true;
	}

	/**
	 * Preview how a requested language would be handled without mutating WPML.
	 *
	 * @param string $requested_code Requested language code.
	 * @return array<string,mixed>
	 */
	public function preview_language( $requested_code ) {
		$requested_code = $this->normalize_language( $requested_code );

		if ( ! $this->is_active() ) {
			return array(
				'code'      => '' !== $requested_code ? $requested_code : $this->site_language(),
				'assigned'  => false,
				'fallback'  => '' === $requested_code,
				'available' => true,
			);
		}

		$default_language = $this->default_wpml_language();
		$is_active        = '' !== $requested_code
			? (bool) apply_filters( 'wpml_language_is_active', null, $requested_code )
			: false;
		if ( '' !== $requested_code && ( $is_active || $requested_code === $default_language ) ) {
			return array(
				'code'      => $requested_code,
				'assigned'  => false,
				'fallback'  => false,
				'available' => true,
			);
		}

		return array(
			'code'      => $default_language,
			'assigned'  => false,
			'fallback'  => true,
			'available' => false,
		);
	}

	/** @return string */
	public function site_language() {
		$locale = get_locale();
		return $this->normalize_language( $locale );
	}

	/** @return string */
	private function default_wpml_language() {
		$default = $this->normalize_language( apply_filters( 'wpml_default_language', null ) );
		if ( '' !== $default ) {
			return $default;
		}

		return $this->site_language();
	}

	/** @param object $term Navigation menu term. @return string */
	private function language_for_term( $term ) {
		$language = apply_filters(
			'wpml_element_language_code',
			null,
			array(
				'element_id'   => (int) $term->term_taxonomy_id,
				'element_type' => 'nav_menu',
			)
		);

		return $this->normalize_language( $language );
	}

	/**
	 * @param array<string,mixed> $resolution Resolved WordPress object.
	 * @return string
	 */
	private function language_for_resolved_object( array $resolution ) {
		$type      = (string) ( $resolution['menu_item_type'] ?? '' );
		$object    = (string) ( $resolution['object'] ?? '' );
		$object_id = absint( $resolution['object_id'] ?? 0 );
		if ( 0 === $object_id || ! in_array( $type, array( 'post_type', 'taxonomy' ), true ) ) {
			return '';
		}

		if ( 'taxonomy' === $type ) {
			$term = get_term( $object_id, $object );
			if ( ! $term || is_wp_error( $term ) ) {
				return '';
			}
			$object_id = (int) $term->term_taxonomy_id;
		}

		$element_type = apply_filters( 'wpml_element_type', $object );
		if ( ! is_string( $element_type ) || '' === $element_type ) {
			return '';
		}

		return $this->normalize_language(
			apply_filters(
				'wpml_element_language_code',
				null,
				array(
					'element_id'   => $object_id,
					'element_type' => $element_type,
				)
			)
		);
	}

	/** @param mixed $language Language value. @return string */
	private function normalize_language( $language ) {
		if ( ! is_string( $language ) ) {
			return '';
		}

		$language = strtolower( str_replace( '_', '-', sanitize_text_field( $language ) ) );
		return preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $language ) ? $language : '';
	}
}
