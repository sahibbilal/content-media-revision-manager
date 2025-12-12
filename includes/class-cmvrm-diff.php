<?php
/**
 * Diff View Class
 */

if (!defined('ABSPATH')) {
    exit;
}

class CMVRM_Diff {
    
    /**
     * Compare two versions of a post
     */
    public static function compare_post_versions($version1_id, $version2_id) {
        $version1 = CMVRM_Post_Versioning::get_version($version1_id);
        $version2 = CMVRM_Post_Versioning::get_version($version2_id);
        
        if (!$version1 || !$version2) {
            return false;
        }
        
        return array(
            'title' => self::text_diff($version1->post_title, $version2->post_title),
            'content' => self::text_diff($version1->post_content, $version2->post_content),
            'excerpt' => self::text_diff($version1->post_excerpt, $version2->post_excerpt),
            'version1' => $version1,
            'version2' => $version2
        );
    }
    
    /**
     * Simple text diff
     */
    public static function text_diff($old_text, $new_text) {
        // Use WordPress built-in diff if available
        if (!function_exists('wp_text_diff')) {
            require_once(ABSPATH . WPINC . '/wp-diff.php');
        }
        
        if (function_exists('wp_text_diff')) {
            return wp_text_diff($old_text, $new_text, array(
                'show_split_view' => true
            ));
        }
        
        // Fallback to simple character-based diff
        return self::simple_diff($old_text, $new_text);
    }
    
    /**
     * Simple character-based diff
     */
    private static function simple_diff($old_text, $new_text) {
        $old_words = preg_split('/(\s+)/', $old_text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $new_words = preg_split('/(\s+)/', $new_text, -1, PREG_SPLIT_DELIM_CAPTURE);
        
        $diff = array();
        $old_index = 0;
        $new_index = 0;
        
        while ($old_index < count($old_words) || $new_index < count($new_words)) {
            if ($old_index >= count($old_words)) {
                // Only new words left
                $diff[] = array('type' => 'added', 'text' => $new_words[$new_index]);
                $new_index++;
            } elseif ($new_index >= count($new_words)) {
                // Only old words left
                $diff[] = array('type' => 'removed', 'text' => $old_words[$old_index]);
                $old_index++;
            } elseif ($old_words[$old_index] === $new_words[$new_index]) {
                // Words match
                $diff[] = array('type' => 'unchanged', 'text' => $old_words[$old_index]);
                $old_index++;
                $new_index++;
            } else {
                // Words don't match - check if it's a deletion or addition
                $old_word = $old_words[$old_index];
                $new_word = $new_words[$new_index];
                
                // Try to find matching word in remaining text
                $found_in_new = false;
                $found_in_old = false;
                
                for ($i = $new_index + 1; $i < count($new_words); $i++) {
                    if ($new_words[$i] === $old_word) {
                        $found_in_new = true;
                        break;
                    }
                }
                
                for ($i = $old_index + 1; $i < count($old_words); $i++) {
                    if ($old_words[$i] === $new_word) {
                        $found_in_old = true;
                        break;
                    }
                }
                
                if ($found_in_new && !$found_in_old) {
                    $diff[] = array('type' => 'added', 'text' => $new_word);
                    $new_index++;
                } elseif ($found_in_old && !$found_in_new) {
                    $diff[] = array('type' => 'removed', 'text' => $old_word);
                    $old_index++;
                } else {
                    $diff[] = array('type' => 'removed', 'text' => $old_word);
                    $diff[] = array('type' => 'added', 'text' => $new_word);
                    $old_index++;
                    $new_index++;
                }
            }
        }
        
        return $diff;
    }
    
    /**
     * Format diff for display
     */
    public static function format_diff_html($diff) {
        if (is_string($diff)) {
            // Already formatted HTML from WP_Text_Diff_Renderer_Table
            return $diff;
        }
        
        if (!is_array($diff)) {
            return '';
        }
        
        $html = '<div class="cmvrm-diff-container">';
        $html .= '<table class="cmvrm-diff-table">';
        $html .= '<thead><tr><th>' . __('Removed', 'content-media-revision-manager') . '</th><th>' . __('Added', 'content-media-revision-manager') . '</th></tr></thead>';
        $html .= '<tbody>';
        
        $old_line = '';
        $new_line = '';
        
        foreach ($diff as $item) {
            if ($item['type'] === 'removed') {
                $old_line .= htmlspecialchars($item['text']);
            } elseif ($item['type'] === 'added') {
                $new_line .= htmlspecialchars($item['text']);
            } else {
                // Unchanged - output previous lines if any
                if ($old_line || $new_line) {
                    $html .= '<tr>';
                    $html .= '<td class="removed">' . ($old_line ?: '&nbsp;') . '</td>';
                    $html .= '<td class="added">' . ($new_line ?: '&nbsp;') . '</td>';
                    $html .= '</tr>';
                    $old_line = '';
                    $new_line = '';
                }
                $old_line .= htmlspecialchars($item['text']);
                $new_line .= htmlspecialchars($item['text']);
            }
        }
        
        // Output remaining lines
        if ($old_line || $new_line) {
            $html .= '<tr>';
            $html .= '<td class="removed">' . ($old_line ?: '&nbsp;') . '</td>';
            $html .= '<td class="added">' . ($new_line ?: '&nbsp;') . '</td>';
            $html .= '</tr>';
        }
        
        $html .= '</tbody></table></div>';
        
        return $html;
    }
}

