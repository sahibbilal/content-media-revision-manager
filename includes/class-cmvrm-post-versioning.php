<?php
/**
 * Post and Page Versioning Class
 */

if (!defined('ABSPATH')) {
    exit;
}

class CMVRM_Post_Versioning {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Hook into post save - use priority 99 to ensure all data is saved first (Gutenberg, ACF, etc.)
        add_action('save_post', array($this, 'save_post_version'), 99, 3);
        add_action('wp_insert_post', array($this, 'insert_post_version'), 99, 3);
        
        // Hook after REST API saves (Gutenberg editor uses REST API)
        add_action('rest_after_insert_post', array($this, 'save_post_version_rest'), 10, 3);
        
        // Also hook into ACF save if available
        if (function_exists('acf_get_setting')) {
            add_action('acf/save_post', array($this, 'save_post_version_acf'), 20);
        }
        
        // Add manual snapshot button to editor
        add_action('admin_footer', array($this, 'add_manual_snapshot_button'));
        add_action('wp_ajax_cmvrm_create_manual_snapshot', array($this, 'create_manual_snapshot'));
        
        // Schedule auto backup
        $this->schedule_auto_backup();
    }
    
    /**
     * Save post version after REST API save (Gutenberg editor)
     */
    public function save_post_version_rest($post, $request, $creating) {
        // Only version posts and pages
        if (!in_array($post->post_type, array('post', 'page'))) {
            return;
        }
        
        // Skip if this is a new post (handled by insert_post_version)
        if ($creating) {
            return;
        }
        
        // Check if auto backup is enabled
        $settings = get_option('cmvrm_settings', array());
        if (empty($settings['auto_backup_enabled'])) {
            return;
        }
        
        // Check if we already created a version in this request
        if (get_transient('cmvrm_versioned_' . $post->ID)) {
            return;
        }
        
        // Refresh post to get latest content
        $post = get_post($post->ID);
        if ($post) {
            // Mark that we're versioning this post
            set_transient('cmvrm_versioned_' . $post->ID, true, 5);
            
            // Check if content changed
            $last_version = self::get_latest_version($post->ID);
            $should_version = true;
            
            if ($last_version) {
                // Get current featured image
                $current_thumbnail_id = get_post_thumbnail_id($post->ID);
                
                // Get featured image from last version
                $last_meta = maybe_unserialize($last_version->meta_data);
                $last_thumbnail_id = isset($last_meta['_thumbnail_id']) ? $last_meta['_thumbnail_id'] : null;
                // Handle if it's stored as array
                if (is_array($last_thumbnail_id) && !empty($last_thumbnail_id)) {
                    $last_thumbnail_id = $last_thumbnail_id[0];
                }
                
                $content_changed = (
                    $last_version->post_title !== $post->post_title ||
                    $last_version->post_content !== $post->post_content ||
                    $last_version->post_excerpt !== $post->post_excerpt ||
                    $last_version->post_status !== $post->post_status ||
                    $current_thumbnail_id != $last_thumbnail_id
                );
                
                if (!$content_changed) {
                    // Check time interval
                    $interval = isset($settings['auto_backup_interval']) ? intval($settings['auto_backup_interval']) : 15;
                    $last_backup_time = get_post_meta($post->ID, '_cmvrm_last_backup_time', true);
                    $current_time = current_time('timestamp');
                    
                    if ($last_backup_time && ($current_time - intval($last_backup_time)) < ($interval * 60)) {
                        $should_version = false;
                    }
                }
            }
            
            if ($should_version) {
                $this->create_version($post->ID, $post, false);
                update_post_meta($post->ID, '_cmvrm_last_backup_time', current_time('timestamp'));
            }
        }
    }
    
    /**
     * Save post version after ACF fields are saved
     * ACF hook passes post_id as first parameter
     */
    public function save_post_version_acf($post_id) {
        // Skip if not a post/page
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, array('post', 'page'))) {
            return;
        }
        
        // Skip autosaves
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Check if auto backup is enabled
        $settings = get_option('cmvrm_settings', array());
        if (empty($settings['auto_backup_enabled'])) {
            return;
        }
        
        // Check if we already created a version in this request (to avoid duplicates)
        if (get_transient('cmvrm_versioned_' . $post_id)) {
            return;
        }
        
        // Refresh post object to get latest content including ACF fields
        $post = get_post($post_id);
        if ($post) {
            // Mark that we're versioning this post
            set_transient('cmvrm_versioned_' . $post_id, true, 5);
            
            // Check if content changed compared to last version
            $last_version = self::get_latest_version($post_id);
            $should_version = true;
            
            if ($last_version) {
                // Get current featured image
                $current_thumbnail_id = get_post_thumbnail_id($post_id);
                
                // Get featured image from last version
                $last_meta = maybe_unserialize($last_version->meta_data);
                $last_thumbnail_id = isset($last_meta['_thumbnail_id']) ? $last_meta['_thumbnail_id'] : null;
                // Handle if it's stored as array
                if (is_array($last_thumbnail_id) && !empty($last_thumbnail_id)) {
                    $last_thumbnail_id = $last_thumbnail_id[0];
                }
                
                $content_changed = (
                    $last_version->post_title !== $post->post_title ||
                    $last_version->post_content !== $post->post_content ||
                    $last_version->post_excerpt !== $post->post_excerpt ||
                    $last_version->post_status !== $post->post_status ||
                    $current_thumbnail_id != $last_thumbnail_id
                );
                
                if (!$content_changed) {
                    // Check time interval
                    $interval = isset($settings['auto_backup_interval']) ? intval($settings['auto_backup_interval']) : 15;
                    $last_backup_time = get_post_meta($post_id, '_cmvrm_last_backup_time', true);
                    $current_time = current_time('timestamp');
                    
                    if ($last_backup_time && ($current_time - intval($last_backup_time)) < ($interval * 60)) {
                        $should_version = false;
                    }
                }
            }
            
            if ($should_version) {
                $this->create_version($post_id, $post, false);
                update_post_meta($post_id, '_cmvrm_last_backup_time', current_time('timestamp'));
            }
        }
    }
    
    /**
     * Save post version on post save
     */
    public function save_post_version($post_id, $post, $update) {
        // Skip autosaves and revisions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        if (wp_is_post_revision($post)) {
            return;
        }
        
        // Only version posts and pages
        if (!in_array($post->post_type, array('post', 'page'))) {
            return;
        }
        
        // Check if auto backup is enabled
        $settings = get_option('cmvrm_settings', array());
        if (empty($settings['auto_backup_enabled'])) {
            return;
        }
        
        // Refresh post object to ensure we have the latest content (important for Gutenberg)
        $post = get_post($post_id);
        if (!$post) {
            return;
        }
        
        // Check if we already created a version in this request (to avoid duplicates)
        if (get_transient('cmvrm_versioned_' . $post_id)) {
            return;
        }
        
        // Check if content actually changed by comparing with last version
        $should_version = true;
        if ($update) {
            $last_version = self::get_latest_version($post_id);
            
            if ($last_version) {
                // Get current featured image
                $current_thumbnail_id = get_post_thumbnail_id($post_id);
                
                // Get featured image from last version
                $last_meta = maybe_unserialize($last_version->meta_data);
                $last_thumbnail_id = isset($last_meta['_thumbnail_id']) ? $last_meta['_thumbnail_id'] : null;
                // Handle if it's stored as array
                if (is_array($last_thumbnail_id) && !empty($last_thumbnail_id)) {
                    $last_thumbnail_id = $last_thumbnail_id[0];
                }
                
                // Compare content to see if anything changed (including featured image)
                $content_changed = (
                    $last_version->post_title !== $post->post_title ||
                    $last_version->post_content !== $post->post_content ||
                    $last_version->post_excerpt !== $post->post_excerpt ||
                    $last_version->post_status !== $post->post_status ||
                    $current_thumbnail_id != $last_thumbnail_id
                );
                
                if (!$content_changed) {
                    // Content hasn't changed, check time interval
                    $interval = isset($settings['auto_backup_interval']) ? intval($settings['auto_backup_interval']) : 15;
                    $last_backup_time = get_post_meta($post_id, '_cmvrm_last_backup_time', true);
                    $current_time = current_time('timestamp');
                    
                    if ($last_backup_time && ($current_time - intval($last_backup_time)) < ($interval * 60)) {
                        $should_version = false;
                    }
                }
                // If content changed, always create version regardless of time
            }
        }
        
        // Save version if needed
        if ($should_version) {
            // Mark that we're versioning this post to avoid duplicates
            set_transient('cmvrm_versioned_' . $post_id, true, 5);
            
            $this->create_version($post_id, $post, false);
            
            // Update last backup time
            if ($update) {
                update_post_meta($post_id, '_cmvrm_last_backup_time', current_time('timestamp'));
            }
        }
    }
    
    /**
     * Insert post version on new post
     */
    public function insert_post_version($post_id, $post, $update) {
        if ($update) {
            return; // Already handled by save_post
        }
        
        // Only version posts and pages
        if (!in_array($post->post_type, array('post', 'page'))) {
            return;
        }
        
        // Save initial version
        $this->create_version($post_id, $post, false);
    }
    
    /**
     * Create a version of a post
     */
    public function create_version($post_id, $post = null, $is_manual = false) {
        global $wpdb;
        
        if (!$post) {
            $post = get_post($post_id);
        }
        
        if (!$post) {
            return false;
        }
        
        // Get current version number
        $table_versions = $wpdb->prefix . 'cmvrm_versions';
        $current_version = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(version_number) FROM $table_versions WHERE post_id = %d",
            $post_id
        ));
        
        $version_number = intval($current_version) + 1;
        
        // Get all post meta - including ACF fields and all custom fields
        // Use get_post_meta without key to get all meta keys
        global $wpdb;
        $meta_query = $wpdb->prepare(
            "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d",
            $post_id
        );
        $all_meta = $wpdb->get_results($meta_query);
        
        // Build comprehensive meta array
        $meta_data = array();
        foreach ($all_meta as $meta) {
            // Store all meta, including ACF fields (which may or may not start with _)
            $meta_key = $meta->meta_key;
            $meta_value = maybe_unserialize($meta->meta_value);
            
            // Handle multiple values for the same key
            if (isset($meta_data[$meta_key])) {
                if (!is_array($meta_data[$meta_key])) {
                    $meta_data[$meta_key] = array($meta_data[$meta_key]);
                }
                $meta_data[$meta_key][] = $meta_value;
            } else {
                $meta_data[$meta_key] = $meta_value;
            }
        }
        
        $meta_data_serialized = maybe_serialize($meta_data);
        
        // Get current user
        $current_user = wp_get_current_user();
        $user_id = $current_user->ID;
        
        // Insert version
        $result = $wpdb->insert(
            $table_versions,
            array(
                'post_id' => $post_id,
                'post_type' => $post->post_type,
                'version_number' => $version_number,
                'post_title' => $post->post_title,
                'post_content' => $post->post_content,
                'post_excerpt' => $post->post_excerpt,
                'post_status' => $post->post_status,
                'post_author' => $post->post_author,
                'post_modified' => $post->post_modified,
                'meta_data' => $meta_data_serialized,
                'is_manual_snapshot' => $is_manual ? 1 : 0,
                'created_by' => $user_id,
                'created_at' => current_time('mysql')
            ),
            array('%d', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%s')
        );
        
        if ($result) {
            // Log the action
            CMVRM_Logger::log_action($post_id, null, $is_manual ? 'manual_snapshot' : 'auto_backup', $user_id, 'Version ' . $version_number . ' created');
            
            // Clean up old versions if limit is reached
            $this->cleanup_old_versions($post_id);
            
            return $wpdb->insert_id;
        }
        
        return false;
    }
    
    /**
     * Create manual snapshot via AJAX
     */
    public function create_manual_snapshot() {
        check_ajax_referer('cmvrm_ajax_nonce', 'nonce');
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(array('message' => __('Invalid post ID', 'content-media-revision-manager')));
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('message' => __('Post not found', 'content-media-revision-manager')));
        }
        
        $version_id = $this->create_version($post_id, $post, true);
        
        if ($version_id) {
            wp_send_json_success(array(
                'message' => __('Manual snapshot created successfully', 'content-media-revision-manager'),
                'version_id' => $version_id
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to create snapshot', 'content-media-revision-manager')));
        }
    }
    
    /**
     * Add manual snapshot button to editor
     */
    public function add_manual_snapshot_button() {
        global $post;
        
        if (!$post || !in_array($post->post_type, array('post', 'page'))) {
            return;
        }
        
        $screen = get_current_screen();
        if ($screen->base !== 'post') {
            return;
        }
        ?>
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            var snapshotButton = $('<button type="button" class="button cmvrm-snapshot-btn" style="margin-left: 10px;"><span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js(__('Save Snapshot', 'content-media-revision-manager')); ?></button>');
            
            // Add to publish metabox
            if ($('#publish').length) {
                $('#publish').after(snapshotButton);
            } else if ($('#save-post').length) {
                $('#save-post').after(snapshotButton);
            }
            
            snapshotButton.on('click', function(e) {
                e.preventDefault();
                
                var $btn = $(this);
                $btn.prop('disabled', true).text('<?php echo esc_js(__('Saving...', 'content-media-revision-manager')); ?>');
                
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
                            nonce: '<?php echo wp_create_nonce('cmvrm_ajax_nonce'); ?>'
                        },
                        success: function(response) {
                            if (response.success) {
                                $btn.html('<span class="dashicons dashicons-yes" style="line-height: 1.6; color: #46b450;"></span> <?php echo esc_js(__('Snapshot Saved', 'content-media-revision-manager')); ?>');
                                setTimeout(function() {
                                    $btn.html('<span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js(__('Save Snapshot', 'content-media-revision-manager')); ?>').prop('disabled', false);
                                }, 2000);
                            } else {
                                alert(response.data.message || '<?php echo esc_js(__('Error creating snapshot', 'content-media-revision-manager')); ?>');
                                $btn.html('<span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js(__('Save Snapshot', 'content-media-revision-manager')); ?>').prop('disabled', false);
                            }
                        },
                        error: function() {
                            alert('<?php echo esc_js(__('Error creating snapshot', 'content-media-revision-manager')); ?>');
                            $btn.html('<span class="dashicons dashicons-camera-alt" style="line-height: 1.6;"></span> <?php echo esc_js(__('Save Snapshot', 'content-media-revision-manager')); ?>').prop('disabled', false);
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
        if (!wp_next_scheduled('cmvrm_auto_backup')) {
            wp_schedule_event(time(), 'cmvrm_backup_interval', 'cmvrm_auto_backup');
        }
    }
    
    /**
     * Clean up old versions
     */
    private function cleanup_old_versions($post_id) {
        global $wpdb;
        
        $settings = get_option('cmvrm_settings', array());
        $max_versions = isset($settings['max_versions_per_post']) ? intval($settings['max_versions_per_post']) : 50;
        
        $table_versions = $wpdb->prefix . 'cmvrm_versions';
        
        // Get count of versions
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_versions WHERE post_id = %d",
            $post_id
        ));
        
        if ($count > $max_versions) {
            // Delete oldest versions, but keep manual snapshots
            $versions_to_delete = $count - $max_versions;
            
            $wpdb->query($wpdb->prepare(
                "DELETE FROM $table_versions 
                WHERE post_id = %d 
                AND is_manual_snapshot = 0 
                ORDER BY version_number ASC 
                LIMIT %d",
                $post_id,
                $versions_to_delete
            ));
        }
    }
    
    /**
     * Get versions for a post
     */
    public static function get_versions($post_id) {
        global $wpdb;
        
        $table_versions = $wpdb->prefix . 'cmvrm_versions';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_versions 
            WHERE post_id = %d 
            ORDER BY version_number DESC",
            $post_id
        ));
    }
    
    /**
     * Get the latest version for a post
     */
    public static function get_latest_version($post_id) {
        global $wpdb;
        
        $table_versions = $wpdb->prefix . 'cmvrm_versions';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_versions 
            WHERE post_id = %d 
            ORDER BY version_number DESC 
            LIMIT 1",
            $post_id
        ));
    }
    
    /**
     * Get a specific version
     */
    public static function get_version($version_id) {
        global $wpdb;
        
        $table_versions = $wpdb->prefix . 'cmvrm_versions';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_versions WHERE id = %d",
            $version_id
        ));
    }
}

