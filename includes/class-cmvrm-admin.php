<?php
/**
 * Admin Interface Class
 */

if (!defined('ABSPATH')) {
    exit;
}

class CMVRM_Admin {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Add admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Add meta box to post editor
        add_action('add_meta_boxes', array($this, 'add_version_meta_box'));
        
        // Add version history to media library
        add_filter('attachment_fields_to_edit', array($this, 'add_media_version_field'), 10, 2);
        
        // Enqueue scripts and styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Add settings link to plugin page
        add_filter('plugin_action_links_' . plugin_basename(CMVRM_PLUGIN_FILE), array($this, 'add_settings_link'));
        
        // Add screen options
        add_filter('set-screen-option', array($this, 'set_screen_option'), 10, 3);
    }
    
    /**
     * Set screen option
     */
    public function set_screen_option($status, $option, $value) {
        if ('cmvrm_logs_per_page' === $option) {
            return $value;
        }
        return $status;
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Version Manager', 'content-media-revision-manager'),
            __('Version Manager', 'content-media-revision-manager'),
            'manage_options',
            'cmvrm-version-manager',
            array($this, 'render_main_page'),
            'dashicons-backup',
            30
        );
        
        add_submenu_page(
            'cmvrm-version-manager',
            __('Settings', 'content-media-revision-manager'),
            __('Settings', 'content-media-revision-manager'),
            'manage_options',
            'cmvrm-settings',
            array($this, 'render_settings_page')
        );
        
        add_submenu_page(
            'cmvrm-version-manager',
            __('Activity Logs', 'content-media-revision-manager'),
            __('Activity Logs', 'content-media-revision-manager'),
            'manage_options',
            'cmvrm-logs',
            array($this, 'render_logs_page')
        );
    }
    
    /**
     * Add version meta box to post editor
     */
    public function add_version_meta_box() {
        $post_types = array('post', 'page');
        
        foreach ($post_types as $post_type) {
            add_meta_box(
                'cmvrm_version_history',
                __('Version History', 'content-media-revision-manager'),
                array($this, 'render_version_meta_box'),
                $post_type,
                'side',
                'default'
            );
        }
    }
    
    /**
     * Render version meta box
     */
    public function render_version_meta_box($post) {
        $versions = CMVRM_Post_Versioning::get_versions($post->ID);
        
        if (empty($versions)) {
            echo '<p>' . __('No versions found.', 'content-media-revision-manager') . '</p>';
            return;
        }
        
        echo '<div class="cmvrm-version-list">';
        echo '<ul style="list-style: none; padding: 0; margin: 0;">';
        
        foreach ($versions as $version) {
            $user = get_userdata($version->created_by);
            $user_name = $user ? $user->display_name : __('Unknown', 'content-media-revision-manager');
            $date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($version->created_at));
            $is_manual = $version->is_manual_snapshot ? ' <span class="dashicons dashicons-camera-alt" title="' . esc_attr__('Manual Snapshot', 'content-media-revision-manager') . '"></span>' : '';
            
            echo '<li style="padding: 8px 0; border-bottom: 1px solid #eee;">';
            echo '<strong>v' . $version->version_number . '</strong>' . $is_manual . '<br>';
            echo '<small>' . sprintf(__('By %s on %s', 'content-media-revision-manager'), $user_name, $date) . '</small><br>';
            echo '<a href="' . admin_url('admin.php?page=cmvrm-version-manager&post_id=' . $post->ID . '&version_id=' . $version->id) . '" class="button button-small">' . __('View', 'content-media-revision-manager') . '</a>';
            echo '</li>';
        }
        
        echo '</ul>';
        echo '</div>';
        echo '<p><a href="' . admin_url('admin.php?page=cmvrm-version-manager&post_id=' . $post->ID) . '" class="button">' . __('View All Versions', 'content-media-revision-manager') . '</a></p>';
    }
    
    /**
     * Add media version field
     */
    public function add_media_version_field($fields, $post) {
        if ($post->post_type !== 'attachment') {
            return $fields;
        }
        
        $versions = CMVRM_Media_Versioning::get_versions($post->ID);
        $version_count = count($versions);
        
        $fields['cmvrm_versions'] = array(
            'label' => __('Versions', 'content-media-revision-manager'),
            'input' => 'html',
            'html' => '<p>' . sprintf(_n('%d version', '%d versions', $version_count, 'content-media-revision-manager'), $version_count) . 
                     ' <a href="' . admin_url('admin.php?page=cmvrm-version-manager&attachment_id=' . $post->ID) . '">' . __('View History', 'content-media-revision-manager') . '</a></p>'
        );
        
        return $fields;
    }
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts($hook) {
        // Only load on our pages
        if (strpos($hook, 'cmvrm') === false && $hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }
        
        wp_enqueue_style(
            'cmvrm-admin-style',
            CMVRM_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            CMVRM_VERSION
        );
        
        wp_enqueue_script(
            'cmvrm-admin-script',
            CMVRM_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            CMVRM_VERSION,
            true
        );
        
        wp_localize_script('cmvrm-admin-script', 'cmvrmData', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cmvrm_ajax_nonce'),
            'strings' => array(
                'confirmRollback' => __('Are you sure you want to rollback to this version?', 'content-media-revision-manager'),
                'rollbackSuccess' => __('Rolled back successfully!', 'content-media-revision-manager'),
                'rollbackError' => __('Error rolling back. Please try again.', 'content-media-revision-manager')
            )
        ));
    }
    
    /**
     * Add settings link to plugin page
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=cmvrm-settings') . '">' . __('Settings', 'content-media-revision-manager') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
    
    /**
     * Render main version manager page
     */
    public function render_main_page() {
        $post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;
        $attachment_id = isset($_GET['attachment_id']) ? intval($_GET['attachment_id']) : 0;
        $version_id = isset($_GET['version_id']) ? intval($_GET['version_id']) : 0;
        
        if ($post_id) {
            $this->render_post_versions_page($post_id, $version_id);
        } elseif ($attachment_id) {
            $this->render_media_versions_page($attachment_id);
        } else {
            $this->render_dashboard_page();
        }
    }
    
    /**
     * Render dashboard page
     */
    private function render_dashboard_page() {
        global $wpdb;
        
        $table_versions = $wpdb->prefix . 'cmvrm_versions';
        $table_media_versions = $wpdb->prefix . 'cmvrm_media_versions';
        $table_logs = $wpdb->prefix . 'cmvrm_logs';
        
        $total_post_versions = $wpdb->get_var("SELECT COUNT(*) FROM $table_versions");
        $total_media_versions = $wpdb->get_var("SELECT COUNT(*) FROM $table_media_versions");
        $total_logs = $wpdb->get_var("SELECT COUNT(*) FROM $table_logs");
        
        $settings = get_option('cmvrm_settings', array());
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div class="cmvrm-dashboard">
                <div class="cmvrm-stats">
                    <div class="cmvrm-stat-box">
                        <h3><?php echo number_format($total_post_versions); ?></h3>
                        <p><?php _e('Post/Page Versions', 'content-media-revision-manager'); ?></p>
                    </div>
                    <div class="cmvrm-stat-box">
                        <h3><?php echo number_format($total_media_versions); ?></h3>
                        <p><?php _e('Media Versions', 'content-media-revision-manager'); ?></p>
                    </div>
                    <div class="cmvrm-stat-box">
                        <h3><?php echo number_format($total_logs); ?></h3>
                        <p><?php _e('Activity Logs', 'content-media-revision-manager'); ?></p>
                    </div>
                </div>
                
                <div class="cmvrm-settings-summary">
                    <h2><?php _e('Current Settings', 'content-media-revision-manager'); ?></h2>
                    <ul>
                        <li><strong><?php _e('Auto Backup:', 'content-media-revision-manager'); ?></strong> 
                            <?php echo !empty($settings['auto_backup_enabled']) ? __('Enabled', 'content-media-revision-manager') : __('Disabled', 'content-media-revision-manager'); ?>
                        </li>
                        <li><strong><?php _e('Backup Interval:', 'content-media-revision-manager'); ?></strong> 
                            <?php echo isset($settings['auto_backup_interval']) ? $settings['auto_backup_interval'] . ' ' . __('minutes', 'content-media-revision-manager') : '15 ' . __('minutes', 'content-media-revision-manager'); ?>
                        </li>
                        <li><strong><?php _e('Max Versions per Post:', 'content-media-revision-manager'); ?></strong> 
                            <?php echo isset($settings['max_versions_per_post']) ? $settings['max_versions_per_post'] : '50'; ?>
                        </li>
                        <li><strong><?php _e('Max Versions per Media:', 'content-media-revision-manager'); ?></strong> 
                            <?php echo isset($settings['max_versions_per_media']) ? $settings['max_versions_per_media'] : '20'; ?>
                        </li>
                    </ul>
                    <p><a href="<?php echo admin_url('admin.php?page=cmvrm-settings'); ?>" class="button button-primary"><?php _e('Configure Settings', 'content-media-revision-manager'); ?></a></p>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render post versions page
     */
    private function render_post_versions_page($post_id, $selected_version_id = 0) {
        $post = get_post($post_id);
        if (!$post) {
            wp_die(__('Post not found', 'content-media-revision-manager'));
        }
        
        $versions = CMVRM_Post_Versioning::get_versions($post_id);
        $current_version = $selected_version_id ? CMVRM_Post_Versioning::get_version($selected_version_id) : null;
        ?>
        <div class="wrap">
            <h1>
                <?php _e('Version History', 'content-media-revision-manager'); ?>
                <a href="<?php echo get_edit_post_link($post_id); ?>" class="page-title-action"><?php _e('Edit Post', 'content-media-revision-manager'); ?></a>
            </h1>
            
            <div class="cmvrm-version-manager">
                <div class="cmvrm-version-list-panel">
                    <h2><?php echo esc_html($post->post_title); ?></h2>
                    <ul class="cmvrm-version-list">
                        <?php foreach ($versions as $version): ?>
                            <?php
                            $user = get_userdata($version->created_by);
                            $user_name = $user ? $user->display_name : __('Unknown', 'content-media-revision-manager');
                            $date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($version->created_at));
                            $is_selected = $selected_version_id && $version->id == $selected_version_id;
                            $is_manual = $version->is_manual_snapshot;
                            ?>
                            <li class="cmvrm-version-item <?php echo $is_selected ? 'active' : ''; ?>">
                                <div class="version-header">
                                    <strong>v<?php echo $version->version_number; ?></strong>
                                    <?php if ($is_manual): ?>
                                        <span class="dashicons dashicons-camera-alt" title="<?php esc_attr_e('Manual Snapshot', 'content-media-revision-manager'); ?>"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="version-meta">
                                    <small><?php echo esc_html($user_name); ?> - <?php echo esc_html($date); ?></small>
                                </div>
                                <div class="version-actions">
                                    <a href="<?php echo admin_url('admin.php?page=cmvrm-version-manager&post_id=' . $post_id . '&version_id=' . $version->id); ?>" class="button button-small"><?php _e('View', 'content-media-revision-manager'); ?></a>
                                    <?php if ($version->id != $versions[0]->id): ?>
                                        <button class="button button-small cmvrm-rollback-btn" data-version-id="<?php echo $version->id; ?>" data-type="post"><?php _e('Rollback', 'content-media-revision-manager'); ?></button>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <div class="cmvrm-version-detail-panel">
                    <?php if ($current_version): ?>
                        <?php
                        $user = get_userdata($current_version->created_by);
                        $user_name = $user ? $user->display_name : __('Unknown', 'content-media-revision-manager');
                        ?>
                        <h2><?php printf(__('Version %d', 'content-media-revision-manager'), $current_version->version_number); ?></h2>
                        <div class="version-info">
                            <p><strong><?php _e('Created by:', 'content-media-revision-manager'); ?></strong> <?php echo esc_html($user_name); ?></p>
                            <p><strong><?php _e('Created on:', 'content-media-revision-manager'); ?></strong> <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($current_version->created_at))); ?></p>
                            <?php if ($current_version->is_manual_snapshot): ?>
                                <p><span class="dashicons dashicons-camera-alt"></span> <?php _e('Manual Snapshot', 'content-media-revision-manager'); ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <div class="version-content">
                            <h3><?php _e('Title', 'content-media-revision-manager'); ?></h3>
                            <div class="version-field"><?php echo esc_html($current_version->post_title); ?></div>
                            
                            <?php
                            // Display featured image if available
                            $version_meta = maybe_unserialize($current_version->meta_data);
                            $thumbnail_id = null;
                            if (isset($version_meta['_thumbnail_id'])) {
                                $thumbnail_id = $version_meta['_thumbnail_id'];
                                // Handle if it's stored as array
                                if (is_array($thumbnail_id) && !empty($thumbnail_id)) {
                                    $thumbnail_id = $thumbnail_id[0];
                                }
                            }
                            
                            if ($thumbnail_id):
                                $thumbnail_url = wp_get_attachment_image_url($thumbnail_id, 'medium');
                                $thumbnail_full = wp_get_attachment_image_url($thumbnail_id, 'full');
                                if ($thumbnail_url):
                            ?>
                                <h3><?php _e('Featured Image', 'content-media-revision-manager'); ?></h3>
                                <div class="version-field version-featured-image">
                                    <a href="<?php echo esc_url($thumbnail_full); ?>" target="_blank">
                                        <img src="<?php echo esc_url($thumbnail_url); ?>" alt="<?php esc_attr_e('Featured Image', 'content-media-revision-manager'); ?>" style="max-width: 300px; height: auto;">
                                    </a>
                                    <p><small><?php printf(__('Attachment ID: %d', 'content-media-revision-manager'), $thumbnail_id); ?></small></p>
                                </div>
                            <?php
                                endif;
                            endif;
                            ?>
                            
                            <h3><?php _e('Content', 'content-media-revision-manager'); ?></h3>
                            <div class="version-field"><?php echo wp_kses_post(wpautop($current_version->post_content)); ?></div>
                            
                            <?php if ($current_version->post_excerpt): ?>
                                <h3><?php _e('Excerpt', 'content-media-revision-manager'); ?></h3>
                                <div class="version-field"><?php echo esc_html($current_version->post_excerpt); ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($versions[0]->id != $current_version->id): ?>
                            <div class="version-actions-panel">
                                <button class="button button-primary cmvrm-rollback-btn" data-version-id="<?php echo $current_version->id; ?>" data-type="post"><?php _e('Rollback to This Version', 'content-media-revision-manager'); ?></button>
                                <a href="<?php echo admin_url('admin.php?page=cmvrm-version-manager&post_id=' . $post_id . '&version_id=' . $current_version->id . '&compare=' . $versions[0]->id); ?>" class="button"><?php _e('Compare with Current', 'content-media-revision-manager'); ?></a>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p><?php _e('Select a version to view details', 'content-media-revision-manager'); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php
            // Show diff if comparing
            if (isset($_GET['compare']) && $current_version) {
                $compare_version_id = intval($_GET['compare']);
                $compare_version = CMVRM_Post_Versioning::get_version($compare_version_id);
                if ($compare_version) {
                    $diff = CMVRM_Diff::compare_post_versions($current_version->id, $compare_version_id);
                    if ($diff) {
                        echo '<div class="cmvrm-diff-view">';
                        echo '<h2>' . __('Comparison', 'content-media-revision-manager') . '</h2>';
                        echo CMVRM_Diff::format_diff_html($diff['content']);
                        echo '</div>';
                    }
                }
            }
            ?>
        </div>
        <?php
    }
    
    /**
     * Render media versions page
     */
    private function render_media_versions_page($attachment_id) {
        $attachment = get_post($attachment_id);
        if (!$attachment || $attachment->post_type !== 'attachment') {
            wp_die(__('Media not found', 'content-media-revision-manager'));
        }
        
        $versions = CMVRM_Media_Versioning::get_versions($attachment_id);
        ?>
        <div class="wrap">
            <h1><?php _e('Media Version History', 'content-media-revision-manager'); ?></h1>
            
            <div class="cmvrm-media-versions">
                <h2><?php echo esc_html($attachment->post_title); ?></h2>
                
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php _e('Version', 'content-media-revision-manager'); ?></th>
                            <th><?php _e('File', 'content-media-revision-manager'); ?></th>
                            <th><?php _e('Size', 'content-media-revision-manager'); ?></th>
                            <th><?php _e('Created', 'content-media-revision-manager'); ?></th>
                            <th><?php _e('Created By', 'content-media-revision-manager'); ?></th>
                            <th><?php _e('Actions', 'content-media-revision-manager'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($versions as $version): ?>
                            <?php
                            $user = get_userdata($version->created_by);
                            $user_name = $user ? $user->display_name : __('Unknown', 'content-media-revision-manager');
                            $date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($version->created_at));
                            $file_size = $version->file_size ? size_format($version->file_size) : '-';
                            ?>
                            <tr>
                                <td><strong>v<?php echo $version->version_number; ?></strong></td>
                                <td><?php echo esc_html($version->original_filename); ?></td>
                                <td><?php echo esc_html($file_size); ?></td>
                                <td><?php echo esc_html($date); ?></td>
                                <td><?php echo esc_html($user_name); ?></td>
                                <td>
                                    <a href="<?php echo esc_url($version->file_url); ?>" target="_blank" class="button button-small"><?php _e('View', 'content-media-revision-manager'); ?></a>
                                    <?php if ($version->id != $versions[0]->id): ?>
                                        <button class="button button-small cmvrm-rollback-btn" data-version-id="<?php echo $version->id; ?>" data-type="media"><?php _e('Rollback', 'content-media-revision-manager'); ?></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (isset($_POST['cmvrm_save_settings'])) {
            check_admin_referer('cmvrm_settings_nonce');
            
            $settings = array(
                'auto_backup_enabled' => isset($_POST['auto_backup_enabled']) ? 1 : 0,
                'auto_backup_interval' => isset($_POST['auto_backup_interval']) ? intval($_POST['auto_backup_interval']) : 15,
                'max_versions_per_post' => isset($_POST['max_versions_per_post']) ? intval($_POST['max_versions_per_post']) : 50,
                'max_versions_per_media' => isset($_POST['max_versions_per_media']) ? intval($_POST['max_versions_per_media']) : 20,
            );
            
            update_option('cmvrm_settings', $settings);
            
            // Reschedule cron if interval changed
            wp_clear_scheduled_hook('cmvrm_auto_backup');
            if ($settings['auto_backup_enabled']) {
                wp_schedule_event(time(), 'cmvrm_backup_interval', 'cmvrm_auto_backup');
            }
            
            echo '<div class="notice notice-success"><p>' . __('Settings saved successfully!', 'content-media-revision-manager') . '</p></div>';
        }
        
        $settings = get_option('cmvrm_settings', array());
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <form method="post" action="">
                <?php wp_nonce_field('cmvrm_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Auto Backup', 'content-media-revision-manager'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="auto_backup_enabled" value="1" <?php checked(!empty($settings['auto_backup_enabled'])); ?>>
                                <?php _e('Enable automatic version backups', 'content-media-revision-manager'); ?>
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Backup Interval', 'content-media-revision-manager'); ?></th>
                        <td>
                            <select name="auto_backup_interval">
                                <option value="5" <?php selected(isset($settings['auto_backup_interval']) && $settings['auto_backup_interval'] == 5); ?>>5 <?php _e('minutes', 'content-media-revision-manager'); ?></option>
                                <option value="15" <?php selected(isset($settings['auto_backup_interval']) && ($settings['auto_backup_interval'] == 15 || !isset($settings['auto_backup_interval']))); ?>>15 <?php _e('minutes', 'content-media-revision-manager'); ?></option>
                                <option value="60" <?php selected(isset($settings['auto_backup_interval']) && $settings['auto_backup_interval'] == 60); ?>>60 <?php _e('minutes', 'content-media-revision-manager'); ?></option>
                            </select>
                            <p class="description"><?php _e('How often to automatically save versions of posts and pages', 'content-media-revision-manager'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Max Versions per Post/Page', 'content-media-revision-manager'); ?></th>
                        <td>
                            <input type="number" name="max_versions_per_post" value="<?php echo isset($settings['max_versions_per_post']) ? esc_attr($settings['max_versions_per_post']) : '50'; ?>" min="1" max="500">
                            <p class="description"><?php _e('Maximum number of versions to keep per post/page. Older versions will be automatically deleted.', 'content-media-revision-manager'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Max Versions per Media', 'content-media-revision-manager'); ?></th>
                        <td>
                            <input type="number" name="max_versions_per_media" value="<?php echo isset($settings['max_versions_per_media']) ? esc_attr($settings['max_versions_per_media']) : '20'; ?>" min="1" max="100">
                            <p class="description"><?php _e('Maximum number of versions to keep per media file. Older versions will be automatically deleted.', 'content-media-revision-manager'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(__('Save Settings', 'content-media-revision-manager'), 'primary', 'cmvrm_save_settings'); ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * Render logs page
     */
    public function render_logs_page() {
        // Add screen option
        add_screen_option('per_page', array(
            'label' => __('Logs per page', 'content-media-revision-manager'),
            'default' => 20,
            'option' => 'cmvrm_logs_per_page'
        ));
        
        $list_table = new CMVRM_Logs_List_Table();
        $list_table->prepare_items();
        
        // Handle bulk actions
        if (isset($_POST['action']) || isset($_POST['action2'])) {
            $action = isset($_POST['action']) && $_POST['action'] !== '-1' ? $_POST['action'] : $_POST['action2'];
            
            if ($action === 'delete' && isset($_POST['log']) && is_array($_POST['log'])) {
                check_admin_referer('bulk-' . $list_table->_args['plural']);
                
                global $wpdb;
                $table_logs = $wpdb->prefix . 'cmvrm_logs';
                $log_ids = array_map('intval', $_POST['log']);
                $placeholders = implode(',', array_fill(0, count($log_ids), '%d'));
                
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM $table_logs WHERE id IN ($placeholders)",
                    ...$log_ids
                ));
                
                echo '<div class="notice notice-success is-dismissible"><p>' . __('Selected logs deleted.', 'content-media-revision-manager') . '</p></div>';
                
                // Re-prepare items after deletion
                $list_table->prepare_items();
            }
        }
        
        $post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : null;
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php if ($post_id): ?>
                <?php
                $post = get_post($post_id);
                if ($post):
                ?>
                    <h2><?php printf(__('Revisions for: %s', 'content-media-revision-manager'), esc_html($post->post_title)); ?></h2>
                <?php endif; ?>
            <?php endif; ?>
            
            <hr class="wp-header-end">
            
            <form method="get" action="">
                <input type="hidden" name="page" value="cmvrm-logs">
                <?php if ($post_id): ?>
                    <input type="hidden" name="post_id" value="<?php echo esc_attr($post_id); ?>">
                <?php endif; ?>
                
                <?php $list_table->search_box(__('Search', 'content-media-revision-manager'), 'cmvrm-logs-search'); ?>
            </form>
            
            <form method="post" action="">
                <?php
                wp_nonce_field('bulk-' . $list_table->_args['plural']);
                $list_table->display();
                ?>
            </form>
        </div>
        <?php
    }
}

