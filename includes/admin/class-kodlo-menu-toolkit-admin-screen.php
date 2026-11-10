<?php
/**
 * Native Appearance > Menus interface integration.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Security\RequestPolicy;
use Kodlo\MenuToolkit\Url\Resolver;

final class AdminScreen {
	/** @var Resolver */
	private $resolver;

	public function __construct( Resolver $resolver ) {
		$this->resolver = $resolver;
	}

	/** Register screen hooks. @return void */
	public function register_hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_nav_menu_item_custom_fields', array( $this, 'render_item_actions' ), 90, 5 );
		add_filter( 'manage_nav-menus_columns', array( $this, 'add_screen_option' ), 20 );
		add_filter(
			'plugin_action_links_' . plugin_basename( KODLO_MENU_TOOLKIT_DIR . 'kodlo-menu-toolkit.php' ),
			array( $this, 'add_plugin_action_link' )
		);
		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_details_link' ), 10, 2 );
	}

	/**
	 * Add the details link when WordPress has not already supplied one.
	 *
	 * @param string[] $plugin_meta Existing plugin row metadata.
	 * @param string   $plugin_file Plugin basename for the current row.
	 * @return string[]
	 */
	public function add_plugin_details_link( $plugin_meta, $plugin_file ) {
		$toolkit_file = plugin_basename( KODLO_MENU_TOOLKIT_DIR . 'kodlo-menu-toolkit.php' );
		if ( $toolkit_file !== $plugin_file ) {
			return $plugin_meta;
		}

		foreach ( $plugin_meta as $meta ) {
			if ( false !== strpos( $meta, 'plugin-information' ) || false !== strpos( $meta, 'open-plugin-details-modal' ) ) {
				return $plugin_meta;
			}
		}

		add_thickbox();
		$details_url   = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=kodlo-menu-toolkit&TB_iframe=true&width=600&height=550' );
		$plugin_meta[] = sprintf(
			'<a href="%1$s" class="thickbox open-plugin-details-modal" aria-label="%2$s">%3$s</a>',
			esc_url( $details_url ),
			esc_attr__( 'More information about Kodlo Menu Toolkit', 'kodlo-menu-toolkit' ),
			esc_html__( 'View details', 'kodlo-menu-toolkit' )
		);

		return $plugin_meta;
	}

	/**
	 * Add a direct Menus link immediately after the Deactivate action.
	 *
	 * @param string[] $links Existing plugin action links.
	 * @return string[]
	 */
	public function add_plugin_action_link( $links ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return $links;
		}

		$menu_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'nav-menus.php' ) ),
			esc_html__( 'Menus', 'kodlo-menu-toolkit' )
		);
		$ordered_links = array();
		$link_added    = false;

		foreach ( $links as $key => $link ) {
			$ordered_links[ $key ] = $link;
			if ( 'deactivate' === $key ) {
				$ordered_links['kodlo-menu-toolkit-menus'] = $menu_link;
				$link_added = true;
			}
		}

		if ( ! $link_added ) {
			$ordered_links['kodlo-menu-toolkit-menus'] = $menu_link;
		}

		return $ordered_links;
	}

	/**
	 * Add toolkit item controls to the native advanced properties list.
	 *
	 * @param string[] $columns Screen option labels keyed by field name.
	 * @return string[]
	 */
	public function add_screen_option( $columns ) {
		$columns['kodlo-menu-toolkit-actions'] = __( 'Insert here, Duplicate, and Resolve/Detach', 'kodlo-menu-toolkit' );

		return $columns;
	}

	/**
	 * Enqueue isolated editor assets.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'nav-menus.php' !== $hook_suffix ) {
			return;
		}

		if ( $this->is_locations_action() ) {
			return;
		}

		wp_enqueue_style( 'wp-jquery-ui-dialog' );
		wp_enqueue_style(
			'kodlo-menu-toolkit-admin',
			KODLO_MENU_TOOLKIT_URL . 'assets/css/kodlo-menu-toolkit-admin.css',
			array( 'dashicons', 'wp-jquery-ui-dialog' ),
			KODLO_MENU_TOOLKIT_VERSION
		);
		wp_enqueue_script(
			'kodlo-menu-toolkit-admin',
			KODLO_MENU_TOOLKIT_URL . 'assets/js/kodlo-menu-toolkit-admin.js',
			array( 'jquery', 'nav-menu', 'jquery-ui-dialog', 'wp-a11y', 'wp-i18n' ),
			KODLO_MENU_TOOLKIT_VERSION,
			true
		);
		wp_set_script_translations(
			'kodlo-menu-toolkit-admin',
			'kodlo-menu-toolkit',
			KODLO_MENU_TOOLKIT_DIR . 'languages'
		);

		$menu_id      = $this->current_menu_id();
		$tool_context = $this->menu_tools_context( $menu_id );

		wp_localize_script(
			'kodlo-menu-toolkit-admin',
			'kodloMenuToolkit',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( RequestPolicy::EDITOR_NONCE_ACTION ),
				'menuId'    => $menu_id,
				'hasMenu'   => $tool_context['has_menu'],
				'exportUrl' => $tool_context['export_url'],
			)
		);
	}

	/**
	 * Append actions without replacing Core or third-party item fields.
	 *
	 * @param int    $item_id Menu item ID.
	 * @param object $item    Prepared menu item object.
	 * @param int    $depth   Item depth.
	 * @param object $args    Walker arguments.
	 * @param string $id      Optional walker ID prefix.
	 * @return void
	 */
	public function render_item_actions( $item_id, $item, $depth, $args, $id = '' ) {
		unset( $depth, $args, $id );
		$item_type = isset( $item->type ) ? sanitize_key( $item->type ) : '';
		$item_url  = isset( $item->url ) ? (string) $item->url : '';
		$can_resolve = false;

		if ( 'custom' === $item_type && '' !== $item_url ) {
			$classification = $this->resolver->classify( $item_url );
			$can_resolve    = 'internal' === $classification['status'];
		}
		$can_detach = in_array( $item_type, array( 'post_type', 'taxonomy', 'post_type_archive' ), true );
		?>
		<div hidden class="field-kodlo-menu-toolkit-actions kodlo-menu-toolkit-item-actions hide-if-no-js" data-item-id="<?php echo esc_attr( $item_id ); ?>" data-item-type="<?php echo esc_attr( $item_type ); ?>" data-item-object="<?php echo esc_attr( isset( $item->object ) ? sanitize_key( $item->object ) : '' ); ?>" data-item-object-id="<?php echo esc_attr( isset( $item->object_id ) ? absint( $item->object_id ) : 0 ); ?>" role="group" aria-label="<?php esc_attr_e( 'Menu actions', 'kodlo-menu-toolkit' ); ?>">
			<button type="button" class="button-link kodlo-menu-toolkit-insert-here" data-item-id="<?php echo esc_attr( $item_id ); ?>" aria-label="<?php esc_attr_e( 'Move the insertion point after this item.', 'kodlo-menu-toolkit' ); ?>" title="<?php esc_attr_e( 'Move the insertion point after this item.', 'kodlo-menu-toolkit' ); ?>">
				<span class="dashicons dashicons-move kodlo-menu-toolkit-mobile-icon" aria-hidden="true"></span>
				<span class="kodlo-menu-toolkit-action-label"><?php esc_html_e( 'Insert here', 'kodlo-menu-toolkit' ); ?></span>
			</button>
			<span class="meta-sep hide-if-no-js" aria-hidden="true"> | </span>
			<button type="button" class="button-link kodlo-menu-toolkit-duplicate-item" data-item-id="<?php echo esc_attr( $item_id ); ?>" aria-label="<?php esc_attr_e( 'Duplicate this item.', 'kodlo-menu-toolkit' ); ?>" title="<?php esc_attr_e( 'Duplicate this item.', 'kodlo-menu-toolkit' ); ?>">
				<span class="dashicons dashicons-admin-page kodlo-menu-toolkit-mobile-icon" aria-hidden="true"></span>
				<span class="kodlo-menu-toolkit-action-label"><?php esc_html_e( 'Duplicate', 'kodlo-menu-toolkit' ); ?></span>
			</button>
			<?php if ( $can_resolve ) : ?>
				<span class="meta-sep hide-if-no-js" aria-hidden="true"> | </span>
				<button type="button" class="button-link kodlo-menu-toolkit-convert" data-operation="resolve" data-scope="single" data-item-id="<?php echo esc_attr( $item_id ); ?>" aria-label="<?php esc_attr_e( 'Convert this Custom Link to a WordPress object.', 'kodlo-menu-toolkit' ); ?>" title="<?php esc_attr_e( 'Convert this Custom Link to a WordPress object.', 'kodlo-menu-toolkit' ); ?>">
					<span class="dashicons dashicons-admin-links kodlo-menu-toolkit-mobile-icon" aria-hidden="true"></span>
					<span class="kodlo-menu-toolkit-action-label"><?php esc_html_e( 'Resolve', 'kodlo-menu-toolkit' ); ?></span>
				</button>
			<?php endif; ?>
			<?php if ( $can_detach ) : ?>
				<span class="meta-sep hide-if-no-js" aria-hidden="true"> | </span>
				<button type="button" class="button-link kodlo-menu-toolkit-convert" data-operation="detach" data-scope="single" data-item-id="<?php echo esc_attr( $item_id ); ?>" aria-label="<?php esc_attr_e( 'Convert this WordPress object to a Custom Link.', 'kodlo-menu-toolkit' ); ?>" title="<?php esc_attr_e( 'Convert this WordPress object to a Custom Link.', 'kodlo-menu-toolkit' ); ?>">
					<span class="dashicons dashicons-editor-unlink kodlo-menu-toolkit-mobile-icon" aria-hidden="true"></span>
					<span class="kodlo-menu-toolkit-action-label"><?php esc_html_e( 'Detach', 'kodlo-menu-toolkit' ); ?></span>
				</button>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Build nonce-protected header action context.
	 *
	 * @param int $menu_id Current menu ID.
	 * @return array{has_menu:bool,export_url:string}
	 */
	private function menu_tools_context( $menu_id ) {
		$has_menu = $menu_id > 0 && is_nav_menu( $menu_id );
		$context  = array(
			'has_menu'  => $has_menu,
			'export_url' => '',
		);

		if ( ! $has_menu ) {
			return $context;
		}

		$context['export_url'] = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'kodlo_menu_toolkit_export',
					'menu_id' => $menu_id,
				),
				admin_url( 'admin-post.php' )
			),
			'kodlo_menu_toolkit_export_' . $menu_id,
			'_kodlo_menu_toolkit_nonce'
		);

		return $context;
	}

	/** @return int */
	private function current_menu_id() {
		if ( isset( $_REQUEST['menu'] ) && is_string( $_REQUEST['menu'] ) ) {
			$requested_menu_id = absint( wp_unslash( $_REQUEST['menu'] ) );
			return $requested_menu_id > 0 && is_nav_menu( $requested_menu_id ) ? $requested_menu_id : 0;
		}

		$recent = absint( get_user_option( 'nav_menu_recently_edited' ) );
		if ( $recent && is_nav_menu( $recent ) ) {
			return $recent;
		}

		$menus = wp_get_nav_menus( array( 'number' => 1 ) );
		return ! empty( $menus ) ? (int) $menus[0]->term_id : 0;
	}

	/** @return bool */
	private function is_locations_action() {
		$raw_action    = $_GET['action'] ?? 'edit';
		$screen_action = is_string( $raw_action ) ? sanitize_key( wp_unslash( $raw_action ) ) : '';
		return 'locations' === $screen_action;
	}
}
