<?php
/**
 * Rollback Class
 */

if (!defined('ABSPATH')) {
    exit;
}

class CMVRM_Rollback {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // AJAX handlers
        add_action('wp_ajax_cmvrm_rollback_post', array($this, 'rollback_post'));
        add_action('wp_ajax_cmvrm_rollback_media', array($this, 'rollback_media'));
    }
    
    /**
     * Rollback a post to a specific version
     */
    public function rollback_post() {
        check_ajax_referer('cmvrm_ajax_nonce', 'nonce');
        
        $version_id = isset($_POST['version_id']) ? intval($_POST['version_id']) : 0;
        
        if (!$version_id) {
            wp_send_json_error(array('message' => __('Invalid version ID', 'content-media-revision-manager')));
        }
        
        $version = CMVRM_Post_Versioning::get_version($version_id);
        
        if (!$version) {
            wp_send_json_error(array('message' => __('Version not found', 'content-media-revision-manager')));
        }
        
        $post_id = $version->post_id;
        
        // Check permissions
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => __('You do not have permission to edit this post', 'content-media-revision-manager')));
        }
        
        // Get current post
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('message' => __('Post not found', 'content-media-revision-manager')));
        }
        
        // Create a backup of current version before rollback
        CMVRM_Post_Versioning::get_instance()->create_version($post_id, $post, false);
        
        // Restore version data
        $post_data = array(
            'ID' => $post_id,
            'post_title' => $version->post_title,
            'post_content' => $version->post_content,
            'post_excerpt' => $version->post_excerpt,
            'post_status' => $version->post_status
        );
        
        // Update post
        $result = wp_update_post($post_data);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        // Restore meta data - including ACF fields and featured image
        if (!empty($version->meta_data)) {
            $meta_data = maybe_unserialize($version->meta_data);
            if (is_array($meta_data)) {
                // Delete all existing meta first (except our internal meta)
                $exclude_keys = array('_cmvrm_last_backup_time', '_edit_lock', '_edit_last');
                
                foreach ($meta_data as $key => $values) {
                    // Skip our internal versioning meta
                    if (strpos($key, '_cmvrm_') === 0) {
                        continue;
                    }
                    
                    // Delete existing meta
                    delete_post_meta($post_id, $key);
                    
                    // Restore meta value(s)
                    if (is_array($values) && !empty($values)) {
                        // Check if it's a single value stored as array or multiple values
                        // ACF fields are typically single values, but WordPress can have multiple
                        foreach ($values as $value) {
                            add_post_meta($post_id, $key, $value);
                        }
                    } else {
                        // Single value
                        add_post_meta($post_id, $key, $values);
                    }
                }
                
                // Explicitly restore featured image if it exists in the version
                if (isset($meta_data['_thumbnail_id'])) {
                    $thumbnail_id = $meta_data['_thumbnail_id'];
                    // Handle if it's stored as array
                    if (is_array($thumbnail_id) && !empty($thumbnail_id)) {
                        $thumbnail_id = $thumbnail_id[0];
                    }
                    
                    if ($thumbnail_id) {
                        // Use set_post_thumbnail to properly set the featured image
                        set_post_thumbnail($post_id, intval($thumbnail_id));
                    } else {
                        // If thumbnail_id is empty, remove featured image
                        delete_post_thumbnail($post_id);
                    }
                }
                
                // Trigger ACF update if ACF is active
                if (function_exists('acf_get_store')) {
                    // Clear ACF cache for this post
                    acf_get_store('field-groups')->reset();
                    acf_get_store('fields')->reset();
                }
            }
        }
        
        // Log the rollback
        $current_user = wp_get_current_user();
        CMVRM_Logger::log_action($post_id, null, 'rollback', $current_user->ID, 'Rolled back to version ' . $version->version_number);
        
        wp_send_json_success(array(
            'message' => __('Post rolled back successfully', 'content-media-revision-manager'),
            'redirect' => get_edit_post_link($post_id, 'raw')
        ));
    }
    
    /**
     * Rollback a media file to a specific version
     */
    public function rollback_media() {
        check_ajax_referer('cmvrm_ajax_nonce', 'nonce');
        
        $version_id = isset($_POST['version_id']) ? intval($_POST['version_id']) : 0;
        
        if (!$version_id) {
            wp_send_json_error(array('message' => __('Invalid version ID', 'content-media-revision-manager')));
        }
        
        $version = CMVRM_Media_Versioning::get_version($version_id);
        
        if (!$version) {
            wp_send_json_error(array('message' => __('Version not found', 'content-media-revision-manager')));
        }
        
        $attachment_id = $version->attachment_id;
        
        // Check permissions
        if (!current_user_can('edit_post', $attachment_id)) {
            wp_send_json_error(array('message' => __('You do not have permission to edit this media', 'content-media-revision-manager')));
        }
        
        // Check if version file exists
        if (!file_exists($version->file_path)) {
            wp_send_json_error(array('message' => __('Version file not found', 'content-media-revision-manager')));
        }
        
        // Get current file
        $current_file = get_attached_file($attachment_id);
        
        // Create backup of current version
        if ($current_file && file_exists($current_file)) {
            CMVRM_Media_Versioning::get_instance()->create_media_version($attachment_id, $current_file, wp_get_attachment_metadata($attachment_id));
        }
        
        // Copy version file to current location
        $upload_dir = wp_upload_dir();
        $new_file_path = $upload_dir['basedir'] . '/' . get_post_meta($attachment_id, '_wp_attached_file', true);
        $new_file_dir = dirname($new_file_path);
        
        if (!file_exists($new_file_dir)) {
            wp_mkdir_p($new_file_dir);
        }
        
        if (!copy($version->file_path, $new_file_path)) {
            wp_send_json_error(array('message' => __('Failed to restore file', 'content-media-revision-manager')));
        }
        
        // Update attachment metadata
        $metadata = !empty($version->meta_data) ? maybe_unserialize($version->meta_data) : null;
        if ($metadata) {
            wp_update_attachment_metadata($attachment_id, $metadata);
        }
        
        // Regenerate thumbnails if needed
        if (function_exists('wp_generate_attachment_metadata')) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            $new_metadata = wp_generate_attachment_metadata($attachment_id, $new_file_path);
            wp_update_attachment_metadata($attachment_id, $new_metadata);
        }
        
        // Log the rollback
        $current_user = wp_get_current_user();
        CMVRM_Logger::log_action(null, $attachment_id, 'media_rollback', $current_user->ID, 'Rolled back to version ' . $version->version_number);
        
        wp_send_json_success(array(
            'message' => __('Media file rolled back successfully', 'content-media-revision-manager')
        ));
    }
}

