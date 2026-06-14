<?php
/**
 * Plugin Name: Options Table Manager
 * Plugin URI:  https://apgyorfi.dev/options-table-manager
 * Description: Admin-only viewer, searcher and editor for the WordPress options table.
 * Version:     1.1.0
 * Author:      apgyorfi
 * Author URI:  https://apgyorfi.dev
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: options-table-manager
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'APGOTM_PLUGIN_FILE', __FILE__ );
define( 'APGOTM_PLUGIN_VERSION', '1.1.0' );
define( 'APGOTM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'APGOTM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once APGOTM_PLUGIN_DIR . 'includes/class-apgotm-plugin.php';

\Apg\OptionsTableManager\Plugin::init();
