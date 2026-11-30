<?php
/**
 * Admin Page Class
 *
 * Single-page dashboard layout (no tabs) with a separate Settings submenu.
 *
 * @package Oblique_AI_Scout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Oblique_Admin_Page
 */
class Oblique_Admin_Page {

	/**
	 * Oblique mark as a single-colour SVG (bars are cut-outs), so WordPress can
	 * recolour it to match the admin colour scheme.
	 *
	 * @var string
	 */
	const MENU_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-3 -2 38 38"><path fill="black" fill-rule="evenodd" d="M7.69 1.00L19.58 -0.67A10 10 0 0 1 30.87 7.84L32.82 21.71A10 10 0 0 1 24.31 33.00L12.42 34.67A10 10 0 0 1 1.13 26.16L-0.82 12.29A10 10 0 0 1 7.69 1.00ZM13.45 7.67L13.45 7.67A3.5 3.5 0 0 1 15.85 12.00L11.99 25.46A3.5 3.5 0 0 1 7.66 27.86L7.66 27.86A3.5 3.5 0 0 1 5.26 23.53L9.12 10.07A3.5 3.5 0 0 1 13.45 7.67ZM23.86 12.97L23.86 12.97A3.5 3.5 0 0 1 26.26 17.30L24.33 24.03A3.5 3.5 0 0 1 20.00 26.43L20.00 26.43A3.5 3.5 0 0 1 17.60 22.10L19.53 15.37A3.5 3.5 0 0 1 23.86 12.97Z"/></svg>';

	/**
	 * Initialize admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Register admin menu and submenu pages.
	 *
	 * @return void
	 */
	public static function register_menus() {
		// Main dashboard page.
		add_menu_page(
			__( 'AI Scout', 'oblique-ai-scout' ),
			__( 'AI Scout', 'oblique-ai-scout' ),
			'manage_options',
			'oblique-ai-scout',
			array( __CLASS__, 'render_dashboard' ),
			'data:image/svg+xml;base64,' . base64_encode( self::MENU_ICON_SVG ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI for the menu icon, as documented for add_menu_page().
			80
		);

		// Submenu: Dashboard (same as parent).
		add_submenu_page(
			'oblique-ai-scout',
			__( 'Dashboard', 'oblique-ai-scout' ),
			__( 'Dashboard', 'oblique-ai-scout' ),
			'manage_options',
			'oblique-ai-scout',
			array( __CLASS__, 'render_dashboard' )
		);

		// Submenu: Settings.
		add_submenu_page(
			'oblique-ai-scout',
			__( 'Settings', 'oblique-ai-scout' ),
			__( 'Settings', 'oblique-ai-scout' ),
			'manage_options',
			'oblique-ai-scout-settings',
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Enqueue admin CSS and JS only on our pages.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		$our_pages = array(
			'toplevel_page_oblique-ai-scout',
			'ai-scout_page_oblique-ai-scout-settings',
		);

		if ( ! in_array( $hook, $our_pages, true ) ) {
			return;
		}

		wp_enqueue_style(
			'oblique-ai-scout-admin',
			OBLIQUE_AI_SCOUT_PLUGIN_URL . 'assets/admin.css',
			array(),
			OBLIQUE_AI_SCOUT_VERSION
		);

		wp_enqueue_script(
			'oblique-ai-scout-admin',
			OBLIQUE_AI_SCOUT_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery' ),
			OBLIQUE_AI_SCOUT_VERSION,
			true
		);

		wp_localize_script(
			'oblique-ai-scout-admin',
			'obliqueScout',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'oblique_ai_scout_nonce' ),
				'i18n'    => array(
					'copied'        => __( 'Copied to clipboard!', 'oblique-ai-scout' ),
					'copyFail'      => __( 'Please manually select and copy the patterns above.', 'oblique-ai-scout' ),
					'confirmDelete' => __( 'Delete selected entries?', 'oblique-ai-scout' ),
					'confirmPurge'  => __( 'Permanently delete ALL log data? This cannot be undone.', 'oblique-ai-scout' ),
				),
			)
		);
	}

	/**
	 * Render the main dashboard (single-page layout).
	 *
	 * @return void
	 */
	public static function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'oblique-ai-scout' ) );
		}

		include OBLIQUE_AI_SCOUT_PLUGIN_DIR . 'includes/views/dashboard.php';
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'oblique-ai-scout' ) );
		}

		include OBLIQUE_AI_SCOUT_PLUGIN_DIR . 'includes/views/settings.php';
	}
}
