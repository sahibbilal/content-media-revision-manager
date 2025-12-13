<?php
/**
 * Logs List Table Class
 *
 * @package Content_Media_Revision_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Logs List Table Class
 *
 * Custom WP_List_Table implementation for displaying activity logs.
 */
class CMVRM_Logs_List_Table extends WP_List_Table {

	/**
	 * View mode: 'posts' or 'revisions'
	 *
	 * @var string
	 */
	private $view_mode = 'posts';

	/**
	 * Filter by post ID
	 *
	 * @var int|null
	 */
	private $filter_post_id = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => __( 'Log', 'content-media-revision-manager' ),
				'plural'   => __( 'Logs', 'content-media-revision-manager' ),
				'ajax'     => false,
			)
		);

		// Check if viewing revisions for a specific post.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
		$this->filter_post_id = isset( $_GET['post_id'] ) ? intval( wp_unslash( $_GET['post_id'] ) ) : null;
		$this->view_mode      = $this->filter_post_id ? 'revisions' : 'posts';
	}

	/**
	 * Get columns
	 *
	 * @return array Column definitions.
	 */
	public function get_columns() {
		if ( 'posts' === $this->view_mode ) {
			return array(
				'post_title'       => __( 'Post/Page', 'content-media-revision-manager' ),
				'version_count'    => __( 'Versions', 'content-media-revision-manager' ),
				'last_modified'    => __( 'Last Modified', 'content-media-revision-manager' ),
				'last_modified_by' => __( 'Last Modified By', 'content-media-revision-manager' ),
				'actions'          => __( 'Actions', 'content-media-revision-manager' ),
			);
		} else {
			return array(
				'cb'         => '<input type="checkbox" />',
				'version'    => __( 'Version', 'content-media-revision-manager' ),
				'date_time'  => __( 'Date/Time', 'content-media-revision-manager' ),
				'user'       => __( 'User', 'content-media-revision-manager' ),
				'action'     => __( 'Action', 'content-media-revision-manager' ),
				'details'    => __( 'Details', 'content-media-revision-manager' ),
				'ip_address' => __( 'IP Address', 'content-media-revision-manager' ),
			);
		}
	}

	/**
	 * Get sortable columns
	 *
	 * @return array Sortable column definitions.
	 */
	protected function get_sortable_columns() {
		if ( 'posts' === $this->view_mode ) {
			return array(
				'post_title'    => array( 'post_title', false ),
				'last_modified' => array( 'last_modified', true ),
			);
		} else {
			return array(
				'date_time' => array( 'created_at', true ),
				'user'      => array( 'user_name', false ),
				'action'    => array( 'action', false ),
			);
		}
	}

	/**
	 * Column default
	 *
	 * @param object $item        Item object.
	 * @param string $column_name Column name.
	 * @return mixed Column value.
	 */
	public function column_default( $item, $column_name ) {
		return isset( $item->$column_name ) ? $item->$column_name : '';
	}

	/**
	 * Column checkbox
	 *
	 * @param object $item Item object.
	 * @return string Checkbox HTML.
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="log[]" value="%s" />',
			$item->id
		);
	}

	/**
	 * Column post_title (for posts view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_post_title( $item ) {
		$post = get_post( $item->post_id );
		if ( ! $post ) {
			return __( 'Post not found', 'content-media-revision-manager' );
		}

		$title     = $post->post_title ? $post->post_title : __( '(no title)', 'content-media-revision-manager' );
		$edit_link = get_edit_post_link( $item->post_id );
		$view_link = admin_url( 'admin.php?page=cmvrm-logs&post_id=' . $item->post_id );

		$actions = array(
			'view'     => sprintf( '<a href="%s">%s</a>', esc_url( $view_link ), __( 'View Revisions', 'content-media-revision-manager' ) ),
			'edit'     => sprintf( '<a href="%s">%s</a>', esc_url( $edit_link ), __( 'Edit', 'content-media-revision-manager' ) ),
			'versions' => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=cmvrm-version-manager&post_id=' . $item->post_id ) ), __( 'Manage Versions', 'content-media-revision-manager' ) ),
		);

		return sprintf(
			'<strong><a href="%s" class="row-title">%s</a></strong> %s',
			esc_url( $view_link ),
			esc_html( $title ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Column version_count (for posts view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_version_count( $item ) {
		$versions = CMVRM_Post_Versioning::get_versions( $item->post_id );
		$count    = count( $versions );
		return sprintf(
			'<a href="%s">%d %s</a>',
			esc_url( admin_url( 'admin.php?page=cmvrm-version-manager&post_id=' . $item->post_id ) ),
			$count,
			_n( 'version', 'versions', $count, 'content-media-revision-manager' )
		);
	}

	/**
	 * Column last_modified (for posts view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_last_modified( $item ) {
		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item->last_modified ) );
	}

	/**
	 * Column last_modified_by (for posts view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_last_modified_by( $item ) {
		$user = get_userdata( $item->last_modified_by );
		return $user ? $user->display_name : __( 'Unknown', 'content-media-revision-manager' );
	}

	/**
	 * Column actions (for posts view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_actions( $item ) {
		$links   = array();
		$links[] = sprintf(
			'<a href="%s" class="button button-small">%s</a>',
			esc_url( admin_url( 'admin.php?page=cmvrm-logs&post_id=' . $item->post_id ) ),
			__( 'View Revisions', 'content-media-revision-manager' )
		);
		return implode( ' ', $links );
	}

	/**
	 * Column version (for revisions view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_version( $item ) {
		if ( ! $item->post_id ) {
			return '-';
		}

		// Extract version number from details using multiple regex patterns.
		$version_number = null;

		// Pattern 1: "Version X created" or "Version X".
		if ( preg_match( '/[Vv]ersion\s+(\d+)/i', $item->details, $matches ) ) {
			$version_number = intval( $matches[1] );
		} elseif ( preg_match( '/[Rr]olled\s+back\s+to\s+version\s+(\d+)/i', $item->details, $matches ) ) {
			// Pattern 2: "Rolled back to version X".
			$version_number = intval( $matches[1] );
		} elseif ( preg_match( '/version\s+(\d+)/i', $item->details, $matches ) ) {
			// Pattern 3: Just a number after "version" anywhere in the string.
			$version_number = intval( $matches[1] );
		}

		// If we found a version number, find the version record.
		if ( $version_number ) {
			global $wpdb;
			$table_versions = $wpdb->prefix . 'cmvrm_versions';

			// First try to match by version number and timestamp (within 10 seconds for better matching).
			$log_timestamp    = strtotime( $item->created_at );
			$time_range_start = gmdate( 'Y-m-d H:i:s', $log_timestamp - 10 );
			$time_range_end   = gmdate( 'Y-m-d H:i:s', $log_timestamp + 10 );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$version = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table_versions} 
					WHERE post_id = %d 
					AND version_number = %d 
					AND created_at BETWEEN %s AND %s
					ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, %s))
					LIMIT 1",
					$item->post_id,
					$version_number,
					$time_range_start,
					$time_range_end,
					$item->created_at
				)
			);
			// phpcs:enable

			// If not found by timestamp, just find by version number.
			if ( ! $version ) {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$version = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$table_versions} 
						WHERE post_id = %d 
						AND version_number = %d 
						ORDER BY version_number DESC
						LIMIT 1",
						$item->post_id,
						$version_number
					)
				);
				// phpcs:enable
			}

			if ( $version ) {
				return sprintf(
					'<a href="%s" title="%s">v%d</a>',
					esc_url( admin_url( 'admin.php?page=cmvrm-version-manager&post_id=' . $item->post_id . '&version_id=' . $version->id ) ),
					esc_attr( $item->details ),
					$version->version_number
				);
			}

			// Fallback: show version number even if record not found.
			return sprintf( '<span title="%s">v%d</span>', esc_attr( $item->details ), $version_number );
		}

		// Last resort: try to find version by matching timestamp closely.
		global $wpdb;
		$table_versions   = $wpdb->prefix . 'cmvrm_versions';
		$log_timestamp    = strtotime( $item->created_at );
		$time_range_start = gmdate( 'Y-m-d H:i:s', $log_timestamp - 30 );
		$time_range_end   = gmdate( 'Y-m-d H:i:s', $log_timestamp + 30 );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$version = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_versions} 
				WHERE post_id = %d 
				AND created_at BETWEEN %s AND %s
				ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, %s))
				LIMIT 1",
				$item->post_id,
				$time_range_start,
				$time_range_end,
				$item->created_at
			)
		);
		// phpcs:enable

		if ( $version ) {
			return sprintf(
				'<a href="%s" title="%s">v%d</a>',
				esc_url( admin_url( 'admin.php?page=cmvrm-version-manager&post_id=' . $item->post_id . '&version_id=' . $version->id ) ),
				esc_attr( $item->details ),
				$version->version_number
			);
		}

		return '-';
	}

	/**
	 * Column date_time (for revisions view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_date_time( $item ) {
		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item->created_at ) );
	}

	/**
	 * Column user (for revisions view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_user( $item ) {
		return esc_html( $item->user_name );
	}

	/**
	 * Column action (for revisions view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_action( $item ) {
		return esc_html( ucwords( str_replace( '_', ' ', $item->action ) ) );
	}

	/**
	 * Column details (for revisions view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_details( $item ) {
		return esc_html( $item->details );
	}

	/**
	 * Column ip_address (for revisions view)
	 *
	 * @param object $item Item object.
	 * @return string Column HTML.
	 */
	public function column_ip_address( $item ) {
		return esc_html( $item->ip_address );
	}

	/**
	 * Prepare items
	 */
	public function prepare_items() {
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();

		$this->_column_headers = array( $columns, $hidden, $sortable );

		$per_page     = $this->get_items_per_page( 'cmvrm_logs_per_page', 20 );
		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;

		if ( 'posts' === $this->view_mode ) {
			$this->prepare_posts_items( $per_page, $offset );
		} else {
			$this->prepare_revisions_items( $per_page, $offset );
		}
	}

	/**
	 * Prepare posts items
	 *
	 * @param int $per_page Items per page.
	 * @param int $offset   Offset.
	 */
	private function prepare_posts_items( $per_page, $offset ) {
		global $wpdb;

		$table_logs     = $wpdb->prefix . 'cmvrm_logs';
		$table_versions = $wpdb->prefix . 'cmvrm_versions';

		// Get search query.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		// Build query to get unique posts with their latest modification info.
		$where = "WHERE l.post_id IS NOT NULL AND l.post_id != 0 AND p.post_status != 'trash'";

		if ( $search ) {
			$where .= $wpdb->prepare( ' AND p.post_title LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
		}

		// Get orderby.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'last_modified';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Display-only operation, no data modification. Value is sanitized below.
		$order_raw = isset( $_GET['order'] ) ? wp_unslash( $_GET['order'] ) : '';
		$order     = 'asc' === strtolower( sanitize_text_field( $order_raw ) ) ? 'ASC' : 'DESC';

		// Validate orderby.
		$allowed_orderby = array( 'post_title', 'last_modified' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'last_modified';
		}

		// Build order by clause.
		$orderby_clause = '';
		if ( 'post_title' === $orderby ) {
			$orderby_clause = 'ORDER BY p.post_title ' . $order;
		} else {
			$orderby_clause = 'ORDER BY MAX(l.created_at) ' . $order;
		}

		// Get total count.
		// Table names and WHERE clause are safe - table names from $wpdb->prefix, WHERE built with $wpdb->prepare() for search.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$count_query = "SELECT COUNT(DISTINCT l.post_id) 
			FROM `{$table_logs}` l 
			INNER JOIN `{$wpdb->posts}` p ON l.post_id = p.ID 
			{$where}";
		$total_items = $wpdb->get_var( $count_query );
		// phpcs:enable

		// Get items.
		// Table names, WHERE, and ORDER BY are safe - table names from $wpdb->prefix, WHERE built with $wpdb->prepare() for search, ORDER BY validated.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$query = $wpdb->prepare(
			"SELECT DISTINCT l.post_id,
				MAX(l.created_at) as last_modified,
				MAX(l.user_id) as last_modified_by
			 FROM `{$table_logs}` l
			 INNER JOIN `{$wpdb->posts}` p ON l.post_id = p.ID
			 {$where}
			 GROUP BY l.post_id
			 {$orderby_clause}
			 LIMIT %d OFFSET %d",
			$per_page,
			$offset
		);
		// phpcs:enable

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results( $query );

		$this->items = $items;
		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}

	/**
	 * Prepare revisions items
	 *
	 * @param int $per_page Items per page.
	 * @param int $offset   Offset.
	 */
	private function prepare_revisions_items( $per_page, $offset ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
		$action_filter = isset( $_GET['action_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['action_filter'] ) ) : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_sql_orderby( wp_unslash( $_GET['orderby'] ) ) : 'created_at';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Display-only operation, no data modification. Value is sanitized below.
		$order_raw = isset( $_GET['order'] ) ? wp_unslash( $_GET['order'] ) : '';
		$order     = 'asc' === strtolower( sanitize_text_field( $order_raw ) ) ? 'ASC' : 'DESC';

		$args = array(
			'post_id' => $this->filter_post_id,
			'limit'   => $per_page,
			'offset'  => $offset,
			'orderby' => $orderby,
			'order'   => $order,
		);

		if ( $action_filter ) {
			$args['action'] = $action_filter;
		}

		$logs       = CMVRM_Logger::get_logs( $args );
		$total_logs = CMVRM_Logger::get_log_count( $args );

		// Apply search filter if provided.
		if ( $search ) {
			$filtered_logs = array();
			foreach ( $logs as $log ) {
				if ( stripos( $log->user_name, $search ) !== false ||
					stripos( $log->details, $search ) !== false ||
					stripos( $log->action, $search ) !== false ) {
					$filtered_logs[] = $log;
				}
			}
			$logs       = $filtered_logs;
			$total_logs = count( $filtered_logs );
		}

		$this->items = $logs;
		$this->set_pagination_args(
			array(
				'total_items' => $total_logs,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_logs / $per_page ),
			)
		);
	}

	/**
	 * Get bulk actions
	 *
	 * @return array Bulk actions.
	 */
	protected function get_bulk_actions() {
		if ( 'revisions' === $this->view_mode ) {
			return array(
				'delete' => __( 'Delete', 'content-media-revision-manager' ),
			);
		}
		return array();
	}

	/**
	 * Extra table nav
	 *
	 * @param string $which Navigation position ('top' or 'bottom').
	 */
	protected function extra_tablenav( $which ) {
		if ( 'revisions' === $this->view_mode && 'top' === $which ) {
			$actions = array(
				''                => __( 'All Actions', 'content-media-revision-manager' ),
				'auto_backup'     => __( 'Auto Backup', 'content-media-revision-manager' ),
				'manual_snapshot' => __( 'Manual Snapshot', 'content-media-revision-manager' ),
				'rollback'        => __( 'Rollback', 'content-media-revision-manager' ),
			);

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
			$current_action = isset( $_GET['action_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['action_filter'] ) ) : '';
			?>
			<div class="alignleft actions">
				<select name="action_filter">
					<?php foreach ( $actions as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current_action, $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<input type="submit" class="button" value="<?php esc_attr_e( 'Filter', 'content-media-revision-manager' ); ?>">
				<?php if ( $this->filter_post_id ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=cmvrm-logs' ) ); ?>" class="button">
						<?php esc_html_e( 'Back to Posts', 'content-media-revision-manager' ); ?>
					</a>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	/**
	 * Display the search box
	 *
	 * @param string $text     Search box text.
	 * @param string $input_id Input ID.
	 */
	public function search_box( $text, $input_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only operation, no data modification.
		if ( empty( $_REQUEST['s'] ) && ! $this->has_items() ) {
			return;
		}

		$input_id = $input_id . '-search-input';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Display-only operation, no data modification. Values are sanitized before use.
		if ( ! empty( $_REQUEST['orderby'] ) ) {
			$orderby_value = sanitize_text_field( wp_unslash( $_REQUEST['orderby'] ) );
			echo '<input type="hidden" name="orderby" value="' . esc_attr( $orderby_value ) . '" />';
		}
		if ( ! empty( $_REQUEST['order'] ) ) {
			$order_value = sanitize_text_field( wp_unslash( $_REQUEST['order'] ) );
			echo '<input type="hidden" name="order" value="' . esc_attr( $order_value ) . '" />';
		}
		if ( ! empty( $_REQUEST['post_id'] ) ) {
			$post_id_value = intval( wp_unslash( $_REQUEST['post_id'] ) );
			echo '<input type="hidden" name="post_id" value="' . esc_attr( $post_id_value ) . '" />';
		}
		if ( ! empty( $_REQUEST['action_filter'] ) ) {
			$action_filter_value = sanitize_text_field( wp_unslash( $_REQUEST['action_filter'] ) );
			echo '<input type="hidden" name="action_filter" value="' . esc_attr( $action_filter_value ) . '" />';
		}
		// phpcs:enable
		?>
		<p class="search-box">
			<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $text ); ?>:</label>
			<input type="search" id="<?php echo esc_attr( $input_id ); ?>" name="s" value="<?php _admin_search_query(); ?>" />
			<?php submit_button( $text, '', '', false, array( 'id' => 'search-submit' ) ); ?>
		</p>
		<?php
	}

	/**
	 * No items message
	 */
	public function no_items() {
		if ( 'posts' === $this->view_mode ) {
			esc_html_e( 'No posts with version history found.', 'content-media-revision-manager' );
		} else {
			esc_html_e( 'No revision logs found.', 'content-media-revision-manager' );
		}
	}
}

