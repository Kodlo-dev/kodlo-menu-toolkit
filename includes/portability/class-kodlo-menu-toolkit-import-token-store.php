<?php
/**
 * Short-lived, user-bound import preview tokens.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Portability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class ImportTokenStore {
	private const TRANSIENT_PREFIX = 'kodlo_menu_toolkit_import_';

	/**
	 * Store a validated import payload and return an opaque token.
	 *
	 * @param array<string,mixed> $payload Validated server-side payload.
	 * @param int                 $user_id Authorized user ID.
	 * @return string|WP_Error
	 */
	public function issue( array $payload, $user_id ) {
		$token      = wp_generate_password( 48, false, false );
		$token_hash = hash( 'sha256', $token );
		$ttl        = max(
			MINUTE_IN_SECONDS,
			(int) apply_filters( 'kodlo_menu_toolkit_import_preview_ttl', 15 * MINUTE_IN_SECONDS )
		);

		$payload['_token_hash'] = $token_hash;
		$payload['_user_id']    = absint( $user_id );
		$payload['_expires_at'] = time() + $ttl;

		if ( ! set_transient( $this->transient_key( $token ), $payload, $ttl ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_import_token_failed',
				__( 'The validated import preview could not be stored.', 'kodlo-menu-toolkit' )
			);
		}

		return $token;
	}

	/**
	 * Read without consuming, for confirmation checks.
	 *
	 * @param string $token   Opaque token.
	 * @param int    $user_id Current user ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function read( $token, $user_id ) {
		$payload = get_transient( $this->transient_key( $token ) );
		if (
			! is_array( $payload )
			|| ! isset( $payload['_token_hash'] )
			|| ! is_string( $payload['_token_hash'] )
			|| ! hash_equals( $payload['_token_hash'], hash( 'sha256', $token ) )
		) {
			return new WP_Error(
				'kodlo_menu_toolkit_import_token_missing',
				__( 'The import preview is missing or expired. Preview the file again.', 'kodlo-menu-toolkit' )
			);
		}

		if ( (int) $payload['_user_id'] !== (int) $user_id ) {
			return new WP_Error(
				'kodlo_menu_toolkit_import_token_forbidden',
				__( 'This import preview belongs to another user.', 'kodlo-menu-toolkit' )
			);
		}

		if ( (int) $payload['_expires_at'] < time() ) {
			$this->discard( $token );
			return new WP_Error(
				'kodlo_menu_toolkit_import_token_expired',
				__( 'The import preview has expired. Preview the file again.', 'kodlo-menu-toolkit' )
			);
		}

		return $payload;
	}

	/**
	 * Atomically consume from the plugin's perspective before mutation.
	 *
	 * @param string $token   Opaque token.
	 * @param int    $user_id Current user ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function consume( $token, $user_id ) {
		$lock_key = 'kodlo_menu_toolkit_import_lock_' . substr( hash( 'sha256', (string) $token ), 0, 40 );
		if ( ! add_option( $lock_key, time(), '', 'no' ) ) {
			return new WP_Error(
				'kodlo_menu_toolkit_import_token_in_use',
				__( 'This import preview is already being applied.', 'kodlo-menu-toolkit' )
			);
		}

		$payload = $this->read( $token, $user_id );
		if ( is_wp_error( $payload ) ) {
			delete_option( $lock_key );
			return $payload;
		}

		delete_transient( $this->transient_key( $token ) );
		delete_option( $lock_key );
		return $payload;
	}

	/** @param string $token Token. @return void */
	public function discard( $token ) {
		delete_transient( $this->transient_key( $token ) );
	}

	/** @param string $token Token. @return string */
	private function transient_key( $token ) {
		return self::TRANSIENT_PREFIX . substr( hash( 'sha256', (string) $token ), 0, 40 );
	}
}
