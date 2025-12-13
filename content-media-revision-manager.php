<?php
/**
 * Plugin Name: Content/Media Versioning & Revision Manager
 * Plugin URI: https://wordpress.org/plugins/content-media-revision-manager
 * Description: Track and manage versions of posts, pages, and media files with rollback capabilities, diff views, and automatic backups.
 * Version: 1.0.0
 * Author: Bilal Mahmood
 * Author URI: http://wpcorex.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: content-media-revision-manager
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.9
 * Requires PHP: 7.4
 *
 * @package Content_Media_Revision_Manager
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'CMVRM_VERSION', '1.0.0' );
define( 'CMVRM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CMVRM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CMVRM_PLUGIN_FILE', __FILE__ );
define( 'CMVRM_UPLOADS_VERSIONING_DIR', 'versioning-old' );

// Include required files.
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-database.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-post-versioning.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-media-versioning.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-admin.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-rollback.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-diff.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-logger.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-ajax.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-logs-list-table.php';
require_once CMVRM_PLUGIN_DIR . 'includes/class-cmvrm-options-logger.php';

/**
 * Main plugin class
 *
 * @package Content_Media_Revision_Manager
 */
class Content_Media_Revision_Manager {

	/**
	 * Instance of this class
	 *
	 * @var Content_Media_Revision_Manager|null
	 */
	private static $instance = null;

	/**
	 * Get instance of this class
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
		$this->init_hooks();
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		// Activation and deactivation hooks.
		register_activation_hook( CMVRM_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( CMVRM_PLUGIN_FILE, array( $this, 'deactivate' ) );

		// Add custom cron schedule.
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );

		// Initialize components.
		add_action( 'plugins_loaded', array( $this, 'init' ) );

		// Flush rewrite rules if needed.
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 999 );
	}

	/**
	 * Flush rewrite rules if needed
	 */
	public function maybe_flush_rewrite_rules() {
		if ( get_transient( 'cmvrm_flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
			delete_transient( 'cmvrm_flush_rewrite_rules' );
		}
	}

	/**
	 * Add custom cron schedules
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array Modified cron schedules.
	 */
	public function add_cron_schedules( $schedules ) {
		$settings = get_option( 'cmvrm_settings', array() );
		$interval = isset( $settings['auto_backup_interval'] ) ? intval( $settings['auto_backup_interval'] ) : 15;

		$schedules['cmvrm_backup_interval'] = array(
			'interval' => $interval * 60, // Convert minutes to seconds.
			/* translators: %d: number of minutes */
			'display'  => sprintf( __( 'Every %d minutes', 'content-media-revision-manager' ), $interval ),
		);

		return $schedules;
	}

	/**
	 * Initialize plugin components
	 */
	public function init() {
		// Load text domain.
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Standard WordPress function for loading plugin translations.
		load_plugin_textdomain( 'content-media-revision-manager', false, dirname( plugin_basename( CMVRM_PLUGIN_FILE ) ) . '/languages' );

		// Initialize database.
		CMVRM_Database::get_instance();

		// Initialize post versioning.
		CMVRM_Post_Versioning::get_instance();

		// Initialize media versioning.
		CMVRM_Media_Versioning::get_instance();

		// Initialize admin interface.
		if ( is_admin() ) {
			CMVRM_Admin::get_instance();
			CMVRM_Ajax::get_instance();
		}

		// Initialize options logger.
		CMVRM_Options_Logger::get_instance();

		// Initialize rollback handler.
		CMVRM_Rollback::get_instance();
	}

	/**
	 * Plugin activation
	 */
	public function activate() {
		// Create database tables.
		CMVRM_Database::create_tables();

		// Create versioning directory.
		$upload_dir     = wp_upload_dir();
		$versioning_dir = $upload_dir['basedir'] . '/' . CMVRM_UPLOADS_VERSIONING_DIR;
		if ( ! file_exists( $versioning_dir ) ) {
			wp_mkdir_p( $versioning_dir );
			// Add .htaccess to protect directory.
			$htaccess_file    = $versioning_dir . '/.htaccess';
			$htaccess_content = 'deny from all';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents, WordPress.PHP.NoSilencedErrors -- Using WordPress file functions where possible, error handling done below.
			$result = @file_put_contents( $htaccess_file, $htaccess_content );
			if ( false === $result ) {
				// Log error but don't fail activation.
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Error logging for activation issues.
				error_log( 'CMVRM: Failed to create .htaccess file in versioning directory' );
			}
		}

		// Set default options (only if not already set).
		$existing_settings = get_option( 'cmvrm_settings', array() );
		if ( empty( $existing_settings ) ) {
			$default_options = array(
				'auto_backup_interval'   => 15, // minutes.
				'auto_backup_enabled'    => true,
				'max_versions_per_post'  => 50,
				'max_versions_per_media' => 20,
			);
			add_option( 'cmvrm_settings', $default_options );
		} elseif ( ! isset( $existing_settings['auto_backup_enabled'] ) ) {
			// Ensure auto_backup_enabled is set if upgrading.
			$existing_settings['auto_backup_enabled'] = true;
			update_option( 'cmvrm_settings', $existing_settings );
		}

		// Note: Auto backup cron will be scheduled when the plugin initializes.
		// The schedule_auto_backup() method in CMVRM_Post_Versioning will handle this.

		// Set flag to flush rewrite rules on next request.
		set_transient( 'cmvrm_flush_rewrite_rules', 1, 30 );
	}

	/**
	 * Plugin deactivation
	 */
	public function deactivate() {
		// Clean up scheduled events.
		wp_clear_scheduled_hook( 'cmvrm_auto_backup' );

		// Set flag to flush rewrite rules on next request.
		set_transient( 'cmvrm_flush_rewrite_rules', 1, 30 );
	}
}

// Initialize the plugin.
Content_Media_Revision_Manager::get_instance();
