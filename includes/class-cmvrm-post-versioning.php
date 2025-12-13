<?php
/**
 * Post and Page Versioning Class
 *
 * @package Content_Media_Revision_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post and Page Versioning Class
 *
 * Handles versioning of posts and pages including auto-backups and manual snapshots.
 */
class CMVRM_Post_Versioning {

	/**
	 * Instance of this class
	 *
	 * @var CMVRM_Post_Versioning|null
	 */
	private static $instance = null;

	/**
	 * Get instance of this class
	 *
	 * @return CMVRM_Post_Versioning Instance of the class.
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
		// Hook into post save - use priority 99 to ensure all data is saved first (Gutenberg, ACF, etc.).
		add_action( 'save_post', array( $this, 'save_post_version' ), 99, 3 );
		add_action( 'wp_insert_post', array( $this, 'insert_post_version' ), 99, 3 );

		// Hook after REST API saves (Gutenberg editor uses REST API).
		add_action( 'rest_after_insert_post', array( $this, 'save_post_version_rest' ), 10, 3 );

		// Hook when featured image is set/updated.
		// Use high priority to catch all changes.
		add_action( 'updated_post_meta', array( $this, 'handle_featured_image_update' ), 999, 4 );
		add_action( 'added_post_meta', array( $this, 'handle_featured_image_update' ), 999, 4 );
		add_action( 'deleted_post_meta', array( $this, 'handle_featured_image_delete' ), 999, 4 );

		// Also hook into ACF save if available.
		if ( function_exists( 'acf_get_setting' ) ) {
			add_action( 'acf/save_post', array( $this, 'save_post_version_acf' ), 20 );
		}

		// Add manual snapshot button to editor.
		add_action( 'admin_footer', array( $this, 'add_manual_snapshot_button' ) );
		add_action( 'wp_ajax_cmvrm_create_manual_snapshot', array( $this, 'create_manual_snapshot' ) );

		// Hook for processing pending featured images.
		add_action( 'shutdown', array( $this, 'process_pending_featured_images' ), 999 );

		// Schedule auto backup.
		$this->schedule_auto_backup();
	}

	/**
	 * Handle featured image update
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value (unused).
	 */
	public function handle_featured_image_update( $meta_id, $post_id, $meta_key, $meta_value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WordPress hook signature.
		// Only handle _thumbnail_id meta key.
		if ( '_thumbnail_id' !== $meta_key ) {
			return;
		}

		// Only version posts and pages.
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		// Skip autosaves.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Don't skip during post save - featured image might be set separately via AJAX.
		// The save_post hook will check for duplicates using transients.

		// Check if auto backup is enabled.
		$settings = get_option( 'cmvrm_settings', array() );
		if ( empty( $settings['auto_backup_enabled'] ) ) {
			return;
		}

		// Check if we already created a version in this request.
		if ( get_transient( 'cmvrm_versioned_' . $post_id ) ) {
			return;
		}

		// Use a direct call with a small delay via action scheduler or immediate check.
		// Store the post_id to process after current request.
		$pending_featured_images = get_transient( 'cmvrm_pending_featured_images' );
		if ( ! is_array( $pending_featured_images ) ) {
			$pending_featured_images = array();
		}
		$pending_featured_images[ $post_id ] = time();
		set_transient( 'cmvrm_pending_featured_images', $pending_featured_images, 60 );

		// Process immediately via shutdown hook to ensure it runs.
		add_action( 'shutdown', array( $this, 'process_pending_featured_images' ), 999 );
	}

	/**
	 * Handle featured image deletion
	 *
	 * @param array  $meta_ids   Meta IDs.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value (unused).
	 */
	public function handle_featured_image_delete( $meta_ids, $post_id, $meta_key, $meta_value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WordPress hook signature.
		// Only handle _thumbnail_id meta key.
		if ( '_thumbnail_id' !== $meta_key ) {
			return;
		}

		// Only version posts and pages.
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		// Skip autosaves.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Don't skip during post save - featured image might be removed separately via AJAX.
		// The save_post hook will check for duplicates using transients.

		// Check if auto backup is enabled.
		$settings = get_option( 'cmvrm_settings', array() );
		if ( empty( $settings['auto_backup_enabled'] ) ) {
			return;
		}

		// Check if we already created a version in this request.
		if ( get_transient( 'cmvrm_versioned_' . $post_id ) ) {
			return;
		}

		// Store the post_id to process after current request.
		$pending_featured_images = get_transient( 'cmvrm_pending_featured_images' );
		if ( ! is_array( $pending_featured_images ) ) {
			$pending_featured_images = array();
		}
		$pending_featured_images[ $post_id ] = time();
		set_transient( 'cmvrm_pending_featured_images', $pending_featured_images, 60 );

		// Process immediately via shutdown hook to ensure it runs.
		add_action( 'shutdown', array( $this, 'process_pending_featured_images' ), 999 );
	}

	/**
	 * Process pending featured image changes
	 */
	public function process_pending_featured_images() {
		$pending_featured_images = get_transient( 'cmvrm_pending_featured_images' );
		if ( ! is_array( $pending_featured_images ) || empty( $pending_featured_images ) ) {
			return;
		}

		// Clear the transient.
		delete_transient( 'cmvrm_pending_featured_images' );

		foreach ( $pending_featured_images as $post_id => $timestamp ) {
			$this->version_after_featured_image( $post_id );
		}
	}

	/**
	 * Version post after featured image change
	 *
	 * @param int $post_id Post ID.
	 */
	public function version_after_featured_image( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		// Check if auto backup is enabled.
		$settings = get_option( 'cmvrm_settings', array() );
		if ( empty( $settings['auto_backup_enabled'] ) ) {
			return;
		}

		// Check if we already created a version in this request.
		if ( get_transient( 'cmvrm_versioned_' . $post_id ) ) {
			return;
		}

		// Mark that we're versioning this post.
		set_transient( 'cmvrm_versioned_' . $post_id, true, 5 );

		// Get current featured image.
		$current_thumbnail_id = get_post_thumbnail_id( $post_id );

		// Check if content changed compared to last version.
		$last_version   = self::get_latest_version( $post_id );
		$should_version = true;

		if ( $last_version ) {
			// Get featured image from last version.
			$last_meta         = maybe_unserialize( $last_version->meta_data );
			$last_thumbnail_id = isset( $last_meta['_thumbnail_id'] ) ? $last_meta['_thumbnail_id'] : null;
			// Handle if it's stored as array.
			if ( is_array( $last_thumbnail_id ) && ! empty( $last_thumbnail_id ) ) {
				$last_thumbnail_id = $last_thumbnail_id[0];
			}

			// Only create version if featured image actually changed.
			if ( $current_thumbnail_id === $last_thumbnail_id ) {
				$should_version = false;
			}
			// Featured image changed - always create version regardless of time interval.
			// This ensures featured image changes are always tracked.
		}

		if ( $should_version ) {
			$this->create_version( $post_id, $post, false );
			update_post_meta( $post_id, '_cmvrm_last_backup_time', time() );
		}
	}

	/**
	 * Save post version after REST API save (Gutenberg editor)
	 *
	 * @param WP_Post         $post     Post object.
	 * @param WP_REST_Request $request Request object.
	 * @param bool            $creating Whether this is a new post.
	 */
	public function save_post_version_rest( $post, $request, $creating ) {
		// Only version posts and pages.
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		// Skip if this is a new post (handled by insert_post_version).
		if ( $creating ) {
			return;
		}

		// Check if auto backup is enabled.
		$settings = get_option( 'cmvrm_settings', array() );
		if ( empty( $settings['auto_backup_enabled'] ) ) {
			return;
		}

		// Check if we already created a version in this request.
		if ( get_transient( 'cmvrm_versioned_' . $post->ID ) ) {
			return;
		}

		// Refresh post to get latest content.
		$post = get_post( $post->ID );
		if ( $post ) {
			// Mark that we're versioning this post.
			set_transient( 'cmvrm_versioned_' . $post->ID, true, 5 );

			// Check if content changed.
			$last_version   = self::get_latest_version( $post->ID );
			$should_version = true;

			if ( $last_version ) {
				// Get current featured image.
				$current_thumbnail_id = get_post_thumbnail_id( $post->ID );

				// Get featured image from last version.
				$last_meta         = maybe_unserialize( $last_version->meta_data );
				$last_thumbnail_id = isset( $last_meta['_thumbnail_id'] ) ? $last_meta['_thumbnail_id'] : null;
				// Handle if it's stored as array.
				if ( is_array( $last_thumbnail_id ) && ! empty( $last_thumbnail_id ) ) {
					$last_thumbnail_id = $last_thumbnail_id[0];
				}

				$content_changed = (
					$last_version->post_title !== $post->post_title ||
					$last_version->post_content !== $post->post_content ||
					$last_version->post_excerpt !== $post->post_excerpt ||
					$last_version->post_status !== $post->post_status ||
					$current_thumbnail_id !== $last_thumbnail_id
				);

				if ( ! $content_changed ) {
					// Check time interval.
					$interval         = isset( $settings['auto_backup_interval'] ) ? intval( $settings['auto_backup_interval'] ) : 15;
					$last_backup_time = get_post_meta( $post->ID, '_cmvrm_last_backup_time', true );
					$current_time     = time();

					if ( $last_backup_time && ( $current_time - intval( $last_backup_time ) ) < ( $interval * 60 ) ) {
						$should_version = false;
					}
				}
			}

			if ( $should_version ) {
				$this->create_version( $post->ID, $post, false );
				update_post_meta( $post->ID, '_cmvrm_last_backup_time', time() );
			}
		}
	}

	/**
	 * Save post version after ACF fields are saved
	 * ACF hook passes post_id as first parameter
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_post_version_acf( $post_id ) {
		// Skip if not a post/page.
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		// Skip autosaves.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check if auto backup is enabled.
		$settings = get_option( 'cmvrm_settings', array() );
		if ( empty( $settings['auto_backup_enabled'] ) ) {
			return;
		}

		// Check if we already created a version in this request (to avoid duplicates).
		if ( get_transient( 'cmvrm_versioned_' . $post_id ) ) {
			return;
		}

		// Refresh post object to get latest content including ACF fields.
		$post = get_post( $post_id );
		if ( $post ) {
			// Mark that we're versioning this post.
			set_transient( 'cmvrm_versioned_' . $post_id, true, 5 );

			// Check if content changed compared to last version.
			$last_version   = self::get_latest_version( $post_id );
			$should_version = true;

			if ( $last_version ) {
				// Get current featured image.
				$current_thumbnail_id = get_post_thumbnail_id( $post_id );

				// Get featured image from last version.
				$last_meta         = maybe_unserialize( $last_version->meta_data );
				$last_thumbnail_id = isset( $last_meta['_thumbnail_id'] ) ? $last_meta['_thumbnail_id'] : null;
				// Handle if it's stored as array.
				if ( is_array( $last_thumbnail_id ) && ! empty( $last_thumbnail_id ) ) {
					$last_thumbnail_id = $last_thumbnail_id[0];
				}

				$content_changed = (
					$last_version->post_title !== $post->post_title ||
					$last_version->post_content !== $post->post_content ||
					$last_version->post_excerpt !== $post->post_excerpt ||
					$last_version->post_status !== $post->post_status ||
					$current_thumbnail_id !== $last_thumbnail_id
				);

				if ( ! $content_changed ) {
					// Check time interval.
					$interval         = isset( $settings['auto_backup_interval'] ) ? intval( $settings['auto_backup_interval'] ) : 15;
					$last_backup_time = get_post_meta( $post_id, '_cmvrm_last_backup_time', true );
					$current_time     = time();

					if ( $last_backup_time && ( $current_time - intval( $last_backup_time ) ) < ( $interval * 60 ) ) {
						$should_version = false;
					}
				}
			}

			if ( $should_version ) {
				$this->create_version( $post_id, $post, false );
				update_post_meta( $post_id, '_cmvrm_last_backup_time', time() );
			}
		}
	}

	/**
	 * Save post version on post save
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public function save_post_version( $post_id, $post, $update ) {
		// Skip autosaves and revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post ) ) {
			return;
		}

		// Only version posts and pages.
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		// Check if auto backup is enabled.
		$settings = get_option( 'cmvrm_settings', array() );
		if ( empty( $settings['auto_backup_enabled'] ) ) {
			return;
		}

		// Refresh post object to ensure we have the latest content (important for Gutenberg).
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		// Check if we already created a version in this request (to avoid duplicates).
		if ( get_transient( 'cmvrm_versioned_' . $post_id ) ) {
			return;
		}

		// Check if content actually changed by comparing with last version.
		$should_version = true;
		if ( $update ) {
			$last_version = self::get_latest_version( $post_id );

			if ( $last_version ) {
				// Get current featured image.
				$current_thumbnail_id = get_post_thumbnail_id( $post_id );

				// Get featured image from last version.
				$last_meta         = maybe_unserialize( $last_version->meta_data );
				$last_thumbnail_id = isset( $last_meta['_thumbnail_id'] ) ? $last_meta['_thumbnail_id'] : null;
				// Handle if it's stored as array.
				if ( is_array( $last_thumbnail_id ) && ! empty( $last_thumbnail_id ) ) {
					$last_thumbnail_id = $last_thumbnail_id[0];
				}

				// Compare content to see if anything changed (including featured image).
				$content_changed = (
					$last_version->post_title !== $post->post_title ||
					$last_version->post_content !== $post->post_content ||
					$last_version->post_excerpt !== $post->post_excerpt ||
					$last_version->post_status !== $post->post_status ||
					$current_thumbnail_id !== $last_thumbnail_id
				);

				if ( ! $content_changed ) {
					// Content hasn't changed, check time interval.
					$interval         = isset( $settings['auto_backup_interval'] ) ? intval( $settings['auto_backup_interval'] ) : 15;
					$last_backup_time = get_post_meta( $post_id, '_cmvrm_last_backup_time', true );
					$current_time     = time();

					if ( $last_backup_time && ( $current_time - intval( $last_backup_time ) ) < ( $interval * 60 ) ) {
						$should_version = false;
					}
				}
				// If content changed, always create version regardless of time.
			}
		}

		// Save version if needed.
		if ( $should_version ) {
			// Mark that we're versioning this post to avoid duplicates.
			set_transient( 'cmvrm_versioned_' . $post_id, true, 5 );

			$this->create_version( $post_id, $post, false );

			// Update last backup time.
			if ( $update ) {
				update_post_meta( $post_id, '_cmvrm_last_backup_time', time() );
			}
		}
	}

	/**
	 * Insert post version on new post
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public function insert_post_version( $post_id, $post, $update ) {
		if ( $update ) {
			// Already handled by save_post.
			return;
		}

		// Only version posts and pages.
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		// Save initial version.
		$this->create_version( $post_id, $post, false );
	}

	/**
	 * Create a version of a post
	 *
	 * @param int     $post_id    Post ID.
	 * @param WP_Post $post       Post object.
	 * @param bool    $is_manual  Whether this is a manual snapshot.
	 * @return int|false Version ID on success, false on failure.
	 */
	public function create_version( $post_id, $post = null, $is_manual = false ) {
		global $wpdb;

		if ( ! $post ) {
			$post = get_post( $post_id );
		}

		if ( ! $post ) {
			return false;
		}

		// Get current version number.
		$table_versions = $wpdb->prefix . 'cmvrm_versions';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$current_version = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(version_number) FROM `{$table_versions}` WHERE post_id = %d",
				$post_id
			)
		);
		// phpcs:enable

		$version_number = intval( $current_version ) + 1;

		// Get all post meta - including ACF fields and all custom fields.
		// Use get_post_meta without key to get all meta keys.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$meta_query = $wpdb->prepare(
			"SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d",
			$post_id
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$all_meta = $wpdb->get_results( $meta_query );

		// Build comprehensive meta array.
		$meta_data = array();
		foreach ( $all_meta as $meta ) {
			// Store all meta, including ACF fields (which may or may not start with _).
			$meta_key   = $meta->meta_key;
			$meta_value = maybe_unserialize( $meta->meta_value );

			// Handle multiple values for the same key.
			if ( isset( $meta_data[ $meta_key ] ) ) {
				if ( ! is_array( $meta_data[ $meta_key ] ) ) {
					$meta_data[ $meta_key ] = array( $meta_data[ $meta_key ] );
				}
				$meta_data[ $meta_key ][] = $meta_value;
			} else {
				$meta_data[ $meta_key ] = $meta_value;
			}
		}

		$meta_data_serialized = maybe_serialize( $meta_data );

		// Get current user.
		$current_user = wp_get_current_user();
		$user_id      = $current_user->ID;

		// Insert version.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table requires direct query.
		$result = $wpdb->insert(
			$table_versions,
			array(
				'post_id'            => $post_id,
				'post_type'          => $post->post_type,
				'version_number'     => $version_number,
				'post_title'         => $post->post_title,
				'post_content'       => $post->post_content,
				'post_excerpt'       => $post->post_excerpt,
				'post_status'        => $post->post_status,
				'post_author'        => $post->post_author,
				'post_modified'      => $post->post_modified,
				'meta_data'          => $meta_data_serialized,
				'is_manual_snapshot' => $is_manual ? 1 : 0,
				'created_by'         => $user_id,
				'created_at'         => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%s' )
		);

		if ( $result ) {
			// Log the action.
			CMVRM_Logger::log_action( $post_id, null, $is_manual ? 'manual_snapshot' : 'auto_backup', $user_id, 'Version ' . $version_number . ' created' );

			// Clean up old versions if limit is reached.
			$this->cleanup_old_versions( $post_id );

			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Create manual snapshot via AJAX
	 */
	public function create_manual_snapshot() {
		check_ajax_referer( 'cmvrm_ajax_nonce', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID', 'content-media-revision-manager' ) ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			wp_send_json_error( array( 'message' => __( 'Post not found', 'content-media-revision-manager' ) ) );
		}

		$version_id = $this->create_version( $post_id, $post, true );

		if ( $version_id ) {
			wp_send_json_success(
				array(
					'message'    => __( 'Manual snapshot created successfully', 'content-media-revision-manager' ),
					'version_id' => $version_id,
				)
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to create snapshot', 'content-media-revision-manager' ) ) );
		}
	}

	/**
	 * Add manual snapshot button to editor
	 */
	public function add_manual_snapshot_button() {
		global $post;

		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( 'post' !== $screen->base ) {
			return;
		}
		?>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var snapshotButton = $('<button type="button" class="button cmvrm-snapshot-btn" style="margin-left: 10px;"><span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js( __( 'Save Snapshot', 'content-media-revision-manager' ) ); ?></button>');
			
			// Add to publish metabox
			if ($('#publish').length) {
				$('#publish').after(snapshotButton);
			} else if ($('#save-post').length) {
				$('#save-post').after(snapshotButton);
			}
			
			snapshotButton.on('click', function(e) {
				e.preventDefault();
				
				var $btn = $(this);
				$btn.prop('disabled', true).text('<?php echo esc_js( __( 'Saving...', 'content-media-revision-manager' ) ); ?>');
				
				// Trigger save first
				if (typeof wp !== 'undefined' && wp.autosave) {
					wp.autosave.server.triggerSave();
				}
				
				setTimeout(function() {
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'cmvrm_create_manual_snapshot',
							post_id: $('#post_ID').val(),
							nonce: '<?php echo esc_js( wp_create_nonce( 'cmvrm_ajax_nonce' ) ); ?>'
						},
						success: function(response) {
							if (response.success) {
								$btn.html('<span class="dashicons dashicons-yes" style="line-height: 1.6; color: #46b450;"></span> <?php echo esc_js( __( 'Snapshot Saved', 'content-media-revision-manager' ) ); ?>');
								setTimeout(function() {
									$btn.html('<span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js( __( 'Save Snapshot', 'content-media-revision-manager' ) ); ?>').prop('disabled', false);
								}, 2000);
							} else {
								alert(response.data.message || '<?php echo esc_js( __( 'Error creating snapshot', 'content-media-revision-manager' ) ); ?>');
								$btn.html('<span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js( __( 'Save Snapshot', 'content-media-revision-manager' ) ); ?>').prop('disabled', false);
							}
						},
						error: function() {
							alert('<?php echo esc_js( __( 'Error creating snapshot', 'content-media-revision-manager' ) ); ?>');
							$btn.html('<span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js( __( 'Save Snapshot', 'content-media-revision-manager' ) ); ?>').prop('disabled', false);
						}
					});
				}, 500);
			});
		});
		</script>
		<?php
	}

	/**
	 * Schedule auto backup
	 */
	private function schedule_auto_backup() {
		if ( ! wp_next_scheduled( 'cmvrm_auto_backup' ) ) {
			wp_schedule_event( time(), 'cmvrm_backup_interval', 'cmvrm_auto_backup' );
		}
	}

	/**
	 * Clean up old versions
	 *
	 * @param int $post_id Post ID.
	 */
	private function cleanup_old_versions( $post_id ) {
		global $wpdb;

		$settings     = get_option( 'cmvrm_settings', array() );
		$max_versions = isset( $settings['max_versions_per_post'] ) ? intval( $settings['max_versions_per_post'] ) : 50;

		$table_versions = $wpdb->prefix . 'cmvrm_versions';

		// Get count of versions.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table_versions}` WHERE post_id = %d",
				$post_id
			)
		);
		// phpcs:enable

		if ( $count > $max_versions ) {
			// Delete oldest versions, but keep manual snapshots.
			$versions_to_delete = $count - $max_versions;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM `{$table_versions}` 
					WHERE post_id = %d 
					AND is_manual_snapshot = 0 
					ORDER BY version_number ASC 
					LIMIT %d",
					$post_id,
					$versions_to_delete
				)
			);
			// phpcs:enable
		}
	}

	/**
	 * Get versions for a post
	 *
	 * @param int $post_id Post ID.
	 * @return array Array of version objects.
	 */
	public static function get_versions( $post_id ) {
		global $wpdb;

		$table_versions = $wpdb->prefix . 'cmvrm_versions';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table_versions}` 
				WHERE post_id = %d 
				ORDER BY version_number DESC",
				$post_id
			)
		);
		// phpcs:enable
	}

	/**
	 * Get the latest version for a post
	 *
	 * @param int $post_id Post ID.
	 * @return object|null Version object or null.
	 */
	public static function get_latest_version( $post_id ) {
		global $wpdb;

		$table_versions = $wpdb->prefix . 'cmvrm_versions';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table_versions}` 
				WHERE post_id = %d 
				ORDER BY version_number DESC 
				LIMIT 1",
				$post_id
			)
		);
		// phpcs:enable
	}

	/**
	 * Get a specific version
	 *
	 * @param int $version_id Version ID.
	 * @return object|null Version object or null.
	 */
	public static function get_version( $version_id ) {
		global $wpdb;

		$table_versions = $wpdb->prefix . 'cmvrm_versions';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table_versions}` WHERE id = %d",
				$version_id
			)
		);
		// phpcs:enable
	}
}

