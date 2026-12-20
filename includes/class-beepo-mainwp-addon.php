<?php
/**
 * Hooks the add-on into Beepo and into MainWP's Add-ons.
 *
 * @package Beepo_For_MainWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the MainWP cards to Beepo (its beepo_integrations filter) and a Beepo page under MainWP › Add-ons.
 */
class Beepo_MainWP_Addon {

	/**
	 * The integration, once Beepo asked for it.
	 *
	 * @var Beepo_MainWP|null
	 */
	private static $integration = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'beepo_integrations', array( __CLASS__, 'integrations' ) );
		add_filter( 'mainwp_getextensions', array( __CLASS__, 'extension' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BEEPO_MAINWP_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Beepo's integrations, with the MainWP one. Beepo calls this with its own classes loaded.
	 *
	 * @param array $integrations Integrations.
	 * @return array
	 */
	public static function integrations( $integrations ) {
		if ( ! class_exists( 'Beepo_Integration' ) ) {
			return $integrations;
		}
		require_once BEEPO_MAINWP_DIR . 'includes/class-beepo-mainwp.php';
		if ( ! self::$integration ) {
			self::$integration = new Beepo_MainWP();
		}
		$integrations[] = self::$integration;
		return $integrations;
	}

	/**
	 * Listed under MainWP › Add-ons, with its own page.
	 *
	 * @param array $extensions Extensions.
	 * @return array
	 */
	public static function extension( $extensions ) {
		$extensions[] = array(
			'plugin'     => BEEPO_MAINWP_FILE,
			'name'       => 'Beepo',
			'callback'   => array( __CLASS__, 'page' ),
			'apiManager' => false,
		);
		return $extensions;
	}

	/**
	 * "Settings" on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		if ( self::beepo_ready() ) {
			array_unshift( $links, '<a href="' . esc_url( Beepo_Admin::page_url() ) . '">' . esc_html__( 'Settings', 'beepo-for-mainwp' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Whether the Beepo plugin is loaded.
	 *
	 * @return bool
	 */
	private static function beepo_ready() {
		return class_exists( 'Beepo_Settings' ) && class_exists( 'Beepo_Admin' );
	}

	/**
	 * The page under MainWP › Add-ons › Beepo: where cards go, which are on, and how to add the client sites.
	 */
	public static function page() {
		do_action( 'mainwp_pageheader_extensions', BEEPO_MAINWP_FILE );
		echo '<div class="ui segment" id="beepo-for-mainwp">';
		echo '<h2 class="ui header">' . esc_html__( 'Beepo: MainWP alerts on your phone', 'beepo-for-mainwp' ) . '</h2>';

		if ( ! self::beepo_ready() ) {
			echo '<div class="ui yellow message">' . esc_html__( 'Install and turn on the Beepo plugin on this site first.', 'beepo-for-mainwp' ) . '</div>';
		} elseif ( ! Beepo_Settings::connected() ) {
			echo '<div class="ui yellow message"><p>' . esc_html__( 'Beepo isn’t connected yet. Connect it and pick the chat these cards go to.', 'beepo-for-mainwp' ) . '</p>';
			echo '<a class="ui green button" href="' . esc_url( Beepo_Admin::page_url() ) . '">' . esc_html__( 'Connect to Beepo', 'beepo-for-mainwp' ) . '</a></div>';
		} else {
			echo '<div class="ui green message">' . esc_html__( 'Connected to Beepo. Cards about your client sites go to the chat this dashboard is connected to.', 'beepo-for-mainwp' ) . '</div>';
		}

		if ( self::$integration ) {
			echo '<h3 class="ui header">' . esc_html__( 'Cards', 'beepo-for-mainwp' ) . '</h3>';
			echo '<table class="ui table"><tbody>';
			foreach ( self::$integration->events() as $id => $event ) {
				$setting = class_exists( 'Beepo_Settings' ) ? Beepo_Settings::event( $id ) : array( 'on' => ! empty( $event['on'] ) );
				echo '<tr><td><strong>' . esc_html( $event['label'] ) . '</strong><br><span class="ui small text">' . esc_html( isset( $event['help'] ) ? $event['help'] : '' ) . '</span></td>';
				echo '<td class="right aligned">' . ( ! empty( $setting['on'] ) ? esc_html__( 'On', 'beepo-for-mainwp' ) : esc_html__( 'Off', 'beepo-for-mainwp' ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( self::beepo_ready() ) {
				echo '<a class="ui basic button" href="' . esc_url( Beepo_Admin::page_url() ) . '">' . esc_html__( 'Change in Settings › Beepo', 'beepo-for-mainwp' ) . '</a>';
			}
		}

		echo '<h3 class="ui header">' . esc_html__( 'Down and back up', 'beepo-for-mainwp' ) . '</h3>';
		echo '<p>' . esc_html__( 'These cards come from MainWP’s own uptime checks. Turn them on under MainWP › Monitoring.', 'beepo-for-mainwp' ) . '</p>';

		echo '<h3 class="ui header">' . esc_html__( 'Cards from inside each client site', 'beepo-for-mainwp' ) . '</h3>';
		echo '<p>' . esc_html__( 'For crashes, failed logins, orders and form entries on the client sites themselves, put Beepo on them too. Make an agency key in Beepo (Add a source › A WordPress site › Many client sites), then install Beepo and the key plugin on all sites at once from MainWP › Plugins › Install. Each site joins Beepo by itself, in one chat or a chat per site.', 'beepo-for-mainwp' ) . '</p>';
		echo '<p><a href="https://beepo.dev/recipes/mainwp" target="_blank" rel="noopener">' . esc_html__( 'Setup guide', 'beepo-for-mainwp' ) . '</a> · <a href="https://beepo.dev/recipes/wordpress-agency-sites" target="_blank" rel="noopener">' . esc_html__( 'Agency keys', 'beepo-for-mainwp' ) . '</a></p>';
		echo '</div>';
		do_action( 'mainwp_pagefooter_extensions', BEEPO_MAINWP_FILE );
	}

	/**
	 * Stops a waiting Update all.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'beepo_mainwp_update_all' );
		delete_transient( 'beepo_mainwp_update_all' );
	}
}
