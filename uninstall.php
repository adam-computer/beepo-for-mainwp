<?php
/**
 * Removes what the add-on stored. Beepo's own settings stay with the Beepo plugin.
 *
 * @package Beepo_For_MainWP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'beepo_mainwp_state' );
delete_option( 'beepo_mainwp_updates_hash' );
delete_option( 'beepo_mainwp_site_hashes' );
delete_transient( 'beepo_mainwp_own_chats' );
delete_transient( 'beepo_mainwp_update_all' );
wp_clear_scheduled_hook( 'beepo_mainwp_update_all' );
