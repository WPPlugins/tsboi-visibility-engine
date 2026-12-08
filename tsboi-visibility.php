<?php
/**
 * Plugin Name:       TSBOI Visibility Engine
 * Description:       Tells IndexNow the moment a post is published or updated, and gets the IndexNow key file right even on hosts where the site root is not writable. It does not claim to submit to Google, because Google's Indexing API does not accept ordinary pages.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TSBOI Ltd
 * Author URI:        https://tsboi.ai
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tsboi-visibility-engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TSBOI_VISIBILITY_VERSION', '1.0.1' );
define( 'TSBOI_VISIBILITY_FILE', __FILE__ );
define( 'TSBOI_VISIBILITY_DIR', plugin_dir_path( __FILE__ ) );

require_once TSBOI_VISIBILITY_DIR . 'includes/class-tsboi-visibility-engine.php';
require_once TSBOI_VISIBILITY_DIR . 'includes/class-tsboi-visibility-admin.php';

register_activation_hook( __FILE__, array( 'TSBOI_Visibility_Engine', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TSBOI_Visibility_Engine', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'TSBOI_Visibility_Engine', 'init' ) );
