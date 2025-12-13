=== Content/Media Versioning & Revision Manager ===
Contributors: bilalmahmood
Tags: versioning, revisions, backup, rollback, media
Requires at least: 5.0
Tested up to: 6.9
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track and manage versions of posts, pages, WooCommerce products, and media files with rollback, diff views, and auto backups.

== Description ==

A comprehensive WordPress plugin that tracks and manages versions of posts, pages, and media files with rollback capabilities, diff views, and automatic backups.

= Core Features =

* **Version History for Posts/Pages**: Track every update of posts and pages including title, content, excerpt, status, and meta data
* **WooCommerce Product Versioning**: Complete versioning support for WooCommerce products including prices, stock, SKU, variations, attributes, and product data
* **Media File Versioning**: Automatically detect file replacements and store previous versions
* **Manual Snapshots**: Create versions on-demand from the WordPress editor
* **Auto Backups**: Configurable intervals (5/15/60 minutes) with smart versioning
* **Rollback Functionality**: One-click rollback to any previous version
* **Diff View**: Side-by-side comparison of versions with visual highlighting
* **Activity Logs**: Track who edited what and when with search and filter capabilities
* **Lightweight Storage**: Custom database tables for efficient version storage
* **Options Page Logging**: Automatically logs all WordPress options page changes to activity logs

= Advanced Features =

* Full Gutenberg block support
* ACF (Advanced Custom Fields) integration
* Featured image tracking and restoration
* Automatic cleanup of old versions
* Two-level activity log view (Posts → Revisions)
* WordPress-style list tables with pagination
* **WooCommerce Integration**: Automatic versioning of products, variations, product meta, gallery images, downloads, categories, tags, and attributes
* **Product Variation Support**: Track changes to variable product variations including prices, stock, and attributes
* **Product Data Tracking**: Complete tracking of product prices (regular/sale), stock status, SKU, dimensions, shipping class, tax settings, and more
* **WordPress Options Logging**: Tracks all changes to WordPress settings pages (General, Reading, Writing, Media, Permalinks, etc.) and plugin settings

= Requirements =

* WordPress 5.0 or higher
* PHP 7.4 or higher
* MySQL 5.6 or higher (or MariaDB equivalent)

== Installation ==

= Method 1: WordPress Admin (Recommended) =

1. Download the plugin ZIP file
2. Go to **Plugins → Add New** in your WordPress admin
3. Click **Upload Plugin**
4. Choose the ZIP file and click **Install Now**
5. Activate the plugin

= Method 2: Manual Installation =

1. Download and extract the plugin files
2. Upload the `content-media-revision-manager` folder to `/wp-content/plugins/`
3. Activate the plugin through the **Plugins** menu in WordPress

= Post-Installation =

1. The plugin will automatically create required database tables on activation
2. The versioning directory will be created in `/wp-content/uploads/versioning-old/`
3. Configure settings from **Version Manager → Settings**

== Frequently Asked Questions ==

= Does this work with custom post types? =

The plugin versions posts, pages, and WooCommerce products. Support for additional custom post types may be added in future versions.

= How much storage space does this use? =

Storage usage depends on how often you update content, number of versions kept per post/media, and size of media files. The plugin automatically deletes old versions when limits are reached.

= Can I delete old versions manually? =

Yes, old versions are automatically deleted when the maximum limit is reached. Manual snapshots are preserved longer than automatic backups.

= Does this replace WordPress revisions? =

No, this plugin works alongside WordPress's built-in revision system. It provides additional features like media file versioning, manual snapshots, better user interface, activity logs, and rollback functionality.

= Will this slow down my site? =

The plugin is designed to be lightweight. It uses custom database tables, only creates versions when content changes, automatically cleans up old versions, and uses efficient queries and indexing.

= Does this work with page builders? =

Yes, the plugin captures the complete post content including Gutenberg blocks, classic editor content, and page builder shortcodes/markup.

= Does this work with WooCommerce? =

Yes! The plugin includes full WooCommerce integration. When WooCommerce is active, the plugin automatically versions:
* Product data (prices, stock, SKU, dimensions, shipping, tax settings)
* Product variations (for variable products)
* Product attributes and meta data
* Product gallery images
* Product downloads
* Product categories and tags
* Featured images

All WooCommerce product versions can be rolled back just like posts and pages. The plugin adds a "Product Versions" meta box to the product editor for easy access to version history.

== Screenshots ==

1. Version History Meta Box - Version history displayed in the post editor sidebar
2. Version Manager Dashboard - Overview of all version statistics and settings
3. Version Detail View - Detailed view of a specific version with content and featured image
4. Diff Comparison - Side-by-side comparison of version changes
5. Activity Logs - Comprehensive activity log with search and filter options
6. Settings Page - Configuration options for auto-backup and version limits

== Changelog ==

= 1.0.0 =
* Initial release
* Post/page versioning with auto-backup
* WooCommerce product versioning with complete product data tracking
* Media file versioning
* Manual snapshots
* Rollback functionality
* Diff view
* Activity logs with search and filters
* Admin interface
* Options page activity logging
* Gutenberg block support
* ACF fields support
* Featured image tracking
* WordPress-style list tables
* Two-level activity log view (Posts → Revisions)
* WooCommerce integration (products, variations, attributes, meta, gallery, downloads)

== Upgrade Notice ==

= 1.0.0 =
Initial release of Content/Media Versioning & Revision Manager.

== Development ==

= File Structure =

* `content-media-revision-manager.php` - Main plugin file
* `includes/` - Core functionality classes
* `assets/` - CSS and JavaScript files

= Hooks and Filters =

* Actions: `save_post`, `wp_insert_post`, `rest_after_insert_post`, `acf/save_post`, `add_attachment`, `wp_update_attachment_metadata`, `woocommerce_update_product`, `woocommerce_save_product_variation`, `woocommerce_process_product_meta`, `woocommerce_product_gallery_attachment_ids`, `update_option`, `add_option`, `delete_option`
* Filters: `cron_schedules`, `plugin_action_links`, `attachment_fields_to_edit`, `pre_update_option`

== Support ==

For support, bug reports, and feature requests, please visit the plugin's support forum or GitHub repository.

== Credits ==

Built with WordPress best practices and follows WordPress coding standards. Compatible with major WordPress plugins including ACF and WooCommerce.

