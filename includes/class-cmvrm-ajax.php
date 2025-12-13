<?php
/**
 * AJAX Handler Class
 *
 * @package Content_Media_Revision_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX Handler Class
 *
 * Handles AJAX requests for the plugin.
 */
class CMVRM_Ajax {

	/**
	 * Instance of this class
	 *
	 * @var CMVRM_Ajax|null
	 */
	private static $instance = null;

	/**
	 * Get instance of this class
	 *
	 * @return CMVRM_Ajax Instance of the class.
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
		// AJAX actions are handled in other classes.
		// This class can be extended for additional AJAX functionality.
	}
}
