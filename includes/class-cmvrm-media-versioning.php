<?php
/**
 * Media File Versioning Class
 */

if (!defined('ABSPATH')) {
    exit;
}

class CMVRM_Media_Versioning {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Hook into attachment update - this fires when metadata is updated
        add_filter('wp_update_attachment_metadata', array($this, 'handle_attachment_update'), 10, 2);
        
        // Hook into new attachment creation
        add_action('add_attachment', array($this, 'handle_new_attachment'), 10, 1);
        
        // Hook before file upload to save current version if replacing
        add_filter('wp_handle_upload_prefilter', array($this, 'check_file_replacement'), 10, 1);
        
        // Hook for scheduled versioning of new attachments
        add_action('cmvrm_version_new_attachment', array($this, 'version_new_attachment'), 10, 1);
    }
    
    /**
     * Check if file is being replaced (before upload)
     */
    public function check_file_replacement($file) {
        // Check if this is a replacement upload by checking for existing attachment with same name
        // Note: This is a pre-filter, so we can't get the attachment_id yet
        // We'll handle versioning in handle_attachment_update after the file is uploaded
        return $file;
    }
    
    /**
     * Handle attachment update - detect file replacement
     */
    public function handle_attachment_update($metadata, $attachment_id) {
        $attachment = get_post($attachment_id);
        
        if (!$attachment || $attachment->post_type !== 'attachment') {
            return $metadata;
        }
        
        // Get current file path
        $current_file = get_attached_file($attachment_id);
        
        if (!$current_file || !file_exists($current_file)) {
            return $metadata;
        }
        
        // Check if we've already versioned this update
        $just_versioned = get_post_meta($attachment_id, '_cmvrm_just_versioned', true);
        if ($just_versioned) {
            delete_post_meta($attachment_id, '_cmvrm_just_versioned');
            return $metadata;
        }
        
        // Get old metadata from database (before this update)
        global $wpdb;
        $old_metadata_serialized = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} 
            WHERE post_id = %d AND meta_key = '_wp_attachment_metadata' 
            ORDER BY meta_id DESC LIMIT 1 OFFSET 1",
            $attachment_id
        ));
        
        if ($old_metadata_serialized) {
            $old_metadata = maybe_unserialize($old_metadata_serialized);
            
            if ($old_metadata && isset($old_metadata['file'])) {
                $upload_dir = wp_upload_dir();
                $old_file = $upload_dir['basedir'] . '/' . $old_metadata['file'];
                
                // Check if old file exists and is different from current
                if (file_exists($old_file) && $old_file !== $current_file) {
                    // Check file sizes or hashes to confirm it's actually different
                    $old_size = filesize($old_file);
                    $new_size = filesize($current_file);
                    
                    if ($old_size !== $new_size || md5_file($old_file) !== md5_file($current_file)) {
                        // Create version of old file
                        $this->create_media_version($attachment_id, $old_file, $old_metadata);
                        // Mark that we've versioned to avoid duplicate
                        update_post_meta($attachment_id, '_cmvrm_just_versioned', true);
                    }
                }
            }
        }
        
        return $metadata;
    }
    
    /**
     * Handle new attachment
     */
    public function handle_new_attachment($attachment_id) {
        // Store initial version for new attachments after a short delay
        // to ensure metadata is saved
        wp_schedule_single_event(time() + 2, 'cmvrm_version_new_attachment', array($attachment_id));
    }
    
    /**
     * Version new attachment (called via scheduled event)
     */
    public function version_new_attachment($attachment_id) {
        $file = get_attached_file($attachment_id);
        if ($file && file_exists($file)) {
            $metadata = wp_get_attachment_metadata($attachment_id);
            if ($metadata) {
                $this->create_media_version($attachment_id, $file, $metadata);
            }
        }
    }
    
    /**
     * Create a version of a media file
     */
    public function create_media_version($attachment_id, $file_path, $metadata = null) {
        global $wpdb;
        
        if (!file_exists($file_path)) {
            return false;
        }
        
        // Get current version number
        $table_media_versions = $wpdb->prefix . 'cmvrm_media_versions';
        $current_version = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(version_number) FROM $table_media_versions WHERE attachment_id = %d",
            $attachment_id
        ));
        
        $version_number = intval($current_version) + 1;
        
        // Create versioning directory structure
        $upload_dir = wp_upload_dir();
        $versioning_dir = $upload_dir['basedir'] . '/' . CMVRM_UPLOADS_VERSIONING_DIR;
        $attachment_dir = $versioning_dir . '/' . $attachment_id;
        
        if (!file_exists($attachment_dir)) {
            wp_mkdir_p($attachment_dir);
        }
        
        // Generate versioned filename
        $file_info = pathinfo($file_path);
        $versioned_filename = $attachment_id . '_v' . $version_number . '_' . $file_info['basename'];
        $versioned_path = $attachment_dir . '/' . $versioned_filename;
        
        // Copy file to versioning directory
        if (!copy($file_path, $versioned_path)) {
            return false;
        }
        
        // Generate URL
        $versioned_url = $upload_dir['baseurl'] . '/' . CMVRM_UPLOADS_VERSIONING_DIR . '/' . $attachment_id . '/' . $versioned_filename;
        
        // Get file info
        $file_size = filesize($versioned_path);
        $mime_type = get_post_mime_type($attachment_id);
        $original_filename = basename($file_path);
        
        // Serialize metadata
        $meta_data_serialized = $metadata ? maybe_serialize($metadata) : '';
        
        // Get current user
        $current_user = wp_get_current_user();
        $user_id = $current_user->ID;
        
        // Insert version record
        $result = $wpdb->insert(
            $table_media_versions,
            array(
                'attachment_id' => $attachment_id,
                'version_number' => $version_number,
                'file_path' => $versioned_path,
                'file_url' => $versioned_url,
                'file_size' => $file_size,
                'mime_type' => $mime_type,
                'original_filename' => $original_filename,
                'meta_data' => $meta_data_serialized,
                'created_by' => $user_id,
                'created_at' => current_time('mysql')
            ),
            array('%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s')
        );
        
        if ($result) {
            // Log the action
            CMVRM_Logger::log_action(null, $attachment_id, 'media_version_created', $user_id, 'Version ' . $version_number . ' created');
            
            // Clean up old versions
            $this->cleanup_old_versions($attachment_id);
            
            return $wpdb->insert_id;
        }
        
        return false;
    }
    
    /**
     * Clean up old media versions
     */
    private function cleanup_old_versions($attachment_id) {
        global $wpdb;
        
        $settings = get_option('cmvrm_settings', array());
        $max_versions = isset($settings['max_versions_per_media']) ? intval($settings['max_versions_per_media']) : 20;
        
        $table_media_versions = $wpdb->prefix . 'cmvrm_media_versions';
        
        // Get count of versions
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_media_versions WHERE attachment_id = %d",
            $attachment_id
        ));
        
        if ($count > $max_versions) {
            // Get old versions to delete
            $old_versions = $wpdb->get_results($wpdb->prepare(
                "SELECT id, file_path FROM $table_media_versions 
                WHERE attachment_id = %d 
                ORDER BY version_number ASC 
                LIMIT %d",
                $attachment_id,
                $count - $max_versions
            ));
            
            foreach ($old_versions as $version) {
                // Delete file
                if (file_exists($version->file_path)) {
                    @unlink($version->file_path);
                }
                
                // Delete record
                $wpdb->delete($table_media_versions, array('id' => $version->id), array('%d'));
            }
        }
    }
    
    /**
     * Get versions for a media file
     */
    public static function get_versions($attachment_id) {
        global $wpdb;
        
        $table_media_versions = $wpdb->prefix . 'cmvrm_media_versions';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_media_versions 
            WHERE attachment_id = %d 
            ORDER BY version_number DESC",
            $attachment_id
        ));
    }
    
    /**
     * Get a specific media version
     */
    public static function get_version($version_id) {
        global $wpdb;
        
        $table_media_versions = $wpdb->prefix . 'cmvrm_media_versions';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_media_versions WHERE id = %d",
            $version_id
        ));
    }
}

