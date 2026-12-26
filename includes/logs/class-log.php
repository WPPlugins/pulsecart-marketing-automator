<?php
/**
 * Log writer + reader.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Log {

	public const LEVEL_INFO    = 'info';
	public const LEVEL_WARNING = 'warning';
	public const LEVEL_ERROR   = 'error';
	public const LEVEL_SUCCESS = 'success';

	/** Longest retention the Settings screen accepts, in days. */
	public const RETENTION_MAX = 365;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'pulsecart_logs';
	}

	/**
	 * @return array<string, string> Level => translated name.
	 */
	public static function levels(): array {
		return [
			self::LEVEL_SUCCESS => __( 'Success', 'pulsecart-marketing-automator' ),
			self::LEVEL_INFO    => __( 'Info', 'pulsecart-marketing-automator' ),
			self::LEVEL_WARNING => __( 'Warning', 'pulsecart-marketing-automator' ),
			self::LEVEL_ERROR   => __( 'Error', 'pulsecart-marketing-automator' ),
		];
	}

	public static function level_label( string $level ): string {
		return self::levels()[ $level ] ?? $level;
	}

	public static function write( string $level, string $source, string $message, array $context = [] ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table(),
			[
				'level'      => sanitize_key( $level ),
				// Not sanitize_key(): it strips the dots in sources like
				// "action.send_email", which made the logs read "actionsend_email".
				'source'     => self::sanitize_source( $source ),
				'message'    => wp_strip_all_tags( $message ),
				'context'    => $context ? wp_json_encode( $context ) : null,
				'created_at' => current_time( 'mysql', true ),
			],
			[ '%s', '%s', '%s', '%s', '%s' ]
		);
	}

	/**
	 * Log sources are dotted identifiers (engine.dispatch, action.send_email).
	 * Allow lowercase letters, digits, underscore, dash and dot; drop the rest.
	 */
	private static function sanitize_source( string $source ): string {
		$source = preg_replace( '/[^a-z0-9_.\-]/', '', strtolower( $source ) );
		return substr( (string) $source, 0, 64 );
	}

	public static function info( string $source, string $message, array $context = [] ): void {
		self::write( self::LEVEL_INFO, $source, $message, $context );
	}

	public static function success( string $source, string $message, array $context = [] ): void {
		self::write( self::LEVEL_SUCCESS, $source, $message, $context );
	}

	public static function warn( string $source, string $message, array $context = [] ): void {
		self::write( self::LEVEL_WARNING, $source, $message, $context );
	}

	public static function error( string $source, string $message, array $context = [] ): void {
		self::write( self::LEVEL_ERROR, $source, $message, $context );
	}

	public static function fetch( int $limit = 50, int $offset = 0, string $level = '' ): array {
		global $wpdb;
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$table  = self::table();
		if ( '' !== $level ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE level = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $level, $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Row count, optionally narrowed to one level.
	 */
	public static function count( string $level = '' ): int {
		global $wpdb;
		$table = self::table();
		if ( '' !== $level ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE level = %s', $table, $level ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * How long activity is kept, in days. One place decides it, so the Settings field, the Logs
	 * screen and the daily clean-up can never disagree.
	 */
	public static function retention_days(): int {
		return max( 1, min( self::RETENTION_MAX, (int) get_option( 'pulsecart_log_retention_days', 7 ) ) );
	}

	public static function prune(): int {
		global $wpdb;
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - ( self::retention_days() * DAY_IN_SECONDS ) );
		$table   = self::table();
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $deleted;
	}
}
