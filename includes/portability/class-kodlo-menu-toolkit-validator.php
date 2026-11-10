<?php
/**
 * Strict portable JSON decoder and validator.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Portability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;
use JsonException;
use Kodlo\MenuToolkit\Domain\MenuTree;
use WP_Error;

final class Validator {
	/** @var Schema */
	private $schema;

	/** @var Migrator */
	private $migrator;

	/** @var MenuTree */
	private $tree;

	/** @var object|null JSON object/array shape retained beside associative data. */
	private $decoded_shape;

	public function __construct( Schema $schema, Migrator $migrator, MenuTree $tree ) {
		$this->schema   = $schema;
		$this->migrator = $migrator;
		$this->tree     = $tree;
	}

	/**
	 * Decode and validate a complete UTF-8 JSON document.
	 *
	 * @param string $json JSON bytes.
	 * @return ValidationResult
	 */
	public function validate_json( $json ) {
		$errors   = array();
		$warnings = array();

		if ( strlen( $json ) > $this->schema->maximum_file_size() ) {
			$errors[] = __( 'The import file exceeds the allowed size.', 'kodlo-menu-toolkit' );
			return new ValidationResult( array(), $errors, $warnings, array() );
		}

		if ( 1 !== preg_match( '//u', $json ) ) {
			$errors[] = __( 'The import file is not valid UTF-8.', 'kodlo-menu-toolkit' );
			return new ValidationResult( array(), $errors, $warnings, array() );
		}

		try {
			$this->decoded_shape = json_decode( $json, false, 512, JSON_THROW_ON_ERROR );
			$document           = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $exception ) {
			$errors[] = __( 'The JSON file is malformed.', 'kodlo-menu-toolkit' );
			return new ValidationResult( array(), $errors, $warnings, array() );
		}

		if ( ! is_array( $document ) || ! is_object( $this->decoded_shape ) ) {
			$errors[] = __( 'The JSON document must contain one top-level object.', 'kodlo-menu-toolkit' );
			return new ValidationResult( array(), $errors, $warnings, array() );
		}

		$migrated = $this->migrator->migrate( $document );
		if ( is_wp_error( $migrated ) ) {
			$errors[] = $migrated->get_error_message();
			return new ValidationResult( array(), $errors, $warnings, array() );
		}

		return $this->validate_document( $migrated );
	}

	/**
	 * @param array<string,mixed> $document Decoded current-version document.
	 * @return ValidationResult
	 */
	private function validate_document( array $document ) {
		$errors   = array();
		$warnings = array();
		$allowed_top_keys = array( 'schema', 'schema_version', 'generator', 'exported_at', 'source', 'menu', 'items', 'extensions' );

		foreach ( array_diff( array_keys( $document ), $allowed_top_keys ) as $unexpected_key ) {
			$errors[] = sprintf(
				/* translators: %s: Unexpected JSON field. */
				__( 'Unexpected top-level field: %s', 'kodlo-menu-toolkit' ),
				$unexpected_key
			);
		}

		if ( Schema::URL !== ( $document['schema'] ?? null ) ) {
			$errors[] = __( 'The JSON schema identifier is invalid.', 'kodlo-menu-toolkit' );
		}

		if ( Schema::VERSION !== ( $document['schema_version'] ?? null ) ) {
			$errors[] = __( 'The JSON schema version is invalid.', 'kodlo-menu-toolkit' );
		}

		$generator = $this->validate_string_map(
			$document['generator'] ?? null,
			array( 'name' => 100, 'version' => 50 ),
			'generator',
			$errors
		);
		$source = $this->validate_string_map(
			$document['source'] ?? null,
			array( 'site_url' => 2048, 'home_url' => 2048, 'language' => 35 ),
			'source',
			$errors
		);
		$menu = $this->validate_string_map(
			$document['menu'] ?? null,
			array( 'name' => 200, 'description' => 2000, 'language' => 35 ),
			'menu',
			$errors
		);

		if ( '' === ( $menu['name'] ?? '' ) ) {
			$errors[] = __( 'The imported menu name cannot be empty.', 'kodlo-menu-toolkit' );
		}

		foreach ( array( 'source', 'menu' ) as $language_scope ) {
			$language_value = 'source' === $language_scope ? ( $source['language'] ?? '' ) : ( $menu['language'] ?? '' );
			if ( '' !== $language_value && ! $this->is_language_code( $language_value ) ) {
				$errors[] = sprintf(
					/* translators: %s: JSON language scope. */
					__( 'The %s language code is invalid.', 'kodlo-menu-toolkit' ),
					$language_scope
				);
			}
		}

		if ( ! $this->is_valid_timestamp( $document['exported_at'] ?? null ) ) {
			$errors[] = __( 'The export timestamp is invalid.', 'kodlo-menu-toolkit' );
		}

		foreach ( array( 'site_url', 'home_url' ) as $url_field ) {
			$source_url = wp_parse_url( $source[ $url_field ] ?? '' );
			if (
				! is_array( $source_url )
				|| empty( $source_url['host'] )
				|| ! in_array( strtolower( $source_url['scheme'] ?? '' ), array( 'http', 'https' ), true )
			) {
				$errors[] = sprintf(
					/* translators: 1: JSON object name, 2: JSON field name. */
					__( 'The %1$s.%2$s field is invalid.', 'kodlo-menu-toolkit' ),
					'source',
					$url_field
				);
			}
		}
		foreach ( array( 'name', 'version' ) as $generator_field ) {
			if ( '' === ( $generator[ $generator_field ] ?? '' ) ) {
				$errors[] = sprintf(
					/* translators: 1: JSON object name, 2: JSON field name. */
					__( 'The %1$s.%2$s field is invalid.', 'kodlo-menu-toolkit' ),
					'generator',
					$generator_field
				);
			}
		}

		$items = $this->validate_items( $document['items'] ?? null, $errors );
		$tree_summary = array(
			'max_depth' => 0,
		);

		if ( ! empty( $items ) ) {
			try {
				$tree_summary = $this->tree->analyze( $items, $this->schema->maximum_depth() );
			} catch ( InvalidArgumentException $exception ) {
				$errors[] = __( 'The menu hierarchy is invalid.', 'kodlo-menu-toolkit' );
			}
		}

		$extensions_result = $this->validate_extensions( $document['extensions'] ?? array(), $errors, $warnings );
		$validated = array(
			'schema'         => Schema::URL,
			'schema_version' => Schema::VERSION,
			'generator'      => $generator,
			'exported_at'    => sanitize_text_field( $document['exported_at'] ?? '' ),
			'source'         => array(
				'site_url' => esc_url_raw( $source['site_url'] ?? '' ),
				'home_url' => esc_url_raw( $source['home_url'] ?? '' ),
				'language' => $this->normalize_language_code( $source['language'] ?? '' ),
			),
			'menu'           => array(
				'name'        => sanitize_text_field( $menu['name'] ?? '' ),
				'description' => sanitize_textarea_field( $menu['description'] ?? '' ),
				'language'    => $this->normalize_language_code( $menu['language'] ?? '' ),
			),
			'items'          => $items,
			'extensions'     => $extensions_result['extensions'],
		);

		$summary = array(
			'schema_version'    => Schema::VERSION,
			'generator_name'    => $generator['name'] ?? '',
			'generator_version' => $generator['version'] ?? '',
			'item_count'        => count( $items ),
			'max_depth'         => isset( $tree_summary['max_depth'] ) ? (int) $tree_summary['max_depth'] : 0,
			'unknown_extensions' => $extensions_result['unknown'],
		);

		return new ValidationResult( $validated, $errors, $warnings, $summary );
	}

	/**
	 * @param mixed             $value  Potential object map.
	 * @param array<string,int> $fields Required string fields and maximum lengths.
	 * @param string            $scope  Scope label.
	 * @param array<int,string> $errors Errors by reference.
	 * @return array<string,string>
	 */
	private function validate_string_map( $value, array $fields, $scope, array &$errors ) {
		$result = array();
		$shape  = is_object( $this->decoded_shape ) && isset( $this->decoded_shape->{$scope} )
			? $this->decoded_shape->{$scope}
			: null;
		if ( ! is_array( $value ) || ! is_object( $shape ) ) {
			$errors[] = sprintf(
				/* translators: %s: JSON object name. */
				__( 'The %s field must be an object.', 'kodlo-menu-toolkit' ),
				$scope
			);
			return $result;
		}

		foreach ( array_diff( array_keys( $value ), array_keys( $fields ) ) as $unexpected_field ) {
			$errors[] = sprintf(
				/* translators: 1: JSON object name, 2: Unexpected JSON field name. */
				__( 'Unexpected %1$s field: %2$s', 'kodlo-menu-toolkit' ),
				$scope,
				$unexpected_field
			);
		}

		foreach ( $fields as $field => $maximum_length ) {
			if ( ! array_key_exists( $field, $value ) || ! is_string( $value[ $field ] ) ) {
				$errors[] = sprintf(
					/* translators: 1: JSON object name, 2: JSON field name. */
					__( 'The %1$s.%2$s field must be a string.', 'kodlo-menu-toolkit' ),
					$scope,
					$field
				);
				continue;
			}

			if ( $this->string_length( $value[ $field ] ) > $maximum_length ) {
				$errors[] = sprintf(
					/* translators: 1: JSON object name, 2: JSON field name. */
					__( 'The %1$s.%2$s field is too long.', 'kodlo-menu-toolkit' ),
					$scope,
					$field
				);
			}

			$result[ $field ] = $value[ $field ];
		}

		return $result;
	}

	/**
	 * @param mixed             $raw_items Item list.
	 * @param array<int,string> $errors    Errors by reference.
	 * @return array<int,array<string,mixed>>
	 */
	private function validate_items( $raw_items, array &$errors ) {
		$items_shape = is_object( $this->decoded_shape ) && isset( $this->decoded_shape->items )
			? $this->decoded_shape->items
			: null;
		if ( ! is_array( $raw_items ) || ! is_array( $items_shape ) || ! $this->is_list( $raw_items ) ) {
			$errors[] = __( 'The items field must be a JSON array.', 'kodlo-menu-toolkit' );
			return array();
		}

		if ( count( $raw_items ) > $this->schema->maximum_items() ) {
			$errors[] = __( 'The import contains too many menu items.', 'kodlo-menu-toolkit' );
			return array();
		}

		$items = array();
		foreach ( $raw_items as $index => $raw_item ) {
			$item = $this->validate_item( $raw_item, $index + 1, $errors );
			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * @param mixed             $raw_item Item value.
	 * @param int               $number   Human-readable item number.
	 * @param array<int,string> $errors   Errors by reference.
	 * @return array<string,mixed>|null
	 */
	private function validate_item( $raw_item, $number, array &$errors ) {
		$item_shape = is_object( $this->decoded_shape )
			&& isset( $this->decoded_shape->items )
			&& is_array( $this->decoded_shape->items )
			&& array_key_exists( $number - 1, $this->decoded_shape->items )
			? $this->decoded_shape->items[ $number - 1 ]
			: null;
		if ( ! is_array( $raw_item ) || ! is_object( $item_shape ) ) {
			$errors[] = sprintf(
				/* translators: %d: Menu item number. */
				__( 'Menu item %d must be an object.', 'kodlo-menu-toolkit' ),
				$number
			);
			return null;
		}

		$allowed_fields = array( 'key', 'parent', 'order', 'type', 'object', 'source_object_id', 'title', 'url', 'target', 'attr_title', 'description', 'classes', 'xfn' );
		if ( array_diff( $allowed_fields, array_keys( $raw_item ) ) ) {
			$errors[] = sprintf(
				/* translators: %d: Menu item number. */
				__( 'Menu item %d is missing required fields.', 'kodlo-menu-toolkit' ),
				$number
			);
		}
		if ( array_diff( array_keys( $raw_item ), $allowed_fields ) ) {
			$errors[] = sprintf(
				/* translators: %d: Menu item number. */
				__( 'Menu item %d contains unexpected fields.', 'kodlo-menu-toolkit' ),
				$number
			);
		}

		$key = $raw_item['key'] ?? null;
		if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $key ) ) {
			$errors[] = sprintf(
				/* translators: %d: Menu item number. */
				__( 'Menu item %d has an invalid key.', 'kodlo-menu-toolkit' ),
				$number
			);
			return null;
		}

		$parent = $raw_item['parent'] ?? null;
		if ( null !== $parent && ( ! is_string( $parent ) || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $parent ) ) ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s has an invalid parent reference.', 'kodlo-menu-toolkit' ),
				$key
			);
		}

		$order = $raw_item['order'] ?? null;
		if ( ! is_int( $order ) || $order < 1 ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s has an invalid order.', 'kodlo-menu-toolkit' ),
				$key
			);
		}

		$type = $raw_item['type'] ?? null;
		if ( ! is_string( $type ) || ! in_array( $type, array( 'custom', 'post_type', 'taxonomy', 'post_type_archive' ), true ) ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s has an unsupported type.', 'kodlo-menu-toolkit' ),
				$key
			);
		}

		$object = $raw_item['object'] ?? null;
		if ( ! is_string( $object ) || ! preg_match( '/^[a-z0-9_-]{1,200}$/', $object ) ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s has an invalid object name.', 'kodlo-menu-toolkit' ),
				$key
			);
		}

		$source_object_id = $raw_item['source_object_id'] ?? 0;
		if ( ! is_int( $source_object_id ) || $source_object_id < 0 ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s has an invalid diagnostic object ID.', 'kodlo-menu-toolkit' ),
				$key
			);
		}

		$string_fields = array(
			'title'       => 500,
			'url'         => 2048,
			'target'      => 20,
			'attr_title'  => 500,
			'description' => 2000,
			'xfn'         => 500,
		);

		$strings = array();
		foreach ( $string_fields as $field_name => $maximum_length ) {
			$value = $raw_item[ $field_name ] ?? null;
			if ( ! is_string( $value ) || $this->string_length( $value ) > $maximum_length || preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) ) {
				$errors[] = sprintf(
					/* translators: 1: Menu item key, 2: JSON field. */
					__( 'Menu item %1$s has an invalid %2$s value.', 'kodlo-menu-toolkit' ),
					$key,
					$field_name
				);
				$value = '';
			}
			$strings[ $field_name ] = $value;
		}

		if ( ! in_array( $strings['target'], array( '', '_blank' ), true ) ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s has an invalid link target.', 'kodlo-menu-toolkit' ),
				$key
			);
		}

		$sanitized_url = esc_url_raw( $strings['url'] );
		if ( '' === $sanitized_url || $sanitized_url !== $strings['url'] ) {
			$errors[] = sprintf(
				/* translators: 1: Menu item key, 2: JSON field. */
				__( 'Menu item %1$s has an invalid %2$s value.', 'kodlo-menu-toolkit' ),
				$key,
				'url'
			);
		}

		$classes = $raw_item['classes'] ?? null;
		$classes_shape = is_object( $item_shape ) && isset( $item_shape->classes ) ? $item_shape->classes : null;
		if ( ! is_array( $classes ) || ! is_array( $classes_shape ) || ! $this->is_list( $classes ) ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s classes must be an array.', 'kodlo-menu-toolkit' ),
				$key
			);
			$classes = array();
		}

		$sanitized_classes = array();
		foreach ( $classes as $class_name ) {
			if ( ! is_string( $class_name ) || '' === $class_name || $this->string_length( $class_name ) > 100 || sanitize_html_class( $class_name ) !== $class_name ) {
				$errors[] = sprintf(
					/* translators: %s: Menu item key. */
					__( 'Menu item %s contains an invalid CSS class.', 'kodlo-menu-toolkit' ),
					$key
				);
				continue;
			}
			$sanitized_classes[] = $class_name;
		}

		if ( count( $sanitized_classes ) !== count( array_unique( $sanitized_classes ) ) ) {
			$errors[] = sprintf(
				/* translators: %s: Menu item key. */
				__( 'Menu item %s contains duplicate CSS classes.', 'kodlo-menu-toolkit' ),
				$key
			);
		}

		return array(
			'key'              => $key,
			'parent'           => $parent,
			'order'            => is_int( $order ) ? $order : 0,
			'type'             => is_string( $type ) ? sanitize_key( $type ) : '',
			'object'           => is_string( $object ) ? sanitize_key( $object ) : '',
			'source_object_id' => is_int( $source_object_id ) ? $source_object_id : 0,
			'title'            => sanitize_text_field( $strings['title'] ),
			'url'              => $sanitized_url,
			'target'           => '_blank' === $strings['target'] ? '_blank' : '',
			'attr_title'       => sanitize_text_field( $strings['attr_title'] ),
			'description'      => sanitize_textarea_field( $strings['description'] ),
			'classes'          => array_values( array_unique( $sanitized_classes ) ),
			'xfn'              => sanitize_text_field( $strings['xfn'] ),
		);
	}

	/**
	 * @param mixed             $raw_extensions Extensions object.
	 * @param array<int,string> $errors         Errors by reference.
	 * @param array<int,string> $warnings       Warnings by reference.
	 * @return array<string,mixed>
	 */
	private function validate_extensions( $raw_extensions, array &$errors, array &$warnings ) {
		$extensions_shape = is_object( $this->decoded_shape ) && isset( $this->decoded_shape->extensions )
			? $this->decoded_shape->extensions
			: null;
		if ( ! is_array( $raw_extensions ) || ! is_object( $extensions_shape ) ) {
			$errors[] = __( 'The extensions field must be an object.', 'kodlo-menu-toolkit' );
			return array( 'extensions' => array(), 'unknown' => array() );
		}

		/**
		 * Filters registered portable JSON extension namespaces.
		 *
		 * @param array<int,string> $namespaces Known namespaces.
		 */
		$known   = array_values( array_filter( (array) apply_filters( 'kodlo_menu_toolkit_known_json_extensions', array() ), 'is_string' ) );
		$unknown = array();
		$valid   = array();

		foreach ( $raw_extensions as $namespace => $payload ) {
			if ( ! is_string( $namespace ) || ! preg_match( '#^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$#', $namespace ) ) {
				$errors[] = __( 'An extension namespace is invalid.', 'kodlo-menu-toolkit' );
				continue;
			}

			if ( ! in_array( $namespace, $known, true ) ) {
				$unknown[] = $namespace;
				continue;
			}

			/**
			 * Filters validation of a registered JSON extension payload.
			 *
			 * Return true for valid data or WP_Error for a blocking error.
			 *
			 * @param true|WP_Error $valid     Validation result.
			 * @param mixed         $payload   Extension payload.
			 * @param string        $namespace Extension namespace.
			 */
			$extension_valid = apply_filters( 'kodlo_menu_toolkit_validate_json_extension', true, $payload, $namespace );
			if ( is_wp_error( $extension_valid ) ) {
				$errors[] = $extension_valid->get_error_message();
				continue;
			}

			if ( true !== $extension_valid ) {
				$errors[] = sprintf(
					/* translators: %s: Extension namespace. */
					__( 'Extension %s did not pass validation.', 'kodlo-menu-toolkit' ),
					$namespace
				);
				continue;
			}

			$valid[ $namespace ] = $payload;
		}

		if ( ! empty( $unknown ) ) {
			$warnings[] = sprintf(
				/* translators: %s: Comma-separated extension namespaces. */
				__( 'Unknown extension data will be ignored: %s', 'kodlo-menu-toolkit' ),
				implode( ', ', $unknown )
			);
		}

		return array(
			'extensions' => $valid,
			'unknown'    => $unknown,
		);
	}

	/** @param string $language_code Language code. @return bool */
	private function is_language_code( $language_code ) {
		return (bool) preg_match( '/^[a-zA-Z]{2,3}(?:[-_][a-zA-Z0-9]{2,8})*$/', $language_code );
	}

	/** @param string $language_code Language code. @return string */
	private function normalize_language_code( $language_code ) {
		return strtolower( str_replace( '_', '-', sanitize_text_field( $language_code ) ) );
	}

	/** @param string $value String. @return int */
	private function string_length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/** @param mixed $value Timestamp candidate. @return bool */
	private function is_valid_timestamp( $value ) {
		if (
			! is_string( $value )
			|| ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value )
		) {
			return false;
		}

		try {
			new \DateTimeImmutable( $value );
		} catch ( \Exception $exception ) {
			return false;
		}

		$parse_errors = \DateTimeImmutable::getLastErrors();
		return false === $parse_errors
			|| ( 0 === $parse_errors['warning_count'] && 0 === $parse_errors['error_count'] );
	}

	/** @param array<mixed> $value Array. @return bool */
	private function is_list( array $value ) {
		return array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
