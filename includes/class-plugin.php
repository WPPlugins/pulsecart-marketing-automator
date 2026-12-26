<?php
/**
 * Plugin bootstrap (singleton).
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Plugin {

	private static ?Plugin $instance = null;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot(): void {
		// Without its tables no part of the plugin can work. The caller says so to the administrator.
		if ( ! Installer::ensure_installed() ) {
			return;
		}
		$this->load_files();
		$this->register_hooks();
	}

	/**
	 * When the plugin cannot run (WooCommerce is switched off), the unsubscribe links in emails
	 * already sent must still work: opting out cannot wait for the shop to be repaired.
	 */
	public function boot_links_only(): void {
		$base = PULSECART_PLUGIN_DIR . 'includes/';
		require_once $base . 'logs/class-log.php';
		require_once $base . 'carts/class-cart-tracker.php';
		require_once $base . 'class-email-links.php';
		Email_Links::register();
	}

	private function load_files(): void {
		$base = PULSECART_PLUGIN_DIR . 'includes/';

		require_once $base . 'logs/class-log.php';
		require_once $base . 'queue/class-queue.php';
		require_once $base . 'carts/class-cart-tracker.php';

		require_once $base . 'workflows/class-workflow.php';
		require_once $base . 'workflows/triggers/abstract-trigger.php';
		require_once $base . 'workflows/triggers/class-trigger-cart-abandoned.php';
		require_once $base . 'workflows/actions/abstract-action.php';
		require_once $base . 'workflows/actions/class-action-send-email.php';
		require_once $base . 'workflows/class-workflow-engine.php';

		require_once $base . 'class-email-links.php';
		require_once $base . 'class-privacy.php';

		if ( is_admin() ) {
			require_once $base . 'admin/class-admin.php';
			require_once $base . 'admin/class-page-dashboard.php';
			require_once $base . 'admin/class-page-workflows.php';
			require_once $base . 'admin/class-page-cart-recovery.php';
			require_once $base . 'admin/class-page-customers.php';
			require_once $base . 'admin/class-page-reports.php';
			require_once $base . 'admin/class-page-logs.php';
			require_once $base . 'admin/class-page-settings.php';
		}
	}

	private function register_hooks(): void {
		Cart_Tracker::instance()->register();
		Workflow_Engine::instance()->register();
		Queue::instance()->register();
		Email_Links::register();
		Privacy::register();

		add_action( 'init', [ Installer::class, 'keep_jobs_alive' ], 20 );

		if ( is_admin() ) {
			Admin::instance()->register();
		}
	}
}
