<?php
/**
 * User-scoped native admin notices across redirects.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NoticeStore {
	private const FALLBACK_USER_META = '_kodlo_menu_toolkit_notices';

	/** Register display hook. @return void */
	public function register_hooks() {
		add_action( 'admin_notices', array( $this, 'display' ) );
	}

	/**
	 * Queue a plain-text notice for the current user.
	 *
	 * @param string $type         success, error, warning, or info.
	 * @param string $message      Plain-text message.
	 * @return bool
	 */
	public function add( $type, $message ) {
		$type = in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info';
		$key  = $this->transient_key( get_current_user_id() );
		$list = get_transient( $key );
		if ( ! is_array( $list ) ) {
			$list = get_user_meta( get_current_user_id(), self::FALLBACK_USER_META, true );
			if ( ! is_array( $list ) ) {
				$list = array();
			}
		}

		$list[] = array(
			'type'         => $type,
			'message'      => sanitize_text_field( $message ),
		);

		if ( set_transient( $key, $list, 5 * MINUTE_IN_SECONDS ) ) {
			delete_user_meta( get_current_user_id(), self::FALLBACK_USER_META );
			return true;
		}

		return false !== update_user_meta( get_current_user_id(), self::FALLBACK_USER_META, $list );
	}

	/** Display and consume notices on the classic Menus screen. @return void */
	public function display() {
		$screen = get_current_screen();
		if ( ! $screen || 'nav-menus' !== $screen->id ) {
			return;
		}

		$key     = $this->transient_key( get_current_user_id() );
		$notices          = get_transient( $key );
		$fallback_notices = get_user_meta( get_current_user_id(), self::FALLBACK_USER_META, true );
		delete_transient( $key );
		if ( ! is_array( $notices ) ) {
			$notices = array();
		}
		if ( is_array( $fallback_notices ) ) {
			$notices = array_merge( $fallback_notices, $notices );
		}
		delete_user_meta( get_current_user_id(), self::FALLBACK_USER_META );

		if ( empty( $notices ) ) {
			return;
		}

		foreach ( $notices as $notice ) {
			$type = in_array( $notice['type'] ?? '', array( 'success', 'error', 'warning', 'info' ), true )
				? $notice['type']
				: 'info';
			?>
			<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible">
				<p>
					<?php echo esc_html( $notice['message'] ?? '' ); ?>
				</p>
			</div>
			<?php
		}
	}

	/** @param int $user_id User ID. @return string */
	private function transient_key( $user_id ) {
		return 'kodlo_menu_toolkit_notice_' . absint( $user_id );
	}
}
