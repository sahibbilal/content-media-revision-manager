<?php
/**
 * Logger Class
 *
 * @package Content_Media_Revision_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logger Class
 *
 * Handles logging of all versioning activities.
 */
class CMVRM_Logger {

	/**
	 * Log an action
	 *
	 * @param int|null $post_id       Post ID.
	 * @param int|null $attachment_id Attachment ID.
	 * @param string   $action        Action type.
	 * @param int|null $user_id       User ID.
	 * @param string   $details       Additional details.
	 * @return bool True on success, false on failure.
	 */
	public static function log_action( $post_id = null, $attachment_id = null, $action = '', $user_id = null, $details = '' ) {
		global $wpdb;

		if ( empty( $action ) ) {
			return false;
		}

		$table_logs = $wpdb->prefix . 'cmvrm_logs';

		// Get user info.
		if ( ! $user_id ) {
			$current_user = wp_get_current_user();
			$user_id      = $current_user->ID;
		}

		$user      = get_userdata( $user_id );
		$user_name = $user ? $user->display_name : esc_html__( 'Unknown', 'content-media-revision-manager' );

		// Get IP address.
		$ip_address = self::get_client_ip();

		// Insert log.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table requires direct query.
		$result = $wpdb->insert(
			$table_logs,
			array(
				'post_id'       => $post_id,
				'attachment_id' => $attachment_id,
				'action'        => $action,
				'user_id'       => $user_id,
				'user_name'     => $user_name,
				'details'       => $details,
				'ip_address'    => $ip_address,
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Get client IP address
	 */
	private static function get_client_ip() {
		$ip_keys = array(
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_X_CLUSTER_CLIENT_IP',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		);

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- IP address validation done below, wp_unslash used immediately after.
		foreach ( $ip_keys as $key ) {
			if ( isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ) {
				$server_value = wp_unslash( $_SERVER[ $key ] );
				// phpcs:enable
				foreach ( explode( ',', $server_value ) as $ip ) {
					$ip = trim( $ip );
					if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
						return sanitize_text_field( $ip );
					}
				}
				// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- IP address validation done below, wp_unslash used immediately after.
			}
		}
		// phpcs:enable

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- IP address validation done below, wp_unslash used immediately after.
		if ( isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = wp_unslash( $_SERVER['REMOTE_ADDR'] );
		}
		// phpcs:enable
		if ( isset( $ip ) && false !== filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return sanitize_text_field( $ip );
		}

		return '';
	}

	/**
	 * Get logs
	 *
	 * @param array $args Query arguments.
	 * @return array Array of log objects.
	 */
	public static function get_logs( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'post_id'       => null,
			'attachment_id' => null,
			'action'        => null,
			'limit'         => 50,
			'offset'        => 0,
			'orderby'       => 'created_at',
			'order'         => 'DESC',
		);

		$args = wp_parse_args( $args, $defaults );

		$table_logs = $wpdb->prefix . 'cmvrm_logs';

		$where        = array( '1=1' );
		$where_values = array();

		if ( $args['post_id'] ) {
			$where[]        = 'post_id = %d';
			$where_values[] = $args['post_id'];
		}

		if ( $args['attachment_id'] ) {
			$where[]        = 'attachment_id = %d';
			$where_values[] = $args['attachment_id'];
		}

		if ( $args['action'] ) {
			$where[]        = 'action = %s';
			$where_values[] = $args['action'];
		}

		$where_clause = implode( ' AND ', $where );

		$orderby = sanitize_sql_orderby( $args['orderby'] . ' ' . $args['order'] );
		if ( ! $orderby ) {
			$orderby = 'created_at DESC';
		}

		$limit  = intval( $args['limit'] );
		$offset = intval( $args['offset'] );

		// Table name is safe - built from $wpdb->prefix.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$query = "SELECT * FROM `{$table_logs}` WHERE {$where_clause} ORDER BY {$orderby} LIMIT %d OFFSET %d";

		$where_values[] = $limit;
		$where_values[] = $offset;

		if ( ! empty( $where_values ) ) {
			$query = $wpdb->prepare( $query, $where_values );
		}

		$results = $wpdb->get_results( $query );
		// phpcs:enable

		return $results;
	}

	/**
	 * Get log count
	 *
	 * @param array $args Query arguments.
	 * @return int Log count.
	 */
	public static function get_log_count( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'post_id'       => null,
			'attachment_id' => null,
			'action'        => null,
		);

		$args = wp_parse_args( $args, $defaults );

		$table_logs = $wpdb->prefix . 'cmvrm_logs';

		$where        = array( '1=1' );
		$where_values = array();

		if ( $args['post_id'] ) {
			$where[]        = 'post_id = %d';
			$where_values[] = $args['post_id'];
		}

		if ( $args['attachment_id'] ) {
			$where[]        = 'attachment_id = %d';
			$where_values[] = $args['attachment_id'];
		}

		if ( $args['action'] ) {
			$where[]        = 'action = %s';
			$where_values[] = $args['action'];
		}

		$where_clause = implode( ' AND ', $where );

		// Table name is safe - built from $wpdb->prefix.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$query = "SELECT COUNT(*) FROM `{$table_logs}` WHERE {$where_clause}";

		if ( ! empty( $where_values ) ) {
			$query = $wpdb->prepare( $query, $where_values );
		}

		$count = $wpdb->get_var( $query );
		// phpcs:enable

		return intval( $count );
	}
}
