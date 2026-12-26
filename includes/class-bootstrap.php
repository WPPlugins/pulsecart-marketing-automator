<?php
/**
 * Decides whether the plugin runs on this site, and takes over from the copy of it that was handed
 * out as a zip before it was listed on WordPress.org.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Bootstrap {

	/** PulseCart Marketing Automator Pro, a separate plugin that replaces this one when active. */
	private const PRO_PLUGIN = 'marketing-automator-woo-pro/marketing-automator-woo-pro.php';

	/** This plugin up to 1.2.14: another folder, and names starting with "maw_". */
	private const EARLIER_PLUGIN = 'marketing-automator-woo/marketing-automator-woo.php';

	/** Remembers what was done about the earlier copy: "none", "waiting", "imported" or "incomplete" (retried daily). */
	private const EARLIER_OPTION = 'pulsecart_earlier_copy';

	/** The earlier copy's settings (after "maw_"). */
	private const EARLIER_SETTINGS = [
		'email_from_name',
		'email_from_address',
		'cart_threshold_minutes',
		'log_retention_days',
		'send_rate_per_minute',
		'circuit_breaker_enabled',
		'remove_data_on_uninstall',
	];

	/** The tables both copies have, in the order they are copied. */
	private const TABLES = [ 'workflows', 'queue', 'logs', 'carts', 'optins' ];

	public static function activate(): void {
		// The earlier copy's data is copied into this plugin's tables, so only once they exist.
		// The recurring jobs only when this copy is going to run: not beside Pro or the earlier copy,
		// and not while WooCommerce is missing or too old. keep_jobs_alive() adds them later.
		if ( Installer::activate( '' === self::idle_reason() && Compat::woocommerce_active() ) ) {
			self::take_over_from_earlier_copy();
		}
	}

	/**
	 * Runs on plugins_loaded. Nothing here may ask for a translation: it is too early for that.
	 */
	public static function start(): void {
		$reason = Compat::woocommerce_active() ? self::idle_reason() : 'woocommerce';
		if ( '' !== $reason ) {
			// Two copies running side by side means two cart trackers, two sets of scheduled jobs
			// and two reminder emails to the same shopper. Exactly one may run; this one steps aside.
			add_action( 'admin_notices', static function () use ( $reason ) {
				self::plugins_screen_notice( $reason );
			} );
			if ( 'woocommerce' === $reason && Installer::ensure_installed() ) {
				// Unsubscribe links in emails already sent must keep working while the shop is down.
				add_filter( 'pulsecart_earlier_link_formats', [ self::class, 'earlier_link_formats' ] );
				Plugin::instance()->boot_links_only();
			}
			return;
		}

		// The tables first: on a site that never ran the activation hook (a sub-site of a network)
		// they do not exist yet. Every part of the plugin reads or writes one of them, so while any
		// is missing nothing is started; the people who manage plugins are told why.
		if ( ! Installer::ensure_installed() ) {
			add_action( 'admin_notices', [ Installer::class, 'tables_notice' ] );
			return;
		}
		self::take_over_from_earlier_copy();

		add_filter( 'pulsecart_earlier_link_formats', [ self::class, 'earlier_link_formats' ] );
		add_filter( 'pulsecart_data_prefixes', [ self::class, 'earlier_data_prefix' ] );
		if ( is_admin() ) {
			require_once PULSECART_PLUGIN_DIR . 'includes/admin/class-page-about-pro.php';
			add_filter( 'pulsecart_admin_pages', [ Page_About_Pro::class, 'add_page' ] );
			add_filter( 'pulsecart_plugin_action_links', [ Page_About_Pro::class, 'add_link' ] );
			add_action( 'admin_notices', [ self::class, 'import_notice' ] );
		}

		Plugin::instance()->boot();
	}

	/**
	 * Why this copy must not run: "pro", "earlier", or "" when it should.
	 */
	public static function idle_reason(): string {
		if ( self::is_plugin_active( self::PRO_PLUGIN ) ) {
			return 'pro';
		}
		if ( self::is_plugin_active( self::EARLIER_PLUGIN ) ) {
			return 'earlier';
		}
		return '';
	}

	private static function is_plugin_active( string $basename ): bool {
		if ( in_array( $basename, (array) get_option( 'active_plugins', [] ), true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', [] );
			return isset( $network[ $basename ] );
		}
		return false;
	}

	/**
	 * One notice, on the Plugins screen only, for people who manage plugins. It says what to do,
	 * and goes away by itself once that is done.
	 */
	private static function plugins_screen_notice( string $reason ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( 'woocommerce' === $reason ) {
			$message = __( 'PulseCart Marketing Automator needs WooCommerce 8.0 or later to be installed and active.', 'pulsecart-marketing-automator' );
		} elseif ( 'pro' === $reason ) {
			$message = __( 'PulseCart Marketing Automator Pro is active and does this plugin\'s work, so this plugin is not running. You can deactivate it.', 'pulsecart-marketing-automator' );
		} else {
			$message = __( 'An earlier copy of PulseCart is still active (its folder is "marketing-automator-woo"). Deactivate that copy: this one then takes over with the same cart reminders, carts and settings.', 'pulsecart-marketing-automator' );
		}
		printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $message ) );
	}

	/**
	 * Bring over the cart reminders, carts, unsubscribes, logs and settings of the earlier copy, once.
	 *
	 * It waits while that copy is still active (its data is still changing) and runs on the first
	 * request after it is switched off. The marker is saved before any row is copied, so a problem
	 * half way can never make this run on every page load. The earlier copy's own tables are left
	 * as they are.
	 */
	private static function take_over_from_earlier_copy(): void {
		$state = (string) get_option( self::EARLIER_OPTION, '' );
		if ( 'incomplete' === $state ) {
			// Try again, once a day: copying is safe to repeat (rows already copied are skipped).
			if ( (int) get_option( 'pulsecart_earlier_retry', 0 ) > time() - DAY_IN_SECONDS ) {
				return;
			}
			update_option( 'pulsecart_earlier_retry', time(), true );
		} elseif ( '' !== $state && 'waiting' !== $state ) {
			return;
		}
		global $wpdb;
		// The earlier copy is recognised by its version option together with its own workflows table:
		// an option with that short name alone could belong to something else.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- asked once, then remembered in an option.
		if ( false === get_option( 'maw_db_version', false ) || ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'maw_workflows' ) ) ) ) {
			update_option( self::EARLIER_OPTION, 'none', true );
			return;
		}
		if ( 'earlier' === self::idle_reason() ) {
			if ( 'waiting' !== $state ) {
				update_option( self::EARLIER_OPTION, 'waiting', true );
			}
			return;
		}
		update_option( self::EARLIER_OPTION, 'imported', true );

		foreach ( self::EARLIER_SETTINGS as $name ) {
			$value = get_option( 'maw_' . $name, null );
			if ( null !== $value ) {
				update_option( 'pulsecart_' . $name, $value, false );
			}
		}

		// Rows keep their ids, so a waiting email still points at its own cart reminder. That holds
		// only while this plugin has no cart reminder of its own with the same id: if it has, the
		// earlier copy's waiting emails are left behind, not sent under another reminder's text.
		// That is decided on the first attempt and remembered: on a later attempt the reminders this
		// import brought over are in the table already.
		$queue = (string) get_option( 'pulsecart_earlier_queue', '' );
		if ( '' === $queue ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time import.
			$queue = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . 'pulsecart_workflows' ) ) > 0 ? 'skip' : 'copy';
			update_option( 'pulsecart_earlier_queue', $queue, false );
		}

		// This can run during activation, where nothing may be printed: a refused statement is not
		// shown by the database layer (it is still logged). The outcome is checked here and reported
		// by import_notice().
		$complete = true;
		$shown    = $wpdb->hide_errors();
		try {
			foreach ( self::TABLES as $name ) {
				$from = $wpdb->prefix . 'maw_' . $name;
				$to   = $wpdb->prefix . 'pulsecart_' . $name;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time import, nothing to cache.
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $from ) ) ) ) {
					continue;
				}
				if ( false === self::copy_table( $name, $to, $from, 'skip' === $queue ) ) {
					$complete = false;
				}
			}
		} finally {
			if ( $shown ) {
				$wpdb->show_errors();
			}
		}
		if ( ! $complete ) {
			update_option( self::EARLIER_OPTION, 'incomplete', true );
		} else {
			delete_option( 'pulsecart_earlier_retry' );
			delete_option( 'pulsecart_earlier_queue' );
		}

		// The earlier copy's recurring jobs: nothing listens to them any more. Action Scheduler is
		// only ready from its own init action on, and this can run as early as plugins_loaded.
		if ( did_action( 'action_scheduler_init' ) ) {
			self::clear_earlier_jobs();
		} else {
			add_action( 'action_scheduler_init', [ self::class, 'clear_earlier_jobs' ] );
		}
	}

	/**
	 * Copy one table of the earlier copy into this plugin's table of the same kind. Rows that are
	 * already there are skipped, so it can be repeated. This plugin sends cart reminders, so
	 * cart-reminder workflows and their waiting emails are what comes across.
	 *
	 * @return int|false Rows copied, or false when the database refused.
	 */
	private static function copy_table( string $name, string $to, string $from, bool $skip_queue ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time import between two custom tables.
		switch ( $name ) {
			case 'workflows':
				return $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( id, name, status, trigger_key, action_key, config, delay_minutes, created_at, updated_at ) SELECT id, name, status, trigger_key, action_key, config, delay_minutes, created_at, updated_at FROM %i WHERE trigger_key = %s', $to, $from, 'cart_abandoned' ) );
			case 'queue':
				if ( $skip_queue ) {
					return 0;
				}
				return $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( id, workflow_id, object_id, payload, run_at, status, attempts, created_at ) SELECT id, workflow_id, object_id, payload, run_at, status, attempts, created_at FROM %i WHERE workflow_id IN ( SELECT id FROM %i WHERE trigger_key = %s )', $to, $from, $wpdb->prefix . 'maw_workflows', 'cart_abandoned' ) );
			case 'logs':
				return $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( id, level, source, message, context, created_at ) SELECT id, level, source, message, context, created_at FROM %i', $to, $from ) );
			case 'carts':
				return $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( id, user_id, email, session_key, cart_hash, cart_contents, cart_total, status, last_activity, recovery_sent_at, recovered_order_id, created_at ) SELECT id, user_id, email, session_key, cart_hash, cart_contents, cart_total, status, last_activity, recovery_sent_at, recovered_order_id, created_at FROM %i', $to, $from ) );
			case 'optins':
				return $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( id, email, user_id, source, status, created_at, updated_at ) SELECT id, email, user_id, source, status, created_at, updated_at FROM %i', $to, $from ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return 0;
	}

	public static function clear_earlier_jobs(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			// The earlier copy's three recurring jobs, by name.
			foreach ( [ 'maw_run_queue', 'maw_prune_logs', 'maw_scan_abandoned_carts' ] as $hook ) {
				as_unschedule_all_actions( $hook, [], 'maw' );
			}
		}
	}

	/**
	 * If the copy from the earlier plugin did not go through, say so where plugins are managed.
	 */
	public static function import_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) || 'incomplete' !== get_option( self::EARLIER_OPTION ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			esc_html__( 'PulseCart could not copy everything from its earlier copy yet, and tries again once a day. Nothing is lost: the earlier data is still in the database tables whose names contain "maw_".', 'pulsecart-marketing-automator' )
		);
	}

	private static function has_imported(): bool {
		return in_array( get_option( self::EARLIER_OPTION ), [ 'imported', 'incomplete' ], true );
	}

	/**
	 * Emails the earlier copy sent carry its link format. Keep those links working.
	 *
	 * @param array<int, array<string, string>>|mixed $formats
	 * @return array<int, array<string, string>>
	 */
	public static function earlier_link_formats( $formats ): array {
		$formats = (array) $formats;
		if ( self::has_imported() ) {
			$formats[] = [ 'restore' => 'maw_restore', 'unsubscribe' => 'maw_unsubscribe', 'salt' => 'maw|' ];
		}
		return $formats;
	}

	/**
	 * The earlier copy's tables still hold the people it tracked: an "erase personal data"
	 * request has to reach them too.
	 *
	 * @param string[]|mixed $prefixes
	 * @return string[]
	 */
	public static function earlier_data_prefix( $prefixes ): array {
		$prefixes = (array) $prefixes;
		if ( self::has_imported() ) {
			$prefixes[] = 'maw_';
		}
		return $prefixes;
	}
}
