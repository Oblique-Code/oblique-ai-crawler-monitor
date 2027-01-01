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
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_text' ) );
	}

	/**
	 * Suggest text for the site's privacy policy (Settings → Privacy → Policy Guide).
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public static function add_privacy_policy_text() {
		$settings = self::get_settings();
		$days     = self::get_retention_days();

		$text = '<p class="privacy-policy-tutorial">' . esc_html__( 'Oblique AI Crawler Monitor logs requests whose user agent matches a known AI bot. Other visitors are not logged. The suggested text follows your current settings, so review it when you change them.', 'oblique-ai-crawler-monitor' ) . '</p>';

		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'oblique-ai-crawler-monitor' ) . '</strong> ';
		$text .= 'none' === $settings['ip_mode']
			? esc_html__( 'When an AI bot or crawler requests a page, we log the date and time, the page address and the user agent. We do not store the IP address.', 'oblique-ai-crawler-monitor' )
			: esc_html__( 'When an AI bot or crawler requests a page, we log the date and time, the page address, the user agent and an anonymized IP address (the last part is removed).', 'oblique-ai-crawler-monitor' );
		$text .= ' ' . esc_html(
			sprintf(
				/* translators: %s = number of days. */
				_n( 'This log is stored on our own website, is not shared with anyone, and is deleted after %s day.', 'This log is stored on our own website, is not shared with anyone, and is deleted after %s days.', $days, 'oblique-ai-crawler-monitor' ),
				number_format_i18n( $days )
			)
		) . '</p>';

		wp_add_privacy_policy_content( __( 'Oblique AI Crawler Monitor', 'oblique-ai-crawler-monitor' ), $text );
	}

	/**
	 * Default values for the saved settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'retention_days' => OBLIQUE_AI_SCOUT_CLEANUP_DAYS,
			'ip_mode'        => 'anonymize',
			'post_types'     => array( 'post', 'page' ),
		);
	}

	/**
	 * Days visits are kept, as the daily cleanup applies it.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public static function get_retention_days() {
		$settings = self::get_settings();

		/**
		 * Filter how many days of visits are kept.
		 *
		 * @param int $days Days, from the settings.
		 */
		return max( 1, (int) apply_filters( 'oblique_ai_scout_days_to_keep', (int) $settings['retention_days'] ) );
	}

	/**
	 * Content types Content Insights can scan: public ones, except media files.
	 *
	 * Types kept out of navigation menus are left out too: page builders register
	 * their templates and popups as public that way, and they are not real pages.
	 *
	 * @since 1.1.0
	 *
	 * @return array Post type name => label.
	 */
	public static function get_scannable_post_types() {
		$types = wp_list_pluck(
			get_post_types(
				array(
					'public'            => true,
					'show_in_nav_menus' => true,
				),
				'objects'
			),
			'label'
		);
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array { @type int $retention_days, @type string $ip_mode, @type string[] $post_types }
	 */
	public static function get_settings() {
		$saved = get_option( 'oblique_ai_scout_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::default_settings() );
	}

	/**
	 * Register the plugin's single option with the Settings API.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'oblique_ai_scout',
			'oblique_ai_scout_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::default_settings(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize the settings array before it is saved.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::default_settings();

		if ( isset( $input['retention_days'] ) ) {
			$clean['retention_days'] = min( 365, max( 7, absint( $input['retention_days'] ) ) );
		}
		if ( isset( $input['ip_mode'] ) && in_array( $input['ip_mode'], array( 'anonymize', 'none' ), true ) ) {
			$clean['ip_mode'] = $input['ip_mode'];
		}
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$types = array_values( array_intersect( array_keys( self::get_scannable_post_types() ), $input['post_types'] ) );
			if ( ! empty( $types ) ) {
				$clean['post_types'] = $types;
			}
		}

		return $clean;
	}

	/**
	 * Add a body class on the plugin's own screens (for the page background).
	 *
	 * @param string $classes Space-separated admin body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->id, self::screen_ids(), true ) ) {
			$classes .= ' oais-screen';
		}
		return $classes;
	}

	/**
	 * Hook suffixes returned when the admin pages are registered.
	 *
	 * @var string[]
	 */
	private static $hook_suffixes = array();

	/**
	 * Hook suffixes / screen IDs of the plugin's admin pages.
	 *
	 * @return array
	 */
	private static function screen_ids() {
		return array_filter( self::$hook_suffixes );
	}

	/**
	 * Register admin menu and submenu pages.
	 *
	 * @return void
	 */
	public static function register_menus() {
		// Main dashboard page. Hook suffixes are stored rather than hard-coded:
		// WordPress derives the submenu one from the (translatable) menu title.
		self::$hook_suffixes['dashboard'] = add_menu_page(
			__( 'AI Crawler Monitor', 'oblique-ai-crawler-monitor' ),
			__( 'Crawler Monitor', 'oblique-ai-crawler-monitor' ),
			'manage_options',
			'oblique-ai-crawler-monitor',
			array( __CLASS__, 'render_dashboard' ),
			'data:image/svg+xml;base64,' . base64_encode( self::MENU_ICON_SVG ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI for the menu icon, as documented for add_menu_page().
			80
		);

		// Submenu: Dashboard (same as parent).
		add_submenu_page(
			'oblique-ai-crawler-monitor',
			__( 'Dashboard', 'oblique-ai-crawler-monitor' ),
			__( 'Dashboard', 'oblique-ai-crawler-monitor' ),
			'manage_options',
			'oblique-ai-crawler-monitor',
			array( __CLASS__, 'render_dashboard' )
		);

		// Submenu: Settings.
		self::$hook_suffixes['settings'] = add_submenu_page(
			'oblique-ai-crawler-monitor',
			__( 'Settings', 'oblique-ai-crawler-monitor' ),
			__( 'Settings', 'oblique-ai-crawler-monitor' ),
			'manage_options',
			'oblique-ai-crawler-monitor-settings',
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
		if ( ! in_array( $hook, self::screen_ids(), true ) ) {
			return;
		}

		wp_enqueue_style(
			'oblique-ai-crawler-monitor-admin',
			OBLIQUE_AI_SCOUT_PLUGIN_URL . 'assets/admin.css',
			array(),
			OBLIQUE_AI_SCOUT_VERSION
		);

		wp_enqueue_script(
			'oblique-ai-crawler-monitor-admin',
			OBLIQUE_AI_SCOUT_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery' ),
			OBLIQUE_AI_SCOUT_VERSION,
			true
		);

		wp_localize_script(
			'oblique-ai-crawler-monitor-admin',
			'obliqueScout',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'oblique_ai_scout_nonce' ),
				'i18n'    => array(
					'copied'        => __( 'Copied to clipboard!', 'oblique-ai-crawler-monitor' ),
					'copyFail'      => __( 'Press Ctrl+C (Cmd+C on Mac) to copy the selected patterns.', 'oblique-ai-crawler-monitor' ),
					'confirmDelete' => __( 'Delete selected entries?', 'oblique-ai-crawler-monitor' ),
					'confirmPurge'  => __( 'Permanently delete ALL log data? This cannot be undone.', 'oblique-ai-crawler-monitor' ),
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
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'oblique-ai-crawler-monitor' ) );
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
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'oblique-ai-crawler-monitor' ) );
		}

		include OBLIQUE_AI_SCOUT_PLUGIN_DIR . 'includes/views/settings.php';
	}
}
