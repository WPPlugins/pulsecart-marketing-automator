<?php
/**
 * Uninstall handler. Runs only when the plugin is deleted from wp-admin, and removes data only
 * when "Remove all plugin data when this plugin is deleted" is ticked in the settings (or when
 * the plugin never finished installing, so there is nothing to keep).
 *
 * @package PulseCart
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove one site's data, if that site asked for it.
 */
function pulsecart_uninstall_site(): void {
	global $wpdb;

	// A site where the installation never finished (the database refused a table) has no data and
	// no settings screen to make the choice on: what the attempt left behind is removed.
	// The settings are added when an installation finishes, so a missing one means none ever did.
	$pulsecart_installed = null !== get_option( 'pulsecart_remove_data_on_uninstall', null );
	if ( $pulsecart_installed && ! get_option( 'pulsecart_remove_data_on_uninstall', false ) ) {
		return;
	}

	// Only what this plugin created: its five tables, its options and transients, its scheduled jobs.
	foreach ( [ 'workflows', 'queue', 'logs', 'carts', 'optins' ] as $pulsecart_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'pulsecart_' . $pulsecart_table ) );
	}

	// Options and transients are removed through the API, one by one, so caches stay correct.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$pulsecart_names = (array) $wpdb->get_col(
		$wpdb->prepare(
			'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( 'pulsecart_' ) . '%',
			$wpdb->esc_like( '_transient_pulsecart_' ) . '%'
		)
	);
	foreach ( $pulsecart_names as $pulsecart_option ) {
		if ( 0 === strpos( $pulsecart_option, '_transient_' ) ) {
			delete_transient( substr( $pulsecart_option, strlen( '_transient_' ) ) );
		} else {
			delete_option( $pulsecart_option );
		}
	}

	// A site of a network that never ran WooCommerce has no Action Scheduler tables to ask.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$pulsecart_scheduler = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'actionscheduler_actions' ) ) );
	if ( $pulsecart_scheduler && function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', [], 'pulsecart' );
	}
}

if ( is_multisite() ) {
	// Each site of a network has its own tables and its own "remove data" choice.
	foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $pulsecart_site_id ) {
		switch_to_blog( (int) $pulsecart_site_id );
		pulsecart_uninstall_site();
		restore_current_blog();
	}
} else {
	pulsecart_uninstall_site();
}
