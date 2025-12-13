<?php
/**
 * Database management class
 *
 * @package Content_Media_Revision_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database management class
 *
 * Handles creation and management of custom database tables.
 */
class CMVRM_Database {

	/**
	 * Instance of this class
	 *
	 * @var CMVRM_Database|null
	 */
	private static $instance = null;

	/**
	 * Get instance of this class
	 *
	 * @return CMVRM_Database Instance of the class.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Create custom database tables
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		// Table for post/page versions.
		$table_versions = $wpdb->prefix . 'cmvrm_versions';
		// Table name is safe - built from $wpdb->prefix.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql_versions = "CREATE TABLE IF NOT EXISTS `{$table_versions}` (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id bigint(20) UNSIGNED NOT NULL,
            post_type varchar(20) NOT NULL,
            version_number int(11) NOT NULL,
            post_title text,
            post_content longtext,
            post_excerpt text,
            post_status varchar(20),
            post_author bigint(20) UNSIGNED,
            post_modified datetime NOT NULL,
            meta_data longtext,
            is_manual_snapshot tinyint(1) DEFAULT 0,
            created_by bigint(20) UNSIGNED,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY post_id (post_id),
            KEY version_number (version_number),
            KEY created_at (created_at)
		) $charset_collate;";

		// Table for media file versions.
		$table_media_versions = $wpdb->prefix . 'cmvrm_media_versions';
		// Table name is safe - built from $wpdb->prefix.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql_media_versions = "CREATE TABLE IF NOT EXISTS `{$table_media_versions}` (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            attachment_id bigint(20) UNSIGNED NOT NULL,
            version_number int(11) NOT NULL,
            file_path varchar(255) NOT NULL,
            file_url varchar(255) NOT NULL,
            file_size bigint(20) UNSIGNED,
            mime_type varchar(100),
            original_filename varchar(255),
            meta_data longtext,
            created_by bigint(20) UNSIGNED,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY attachment_id (attachment_id),
            KEY version_number (version_number),
            KEY created_at (created_at)
		) $charset_collate;";

		// Table for activity logs.
		$table_logs = $wpdb->prefix . 'cmvrm_logs';
		// Table name is safe - built from $wpdb->prefix.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql_logs = "CREATE TABLE IF NOT EXISTS `{$table_logs}` (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id bigint(20) UNSIGNED,
            attachment_id bigint(20) UNSIGNED,
            action varchar(50) NOT NULL,
            user_id bigint(20) UNSIGNED,
            user_name varchar(100),
            details text,
            ip_address varchar(45),
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY post_id (post_id),
            KEY attachment_id (attachment_id),
            KEY action (action),
            KEY created_at (created_at)
        ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_versions );
		dbDelta( $sql_media_versions );
		dbDelta( $sql_logs );
	}

	/**
	 * Get database version
	 */
	public static function get_db_version() {
		return get_option( 'cmvrm_db_version', '1.0' );
	}

	/**
	 * Update database version
	 *
	 * @param string $version Version number.
	 */
	public static function update_db_version( $version ) {
		update_option( 'cmvrm_db_version', $version );
	}
}
