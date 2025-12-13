<?php
/**
 * Options Logger Class
 *
 * @package Content_Media_Revision_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Options Logger Class
 *
 * Logs all WordPress options page changes to activity logs.
 */
class CMVRM_Options_Logger {

	/**
	 * Instance of this class
	 *
	 * @var CMVRM_Options_Logger|null
	 */
	private static $instance = null;

	/**
	 * Track old option values before update
	 *
	 * @var array
	 */
	private $old_option_values = array();

	/**
	 * Get instance of this class
	 *
	 * @return CMVRM_Options_Logger Instance of the class.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		// Hook into option updates.
		add_action( 'update_option', array( $this, 'log_option_update' ), 10, 3 );
		add_action( 'add_option', array( $this, 'log_option_add' ), 10, 2 );
		add_action( 'delete_option', array( $this, 'log_option_delete' ), 10, 1 );

		// Store old value before update.
		add_filter( 'pre_update_option', array( $this, 'store_old_option_value' ), 10, 3 );
	}

	/**
	 * Store old option value before update
	 *
	 * @param mixed  $value     New option value.
	 * @param string $option   Option name.
	 * @param mixed  $old_value Old option value.
	 * @return mixed New option value (unchanged).
	 */
	public function store_old_option_value( $value, $option, $old_value ) {
		// Store old value for logging.
		$this->old_option_values[ $option ] = $old_value;
		return $value;
	}

	/**
	 * Log option update
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Old option value.
	 * @param mixed  $value     New option value.
	 */
	public function log_option_update( $option, $old_value, $value ) {
		// Skip if not in admin area.
		if ( ! is_admin() ) {
			return;
		}

		// Skip internal WordPress options that change frequently.
		$skip_options = array(
			'cron',
			'_transient_',
			'_site_transient_',
			'active_plugins',
			'rewrite_rules',
			'auto_updater.lock',
			'core_updater.lock',
			'wp_auto_update_core_dev',
			'wp_auto_update_core_minor',
			'wp_auto_update_core_major',
		);

		foreach ( $skip_options as $skip ) {
			if ( strpos( $option, $skip ) === 0 ) {
				return;
			}
		}

		// Skip if values are the same.
		if ( $old_value === $value ) {
			return;
		}

		// Get option group/page name.
		$option_group = $this->get_option_group( $option );

		// Prepare details.
		$details = array(
			'option_name'  => $option,
			'option_group' => $option_group,
			'old_value'     => $this->format_option_value( $old_value ),
			'new_value'     => $this->format_option_value( $value ),
		);

		// Log the update.
		CMVRM_Logger::log_action(
			null,
			null,
			'option_updated',
			null,
			wp_json_encode( $details )
		);
	}

	/**
	 * Log option add
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 */
	public function log_option_add( $option, $value ) {
		// Skip if not in admin area.
		if ( ! is_admin() ) {
			return;
		}

		// Skip internal WordPress options.
		$skip_options = array(
			'_transient_',
			'_site_transient_',
			'cron',
		);

		foreach ( $skip_options as $skip ) {
			if ( strpos( $option, $skip ) === 0 ) {
				return;
			}
		}

		// Get option group/page name.
		$option_group = $this->get_option_group( $option );

		// Prepare details.
		$details = array(
			'option_name'  => $option,
			'option_group' => $option_group,
			'new_value'    => $this->format_option_value( $value ),
		);

		// Log the add.
		CMVRM_Logger::log_action(
			null,
			null,
			'option_added',
			null,
			wp_json_encode( $details )
		);
	}

	/**
	 * Log option delete
	 *
	 * @param string $option Option name.
	 */
	public function log_option_delete( $option ) {
		// Skip if not in admin area.
		if ( ! is_admin() ) {
			return;
		}

		// Skip internal WordPress options.
		$skip_options = array(
			'_transient_',
			'_site_transient_',
			'cron',
		);

		foreach ( $skip_options as $skip ) {
			if ( strpos( $option, $skip ) === 0 ) {
				return;
			}
		}

		// Get option group/page name.
		$option_group = $this->get_option_group( $option );

		// Prepare details.
		$details = array(
			'option_name'  => $option,
			'option_group' => $option_group,
		);

		// Log the delete.
		CMVRM_Logger::log_action(
			null,
			null,
			'option_deleted',
			null,
			wp_json_encode( $details )
		);
	}

	/**
	 * Get option group/page name
	 *
	 * @param string $option Option name.
	 * @return string Option group name.
	 */
	private function get_option_group( $option ) {
		// Common WordPress option groups.
		$option_groups = array(
			'blogname'                    => 'General Settings',
			'blogdescription'             => 'General Settings',
			'admin_email'                 => 'General Settings',
			'users_can_register'          => 'General Settings',
			'default_role'                => 'General Settings',
			'timezone_string'             => 'General Settings',
			'date_format'                 => 'General Settings',
			'time_format'                 => 'General Settings',
			'start_of_week'               => 'General Settings',
			'WPLANG'                      => 'General Settings',
			'home'                        => 'General Settings',
			'siteurl'                     => 'General Settings',
			'posts_per_page'              => 'Reading Settings',
			'posts_per_rss'               => 'Reading Settings',
			'rss_use_excerpt'             => 'Reading Settings',
			'show_on_front'               => 'Reading Settings',
			'page_on_front'               => 'Reading Settings',
			'page_for_posts'              => 'Reading Settings',
			'blog_public'                 => 'Reading Settings',
			'default_category'           => 'Writing Settings',
			'default_email_category'     => 'Writing Settings',
			'default_post_format'        => 'Writing Settings',
			'mailserver_url'              => 'Writing Settings',
			'mailserver_port'             => 'Writing Settings',
			'mailserver_login'            => 'Writing Settings',
			'mailserver_pass'             => 'Writing Settings',
			'default_pingback_flag'       => 'Writing Settings',
			'use_smilies'                 => 'Writing Settings',
			'use_balanceTags'            => 'Writing Settings',
			'use_trackback'               => 'Writing Settings',
			'thumbnail_size_w'            => 'Media Settings',
			'thumbnail_size_h'            => 'Media Settings',
			'thumbnail_crop'              => 'Media Settings',
			'medium_size_w'               => 'Media Settings',
			'medium_size_h'               => 'Media Settings',
			'large_size_w'                => 'Media Settings',
			'large_size_h'                => 'Media Settings',
			'uploads_use_yearmonth_folders' => 'Media Settings',
			'permalink_structure'         => 'Permalink Settings',
			'category_base'               => 'Permalink Settings',
			'tag_base'                    => 'Permalink Settings',
			'cmvrm_settings'              => 'Version Manager Settings',
			'cmvrm_theme_options'         => 'Version Manager Theme Options',
		);

		// Check if option matches a known group.
		if ( isset( $option_groups[ $option ] ) ) {
			return $option_groups[ $option ];
		}

		// Check for plugin-specific options (format: pluginname_option).
		if ( preg_match( '/^([a-z0-9_]+)_/', $option, $matches ) ) {
			$plugin_prefix = $matches[1];
			// Try to get plugin name.
			$plugin_name = $this->get_plugin_name_from_prefix( $plugin_prefix );
			if ( $plugin_name ) {
				return $plugin_name . ' Settings';
			}
			return ucwords( str_replace( '_', ' ', $plugin_prefix ) ) . ' Settings';
		}

		// Check for theme options.
		if ( strpos( $option, 'theme_mods_' ) === 0 ) {
			return 'Theme Customizer';
		}

		// Check for widget options.
		if ( strpos( $option, 'widget_' ) === 0 ) {
			return 'Widget Settings';
		}

		// Check for menu options.
		if ( strpos( $option, 'nav_menu' ) === 0 ) {
			return 'Menu Settings';
		}

		// Default to "Other Settings".
		return 'Other Settings';
	}

	/**
	 * Get plugin name from prefix
	 *
	 * @param string $prefix Option prefix.
	 * @return string|false Plugin name or false.
	 */
	private function get_plugin_name_from_prefix( $prefix ) {
		// Common plugin prefixes.
		$plugin_names = array(
			'woocommerce' => 'WooCommerce',
			'wc'          => 'WooCommerce',
			'acf'         => 'Advanced Custom Fields',
			'yoast'       => 'Yoast SEO',
			'wpseo'       => 'Yoast SEO',
			'elementor'   => 'Elementor',
			'wpml'        => 'WPML',
			'polylang'    => 'Polylang',
			'jetpack'     => 'Jetpack',
			'akismet'     => 'Akismet',
			'contactform7' => 'Contact Form 7',
			'cf7'         => 'Contact Form 7',
		);

		return isset( $plugin_names[ $prefix ] ) ? $plugin_names[ $prefix ] : false;
	}

	/**
	 * Format option value for logging
	 *
	 * @param mixed $value Option value.
	 * @return string Formatted value.
	 */
	private function format_option_value( $value ) {
		// If value is an array or object, serialize it.
		if ( is_array( $value ) || is_object( $value ) ) {
			// Limit array/object size for logging.
			if ( is_array( $value ) && count( $value ) > 10 ) {
				return '[Array with ' . count( $value ) . ' items]';
			}
			return wp_json_encode( $value );
		}

		// If value is too long, truncate it.
		$string_value = (string) $value;
		if ( strlen( $string_value ) > 500 ) {
			return substr( $string_value, 0, 500 ) . '... [truncated]';
		}

		return $string_value;
	}
}

