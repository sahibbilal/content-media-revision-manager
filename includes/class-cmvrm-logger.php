<?php
/**
 * Logger Class
 */

if (!defined('ABSPATH')) {
    exit;
}

class CMVRM_Logger {
    
    /**
     * Log an action
     */
    public static function log_action($post_id = null, $attachment_id = null, $action = '', $user_id = null, $details = '') {
        global $wpdb;
        
        if (empty($action)) {
            return false;
        }
        
        $table_logs = $wpdb->prefix . 'cmvrm_logs';
        
        // Get user info
        if (!$user_id) {
            $current_user = wp_get_current_user();
            $user_id = $current_user->ID;
        }
        
        $user = get_userdata($user_id);
        $user_name = $user ? $user->display_name : __('Unknown', 'content-media-revision-manager');
        
        // Get IP address
        $ip_address = self::get_client_ip();
        
        // Insert log
        $result = $wpdb->insert(
            $table_logs,
            array(
                'post_id' => $post_id,
                'attachment_id' => $attachment_id,
                'action' => $action,
                'user_id' => $user_id,
                'user_name' => $user_name,
                'details' => $details,
                'ip_address' => $ip_address,
                'created_at' => current_time('mysql')
            ),
            array('%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s')
        );
        
        return $result !== false;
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
            'REMOTE_ADDR'
        );
        
        foreach ($ip_keys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        
        return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    }
    
    /**
     * Get logs
     */
    public static function get_logs($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'post_id' => null,
            'attachment_id' => null,
            'action' => null,
            'limit' => 50,
            'offset' => 0,
            'orderby' => 'created_at',
            'order' => 'DESC'
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $table_logs = $wpdb->prefix . 'cmvrm_logs';
        
        $where = array('1=1');
        $where_values = array();
        
        if ($args['post_id']) {
            $where[] = 'post_id = %d';
            $where_values[] = $args['post_id'];
        }
        
        if ($args['attachment_id']) {
            $where[] = 'attachment_id = %d';
            $where_values[] = $args['attachment_id'];
        }
        
        if ($args['action']) {
            $where[] = 'action = %s';
            $where_values[] = $args['action'];
        }
        
        $where_clause = implode(' AND ', $where);
        
        $orderby = sanitize_sql_orderby($args['orderby'] . ' ' . $args['order']);
        if (!$orderby) {
            $orderby = 'created_at DESC';
        }
        
        $limit = intval($args['limit']);
        $offset = intval($args['offset']);
        
        $query = "SELECT * FROM $table_logs WHERE $where_clause ORDER BY $orderby LIMIT %d OFFSET %d";
        
        $where_values[] = $limit;
        $where_values[] = $offset;
        
        if (!empty($where_values)) {
            $query = $wpdb->prepare($query, $where_values);
        }
        
        return $wpdb->get_results($query);
    }
    
    /**
     * Get log count
     */
    public static function get_log_count($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'post_id' => null,
            'attachment_id' => null,
            'action' => null
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $table_logs = $wpdb->prefix . 'cmvrm_logs';
        
        $where = array('1=1');
        $where_values = array();
        
        if ($args['post_id']) {
            $where[] = 'post_id = %d';
            $where_values[] = $args['post_id'];
        }
        
        if ($args['attachment_id']) {
            $where[] = 'attachment_id = %d';
            $where_values[] = $args['attachment_id'];
        }
        
        if ($args['action']) {
            $where[] = 'action = %s';
            $where_values[] = $args['action'];
        }
        
        $where_clause = implode(' AND ', $where);
        
        $query = "SELECT COUNT(*) FROM $table_logs WHERE $where_clause";
        
        if (!empty($where_values)) {
            $query = $wpdb->prepare($query, $where_values);
        }
        
        return intval($wpdb->get_var($query));
    }
}

