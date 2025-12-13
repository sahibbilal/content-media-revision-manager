<?php
/**
 * Diff View Class
 *
 * @package Content_Media_Revision_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Diff View Class
 *
 * Handles comparison and display of differences between post versions.
 */
class CMVRM_Diff {

	/**
	 * Compare two versions of a post
	 *
	 * @param int $version1_id First version ID to compare.
	 * @param int $version2_id Second version ID to compare.
	 * @return array|false Array of differences or false on failure.
	 */
	public static function compare_post_versions( $version1_id, $version2_id ) {
		$version1 = CMVRM_Post_Versioning::get_version( $version1_id );
		$version2 = CMVRM_Post_Versioning::get_version( $version2_id );

		if ( ! $version1 || ! $version2 ) {
			return false;
		}

		// Get featured images from both versions.
		$version1_meta = maybe_unserialize( $version1->meta_data );
		$version2_meta = maybe_unserialize( $version2->meta_data );

		$version1_thumbnail_id = isset( $version1_meta['_thumbnail_id'] ) ? $version1_meta['_thumbnail_id'] : null;
		$version2_thumbnail_id = isset( $version2_meta['_thumbnail_id'] ) ? $version2_meta['_thumbnail_id'] : null;

		// Handle if stored as array.
		if ( is_array( $version1_thumbnail_id ) && ! empty( $version1_thumbnail_id ) ) {
			$version1_thumbnail_id = $version1_thumbnail_id[0];
		}
		if ( is_array( $version2_thumbnail_id ) && ! empty( $version2_thumbnail_id ) ) {
			$version2_thumbnail_id = $version2_thumbnail_id[0];
		}

		return array(
			'title'          => self::text_diff( $version1->post_title, $version2->post_title ),
			'content'        => self::text_diff( $version1->post_content, $version2->post_content ),
			'excerpt'        => self::text_diff( $version1->post_excerpt, $version2->post_excerpt ),
			'featured_image' => array(
				'version1_id' => $version1_thumbnail_id,
				'version2_id' => $version2_thumbnail_id,
				'changed'     => ( $version1_thumbnail_id !== $version2_thumbnail_id ),
			),
			'version1'       => $version1,
			'version2'       => $version2,
		);
	}

	/**
	 * Simple text diff
	 *
	 * @param string $old_text Old text to compare.
	 * @param string $new_text New text to compare.
	 * @return string|array Diff result as HTML string or array.
	 */
	public static function text_diff( $old_text, $new_text ) {
		// Use WordPress built-in diff if available.
		if ( ! function_exists( 'wp_text_diff' ) ) {
			require_once ABSPATH . WPINC . '/wp-diff.php';
		}

		if ( function_exists( 'wp_text_diff' ) ) {
			return wp_text_diff(
				$old_text,
				$new_text,
				array(
					'show_split_view' => true,
				)
			);
		}

		// Fallback to simple character-based diff.
		return self::simple_diff( $old_text, $new_text );
	}

	/**
	 * Simple character-based diff
	 *
	 * @param string $old_text Old text to compare.
	 * @param string $new_text New text to compare.
	 * @return array Array of diff items.
	 */
	private static function simple_diff( $old_text, $new_text ) {
		$old_words = preg_split( '/(\s+)/', $old_text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$new_words = preg_split( '/(\s+)/', $new_text, -1, PREG_SPLIT_DELIM_CAPTURE );

		$diff      = array();
		$old_index = 0;
		$new_index = 0;

		$old_words_count = count( $old_words );
		$new_words_count = count( $new_words );

		while ( $old_index < $old_words_count || $new_index < $new_words_count ) {
			if ( $old_index >= $old_words_count ) {
				// Only new words left.
				$diff[] = array(
					'type' => 'added',
					'text' => $new_words[ $new_index ],
				);
				++$new_index;
			} elseif ( $new_index >= $new_words_count ) {
				// Only old words left.
				$diff[] = array(
					'type' => 'removed',
					'text' => $old_words[ $old_index ],
				);
				++$old_index;
			} elseif ( $old_words[ $old_index ] === $new_words[ $new_index ] ) {
				// Words match.
				$diff[] = array(
					'type' => 'unchanged',
					'text' => $old_words[ $old_index ],
				);
				++$old_index;
				++$new_index;
			} else {
				// Words don't match - check if it's a deletion or addition.
				$old_word = $old_words[ $old_index ];
				$new_word = $new_words[ $new_index ];

				// Try to find matching word in remaining text.
				$found_in_new = false;
				$found_in_old = false;

				$new_words_remaining = $new_words_count - ( $new_index + 1 );
				for ( $i = $new_index + 1; $i < $new_words_count; $i++ ) {
					if ( $new_words[ $i ] === $old_word ) {
						$found_in_new = true;
						break;
					}
				}

				$old_words_remaining = $old_words_count - ( $old_index + 1 );
				for ( $i = $old_index + 1; $i < $old_words_count; $i++ ) {
					if ( $old_words[ $i ] === $new_word ) {
						$found_in_old = true;
						break;
					}
				}

				if ( $found_in_new && ! $found_in_old ) {
					$diff[] = array(
						'type' => 'added',
						'text' => $new_word,
					);
					++$new_index;
				} elseif ( $found_in_old && ! $found_in_new ) {
					$diff[] = array(
						'type' => 'removed',
						'text' => $old_word,
					);
					++$old_index;
				} else {
					$diff[] = array(
						'type' => 'removed',
						'text' => $old_word,
					);
					$diff[] = array(
						'type' => 'added',
						'text' => $new_word,
					);
					++$old_index;
					++$new_index;
				}
			}
		}

		return $diff;
	}

	/**
	 * Format diff for display
	 *
	 * @param string|array $diff Diff data as string or array.
	 * @return string Formatted HTML output.
	 */
	public static function format_diff_html( $diff ) {
		if ( is_string( $diff ) ) {
			// Already formatted HTML from WP_Text_Diff_Renderer_Table.
			return $diff;
		}

		if ( ! is_array( $diff ) ) {
			return '';
		}

		$html  = '<div class="cmvrm-diff-container">';
		$html .= '<table class="cmvrm-diff-table">';
		$html .= '<thead><tr><th>' . __( 'Removed', 'content-media-revision-manager' ) . '</th><th>' . __( 'Added', 'content-media-revision-manager' ) . '</th></tr></thead>';
		$html .= '<tbody>';

		$old_line = '';
		$new_line = '';

		foreach ( $diff as $item ) {
			if ( 'removed' === $item['type'] ) {
				$old_line .= htmlspecialchars( $item['text'] );
			} elseif ( 'added' === $item['type'] ) {
				$new_line .= htmlspecialchars( $item['text'] );
			} else {
				// Unchanged - output previous lines if any.
				if ( $old_line || $new_line ) {
					$html            .= '<tr>';
					$old_line_display = ( ! empty( $old_line ) ) ? $old_line : '&nbsp;';
					$new_line_display = ( ! empty( $new_line ) ) ? $new_line : '&nbsp;';
					$html            .= '<td class="removed">' . $old_line_display . '</td>';
					$html            .= '<td class="added">' . $new_line_display . '</td>';
					$html            .= '</tr>';
					$old_line         = '';
					$new_line         = '';
				}
				$old_line .= htmlspecialchars( $item['text'] );
				$new_line .= htmlspecialchars( $item['text'] );
			}
		}

		// Output remaining lines.
		if ( $old_line || $new_line ) {
			$html            .= '<tr>';
			$old_line_display = ( ! empty( $old_line ) ) ? $old_line : '&nbsp;';
			$new_line_display = ( ! empty( $new_line ) ) ? $new_line : '&nbsp;';
			$html            .= '<td class="removed">' . $old_line_display . '</td>';
			$html            .= '<td class="added">' . $new_line_display . '</td>';
			$html            .= '</tr>';
		}

		$html .= '</tbody></table></div>';

		return $html;
	}
}
