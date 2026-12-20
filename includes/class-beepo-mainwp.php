<?php
/**
 * MainWP Dashboard: cards about every client site.
 *
 * @package Beepo_For_MainWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * On a MainWP Dashboard site: client sites going down and coming back (MainWP's own uptime checks),
 * syncs that fail, updates that fail, and a daily "updates waiting" card with an Update all button.
 * Everything comes from MainWP's hooks on this dashboard, so nothing is needed on the client sites.
 */
class Beepo_MainWP extends Beepo_Integration {

	/** Per-site state: last sync ok, when it went down. */
	const STATE = 'beepo_mainwp_state';
	/** What the last "updates waiting" card counted, so the same list isn't sent every day. */
	const UPDATES_HASH = 'beepo_mainwp_updates_hash';
	/** Per client site with its own chat in Beepo: what its last "updates waiting" card counted. */
	const SITE_HASHES = 'beepo_mainwp_site_hashes';
	/** Client sites whose cards go to their own chat in Beepo (agency key, a chat per site), for an hour. */
	const OWN_CHATS = 'beepo_mainwp_own_chats';
	/** Cron job that runs Update all after a tap. */
	const UPDATE_JOB = 'beepo_mainwp_update_all';

	/** MainWP's uptime statuses. */
	const DOWN = 0;
	const UP   = 1;

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'mainwp';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'MainWP client sites', 'beepo-for-mainwp' );
	}

	/**
	 * Only on a MainWP Dashboard site.
	 *
	 * @return bool
	 */
	public function is_available() {
		return class_exists( '\\MainWP\\Dashboard\\MainWP_DB' );
	}

	/**
	 * Note when MainWP isn't here.
	 *
	 * @return string
	 */
	public function unavailable_note() {
		return __( 'Turn on MainWP Dashboard on this site to use these.', 'beepo-for-mainwp' );
	}

	/**
	 * Under its events on Settings › Beepo.
	 *
	 * @return string
	 */
	public function settings_note() {
		return __( 'Want cards from inside each client site too (crashes, failed logins, orders, forms)? Make an agency key in Beepo (Add a source › A WordPress site › Many client sites), then in MainWP › Plugins › Install add Beepo and the key plugin to all sites at once. Each site joins Beepo by itself.', 'beepo-for-mainwp' );
	}

	/**
	 * Events.
	 *
	 * @return array
	 */
	public function events() {
		return array(
			'mainwp.site_down'        => array(
				'label'    => __( 'A client site is down', 'beepo-for-mainwp' ),
				'help'     => __( 'From MainWP’s uptime checks, once when it goes down. Turn on uptime monitoring in MainWP › Monitoring.', 'beepo-for-mainwp' ),
				'on'       => true,
				'priority' => 'high',
			),
			'mainwp.site_up'          => array(
				'label'    => __( 'A client site is back up', 'beepo-for-mainwp' ),
				'help'     => __( 'With how long it was down.', 'beepo-for-mainwp' ),
				'on'       => true,
				'priority' => 'normal',
			),
			'mainwp.sync_failed'      => array(
				'label'    => __( 'Sync failed', 'beepo-for-mainwp' ),
				'help'     => __( 'MainWP couldn’t reach a client site: the MainWP Child plugin is off, the site is down, or a firewall blocks the dashboard. Once until it works again.', 'beepo-for-mainwp' ),
				'on'       => true,
				'priority' => 'normal',
			),
			'mainwp.update_failed'    => array(
				'label'    => __( 'Update failed on a client site', 'beepo-for-mainwp' ),
				'help'     => __( 'A plugin, theme or WordPress update from MainWP, by hand or automatic.', 'beepo-for-mainwp' ),
				'on'       => true,
				'priority' => 'high',
			),
			'mainwp.updates_waiting'  => array(
				'label'    => __( 'Updates waiting on client sites', 'beepo-for-mainwp' ),
				'help'     => __( 'One card a day across all sites, when the list changed. With an Update all plugins button.', 'beepo-for-mainwp' ),
				'on'       => true,
				'priority' => 'low',
			),
			'mainwp.updates_done'     => array(
				'label'    => __( 'Update all finished', 'beepo-for-mainwp' ),
				'help'     => __( 'What Update all did, site by site.', 'beepo-for-mainwp' ),
				'on'       => true,
				'priority' => 'normal',
			),
			'mainwp.site_added'       => array(
				'label'    => __( 'Client site added', 'beepo-for-mainwp' ),
				'on'       => false,
				'priority' => 'low',
			),
		);
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'mainwp_uptime_monitoring_check_importance', array( $this, 'uptime' ), 10, 2 );
		add_filter( 'mainwp_sync_site_after_sync_result', array( $this, 'synced' ), 10, 3 );
		add_action( 'mainwp_after_upgrade_wp_core', array( $this, 'core_updated' ), 10, 4 );
		add_action( 'mainwp_after_plugin_theme_translation_update', array( $this, 'items_updated' ), 10, 4 );
		add_action( 'mainwp_site_added', array( $this, 'site_added' ), 10, 1 );
		add_action( 'beepo_daily', array( $this, 'updates_waiting' ) );
		add_action( self::UPDATE_JOB, array( $this, 'run_update_all' ), 10, 3 );
		add_filter( 'beepo_action_handlers', array( $this, 'handlers' ) );
	}

	// ---------------------------------------------------------------- Sites.

	/**
	 * A client site, as MainWP stores it.
	 *
	 * @param int $id MainWP site id.
	 * @return object|null id, name, url, plugin_upgrades, theme_upgrades.
	 */
	protected function site( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- MainWP's own table; MainWP_DB needs a signed-in user.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, url, plugin_upgrades, theme_upgrades, suspended FROM %i WHERE id = %d', $wpdb->prefix . 'mainwp_wp', (int) $id ) );
		return $row ? $row : null;
	}

	/**
	 * Every client site that isn't suspended.
	 *
	 * @return object[]
	 */
	protected function sites() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see site().
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, url, plugin_upgrades, theme_upgrades, ignored_plugins, ignored_themes, is_ignorePluginUpdates, is_ignoreThemeUpdates, is_ignoreCoreUpdates FROM %i WHERE suspended = 0 ORDER BY name', $wpdb->prefix . 'mainwp_wp' ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Plugins and themes ignored for every site in MainWP › Updates › Ignored.
	 *
	 * @return array{plugins: array, themes: array}
	 */
	protected function ignored_everywhere() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see site().
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ignored_plugins, ignored_themes FROM %i', $wpdb->prefix . 'mainwp_users' ) );
		$out  = array(
			'plugins' => array(),
			'themes'  => array(),
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$plugins        = json_decode( (string) $row->ignored_plugins, true );
			$themes         = json_decode( (string) $row->ignored_themes, true );
			$out['plugins'] = array_merge( $out['plugins'], is_array( $plugins ) ? $plugins : array() );
			$out['themes']  = array_merge( $out['themes'], is_array( $themes ) ? $themes : array() );
		}
		return $out;
	}

	/**
	 * Drops updates MainWP was told to ignore, for this site or everywhere.
	 *
	 * @param array  $updates Slug => update info.
	 * @param string $own     The site's own ignored list (JSON).
	 * @param array  $global  Ignored everywhere.
	 * @return array
	 */
	protected function not_ignored( array $updates, $own, array $global ) {
		$own = json_decode( (string) $own, true );
		$own = is_array( $own ) ? $own : array();
		return array_diff_key( $updates, $own, $global );
	}

	/**
	 * Core update waiting on a site (MainWP keeps it in its site options).
	 *
	 * @param int $id Site id.
	 * @return array Empty, or current and new version.
	 */
	protected function core_update( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see site().
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT value FROM %i WHERE wpid = %d AND name = %s', $wpdb->prefix . 'mainwp_wp_options', (int) $id, 'wp_upgrades' ) );
		$data  = $value ? json_decode( (string) $value, true ) : array();
		return is_array( $data ) && ! empty( $data['new'] ) ? $data : array();
	}

	/**
	 * The site's page in MainWP.
	 *
	 * @param int $id Site id.
	 * @return string
	 */
	protected function site_admin_url( $id ) {
		return admin_url( 'admin.php?page=managesites&dashboard=' . (int) $id );
	}

	/**
	 * A site's name for a card: its name in MainWP, else its address.
	 *
	 * @param object $site Site row.
	 * @return string
	 */
	protected function name_of( $site ) {
		$name = trim( wp_strip_all_tags( (string) ( $site->name ?? '' ) ) );
		return '' !== $name ? $name : (string) preg_replace( '#^https?://#', '', untrailingslashit( (string) ( $site->url ?? '' ) ) );
	}

	/**
	 * Per-site state.
	 *
	 * @param int        $id    Site id.
	 * @param array|null $value New state to save.
	 * @return array
	 */
	protected function state( $id, $value = null ) {
		$all = get_option( self::STATE, array() );
		$all = is_array( $all ) ? $all : array();
		if ( null !== $value ) {
			$all[ (int) $id ] = $value;
			update_option( self::STATE, $all, false );
			return $value;
		}
		return isset( $all[ (int) $id ] ) && is_array( $all[ (int) $id ] ) ? $all[ (int) $id ] : array();
	}

	// ---------------------------------------------------------------- Uptime.

	/**
	 * MainWP's uptime check, when the status changed (MainWP calls such a heartbeat "important").
	 *
	 * @param int   $importance 1 when the status changed.
	 * @param array $heartbeat  monitor_id, status, msg, http_code, time.
	 * @return int
	 */
	public function uptime( $importance, $heartbeat ) {
		if ( ! $importance || ! is_array( $heartbeat ) || empty( $heartbeat['monitor_id'] ) ) {
			return $importance;
		}
		try {
			$monitor = \MainWP\Dashboard\MainWP_DB_Uptime_Monitoring::instance()->get_monitor_by( 0, 'monitor_id', (int) $heartbeat['monitor_id'] );
		} catch ( \Throwable $e ) {
			return $importance;
		}
		// Sub-page monitors would read as the whole site going down; only the site's main monitor sends.
		$site = $monitor && ! empty( $monitor->wpid ) && empty( $monitor->issub ) ? $this->site( (int) $monitor->wpid ) : null;
		if ( ! $site || ! empty( $site->suspended ) ) {
			return $importance;
		}
		$status = (int) $heartbeat['status'];
		$url    = ! empty( $monitor->_monitor_url ) ? (string) $monitor->_monitor_url : (string) $site->url;
		$state  = $this->state( (int) $site->id );
		if ( self::DOWN === $status ) {
			$this->state( (int) $site->id, array_merge( $state, array( 'down_since' => time() ) ) );
			$this->send_down( $site, $url, (string) ( $heartbeat['msg'] ?? '' ) );
		} elseif ( self::UP === $status ) {
			$since = (int) ( $state['down_since'] ?? 0 );
			unset( $state['down_since'] );
			$this->state( (int) $site->id, $state );
			$this->send_up( $site, $url, $since ? time() - $since : 0 );
		}
		return $importance;
	}

	/**
	 * "Site is down" card.
	 *
	 * @param object $site Site row.
	 * @param string $url  Checked address.
	 * @param string $msg  MainWP's check result, like "500 - down. Internal Server Error".
	 */
	protected function send_down( $site, $url, $msg ) {
		$name = $this->name_of( $site );
		Beepo_Events::emit(
			'mainwp.site_down',
			array(
				/* translators: %s: site name */
				'title'   => sprintf( __( '%s is down', 'beepo-for-mainwp' ), $name ),
				'message' => '' !== $msg ? Beepo_Queue::cut( wp_strip_all_tags( $msg ), 300 ) : $url,
				'status'  => 'error',
				'group'   => 'mainwp-uptime-' . (int) $site->id,
				'url'     => $this->site_admin_url( (int) $site->id ),
				'data'    => array(
					'mainwp_site_id' => (int) $site->id,
					'client_site'    => (string) $site->url,
				),
			)
		);
	}

	/**
	 * "Site is back up" card.
	 *
	 * @param object $site Site row.
	 * @param string $url  Checked address.
	 * @param int    $down Seconds it was down, 0 when unknown.
	 */
	protected function send_up( $site, $url, $down ) {
		$name = $this->name_of( $site );
		Beepo_Events::emit(
			'mainwp.site_up',
			array(
				/* translators: %s: site name */
				'title'   => sprintf( __( '%s is back up', 'beepo-for-mainwp' ), $name ),
				'message' => $down > 0
					/* translators: %s: how long, like 12 mins */
					? sprintf( __( 'It was down for %s.', 'beepo-for-mainwp' ), human_time_diff( time() - $down ) )
					: $url,
				'status'  => 'success',
				'group'   => 'mainwp-uptime-' . (int) $site->id,
				'url'     => $this->site_admin_url( (int) $site->id ),
				'data'    => array(
					'mainwp_site_id' => (int) $site->id,
					'client_site'    => (string) $site->url,
					'down_seconds'   => (int) $down,
				),
			)
		);
	}

	// ---------------------------------------------------------------- Sync.

	/**
	 * After each sync, failed or not. Sends once when a site stops syncing.
	 *
	 * @param bool   $error       Whether the sync failed.
	 * @param object $website     MainWP site.
	 * @param array  $information What the client site answered.
	 * @return bool
	 */
	public function synced( $error, $website, $information ) {
		if ( ! is_object( $website ) || empty( $website->id ) ) {
			return $error;
		}
		$state = $this->state( (int) $website->id );
		$was   = ! empty( $state['sync_failed'] );
		if ( $error && ! $was ) {
			$this->state( (int) $website->id, array_merge( $state, array( 'sync_failed' => time() ) ) );
			$why = is_array( $information ) && ! empty( $information['error'] ) ? (string) $information['error'] : '';
			if ( '' === $why && ! empty( $website->sync_errors ) ) {
				$why = (string) $website->sync_errors;
			}
			$why = trim( wp_strip_all_tags( $why ) );
			Beepo_Events::emit(
				'mainwp.sync_failed',
				array(
					/* translators: %s: site name */
					'title'   => sprintf( __( 'MainWP can’t reach %s', 'beepo-for-mainwp' ), $this->name_of( $website ) ),
					'message' => '' !== $why ? Beepo_Queue::cut( $why, 300 ) : __( 'The sync failed. Is the MainWP Child plugin still active on the site?', 'beepo-for-mainwp' ),
					'status'  => 'warning',
					'group'   => 'mainwp-sync-' . (int) $website->id,
					'url'     => $this->site_admin_url( (int) $website->id ),
					'data'    => array(
						'mainwp_site_id' => (int) $website->id,
						'client_site'    => (string) $website->url,
					),
				)
			);
		} elseif ( ! $error && $was ) {
			unset( $state['sync_failed'] );
			$this->state( (int) $website->id, $state );
		}
		return $error;
	}

	// ---------------------------------------------------------------- Updates.

	/**
	 * WordPress update done from MainWP.
	 *
	 * @param object $website     Site.
	 * @param array  $information Answer.
	 * @param bool   $success     Whether it worked.
	 * @param string $message     MainWP's message.
	 */
	public function core_updated( $website, $information, $success, $message ) {
		if ( $success || ! is_object( $website ) ) {
			return;
		}
		$this->send_failed( $website, __( 'WordPress', 'beepo-for-mainwp' ), wp_strip_all_tags( (string) $message ) );
	}

	/**
	 * Plugin, theme or translation update done from MainWP.
	 *
	 * @param array  $information Answer: upgrades (slug => bool), upgrades_error (slug => message), error.
	 * @param string $type        plugin, theme or translation.
	 * @param string $slugs       Comma-separated slugs.
	 * @param object $website     Site.
	 */
	public function items_updated( $information, $type, $slugs, $website ) {
		if ( ! is_object( $website ) || 'translation' === $type ) {
			return;
		}
		$failed = array();
		if ( is_array( $information ) ) {
			foreach ( (array) ( $information['upgrades_error'] ?? array() ) as $slug => $why ) {
				$failed[ (string) $slug ] = wp_strip_all_tags( (string) $why );
			}
			foreach ( (array) ( $information['upgrades'] ?? array() ) as $slug => $ok ) {
				if ( ! $ok && ! isset( $failed[ (string) $slug ] ) ) {
					$failed[ (string) $slug ] = '';
				}
			}
			if ( ! $failed && ! empty( $information['error'] ) ) {
				$failed[ (string) $slugs ] = wp_strip_all_tags( (string) $information['error'] );
			}
		}
		foreach ( array_slice( $failed, 0, 5, true ) as $slug => $why ) {
			$this->send_failed( $website, $this->item_name( $slug ), $why );
		}
	}

	/**
	 * "plugin-dir/plugin.php" → "plugin-dir".
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	protected function item_name( $slug ) {
		$slug = (string) $slug;
		return false !== strpos( $slug, '/' ) ? dirname( $slug ) : $slug;
	}

	/**
	 * "Update failed" card.
	 *
	 * @param object $website Site.
	 * @param string $what    What was updated.
	 * @param string $why     Error, maybe empty.
	 */
	protected function send_failed( $website, $what, $why ) {
		Beepo_Events::emit(
			'mainwp.update_failed',
			array(
				/* translators: 1: plugin, theme or WordPress, 2: site name */
				'title'   => sprintf( __( 'Updating %1$s failed on %2$s', 'beepo-for-mainwp' ), $what, $this->name_of( $website ) ),
				'message' => '' !== $why ? Beepo_Queue::cut( $why, 300 ) : __( 'MainWP didn’t say why. Check the site, it may be in maintenance mode.', 'beepo-for-mainwp' ),
				'status'  => 'error',
				'url'     => $this->site_admin_url( (int) $website->id ),
				'data'    => array(
					'mainwp_site_id' => (int) $website->id,
					'client_site'    => (string) $website->url,
					'item'           => $what,
				),
			)
		);
	}

	/**
	 * Plugin and theme updates waiting, per site.
	 *
	 * @return array{sites: array, plugins: int, themes: int, core: int}
	 */
	public function waiting() {
		$out = array(
			'sites'   => array(),
			'plugins' => 0,
			'themes'  => 0,
			'core'    => 0,
		);
		$ignored = $this->ignored_everywhere();
		foreach ( $this->sites() as $site ) {
			$plugins = json_decode( (string) $site->plugin_upgrades, true );
			$themes  = json_decode( (string) $site->theme_upgrades, true );
			// Updates ignored in MainWP (per site, everywhere, or all of a kind on a site) are left out,
			// so Update all never touches what the agency held back.
			$plugins = is_array( $plugins ) && empty( $site->is_ignorePluginUpdates ) ? $this->not_ignored( $plugins, $site->ignored_plugins, $ignored['plugins'] ) : array();
			$themes  = is_array( $themes ) && empty( $site->is_ignoreThemeUpdates ) ? $this->not_ignored( $themes, $site->ignored_themes, $ignored['themes'] ) : array();
			$core    = empty( $site->is_ignoreCoreUpdates ) ? $this->core_update( (int) $site->id ) : array();
			if ( ! $plugins && ! $themes && ! $core ) {
				continue;
			}
			$out['sites'][ (int) $site->id ] = array(
				'name'    => $this->name_of( $site ),
				'url'     => (string) $site->url,
				'plugins' => array_keys( $plugins ),
				'themes'  => array_keys( $themes ),
				'core'    => $core ? (string) $core['new'] : '',
			);
			$out['plugins'] += count( $plugins );
			$out['themes']  += count( $themes );
			$out['core']    += $core ? 1 : 0;
		}
		return $out;
	}

	/**
	 * A site address without its scheme and trailing slash, to compare MainWP's list with Beepo's.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	protected function site_key( $url ) {
		return strtolower( (string) preg_replace( '#^https?://#i', '', untrailingslashit( (string) $url ) ) );
	}

	/**
	 * Client sites whose cards go to their own chat in Beepo: they joined with an agency key that makes a
	 * chat per site. Beepo puts this dashboard's down, up and sync cards about them in their chat by itself;
	 * updates are split here, so each of those sites gets its own card and its own Update button.
	 * Asked once an hour; when Beepo can't be reached, nothing is split.
	 *
	 * @return array<string, true> Site keys (site_key()).
	 */
	protected function own_chats() {
		$cached = get_transient( self::OWN_CHATS );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$token = Beepo_Settings::token();
		if ( '' === $token ) {
			return array();
		}
		$response = wp_remote_get(
			Beepo_Settings::api_url() . '/v1/connect/wordpress/client-chats',
			array(
				'timeout' => 5,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$body  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$sites = array();
		foreach ( is_array( $body ) && isset( $body['sites'] ) && is_array( $body['sites'] ) ? $body['sites'] : array() as $url ) {
			if ( is_string( $url ) ) {
				$sites[ $this->site_key( $url ) ] = true;
			}
		}
		set_transient( self::OWN_CHATS, $sites, HOUR_IN_SECONDS );
		return $sites;
	}

	/**
	 * Splits waiting sites into those with their own chat in Beepo and the rest.
	 *
	 * @param array $sites waiting()['sites'].
	 * @return array{0: array, 1: array} Own-chat sites, the rest; both keyed by MainWP site id.
	 */
	protected function split( array $sites ) {
		$own  = $this->own_chats();
		$mine = array();
		$rest = array();
		foreach ( $sites as $id => $site ) {
			if ( isset( $own[ $this->site_key( $site['url'] ) ] ) ) {
				$mine[ $id ] = $site;
			} else {
				$rest[ $id ] = $site;
			}
		}
		return array( $mine, $rest );
	}

	/**
	 * "12 plugins, 2 themes, WordPress" for a card title.
	 *
	 * @param int $plugins Plugins.
	 * @param int $themes  Themes.
	 * @param int $core    Sites with a WordPress update.
	 * @param int $sites   Sites on the card.
	 * @return string
	 */
	protected function parts( $plugins, $themes, $core, $sites ) {
		$parts = array();
		if ( $plugins ) {
			/* translators: %d: count */
			$parts[] = sprintf( _n( '%d plugin', '%d plugins', $plugins, 'beepo-for-mainwp' ), $plugins );
		}
		if ( $themes ) {
			/* translators: %d: count */
			$parts[] = sprintf( _n( '%d theme', '%d themes', $themes, 'beepo-for-mainwp' ), $themes );
		}
		if ( $core ) {
			$parts[] = 1 === $sites
				? __( 'WordPress', 'beepo-for-mainwp' )
				/* translators: %d: count */
				: sprintf( _n( 'WordPress on %d site', 'WordPress on %d sites', $core, 'beepo-for-mainwp' ), $core );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Update button for a card.
	 *
	 * @param int    $plugins Plugins it updates.
	 * @param string $hash    What the card counted.
	 * @param int    $site_id One site, or 0 for the sites on the shared card.
	 * @return array
	 */
	protected function update_button( $plugins, $hash, $site_id = 0 ) {
		if ( ! $plugins ) {
			return array();
		}
		$payload = array( 'hash' => $hash );
		if ( $site_id ) {
			$payload['site_id'] = (int) $site_id;
		}
		return Beepo_Events::buttons(
			array(
				Beepo_Events::button(
					'mainwp.update_all',
					$site_id
						/* translators: %d: count */
						? sprintf( _n( 'Update %d plugin', 'Update %d plugins', $plugins, 'beepo-for-mainwp' ), $plugins )
						/* translators: %d: count */
						: sprintf( _n( 'Update %d plugin', 'Update all %d plugins', $plugins, 'beepo-for-mainwp' ), $plugins ),
					$payload,
					'primary'
				),
			)
		);
	}

	/**
	 * Once a day: what's waiting, when it changed since the last card. Sites with their own chat in Beepo
	 * (a chat per site) get one card each, which Beepo puts in their chat; the rest share one card.
	 */
	public function updates_waiting() {
		if ( ! $this->on( 'mainwp.updates_waiting' ) ) {
			return;
		}
		$w = $this->waiting();
		$mine = $this->split( $w['sites'] )[0];

		// One card per site with its own chat.
		$hashes = get_option( self::SITE_HASHES, array() );
		$hashes = is_array( $hashes ) ? array_intersect_key( $hashes, $mine ) : array();
		foreach ( $mine as $id => $site ) {
			$hash = md5( (string) wp_json_encode( $site ) );
			if ( isset( $hashes[ $id ] ) && $hashes[ $id ] === $hash ) {
				continue;
			}
			$hashes[ $id ] = $hash;
			$plugins       = count( $site['plugins'] );
			$themes        = count( $site['themes'] );
			$core          = '' !== $site['core'] ? 1 : 0;
			$names         = array_map(
				static function ( $file ) {
					return dirname( $file ) !== '.' ? dirname( $file ) : basename( $file, '.php' );
				},
				array_slice( $site['plugins'], 0, 8 )
			);
			$lines         = $names ? array( implode( ', ', $names ) . ( $plugins > 8 ? '…' : '' ) ) : array();
			if ( $themes ) {
				$lines[] = implode( ', ', array_slice( $site['themes'], 0, 8 ) );
			}
			if ( $core ) {
				/* translators: %s: version */
				$lines[] = sprintf( __( 'WordPress %s', 'beepo-for-mainwp' ), $site['core'] );
			}
			$data = array(
				'client_site'    => $site['url'],
				'mainwp_site_id' => (int) $id,
			);
			foreach ( array( 'plugins' => $plugins, 'themes' => $themes ) as $k => $n ) {
				if ( $n ) {
					$data[ $k ] = $n;
				}
			}
			Beepo_Events::emit(
				'mainwp.updates_waiting',
				array(
					/* translators: 1: list like "3 plugins, 1 theme", 2: site name */
					'title'   => sprintf( __( '%1$s to update on %2$s', 'beepo-for-mainwp' ), $this->parts( $plugins, $themes, $core, 1 ), $site['name'] ),
					'message' => implode( "\n", $lines ),
					'group'   => 'mainwp-updates-' . (int) $id,
					'url'     => $this->site_admin_url( (int) $id ),
					'actions' => $this->update_button( $plugins, $hash, (int) $id ),
					'data'    => $data,
				)
			);
		}
		update_option( self::SITE_HASHES, $hashes, false );

		// Every site on one card in this dashboard's chat, with Update all. With a chat per site that is the
		// one button for all of them; without, it's the only card.
		$all   = $w['sites'];
		$count = count( $all );
		if ( ! $count ) {
			delete_option( self::UPDATES_HASH );
			return;
		}
		$hash = md5( (string) wp_json_encode( $all ) );
		if ( get_option( self::UPDATES_HASH ) === $hash ) {
			return;
		}
		update_option( self::UPDATES_HASH, $hash, false );
		$plugins = 0;
		$themes  = 0;
		$core    = 0;
		$lines   = array();
		foreach ( $all as $site ) {
			$n        = count( $site['plugins'] ) + count( $site['themes'] ) + ( '' !== $site['core'] ? 1 : 0 );
			$plugins += count( $site['plugins'] );
			$themes  += count( $site['themes'] );
			$core    += '' !== $site['core'] ? 1 : 0;
			if ( count( $lines ) < 8 ) {
				$lines[] = sprintf( '%s: %d', $site['name'], $n );
			}
		}
		if ( $count > 8 ) {
			/* translators: %d: count */
			$lines[] = sprintf( __( 'and %d more sites', 'beepo-for-mainwp' ), $count - 8 );
		}
		$data = array( 'sites' => $count );
		foreach ( array( 'plugins' => $plugins, 'themes' => $themes, 'core' => $core ) as $k => $n ) {
			if ( $n ) {
				$data[ $k ] = $n;
			}
		}
		Beepo_Events::emit(
			'mainwp.updates_waiting',
			array(
				/* translators: 1: list like "12 plugins, 2 themes", 2: count of sites */
				'title'   => sprintf( _n( '%1$s to update on %2$d site', '%1$s to update on %2$d sites', $count, 'beepo-for-mainwp' ), $this->parts( $plugins, $themes, $core, $count ), $count ),
				'message' => implode( "\n", $lines ),
				'group'   => 'mainwp-updates',
				'url'     => admin_url( 'admin.php?page=UpdatesManage' ),
				'actions' => $this->update_button( $plugins, $hash ),
				'data'    => $data,
			)
		);
	}

	/**
	 * Button handlers.
	 *
	 * @param array $handlers Handlers by button id.
	 * @return array
	 */
	public function handlers( $handlers ) {
		$handlers['mainwp.update_all'] = array( $this, 'press_update_all' );
		return $handlers;
	}

	/**
	 * The sites an Update button covers: one site (site_id, a card in that site's chat), or every waiting
	 * site (Update all on the dashboard's card).
	 *
	 * @param int $site_id One site, or 0.
	 * @return array waiting()['sites'] for those sites.
	 */
	protected function covered( $site_id ) {
		$sites = $this->waiting()['sites'];
		if ( $site_id ) {
			return isset( $sites[ $site_id ] ) ? array( $site_id => $sites[ $site_id ] ) : array();
		}
		return $sites;
	}

	/**
	 * "Update all plugins": runs in the background (it can take minutes), then a card says how it went.
	 *
	 * @param array  $payload Payload: hash, and site_id on a one-site card.
	 * @param string $who     Who pressed.
	 * @return string|WP_Error
	 */
	public function press_update_all( $payload, $who ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'beepo_cant', __( 'The user buttons act as can’t run updates in MainWP.', 'beepo-for-mainwp' ) );
		}
		$site_id = is_array( $payload ) && isset( $payload['site_id'] ) ? absint( $payload['site_id'] ) : 0;
		$sites   = $this->covered( $site_id );
		$plugins = 0;
		foreach ( $sites as $site ) {
			$plugins += count( $site['plugins'] );
		}
		if ( ! $plugins ) {
			return __( 'Nothing to update any more.', 'beepo-for-mainwp' );
		}
		$job = self::UPDATE_JOB . ( $site_id ? '_' . $site_id : '' );
		if ( get_transient( $job ) ) {
			return __( 'The update is already running. A card follows when it’s done.', 'beepo-for-mainwp' );
		}
		set_transient( $job, 1, 30 * MINUTE_IN_SECONDS );
		wp_schedule_single_event( time(), self::UPDATE_JOB, array( (int) get_current_user_id(), (string) $who, $site_id ) );
		spawn_cron();
		$count = count( $sites );
		/* translators: 1: count of plugins, 2: count of sites */
		return sprintf( _n( 'Updating %1$d plugins on %2$d site. A card follows when it’s done.', 'Updating %1$d plugins on %2$d sites. A card follows when it’s done.', $count, 'beepo-for-mainwp' ), $plugins, $count );
	}

	/**
	 * Runs Update all, site by site, through MainWP.
	 *
	 * @param int    $user_id Who buttons act as.
	 * @param string $who     Who pressed, for the result card.
	 * @param int    $site_id One site, or 0 for every waiting site.
	 */
	public function run_update_all( $user_id = 0, $who = '', $site_id = 0 ) {
		$site_id = (int) $site_id;
		$job     = self::UPDATE_JOB . ( $site_id ? '_' . $site_id : '' );
		if ( $user_id ) {
			wp_set_current_user( (int) $user_id );
		}
		if ( ! class_exists( '\\MainWP\\Dashboard\\MainWP_Updates_Handler' ) ) {
			delete_transient( $job );
			return;
		}
		// Many sites take a while; WP-Cron's usual limit would stop it halfway.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a long background job.
		}
		$sites  = $this->covered( $site_id );
		$ok     = array();
		$failed = array();
		foreach ( $sites as $id => $site ) {
			if ( ! $site['plugins'] ) {
				continue;
			}
			try {
				$result = \MainWP\Dashboard\MainWP_Updates_Handler::upgrade_plugin_theme_translation( (string) $id, 'plugin', implode( ',', $site['plugins'] ) );
				$errors = is_array( $result ) && ! empty( $result['result_error'] ) ? count( (array) $result['result_error'] ) : 0;
				if ( $errors ) {
					$failed[] = sprintf( '%s: %d', $site['name'], $errors );
				} else {
					$ok[] = $site['name'];
				}
			} catch ( \Throwable $e ) {
				$failed[] = $site['name'] . ': ' . wp_strip_all_tags( $e->getMessage() );
			}
		}
		if ( $site_id ) {
			$hashes = get_option( self::SITE_HASHES, array() );
			if ( is_array( $hashes ) ) {
				unset( $hashes[ $site_id ] );
				update_option( self::SITE_HASHES, $hashes, false );
			}
		} else {
			delete_option( self::UPDATES_HASH );
		}
		delete_transient( $job );
		$who_line = '' !== $who ? sprintf( /* translators: %s: person */ __( 'Started by %s.', 'beepo-for-mainwp' ), $who ) : '';
		if ( $site_id && isset( $sites[ $site_id ] ) ) {
			// A one-site card: the result goes to the same chat, as part of that site's updates card.
			$site = $sites[ $site_id ];
			Beepo_Events::emit(
				'mainwp.updates_done',
				array(
					'title'   => $failed
						/* translators: %s: site name */
						? sprintf( __( 'Updates on %s finished with errors', 'beepo-for-mainwp' ), $site['name'] )
						/* translators: %s: site name */
						: sprintf( __( 'Updates on %s done', 'beepo-for-mainwp' ), $site['name'] ),
					'message' => trim( ( $failed ? implode( '; ', $failed ) . "\n" : '' ) . $who_line ),
					'status'  => $failed ? 'warning' : 'success',
					'group'   => 'mainwp-updates-' . $site_id,
					'url'     => $this->site_admin_url( $site_id ),
					'data'    => array(
						'client_site'    => $site['url'],
						'mainwp_site_id' => $site_id,
					),
				)
			);
			return;
		}
		// Sites with their own chat: their updates card gets a done step there too.
		$own = $this->split( $sites )[0];
		foreach ( $own as $id => $site ) {
			if ( ! $site['plugins'] ) {
				continue;
			}
			$bad = array_values( array_filter( $failed, static function ( $line ) use ( $site ) {
				return 0 === strpos( $line, $site['name'] . ':' );
			} ) );
			Beepo_Events::emit(
				'mainwp.updates_done',
				array(
					'title'   => $bad
						/* translators: %s: site name */
						? sprintf( __( 'Updates on %s finished with errors', 'beepo-for-mainwp' ), $site['name'] )
						/* translators: %s: site name */
						: sprintf( __( 'Updates on %s done', 'beepo-for-mainwp' ), $site['name'] ),
					'message' => trim( ( $bad ? implode( '; ', $bad ) . "\n" : '' ) . __( 'From Update all on the MainWP Dashboard.', 'beepo-for-mainwp' ) ),
					'status'  => $bad ? 'warning' : 'success',
					'group'   => 'mainwp-updates-' . (int) $id,
					'url'     => $this->site_admin_url( (int) $id ),
					'data'    => array(
						'client_site'    => $site['url'],
						'mainwp_site_id' => (int) $id,
					),
				)
			);
		}
		if ( $own ) {
			update_option( self::SITE_HASHES, array_diff_key( (array) get_option( self::SITE_HASHES, array() ), $own ), false );
		}
		$lines = array();
		if ( $ok ) {
			/* translators: %s: site names */
			$lines[] = sprintf( __( 'Updated: %s', 'beepo-for-mainwp' ), implode( ', ', array_slice( $ok, 0, 10 ) ) . ( count( $ok ) > 10 ? '…' : '' ) );
		}
		if ( $failed ) {
			/* translators: %s: sites with errors */
			$lines[] = sprintf( __( 'Failed: %s', 'beepo-for-mainwp' ), implode( '; ', array_slice( $failed, 0, 10 ) ) );
		}
		Beepo_Events::emit(
			'mainwp.updates_done',
			array(
				'title'   => $failed
					/* translators: 1: sites done, 2: sites with errors */
					? sprintf( __( 'Update all: %1$d sites done, %2$d with errors', 'beepo-for-mainwp' ), count( $ok ), count( $failed ) )
					/* translators: %d: sites */
					: sprintf( _n( 'Update all: %d site updated', 'Update all: %d sites updated', count( $ok ), 'beepo-for-mainwp' ), count( $ok ) ),
				'message' => implode( "\n", $lines ) . ( '' !== $who_line ? "\n" . $who_line : '' ),
				'status'  => $failed ? 'warning' : 'success',
				'group'   => 'mainwp-updates',
				'url'     => admin_url( 'admin.php?page=UpdatesManage' ),
			)
		);
	}

	// ---------------------------------------------------------------- Sites added.

	/**
	 * A new client site in MainWP.
	 *
	 * @param object $website Site.
	 */
	public function site_added( $website ) {
		if ( ! is_object( $website ) || ! $this->on( 'mainwp.site_added' ) ) {
			return;
		}
		Beepo_Events::emit(
			'mainwp.site_added',
			array(
				/* translators: %s: site name */
				'title'   => sprintf( __( '%s added to MainWP', 'beepo-for-mainwp' ), $this->name_of( $website ) ),
				'message' => (string) $website->url,
				'url'     => $this->site_admin_url( (int) $website->id ),
			)
		);
	}
}
