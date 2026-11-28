<?php
/**
 * Plugin Name:       GlobeSign Speed Optimization
 * Description:       Safe, all-in-one speed optimization: page cache, browser cache, GZIP, minification, JS defer & delay, lazy loading, preloading and database cleanup. Built to never break your site.
 * Version:           1.5.8
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            GlobeSign
 * Author URI:        https://www.globesign.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       globesign-speed-optimization
 */

defined( 'ABSPATH' ) || exit;

define( 'GSSO_VERSION', '1.5.8' );
define( 'GSSO_FILE', __FILE__ );
define( 'GSSO_DIR', plugin_dir_path( __FILE__ ) );
define( 'GSSO_URL', plugin_dir_url( __FILE__ ) );
define( 'GSSO_CACHE_DIR', WP_CONTENT_DIR . '/cache/gsso' );
define( 'GSSO_CACHE_URL', content_url( 'cache/gsso' ) );
define( 'GSSO_CONFIG_DIR', WP_CONTENT_DIR . '/cache/gsso/config' );
// 1.0-1.2 stored config and file backups here; removed on upgrade.
define( 'GSSO_LEGACY_CONFIG_DIR', WP_CONTENT_DIR . '/cache/gsso-config' );

// Emergency kill switch: add define( 'GSSO_DISABLE', true ); to wp-config.php.
if ( defined( 'GSSO_DISABLE' ) && GSSO_DISABLE ) {
	return;
}

// Refuse to run on unsupported PHP rather than fatal-erroring the site.
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p><strong>GlobeSign Speed Optimization</strong> requires PHP 7.4 or newer. The plugin is inactive.</p></div>';
	} );
	return;
}

require_once GSSO_DIR . 'includes/class-gsso-settings.php';
require_once GSSO_DIR . 'includes/class-gsso-logger.php';
require_once GSSO_DIR . 'includes/class-gsso-filesystem.php';
require_once GSSO_DIR . 'includes/class-gsso-health.php';
require_once GSSO_DIR . 'includes/class-gsso-conflicts.php';
require_once GSSO_DIR . 'includes/class-gsso-config-file.php';
require_once GSSO_DIR . 'includes/class-gsso-dropin.php';
require_once GSSO_DIR . 'includes/class-gsso-htaccess.php';
require_once GSSO_DIR . 'includes/class-gsso-request.php';
require_once GSSO_DIR . 'includes/class-gsso-page-cache.php';
require_once GSSO_DIR . 'includes/class-gsso-purge.php';
require_once GSSO_DIR . 'includes/class-gsso-host-cache.php';
require_once GSSO_DIR . 'includes/class-gsso-minifier.php';
require_once GSSO_DIR . 'includes/class-gsso-optimizer.php';
require_once GSSO_DIR . 'includes/class-gsso-assets.php';
require_once GSSO_DIR . 'includes/class-gsso-compat.php';
require_once GSSO_DIR . 'includes/class-gsso-review.php';
require_once GSSO_DIR . 'includes/class-gsso-bloat.php';
require_once GSSO_DIR . 'includes/class-gsso-database.php';
require_once GSSO_DIR . 'includes/class-gsso-preload.php';
require_once GSSO_DIR . 'includes/class-gsso-metabox.php';
require_once GSSO_DIR . 'includes/class-gsso-brand.php';
require_once GSSO_DIR . 'includes/class-gsso-packages.php';
require_once GSSO_DIR . 'includes/class-gsso-usage.php';
require_once GSSO_DIR . 'includes/class-gsso-admin.php';
require_once GSSO_DIR . 'includes/class-gsso-plugin.php';

// Without the advanced-cache.php drop-in, open the page buffer here, before most plugins load.
if ( ! is_admin() ) {
	GSSO_Request::strip_preload_param();
	GSSO_Request::start_buffer();
}

register_activation_hook( __FILE__, array( 'GSSO_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GSSO_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'GSSO_Plugin', 'instance' ), 5 );
