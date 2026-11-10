<?php
/**
 * Mandatory-preview JSON import orchestration.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Portability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Integration\WpmlAdapter;
use Kodlo\MenuToolkit\Menu\MenuReplacer;
use Kodlo\MenuToolkit\Menu\MenuWriter;
use WP_Error;

final class Importer {
	/** @var Validator */
	private $validator;

	/** @var MenuWriter */
	private $writer;

	/** @var ImportTokenStore */
	private $tokens;

	/** @var MenuReplacer */
	private $replacer;

	/** @var WpmlAdapter */
	private $wpml;

	public function __construct(
		Validator $validator,
		MenuWriter $writer,
		ImportTokenStore $tokens,
		MenuReplacer $replacer,
		WpmlAdapter $wpml
	) {
		$this->validator = $validator;
		$this->writer    = $writer;
		$this->tokens    = $tokens;
		$this->replacer  = $replacer;
		$this->wpml      = $wpml;
	}

	/**
	 * Validate, resolve and bind a JSON upload to a short-lived apply token.
	 *
	 * @param string $json           Uploaded JSON bytes.
	 * @param string $mode           `new` or `overwrite`.
	 * @param int    $target_menu_id Current menu for overwrite.
	 * @param int    $user_id        Authorized user.
	 * @return array<string,mixed>
	 */
	public function preview( $json, $mode, $target_menu_id, $user_id ) {
		$requested_mode = is_string( $mode ) ? sanitize_key( $mode ) : '';
		$mode           = in_array( $requested_mode, array( 'new', 'overwrite' ), true ) ? $requested_mode : '';
		$validation = $this->validator->validate_json( $json );
		$response   = $validation->to_array();
		$errors     = $validation->errors();
		$warnings   = $validation->warnings();
		if ( '' === $mode ) {
			$errors[] = __( 'Choose a valid import mode.', 'kodlo-menu-toolkit' );
			$mode     = 'new';
		}

		$target_menu        = null;
		$target_fingerprint = '';
		if ( 'overwrite' === $mode ) {
			$target_menu = wp_get_nav_menu_object( $target_menu_id );
			if ( ! $target_menu || is_wp_error( $target_menu ) ) {
				$errors[] = __( 'Select a valid target menu for overwrite.', 'kodlo-menu-toolkit' );
			} else {
				$target_fingerprint = $this->replacer->fingerprint_menu( $target_menu_id );
				if ( is_wp_error( $target_fingerprint ) ) {
					$errors[]           = $target_fingerprint->get_error_message();
					$target_fingerprint = '';
				}
			}
		}

		if ( ! empty( $errors ) ) {
			$response['valid']     = false;
			$response['can_apply'] = false;
			$response['errors']    = array_values( array_unique( $errors ) );
			$response['warnings']  = $warnings;
			$response['mode']      = $mode;
			return array(
				'preview' => $response,
				'token'   => '',
			);
		}

		$data     = $validation->data();
		$language = '' !== $data['menu']['language'] ? $data['menu']['language'] : $data['source']['language'];
		$language_preview = $this->wpml->preview_language( $language );
		$language_mismatch = false;
		$current_language  = array( 'code' => '', 'source' => 'none' );

		if ( 'overwrite' === $mode && $target_menu ) {
			$current_language  = $this->wpml->language_for_menu( $target_menu_id );
			$language_mismatch = '' !== $language
				&& '' !== $current_language['code']
				&& strtolower( $language ) !== strtolower( $current_language['code'] );
			if ( $language_mismatch ) {
				$warnings[] = __( 'The JSON language differs from the target menu language. The target language will be preserved.', 'kodlo-menu-toolkit' );
			}
		}

		if ( 'new' === $mode && $language_preview['fallback'] ) {
			$warnings[] = sprintf(
				/* translators: %s: Fallback language code. */
				__( 'The requested language is unavailable; %s will be used.', 'kodlo-menu-toolkit' ),
				$language_preview['code']
			);
		}

		$effective_language = 'overwrite' === $mode ? $current_language['code'] : $language_preview['code'];
		$prepared           = $this->writer->prepare( $data['items'] );
		$prepared           = $this->wpml->convert_cross_language_objects_to_custom_links( $prepared, $effective_language );

		$current_item_count = 0;
		if ( $target_menu ) {
			$current_items      = wp_get_nav_menu_items( $target_menu_id, array( 'post_status' => 'any' ) );
			$current_item_count = is_array( $current_items ) ? count( $current_items ) : 0;
		}

		$summary = array_merge(
			$validation->summary(),
			array(
				'mode'                  => $mode,
				'source_menu_name'      => $data['menu']['name'],
				'source_menu_description' => $data['menu']['description'],
				'source_site'           => $data['source']['home_url'],
				'source_language'       => $language,
				'effective_language'    => $effective_language,
				'language_mismatch'     => $language_mismatch,
				'target_menu_id'        => 'overwrite' === $mode ? (int) $target_menu_id : 0,
				'target_menu_name'      => $target_menu ? $target_menu->name : $this->unique_import_name( $data['menu']['name'] ),
				'current_item_count'    => $current_item_count,
				'resolution'            => $prepared['counts'],
			)
		);

		$preview = array(
			'valid'     => true,
			'can_apply' => true,
			'errors'    => array(),
			'warnings'  => array_values( array_unique( $warnings ) ),
			'summary'   => $summary,
			'mode'      => $mode,
		);

		$token = $this->tokens->issue(
			array(
				'mode'              => $mode,
				'target_menu_id'    => 'overwrite' === $mode ? (int) $target_menu_id : 0,
				'target_fingerprint' => $target_fingerprint,
				'data'              => $data,
				'prepared'          => $prepared,
				'preview'           => $preview,
				'file_hash'         => hash( 'sha256', $json ),
				'language_mismatch' => $language_mismatch,
				'language_preview'  => $language_preview,
			),
			$user_id
		);

		if ( is_wp_error( $token ) ) {
			$preview['valid']     = false;
			$preview['can_apply'] = false;
			$preview['errors'][]  = $token->get_error_message();
			return array( 'preview' => $preview, 'token' => '' );
		}

		return array(
			'preview' => $preview,
			'token'   => $token,
		);
	}

	/**
	 * Apply one previously validated preview exactly once.
	 *
	 * @param string $token                     Preview token.
	 * @param bool   $confirm_language_mismatch Explicit overwrite confirmation.
	 * @param int    $user_id                   Authorized user ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function apply( $token, $confirm_language_mismatch, $user_id ) {
		$preview_payload = $this->tokens->read( $token, $user_id );
		if ( is_wp_error( $preview_payload ) ) {
			return $preview_payload;
		}

		if ( ! empty( $preview_payload['language_mismatch'] ) && ! $confirm_language_mismatch ) {
			return new WP_Error(
				'kodlo_menu_toolkit_language_confirmation_required',
				__( 'Confirm the language mismatch before overwriting this menu.', 'kodlo-menu-toolkit' )
			);
		}

		$payload = $this->tokens->consume( $token, $user_id );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		if ( 'overwrite' === $payload['mode'] ) {
			$result = $this->replacer->replace(
				(int) $payload['target_menu_id'],
				$payload['prepared'],
				(string) ( $payload['target_fingerprint'] ?? '' )
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			unset( $result['item_ids'] );

			$extensions_restored = $this->restore_known_extensions( $payload['data']['extensions'], $result['menu_id'], $result, 'overwrite' );
			if ( is_wp_error( $extensions_restored ) ) {
				return $extensions_restored;
			}

			$after_import = $this->run_after_import_action( $result['menu_id'], 'overwrite', $result, $payload['data'] );
			if ( is_wp_error( $after_import ) ) {
				return $after_import;
			}
			return $result;
		}

		$data         = $payload['data'];
		$menu_name    = $this->unique_import_name( $data['menu']['name'] );
		$new_menu_id  = wp_create_nav_menu( $menu_name );
		if ( is_wp_error( $new_menu_id ) ) {
			return $new_menu_id;
		}
		$new_menu_id = (int) $new_menu_id;

		try {
			$language = $this->wpml->assign_new_menu_language(
				$new_menu_id,
				$data['menu']['language'] ?: $data['source']['language']
			);
		} catch ( \Throwable $throwable ) {
			$language = new WP_Error(
				'kodlo_menu_toolkit_wpml_assignment_failed',
				__( 'The menu language could not be assigned.', 'kodlo-menu-toolkit' )
			);
		}
		if ( is_wp_error( $language ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $language );
		}

		$menu_updated = wp_update_nav_menu_object(
			$new_menu_id,
			array(
				'menu-name'   => $menu_name,
				'description' => $data['menu']['description'],
			)
		);
		if ( is_wp_error( $menu_updated ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $menu_updated );
		}

		$write = $this->writer->write( $new_menu_id, $payload['prepared'], 'publish' );
		if ( is_wp_error( $write ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $write );
		}

		$result = array(
			'mode'             => 'new',
			'menu_id'          => $new_menu_id,
			'name'             => $menu_name,
			'item_count'       => count( $write['ids'] ),
			'counts'           => $write['counts'],
			'language'         => $language,
			'locations_copied' => false,
		);

		$extensions_restored = $this->restore_known_extensions( $data['extensions'], $new_menu_id, $result, 'new' );
		if ( is_wp_error( $extensions_restored ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $extensions_restored );
		}

		$after_import = $this->run_after_import_action( $new_menu_id, 'new', $result, $data );
		if ( is_wp_error( $after_import ) ) {
			return $this->cleanup_partial_menu( $new_menu_id, $after_import );
		}

		return $result;
	}

	/**
	 * Generate a predictable unique import name.
	 *
	 * @param string $source_name Source name.
	 * @return string
	 */
	public function unique_import_name( $source_name ) {
		$source_name = sanitize_text_field( $source_name );
		if ( ! term_exists( $source_name, 'nav_menu' ) ) {
			return $source_name;
		}

		$candidate = sprintf(
			/* translators: %s: Imported menu name. */
			_x( '%s — Import', 'imported menu name', 'kodlo-menu-toolkit' ),
			$source_name
		);
		$number = 2;
		while ( term_exists( $candidate, 'nav_menu' ) ) {
			$candidate = sprintf(
				/* translators: 1: Imported menu name, 2: Import number. */
				_x( '%1$s — Import %2$d', 'imported menu name', 'kodlo-menu-toolkit' ),
				$source_name,
				$number
			);
			++$number;
		}

		return $candidate;
	}


	/**
	 * Remove a failed new-menu import and surface an explicit cleanup error if
	 * WordPress cannot complete the cleanup.
	 *
	 * @param int      $menu_id Failed menu ID.
	 * @param WP_Error $failure Original operation failure.
	 * @return WP_Error
	 */
	private function cleanup_partial_menu( $menu_id, WP_Error $failure ) {
		$deleted = wp_delete_nav_menu( $menu_id );
		if ( $deleted && ! is_wp_error( $deleted ) ) {
			return $failure;
		}

		return new WP_Error(
			'kodlo_menu_toolkit_partial_menu_cleanup_failed',
			__( 'A partially created menu could not be removed. Manual cleanup may be required.', 'kodlo-menu-toolkit' ),
			array(
				'menu_id'       => absint( $menu_id ),
				'failure_code'  => $failure->get_error_code(),
				'cleanup_error' => is_wp_error( $deleted ) ? $deleted->get_error_message() : '',
			)
		);
	}

	/**
	 * Run import hooks only for registered namespaces; unknown data is ignored.
	 *
	 * @param array<string,mixed> $extensions Extension data.
	 * @param int                 $menu_id    Target menu.
	 * @param array<string,mixed> $result     Import result.
	 * @param string              $mode       Import mode.
	 * @return true|WP_Error
	 */
	private function restore_known_extensions( array $extensions, $menu_id, array $result, $mode ) {
		$known = array_values( array_filter( (array) apply_filters( 'kodlo_menu_toolkit_known_json_extensions', array() ), 'is_string' ) );
		foreach ( $extensions as $namespace => $payload ) {
			if ( ! in_array( $namespace, $known, true ) ) {
				return new WP_Error(
					'kodlo_menu_toolkit_import_extension_unavailable',
					__( 'An import extension is no longer available. Preview the file again.', 'kodlo-menu-toolkit' )
				);
			}

			try {
				do_action(
					'kodlo_menu_toolkit_import_json_extension',
					$namespace,
					$payload,
					$menu_id,
					$result,
					$mode
				);
			} catch ( \Throwable $throwable ) {
				return new WP_Error(
					'kodlo_menu_toolkit_import_extension_failed',
					'overwrite' === $mode
						? __( 'An import extension failed after the menu was replaced. Restore the downloaded backup if needed.', 'kodlo-menu-toolkit' )
						: __( 'An import extension failed, so imported changes were rolled back.', 'kodlo-menu-toolkit' )
				);
			}
		}

		return true;
	}

	/**
	 * Run the public completion hook without leaving a partial core import.
	 *
	 * @param int                 $menu_id Menu ID.
	 * @param string              $mode    Import mode.
	 * @param array<string,mixed> $result  Import result.
	 * @param array<string,mixed> $data    Validated document.
	 * @return true|WP_Error
	 */
	private function run_after_import_action( $menu_id, $mode, array $result, array $data ) {
		try {
			do_action( 'kodlo_menu_toolkit_after_import', $menu_id, $mode, $result, $data );
		} catch ( \Throwable $throwable ) {
			return new WP_Error(
				'kodlo_menu_toolkit_after_import_failed',
				'overwrite' === $mode
					? __( 'An import integration failed after the menu was replaced. Restore the downloaded backup if needed.', 'kodlo-menu-toolkit' )
					: __( 'An import integration failed, so imported changes were rolled back.', 'kodlo-menu-toolkit' )
			);
		}

		return true;
	}
}
