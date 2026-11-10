<?php
/**
 * Authenticated AJAX and admin-post endpoints for the Menus editor.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Conversion\ConversionService;
use Kodlo\MenuToolkit\Menu\ItemDuplicator;
use Kodlo\MenuToolkit\Menu\MenuDuplicator;
use Kodlo\MenuToolkit\Portability\Exporter;
use Kodlo\MenuToolkit\Portability\Importer;
use Kodlo\MenuToolkit\Portability\Schema;
use Kodlo\MenuToolkit\Security\RequestPolicy;
use WP_Error;

final class RequestController {
	/** @var RequestPolicy */
	private $policy;

	/** @var ItemDuplicator */
	private $item_duplicator;

	/** @var MenuDuplicator */
	private $menu_duplicator;

	/** @var Exporter */
	private $exporter;

	/** @var Importer */
	private $importer;

	/** @var ConversionService */
	private $conversion;

	/** @var NoticeStore */
	private $notices;

	/** @var Schema */
	private $schema;

	public function __construct(
		RequestPolicy $policy,
		ItemDuplicator $item_duplicator,
		MenuDuplicator $menu_duplicator,
		Exporter $exporter,
		Importer $importer,
		ConversionService $conversion,
		NoticeStore $notices,
		Schema $schema
	) {
		$this->policy          = $policy;
		$this->item_duplicator = $item_duplicator;
		$this->menu_duplicator = $menu_duplicator;
		$this->exporter        = $exporter;
		$this->importer        = $importer;
		$this->conversion      = $conversion;
		$this->notices         = $notices;
		$this->schema          = $schema;
	}

	/** Register authenticated request handlers. @return void */
	public function register_hooks() {
		add_action( 'wp_ajax_kodlo_menu_toolkit_duplicate_items', array( $this, 'duplicate_items' ) );
		add_action( 'wp_ajax_kodlo_menu_toolkit_duplicate_menu', array( $this, 'duplicate_menu' ) );
		add_action( 'wp_ajax_kodlo_menu_toolkit_conversion_preview', array( $this, 'conversion_preview' ) );
		add_action( 'wp_ajax_kodlo_menu_toolkit_import_preview', array( $this, 'import_preview' ) );
		add_action( 'wp_ajax_kodlo_menu_toolkit_import_apply', array( $this, 'import_apply' ) );
		add_action( 'admin_post_kodlo_menu_toolkit_export', array( $this, 'export' ) );
	}

	/** Create orphan draft duplicates and return Core walker markup. @return void */
	public function duplicate_items() {
		$verified = $this->policy->verify_editor_ajax();
		if ( is_wp_error( $verified ) ) {
			$this->send_error( $verified, 403 );
		}

		$menu_id = absint( $this->post_string( 'menu_id' ) );
		$valid_menu = $this->policy->validate_menu( $menu_id );
		if ( is_wp_error( $valid_menu ) ) {
			$this->send_error( $valid_menu );
		}

		$items = $this->decode_json_post_field( 'items' );
		if ( is_wp_error( $items ) ) {
			$this->send_error( $items );
		}

		$result = $this->item_duplicator->duplicate( $menu_id, $items );
		if ( is_wp_error( $result ) ) {
			$this->send_error( $result );
		}

		wp_send_json_success( $result );
	}

	/** Duplicate a complete menu and return its editor URL. @return void */
	public function duplicate_menu() {
		$verified = $this->policy->verify_editor_ajax();
		if ( is_wp_error( $verified ) ) {
			$this->send_error( $verified, 403 );
		}

		$menu_id = absint( $this->post_string( 'menu_id' ) );
		$valid_menu = $this->policy->validate_menu( $menu_id );
		if ( is_wp_error( $valid_menu ) ) {
			$this->send_error( $valid_menu );
		}

		$result = $this->menu_duplicator->duplicate( $menu_id );
		if ( is_wp_error( $result ) ) {
			$this->send_error( $result );
		}

		$this->notices->add(
			'success',
			sprintf(
				/* translators: 1: New menu name, 2: Number of copied items. */
				_n(
					'Menu “%1$s” was created with %2$d item. It is not assigned to a theme location.',
					'Menu “%1$s” was created with %2$d items. It is not assigned to a theme location.',
					$result['count'],
					'kodlo-menu-toolkit'
				),
				$result['name'],
				$result['count']
			)
		);

		$result['redirect_url'] = add_query_arg(
			array(
				'action' => 'edit',
				'menu'   => $result['menu_id'],
			),
			admin_url( 'nav-menus.php' )
		);
		wp_send_json_success( $result );
	}

	/** Preview Resolve/Detach against the exact browser scope. @return void */
	public function conversion_preview() {
		$verified = $this->policy->verify_editor_ajax();
		if ( is_wp_error( $verified ) ) {
			$this->send_error( $verified, 403 );
		}

		$menu_id = absint( $this->post_string( 'menu_id' ) );
		$valid_menu = $this->policy->validate_menu( $menu_id );
		if ( is_wp_error( $valid_menu ) ) {
			$this->send_error( $valid_menu );
		}

		$items = $this->decode_json_post_field( 'items' );
		if ( is_wp_error( $items ) ) {
			$this->send_error( $items );
		}

		if ( count( $items ) > $this->schema->maximum_items() ) {
			$this->send_error(
				new WP_Error(
					'kodlo_menu_toolkit_conversion_scope_too_large',
					__( 'The conversion scope contains too many items.', 'kodlo-menu-toolkit' )
				)
			);
		}

		$operation = sanitize_key( $this->post_string( 'operation' ) );
		if ( ! in_array( $operation, array( 'resolve', 'detach' ), true ) ) {
			$this->send_error(
				new WP_Error(
					'kodlo_menu_toolkit_invalid_conversion',
					__( 'The requested conversion is invalid.', 'kodlo-menu-toolkit' )
				)
			);
		}

		$follow_redirects = 1 === count( $items ) && '1' === $this->post_string( 'follow_redirects' );
		wp_send_json_success( $this->conversion->preview( $operation, $items, $menu_id, $follow_redirects ) );
	}

	/** Validate an uploaded JSON file and create a mandatory preview token. @return void */
	public function import_preview() {
		$verified = $this->policy->verify_editor_ajax();
		if ( is_wp_error( $verified ) ) {
			$this->send_error( $verified, 403 );
		}

		$file = $this->read_uploaded_json();
		if ( is_wp_error( $file ) ) {
			$this->send_error( $file );
		}

		$requested_mode = $this->post_string( 'mode' );
		$mode           = '' === $requested_mode ? 'new' : sanitize_key( $requested_mode );
		$menu_id        = absint( $this->post_string( 'menu_id' ) );
		$result  = $this->importer->preview( $file, $mode, $menu_id, get_current_user_id() );

		wp_send_json_success( $result );
	}

	/** Apply one validated import token exactly once. @return void */
	public function import_apply() {
		$verified = $this->policy->verify_editor_ajax();
		if ( is_wp_error( $verified ) ) {
			$this->send_error( $verified, 403 );
		}

		$token            = sanitize_text_field( $this->post_string( 'token' ) );
		$confirm_mismatch = '1' === $this->post_string( 'confirm_language_mismatch' );
		$result = $this->importer->apply( $token, $confirm_mismatch, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			$this->send_error( $result );
		}

		if ( 'overwrite' === ( $result['mode'] ?? '' ) ) {
			$notice_message = sprintf(
				/* translators: %d: Imported item count. */
				_n( 'The menu was overwritten with %d item.', 'The menu was overwritten with %d items.', $result['item_count'], 'kodlo-menu-toolkit' ),
				$result['item_count']
			);
			$this->notices->add(
				'success',
				$notice_message . ' ' . $this->import_result_summary( $result )
			);
		} else {
			$notice_message = sprintf(
				/* translators: 1: Imported menu name, 2: Imported item count. */
				_n(
					'Menu “%1$s” was imported with %2$d item. It is not assigned to a theme location.',
					'Menu “%1$s” was imported with %2$d items. It is not assigned to a theme location.',
					$result['item_count'],
					'kodlo-menu-toolkit'
				),
				$result['name'],
				$result['item_count']
			);
			$this->notices->add(
				'success',
				$notice_message . ' ' . $this->import_result_summary( $result )
			);
		}

		$result['redirect_url'] = add_query_arg(
			array( 'menu' => $result['menu_id'] ),
			admin_url( 'nav-menus.php' )
		);
		wp_send_json_success( $result );
	}

	/** Stream a portable JSON export. @return void */
	public function export() {
		$menu_id  = absint( $this->get_string( 'menu_id' ) );
		$verified = $this->policy->verify_admin_post( 'kodlo_menu_toolkit_export_' . $menu_id );
		if ( is_wp_error( $verified ) ) {
			wp_die( esc_html( $verified->get_error_message() ), '', array( 'response' => 403 ) );
		}

		$valid_menu = $this->policy->validate_menu( $menu_id );
		if ( is_wp_error( $valid_menu ) ) {
			wp_die( esc_html( $valid_menu->get_error_message() ), '', array( 'response' => 400 ) );
		}

		$result = $this->exporter->export( $menu_id );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $result['filename'] ) . '"' );
		echo $result['json']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download bytes.
		exit;
	}

	/**
	 * @param string $field JSON POST field.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private function decode_json_post_field( $field ) {
		$json = $this->post_string( $field );
		if ( ! is_string( $json ) || strlen( $json ) > $this->schema->maximum_file_size() ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_json_request',
				__( 'The request data is missing or too large.', 'kodlo-menu-toolkit' )
			);
		}

		$trimmed_json = ltrim( $json );
		if ( '' === $trimmed_json || '[' !== $trimmed_json[0] ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_json_request',
				__( 'The request data is not valid JSON.', 'kodlo-menu-toolkit' )
			);
		}

		$decoded = json_decode( $json, true );
		$is_list = is_array( $decoded ) && ( array() === $decoded || array_keys( $decoded ) === range( 0, count( $decoded ) - 1 ) );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) || ! $is_list ) {
			return new WP_Error(
				'kodlo_menu_toolkit_invalid_json_request',
				__( 'The request data is not valid JSON.', 'kodlo-menu-toolkit' )
			);
		}

		return $decoded;
	}

	/** @return string|WP_Error */
	private function read_uploaded_json() {
		if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_upload_missing',
				__( 'Choose a JSON file to import.', 'kodlo-menu-toolkit' )
			);
		}

		$file = $_FILES['file'];
		foreach ( array( 'error', 'name', 'tmp_name', 'size', 'type' ) as $upload_field ) {
			if ( isset( $file[ $upload_field ] ) && ! is_scalar( $file[ $upload_field ] ) ) {
				return new WP_Error(
					'kodlo_menu_toolkit_upload_invalid',
					__( 'The upload must be a non-empty JSON file within the allowed size.', 'kodlo-menu-toolkit' )
				);
			}
		}

		$error_code = isset( $file['error'] ) && is_numeric( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new WP_Error(
				'kodlo_menu_toolkit_upload_failed',
				sprintf(
					/* translators: %d: PHP upload error code. */
					__( 'The file upload failed with error code %d.', 'kodlo-menu-toolkit' ),
					$error_code
				)
			);
		}

		$raw_name = isset( $file['name'] ) && is_string( $file['name'] ) ? $file['name'] : '';
		$name     = sanitize_file_name( wp_unslash( $raw_name ) );
		$tmp_name = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$size     = isset( $file['size'] ) && is_numeric( $file['size'] ) ? (int) $file['size'] : 0;

		if ( ! preg_match( '/\.json$/i', $name ) || ! is_uploaded_file( $tmp_name ) || $size < 1 || $size > $this->schema->maximum_file_size() ) {
			return new WP_Error(
				'kodlo_menu_toolkit_upload_invalid',
				__( 'The upload must be a non-empty JSON file within the allowed size.', 'kodlo-menu-toolkit' )
			);
		}

		$raw_mime      = isset( $file['type'] ) && is_string( $file['type'] ) ? $file['type'] : '';
		$declared_mime = strtolower( sanitize_mime_type( wp_unslash( $raw_mime ) ) );
		$allowed_mimes = array( '', 'application/json', 'text/json', 'text/plain', 'application/octet-stream' );
		if ( ! in_array( $declared_mime, $allowed_mimes, true ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_upload_mime_invalid',
				__( 'The uploaded file type is not allowed for JSON import.', 'kodlo-menu-toolkit' )
			);
		}

		if ( class_exists( 'finfo' ) ) {
			try {
				$file_info   = new \finfo( FILEINFO_MIME_TYPE );
				$actual_mime = strtolower( (string) @$file_info->file( $tmp_name ) );
			} catch ( \Throwable $throwable ) {
				$actual_mime = '';
			}
			if ( '' !== $actual_mime && ! in_array( $actual_mime, $allowed_mimes, true ) ) {
				return new WP_Error(
					'kodlo_menu_toolkit_upload_content_type_invalid',
					__( 'The uploaded file contents do not look like JSON text.', 'kodlo-menu-toolkit' )
				);
			}
		}

		$contents = @file_get_contents( $tmp_name );
		if ( false === $contents ) {
			return new WP_Error(
				'kodlo_menu_toolkit_upload_read_failed',
				__( 'The uploaded JSON file could not be read.', 'kodlo-menu-toolkit' )
			);
		}

		return $contents;
	}

	/** @param string $field Field name. @return string */
	private function post_string( $field ) {
		$value = $_POST[ $field ] ?? '';
		return is_string( $value ) ? wp_unslash( $value ) : '';
	}

	/** @param string $field Field name. @return string */
	private function get_string( $field ) {
		$value = $_GET[ $field ] ?? '';
		return is_string( $value ) ? wp_unslash( $value ) : '';
	}

	/** @param WP_Error $error Error. @param int $status HTTP status. @return void */
	private function send_error( WP_Error $error, $status = 400 ) {
		wp_send_json_error(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
			),
			$status
		);
	}

	/** @param array<string,mixed> $result Import result. @return string */
	private function import_result_summary( array $result ) {
		$counts = isset( $result['counts'] ) && is_array( $result['counts'] ) ? $result['counts'] : array();
		return sprintf(
			/* translators: 1: Resolved items, 2: Custom Link fallbacks, 3: Skipped items, 4: Failed items. */
			__( 'Result: %1$d resolved, %2$d Custom Link fallbacks, %3$d skipped, %4$d failed.', 'kodlo-menu-toolkit' ),
			absint( $counts['resolved'] ?? 0 ),
			absint( $counts['fallback'] ?? 0 ),
			absint( $counts['skipped'] ?? 0 ),
			absint( $counts['failed'] ?? 0 )
		);
	}
}
