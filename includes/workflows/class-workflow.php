<?php
/**
 * Workflow model. Thin wrapper around the workflows table.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Workflow {

	public int $id = 0;
	public string $name = '';
	public string $status = 'inactive';
	public string $trigger_key = '';
	public string $action_key = '';
	public array $config = [];
	public int $delay_minutes = 0;
	public string $created_at = '';
	public string $updated_at = '';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'pulsecart_workflows';
	}

	public static function from_row( array $row ): self {
		$wf                = new self();
		$wf->id            = (int) ( $row['id'] ?? 0 );
		$wf->name          = (string) ( $row['name'] ?? '' );
		$wf->status        = (string) ( $row['status'] ?? 'inactive' );
		$wf->trigger_key   = (string) ( $row['trigger_key'] ?? '' );
		$wf->action_key    = (string) ( $row['action_key'] ?? '' );
		$wf->config        = isset( $row['config'] ) && '' !== $row['config'] ? (array) json_decode( (string) $row['config'], true ) : [];
		$wf->delay_minutes = (int) ( $row['delay_minutes'] ?? 0 );
		$wf->created_at    = (string) ( $row['created_at'] ?? '' );
		$wf->updated_at    = (string) ( $row['updated_at'] ?? '' );
		return $wf;
	}

	public static function find( int $id ): ?self {
		if ( $id <= 0 ) {
			return null;
		}
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $row ? self::from_row( (array) $row ) : null;
	}

	public static function all( int $limit = 50, int $offset = 0 ): array {
		global $wpdb;
		$table = self::table();
		$limit = max( 1, min( 500, $limit ) );
		$offset = max( 0, $offset );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( [ self::class, 'from_row' ], (array) $rows );
	}

	public static function active_by_trigger( string $trigger_key ): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND trigger_key = %s', $table, 'active', $trigger_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( [ self::class, 'from_row' ], (array) $rows );
	}

	public static function active_count(): int {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Create or update.
	 *
	 * @return int|\WP_Error
	 */
	public static function save( array $data, int $id = 0 ) {
		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );

		$row = [
			// The column holds 191 characters; a longer name made the insert fail on strict databases.
			'name'          => mb_substr( sanitize_text_field( (string) ( $data['name'] ?? '' ) ), 0, 191 ),
			'status'        => self::sanitize_status( (string) ( $data['status'] ?? 'inactive' ) ),
			'trigger_key'   => sanitize_key( (string) ( $data['trigger_key'] ?? '' ) ),
			'action_key'    => sanitize_key( (string) ( $data['action_key'] ?? '' ) ),
			'config'        => wp_json_encode( (array) ( $data['config'] ?? [] ) ),
			'delay_minutes' => max( 0, min( 525600, (int) ( $data['delay_minutes'] ?? 0 ) ) ),
			'updated_at'    => $now,
		];

		if ( '' === $row['name'] ) {
			return new \WP_Error( 'pulsecart_validation', __( 'Workflow name is required.', 'pulsecart-marketing-automator' ) );
		}
		if ( '' === $row['trigger_key'] || ! Workflow_Engine::instance()->trigger_exists( $row['trigger_key'] ) ) {
			return new \WP_Error( 'pulsecart_validation', __( 'Choose a valid trigger.', 'pulsecart-marketing-automator' ) );
		}
		if ( '' === $row['action_key'] || ! Workflow_Engine::instance()->action_exists( $row['action_key'] ) ) {
			return new \WP_Error( 'pulsecart_validation', __( 'Choose a valid action.', 'pulsecart-marketing-automator' ) );
		}

		if ( $id > 0 ) {
			if ( ! self::find( $id ) ) {
				return new \WP_Error( 'pulsecart_not_found', __( 'That workflow no longer exists.', 'pulsecart-marketing-automator' ) );
			}
			$wpdb->update( $table, $row, [ 'id' => $id ], [ '%s', '%s', '%s', '%s', '%s', '%d', '%s' ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return $id;
		}

		$row['created_at'] = $now;
		$wpdb->insert( $table, $row, [ '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! $wpdb->insert_id ) {
			// Reported as saved before, with nothing in the table.
			return new \WP_Error( 'pulsecart_not_saved', __( 'The workflow could not be saved. Please try again.', 'pulsecart-marketing-automator' ) );
		}
		return (int) $wpdb->insert_id;
	}

	public static function delete( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Switch a workflow on or off.
	 *
	 * Pausing always works. Activating needs a trigger and an action this plugin has: a workflow
	 * whose trigger is missing would look active and never run.
	 */
	public static function toggle( int $id ): bool {
		$wf = self::find( $id );
		if ( ! $wf ) {
			return false;
		}
		$next = 'active' === $wf->status ? 'inactive' : 'active';
		if ( 'active' === $next && ! $wf->can_run() ) {
			return false;
		}
		global $wpdb;
		$changed = $wpdb->update( self::table(), [ 'status' => $next, 'updated_at' => current_time( 'mysql', true ) ], [ 'id' => $id ], [ '%s', '%s' ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $changed;
	}

	/**
	 * Whether this plugin has the trigger and the action the workflow names.
	 */
	public function can_run(): bool {
		$engine = Workflow_Engine::instance();
		return $engine->trigger_exists( $this->trigger_key ) && $engine->action_exists( $this->action_key );
	}

	/**
	 * Translated name of a workflow status, for the admin screens.
	 */
	public static function status_label( string $status ): string {
		return 'active' === $status ? __( 'Active', 'pulsecart-marketing-automator' ) : __( 'Inactive', 'pulsecart-marketing-automator' );
	}

	public static function sanitize_status( string $status ): string {
		return in_array( $status, [ 'active', 'inactive' ], true ) ? $status : 'inactive';
	}
}
