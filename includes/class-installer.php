<?php
/**
 * Creates the tables, the default settings and the recurring jobs.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Installer {

	/** Every table of the plugin, without the prefixes. The plugin runs only when all of them exist. */
	private const TABLES = [ 'workflows', 'queue', 'logs', 'carts', 'optins' ];

	/**
	 * @param bool $schedule False when this plugin is installed but must stay idle on this site:
	 *                       its recurring jobs would fire against hooks nothing listens to.
	 * @return bool Whether the plugin is installed on this site afterwards.
	 */
	public static function activate( bool $schedule = true ): bool {
		// Asked for by a person: try now, whatever an earlier attempt found.
		delete_transient( 'pulsecart_install_wait' );
		if ( ! self::install() ) {
			return false;
		}
		if ( $schedule ) {
			self::schedule_recurring();
		}
		delete_option( 'pulsecart_jobs_checked' );
		return true;
	}

	/**
	 * Make sure this site has its tables, at the current version. Runs on every request, and costs
	 * nothing when they are up to date (the version option is autoloaded).
	 *
	 * The activation hook is not enough: WordPress does not fire it when a plugin is updated in
	 * place, and on a multisite network it runs for one site only - every other site, and every
	 * site created later, had no tables until an administrator opened its dashboard, so a shopper's
	 * cart there hit a missing table.
	 *
	 * @return bool Whether the plugin is installed on this site. While it is not, nothing of the plugin
	 *              may run: every part of it reads or writes one of the tables.
	 */
	public static function ensure_installed(): bool {
		if ( self::is_installed() ) {
			return true;
		}
		// When a table could not be created (a database user without that right), try again once an
		// hour, not on every request.
		if ( get_transient( 'pulsecart_install_wait' ) ) {
			return false;
		}
		if ( ! self::install() ) {
			return false;
		}
		// The jobs are (re)registered by keep_jobs_alive() on init: Action Scheduler is not ready before.
		delete_option( 'pulsecart_jobs_checked' );
		return true;
	}

	/**
	 * Whether this site has every table of this version. The version is recorded only after all of
	 * them were found in the database.
	 */
	public static function is_installed(): bool {
		return get_option( 'pulsecart_db_version' ) === PULSECART_VERSION;
	}

	/**
	 * Create or update the tables, check that every one of them is there, and only then record the
	 * version and add the default settings. A failed attempt records nothing except when to try again.
	 */
	private static function install(): bool {
		self::create_tables();
		$missing = self::missing_tables();
		if ( $missing ) {
			set_transient( 'pulsecart_install_wait', $missing, HOUR_IN_SECONDS );
			return false;
		}
		delete_transient( 'pulsecart_install_wait' );
		// Autoloaded: is_installed() reads it on every request.
		update_option( 'pulsecart_db_version', PULSECART_VERSION, true );
		self::set_default_options();
		return true;
	}

	/**
	 * The plugin's tables that are not in the database, by full name.
	 *
	 * @return string[]
	 */
	public static function missing_tables(): array {
		global $wpdb;
		$missing = [];
		foreach ( self::TABLES as $name ) {
			$table = $wpdb->prefix . 'pulsecart_' . $name;
			// Any answer means the table is there. The name is not compared: some database servers
			// return it in lower case whatever the site's table prefix looks like.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- asked after an install attempt only; the answer is recorded in an option.
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}

	/**
	 * On the plugin's own screens the tables are looked at every time, not once a day: each of those
	 * screens reads them. A lost table is created again before the screen is drawn; when the database
	 * refuses, the visitor is sent to the dashboard, where tables_notice() says why.
	 */
	public static function check_on_own_screen(): void {
		if ( ! self::missing_tables() ) {
			return;
		}
		delete_option( 'pulsecart_db_version' );
		delete_transient( 'pulsecart_install_wait' );
		if ( self::ensure_installed() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'index.php' ) );
		exit;
	}

	/**
	 * While the tables are missing the plugin does not run. Say so, and what to do, on the Plugins
	 * screen and on the dashboard's first screen, to the people who manage plugins.
	 */
	public static function tables_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, [ 'plugins', 'dashboard' ], true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$missing = get_transient( 'pulsecart_install_wait' );
		$missing = is_array( $missing ) && $missing ? array_map( 'strval', $missing ) : self::missing_tables();
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: names of database tables, separated by commas. */
					__( 'PulseCart Marketing Automator is not running yet: it could not create its database tables (%s). It tries again every hour, and at once when you deactivate and activate it. If this message stays, ask your hosting provider to let this site\'s database user create tables.', 'pulsecart-marketing-automator' ),
					implode( ', ', $missing )
				)
			)
		);
	}

	/**
	 * Keep the tables and the three recurring jobs alive. Runs on init; looks once a day (the
	 * timestamp is autoloaded).
	 *
	 * They used to be registered only on activation and on a version change, so a store that
	 * activated the plugin before Action Scheduler was ready, or whose scheduled actions were
	 * cleared by a clean-up tool, never sent anything again.
	 */
	public static function keep_jobs_alive(): void {
		if ( (int) get_option( 'pulsecart_jobs_checked', 0 ) > time() - DAY_IN_SECONDS ) {
			return;
		}
		// The same daily look covers the tables. One that was lost since the installation (a partial
		// restore, a copy of the site made without it) is created again on the next request, or the
		// plugin stops and says why.
		if ( self::missing_tables() ) {
			delete_option( 'pulsecart_db_version' );
			return;
		}
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		self::schedule_recurring();
		update_option( 'pulsecart_jobs_checked', time(), true );
	}

	/**
	 * @param bool|mixed $network_wide True when the plugin is switched off for a whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			// Each site has its own recurring jobs. Left behind, they would keep rescheduling
			// themselves with nothing listening.
			foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				// A site of the network that never ran WooCommerce has no Action Scheduler tables:
				// asking it to unschedule would be a database error.
				if ( self::site_has_scheduler() ) {
					self::unschedule();
				} else {
					delete_option( 'pulsecart_jobs_checked' );
				}
				restore_current_blog();
			}
			return;
		}
		self::unschedule();
	}

	private static function site_has_scheduler(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once per site, when the plugin is switched off for a network.
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'actionscheduler_actions' ) ) );
	}

	private static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'pulsecart_run_queue', [], 'pulsecart' );
			as_unschedule_all_actions( 'pulsecart_prune_logs', [], 'pulsecart' );
			as_unschedule_all_actions( 'pulsecart_scan_abandoned_carts', [], 'pulsecart' );
		}
		delete_option( 'pulsecart_jobs_checked' );
	}

	/**
	 * Create the tables, or bring them to this version. Says nothing about the outcome: install()
	 * looks in the database afterwards.
	 */
	private static function create_tables(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$prefix  = $wpdb->prefix;

		// Written the way dbDelta() asks: one column per line, two spaces after PRIMARY KEY, KEY for
		// indexes, no backticks, a length on every type that takes one. It also compares column types
		// as written: lowercase, and with the display width the database reports (bigint(20), int(10),
		// tinyint(3)), or it alters every column again each time it runs.
		$schema = [];

		$schema[] = "CREATE TABLE {$prefix}pulsecart_workflows (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'inactive',
			trigger_key varchar(64) NOT NULL DEFAULT '',
			action_key varchar(64) NOT NULL DEFAULT '',
			config longtext NULL,
			delay_minutes int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY trigger_key (trigger_key)
		) {$charset};";

		$schema[] = "CREATE TABLE {$prefix}pulsecart_queue (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			workflow_id bigint(20) unsigned NOT NULL,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			payload longtext NULL,
			run_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_run_at (status,run_at),
			KEY workflow_id (workflow_id)
		) {$charset};";

		$schema[] = "CREATE TABLE {$prefix}pulsecart_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(20) NOT NULL DEFAULT 'info',
			source varchar(64) NOT NULL DEFAULT '',
			message text NOT NULL,
			context longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY level (level),
			KEY created_at (created_at)
		) {$charset};";

		$schema[] = "CREATE TABLE {$prefix}pulsecart_carts (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(191) NOT NULL DEFAULT '',
			session_key varchar(64) NOT NULL DEFAULT '',
			cart_hash varchar(64) NOT NULL DEFAULT '',
			cart_contents longtext NULL,
			cart_total decimal(18,4) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			last_activity datetime NOT NULL,
			recovery_sent_at datetime NULL,
			recovered_order_id bigint(20) unsigned NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_last_activity (status,last_activity),
			KEY email (email),
			KEY user_id (user_id)
		) {$charset};";

		$schema[] = "CREATE TABLE {$prefix}pulsecart_optins (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(191) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(64) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'subscribed',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY status (status)
		) {$charset};";

		// dbDelta() lives in a file WordPress loads only for its own upgrades. This runs on the first
		// request of any kind after an install or update, so it is loaded here when it is missing.
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		// A database that refuses a table makes WordPress print the error when debugging is on, and
		// anything printed during activation is reported as "unexpected output". The outcome is
		// checked table by table in install() and reported by tables_notice() instead.
		// The errors still go to the PHP error log.
		$shown = $wpdb->hide_errors();
		try {
			foreach ( $schema as $sql ) {
				dbDelta( $sql );
			}
		} finally {
			if ( $shown ) {
				$wpdb->show_errors();
			}
		}
	}

	private static function set_default_options(): void {
		$defaults = [
			'pulsecart_remove_data_on_uninstall' => false,
			'pulsecart_log_retention_days'       => 7,
			'pulsecart_cart_threshold_minutes'   => 60,
			'pulsecart_email_from_name'          => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'pulsecart_email_from_address'       => get_option( 'admin_email' ),
			'pulsecart_send_rate_per_minute'     => 30,
			'pulsecart_circuit_breaker_enabled'  => true,
		];
		foreach ( $defaults as $key => $value ) {
			if ( false === get_option( $key, false ) ) {
				add_option( $key, $value, '', false );
			}
		}
	}

	public static function schedule_recurring(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		if ( false === as_next_scheduled_action( 'pulsecart_run_queue', [], 'pulsecart' ) ) {
			as_schedule_recurring_action( time() + 60, 60, 'pulsecart_run_queue', [], 'pulsecart', true );
		}
		if ( false === as_next_scheduled_action( 'pulsecart_prune_logs', [], 'pulsecart' ) ) {
			as_schedule_recurring_action( time() + 300, DAY_IN_SECONDS, 'pulsecart_prune_logs', [], 'pulsecart', true );
		}
		if ( false === as_next_scheduled_action( 'pulsecart_scan_abandoned_carts', [], 'pulsecart' ) ) {
			as_schedule_recurring_action( time() + 120, 5 * MINUTE_IN_SECONDS, 'pulsecart_scan_abandoned_carts', [], 'pulsecart', true );
		}
	}
}
