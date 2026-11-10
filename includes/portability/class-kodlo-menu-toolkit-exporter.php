<?php
/**
 * Deterministic, portable menu JSON exporter.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Portability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Integration\WpmlAdapter;
use Kodlo\MenuToolkit\Menu\MenuItemFields;
use WP_Error;

final class Exporter {
	/** @var MenuItemFields */
	private $fields;

	/** @var WpmlAdapter */
	private $wpml;

	/** @var Validator */
	private $validator;

	public function __construct( MenuItemFields $fields, WpmlAdapter $wpml, Validator $validator ) {
		$this->fields    = $fields;
		$this->wpml      = $wpml;
		$this->validator = $validator;
	}

	/**
	 * Export one selected menu.
	 *
	 * @param int $menu_id Menu term ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function export( $menu_id ) {
		$menu = wp_get_nav_menu_object( $menu_id );
		if ( ! $menu || is_wp_error( $menu ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_export_menu_missing',
				__( 'The selected menu could not be exported.', 'kodlo-menu-toolkit' )
			);
		}

		$menu_items = wp_get_nav_menu_items(
			$menu_id,
			array(
				'order'       => 'ASC',
				'orderby'     => 'menu_order',
				'post_status' => 'publish',
			)
		);

		if ( false === $menu_items || is_wp_error( $menu_items ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_export_items_failed',
				__( 'The menu items could not be read for export.', 'kodlo-menu-toolkit' )
			);
		}

		$keys = array();
		foreach ( array_values( $menu_items ) as $index => $menu_item ) {
			$keys[ (int) $menu_item->ID ] = sprintf( 'item-%04d', $index + 1 );
		}

		$portable_items = array();
		foreach ( array_values( $menu_items ) as $index => $menu_item ) {
			$parent_id  = (int) $menu_item->menu_item_parent;
			$parent_key = $parent_id > 0 && isset( $keys[ $parent_id ] ) ? $keys[ $parent_id ] : null;
			$portable_items[] = $this->fields->to_portable_item(
				$menu_item,
				$keys[ (int) $menu_item->ID ],
				$parent_key,
				$index + 1
			);
		}

		$language = $this->wpml->language_for_menu( $menu_id );
		$document = array(
			'schema'         => Schema::URL,
			'schema_version' => Schema::VERSION,
			'generator'      => array(
				'name'    => 'Kodlo Menu Toolkit',
				'version' => KODLO_MENU_TOOLKIT_VERSION,
			),
			'exported_at'    => gmdate( 'c' ),
			'source'         => array(
				'site_url' => site_url( '/' ),
				'home_url' => home_url( '/' ),
				'language' => $language['code'],
			),
			'menu'           => array(
				'name'        => $menu->name,
				'description' => $menu->description,
				'language'    => $language['code'],
			),
			'items'          => $portable_items,
			'extensions'     => array(),
		);

		/**
		 * Filters namespaced portable JSON extensions before encoding.
		 *
		 * Implementations must return an associative array whose keys are
		 * extension namespaces and whose values are JSON-safe payloads.
		 *
		 * @param array<string,mixed> $extensions Extension payloads.
		 * @param int                 $menu_id    Menu term ID.
		 * @param array<string,mixed> $document   Base document.
		 */
		$document['extensions'] = apply_filters(
			'kodlo_menu_toolkit_export_json_extensions',
			array(),
			$menu_id,
			$document
		);

		if ( ! is_array( $document['extensions'] ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_export_extension',
				__( 'An export extension returned invalid data.', 'kodlo-menu-toolkit' )
			);
		}

		$json_document = $document;
		if ( empty( $json_document['extensions'] ) ) {
			$json_document['extensions'] = new \stdClass();
		}

		$json = wp_json_encode(
			$json_document,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
		);

		if ( false === $json ) {
			return new WP_Error(
				'kodlo_menu_toolkit_json_encoding_failed',
				__( 'The menu could not be encoded as JSON.', 'kodlo-menu-toolkit' )
			);
		}

		$validation = $this->validator->validate_json( $json );
		if ( ! $validation->is_valid() ) {
			return new WP_Error(
				'kodlo_menu_toolkit_export_schema_invalid',
				sprintf(
					/* translators: %s: Portable schema validation errors. */
					__( 'The menu could not be represented as valid portable JSON: %s', 'kodlo-menu-toolkit' ),
					implode( ' ', $validation->errors() )
				)
			);
		}

		$name     = sanitize_title( $menu->name );
		$language = sanitize_title( $language['code'] );
		$filename = ( '' !== $name ? $name : 'menu' ) . ( '' !== $language ? '-' . $language : '' ) . '.kodlo-menu.json';

		return array(
			'document' => $document,
			'json'     => $json . "\n",
			'filename' => $filename,
		);
	}
}
