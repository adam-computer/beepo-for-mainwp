<?php
/**
 * Plugin Name:       Beepo for MainWP
 * Plugin URI:        https://beepo.dev/recipes/mainwp
 * Description:       Phone alerts from your MainWP Dashboard: client sites going down and coming back, failed syncs and updates, and a daily list of waiting updates with an Update all button. Needs the Beepo plugin.
 * Version:           0.1.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  beepo, mainwp
 * Author:            Beepo
 * Author URI:        https://beepo.dev
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       beepo-for-mainwp
 *
 * @package Beepo_For_MainWP
 */

defined( 'ABSPATH' ) || exit;

define( 'BEEPO_MAINWP_VERSION', '0.1.1' );
define( 'BEEPO_MAINWP_FILE', __FILE__ );
define( 'BEEPO_MAINWP_DIR', plugin_dir_path( __FILE__ ) );

require_once BEEPO_MAINWP_DIR . 'includes/class-beepo-mainwp-addon.php';

Beepo_MainWP_Addon::init();
register_deactivation_hook( __FILE__, array( 'Beepo_MainWP_Addon', 'deactivate' ) );
