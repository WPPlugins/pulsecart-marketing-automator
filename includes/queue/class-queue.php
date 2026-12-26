<?php
/**
 * Queue: stores deferred work (e.g. recovery emails) and dispatches it via Action Scheduler.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Queue {

	private static ?Queue $instance = null;

	public static function instance(): Queue {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'pulsecart_queue';
	}

	public function register(): void {
		add_action( 'pulsecart_run_queue', [ $this, 'run_due' ] );
		add_action( 'pulsecart_prune_logs', [ $this, 'daily_cleanup' ] );
	}

	public function enqueue( int $workflow_id, int $object_id, array $payload, int $delay_seconds = 0 ): int {
		global $wpdb;
		$run_at = gmdate( 'Y-m-d H:i:s', time() + max( 0, $delay_seconds ) );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table(),
			[
				'workflow_id' => $workflow_id,
				'object_id'   => $object_id,
				'payload'     => wp_json_encode( $payload ),
				'run_at'      => $run_at,
				'status'      => 'pending',
				'attempts'    => 0,
				'created_at'  => current_time( 'mysql', true ),
			],
			[ '%d', '%d', '%s', '%s', '%s', '%d', '%s' ]
		);
		return (int) $wpdb->insert_id;
	}

	public function run_due(): void {
		if ( $this->is_circuit_open() ) {
			// This tick runs every minute and the breaker stays open for a while, so it is
			// logged once an hour, not on every tick.
			if ( ! get_transient( 'pulsecart_circuit_logged' ) ) {
				Log::warn( 'queue', __( 'Sending is paused because emails kept failing. The queue will try again shortly.', 'pulsecart-marketing-automator' ) );
				set_transient( 'pulsecart_circuit_logged', 1, HOUR_IN_SECONDS );
			}
			return;
		}

		$this->reclaim_stalled();

		// The tick runs once a minute, so the Send rate cap setting is how many jobs one tick may send.
		// The filter can lower it, never raise it.
		$rate_cap   = max( 1, (int) get_option( 'pulsecart_send_rate_per_minute', 30 ) );
		$batch_size = max( 1, min( $rate_cap, (int) apply_filters( 'pulsecart_queue_batch_size', $rate_cap ) ) );

		// A big batch must not outlive the request: a tick killed by the host's time limit leaves a row
		// "running" until reclaim_stalled() counts it as a failed attempt. Stop claiming new jobs once
		// the budget is spent - rows not reached stay pending and go out on the next tick.
		$limit   = (int) ini_get( 'max_execution_time' );
		$budget  = (int) apply_filters( 'pulsecart_queue_time_budget', $limit > 0 ? min( 45, (int) floor( $limit * 0.6 ) ) : 45 );
		$budget  = max( 5, $budget );
		$started = microtime( true );

		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND run_at <= %s ORDER BY run_at ASC LIMIT %d', $table, 'pending', $now, $batch_size ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( empty( $rows ) ) {
			return;
		}

		// Failed sends are counted across ticks: a small store has one or two emails due per minute,
		// and a count kept inside one tick would never reach the limit there.
		$failures_in_a_row = (int) get_transient( 'pulsecart_mail_failures' );
		$failures_before   = $failures_in_a_row;
		$trip_after        = max( 2, (int) apply_filters( 'pulsecart_circuit_failures', 5 ) );
		$late_days         = max( 1, (int) apply_filters( 'pulsecart_queue_max_late_days', 7 ) );
		$too_late          = gmdate( 'Y-m-d H:i:s', time() - ( $late_days * DAY_IN_SECONDS ) );

		foreach ( $rows as $row ) {
			if ( microtime( true ) - $started >= $budget ) {
				break;
			}

			// Two runners can hold the same list of pending rows: WP-Cron beside a real cron, a tick
			// still working when the next one starts, or "wp action-scheduler run". Only the runner
			// whose UPDATE changes the row may send it; the other one skips it. Without this check
			// the same email went out twice.
			if ( ! $this->claim( (int) $row['id'], $now ) ) {
				continue;
			}

			$payload  = (array) json_decode( (string) $row['payload'], true );
			$workflow = Workflow::find( (int) $row['workflow_id'] );

			if ( ! $workflow ) {
				$wpdb->update( $table, [ 'status' => 'failed' ], [ 'id' => (int) $row['id'] ], [ '%s' ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				continue;
			}

			// Pausing a workflow stops its emails, including the ones already waiting: someone who
			// pauses a workflow because its text is wrong does not expect it to keep sending.
			// And an email that is very late (the site or the plugin was off for days) is not sent
			// at all: a "you left something behind" a week after the fact helps nobody.
			$message = '';
			if ( 'active' !== $workflow->status ) {
				/* translators: %s: workflow name */
				$message = __( 'Did not send a queued email of "%s": the workflow is paused.', 'pulsecart-marketing-automator' );
			} elseif ( (string) $row['run_at'] < $too_late ) {
				/* translators: %s: workflow name */
				$message = __( 'Did not send a queued email of "%s": it was due too long ago.', 'pulsecart-marketing-automator' );
			}
			if ( '' !== $message ) {
				$wpdb->update( $table, [ 'status' => 'cancelled' ], [ 'id' => (int) $row['id'] ], [ '%s' ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				Log::info( 'queue', sprintf( $message, $workflow->name ), [ 'workflow_id' => $workflow->id ] );
				continue;
			}

			$result = Workflow_Engine::instance()->execute_action( $workflow, (int) $row['object_id'], $payload );

			$attempts = (int) $row['attempts'] + 1;
			$max      = max( 1, (int) apply_filters( 'pulsecart_queue_max_attempts', 3 ) );

			if ( is_wp_error( $result ) ) {
				// Permanent failure - see Abstract_Action::execute(). Retrying it would
				// only repeat the same complaint on a five- then ten-minute back-off.
				$update = [ 'status' => 'failed', 'attempts' => $attempts ];
				$format = [ '%s', '%d' ];
				Log::error( 'queue', sprintf(
					/* translators: 1: queue row id, 2: why the job can never succeed */
					__( 'Queue job #%1$d cannot succeed: %2$s', 'pulsecart-marketing-automator' ),
					(int) $row['id'],
					$result->get_error_message()
				), [ 'workflow_id' => (int) $row['workflow_id'] ] );
			} elseif ( $result ) {
				$update            = [ 'status' => 'completed', 'attempts' => $attempts ];
				$format            = [ '%s', '%d' ];
				$failures_in_a_row = 0;
			} elseif ( $attempts < $max ) {
				// Back off and let a later tick pick it up.
				$update = [
					'status'   => 'pending',
					'attempts' => $attempts,
					'run_at'   => gmdate( 'Y-m-d H:i:s', time() + ( $attempts * 5 * MINUTE_IN_SECONDS ) ),
				];
				$format = [ '%s', '%d', '%s' ];
				++$failures_in_a_row;
			} else {
				$update = [ 'status' => 'failed', 'attempts' => $attempts ];
				$format = [ '%s', '%d' ];
				++$failures_in_a_row;
				Log::error( 'queue', sprintf(
					/* translators: 1: queue row id, 2: number of attempts */
					__( 'Giving up on queue job #%1$d after %2$d attempts.', 'pulsecart-marketing-automator' ),
					(int) $row['id'],
					$attempts
				), [ 'workflow_id' => (int) $row['workflow_id'] ] );
			}

			$wpdb->update( $table, $update, [ 'id' => (int) $row['id'] ], $format, [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			// The circuit breaker. When the mail server is down every job in the batch fails, each
			// one burns an attempt, and after three ticks every queued email is lost. Stop early
			// instead: the rows not reached keep their attempts and go out once mail works again.
			if ( $failures_in_a_row >= $trip_after && $this->trip_circuit( $failures_in_a_row ) ) {
				$failures_in_a_row = 0;
				break;
			}
		}

		if ( $failures_in_a_row !== $failures_before ) {
			if ( $failures_in_a_row > 0 ) {
				set_transient( 'pulsecart_mail_failures', $failures_in_a_row, HOUR_IN_SECONDS );
			} else {
				delete_transient( 'pulsecart_mail_failures' );
			}
		}
	}

	/**
	 * Mark one pending row as running. False when another runner got there first.
	 * run_at doubles as the claim time, so reclaim_stalled() can tell how long a row has been stuck.
	 */
	private function claim( int $id, string $now ): bool {
		global $wpdb;
		$table   = self::table();
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, run_at = %s WHERE id = %d AND status = %s', $table, 'running', $now, $id, 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return 1 === (int) $changed;
	}

	/**
	 * Pause the queue for a while after a run of failed sends. Only when the setting is on.
	 */
	private function trip_circuit( int $failures ): bool {
		if ( ! get_option( 'pulsecart_circuit_breaker_enabled', true ) ) {
			return false;
		}
		$minutes = max( 1, (int) apply_filters( 'pulsecart_circuit_pause_minutes', 15 ) );
		set_transient( 'pulsecart_circuit_open', 1, $minutes * MINUTE_IN_SECONDS );
		set_transient( 'pulsecart_circuit_logged', 1, HOUR_IN_SECONDS );
		Log::warn( 'queue', sprintf(
			/* translators: 1: number of failed emails in a row, 2: minutes the queue is paused */
			__( '%1$d emails in a row could not be sent, so sending is paused for %2$d minutes. Check that this site can send email.', 'pulsecart-marketing-automator' ),
			$failures,
			$minutes
		) );
		return true;
	}

	/**
	 * Return jobs stuck in "running" to the queue.
	 *
	 * run_due() flips a row to running before handing it to the action. If PHP dies
	 * mid-action - memory limit, request timeout, a fatal the try/catch cannot see -
	 * the row stays running forever and is never selected again, silently losing the
	 * send. Anything claimed longer ago than the threshold is treated as stalled.
	 */
	private function reclaim_stalled(): void {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - (int) apply_filters( 'pulsecart_queue_stalled_after', 10 * MINUTE_IN_SECONDS ) );
		$max    = max( 1, (int) apply_filters( 'pulsecart_queue_max_attempts', 3 ) );

		// A stalled claim counts as an attempt: a job that kills PHP does so every time it runs,
		// so without this it was handed back to the queue every ten minutes forever. Retire the
		// ones that have used up their attempts before returning the rest.
		$given_up = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, attempts = attempts + 1 WHERE status = %s AND run_at <= %s AND attempts + 1 >= %d', $table, 'failed', 'running', $cutoff, $max ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( $given_up > 0 ) {
			Log::error( 'queue', sprintf(
				/* translators: %d: number of queue jobs abandoned after repeated stalls */
				_n( 'Gave up on %d queue job that kept stalling.', 'Gave up on %d queue jobs that kept stalling.', $given_up, 'pulsecart-marketing-automator' ),
				$given_up
			) );
		}

		$reclaimed = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, attempts = attempts + 1 WHERE status = %s AND run_at <= %s', $table, 'pending', 'running', $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( $reclaimed > 0 ) {
			Log::warn( 'queue', sprintf(
				/* translators: %d: number of queue jobs returned to pending */
				_n( 'Returned %d stalled job to the queue.', 'Returned %d stalled jobs to the queue.', $reclaimed, 'pulsecart-marketing-automator' ),
				$reclaimed
			) );
		}
	}

	/**
	 * The daily clean-up: old activity log entries, old finished queue rows and old carts.
	 */
	public function daily_cleanup(): void {
		Log::prune();
		$this->prune_finished();
		Cart_Tracker::prune();
		$this->prune_imported_copies();
	}

	/**
	 * A copy of the plugin whose data was imported keeps its own tables until it is deleted. The
	 * people in them are covered by the same promise: old carts, log entries and finished queue
	 * rows are deleted there too.
	 */
	private function prune_imported_copies(): void {
		global $wpdb;
		$prefixes = array_diff( array_unique( array_map( 'sanitize_key', (array) apply_filters( 'pulsecart_data_prefixes', [ 'pulsecart_' ] ) ) ), [ 'pulsecart_' ] );
		$prefixes = array_filter( $prefixes, static fn( $prefix ) => 1 === preg_match( '/^[a-z0-9]{3,20}_$/', $prefix ) );
		$log_cut  = gmdate( 'Y-m-d H:i:s', time() - ( Log::retention_days() * DAY_IN_SECONDS ) );
		$cart_cut = gmdate( 'Y-m-d H:i:s', time() - ( Cart_Tracker::retention_days() * DAY_IN_SECONDS ) );
		foreach ( $prefixes as $prefix ) {
			$carts = $wpdb->prefix . $prefix . 'carts';
			$logs  = $wpdb->prefix . $prefix . 'logs';
			$queue = $wpdb->prefix . $prefix . 'queue';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $carts ) ) ) ) {
				continue;
			}
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_activity < %s', $carts, $cart_cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $logs, $log_cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE run_at < %s', $queue, $log_cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
	}

	/**
	 * Delete finished jobs older than the log retention. Each row holds a shopper's email address,
	 * and nothing ever removed them, so the table only grew.
	 */
	public function prune_finished(): int {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( Log::retention_days() * DAY_IN_SECONDS ) );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status IN ( %s, %s, %s ) AND run_at < %s', $table, 'completed', 'failed', 'cancelled', $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public function is_circuit_open(): bool {
		if ( ! get_option( 'pulsecart_circuit_breaker_enabled', true ) ) {
			return false;
		}
		$flag = get_transient( 'pulsecart_circuit_open' );
		return ! empty( $flag );
	}

	public function pending_count(): int {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
