<?php
/**
 * Tracks customer carts so abandoned-cart workflows have something to act on.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Cart_Tracker {

	private static ?Cart_Tracker $instance = null;

	public static function instance(): Cart_Tracker {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'pulsecart_carts';
	}

	public function register(): void {
		add_action( 'woocommerce_add_to_cart', [ $this, 'mark_active' ], 20, 0 );
		add_action( 'woocommerce_cart_updated', [ $this, 'mark_active' ], 20 );

		// The thank-you page alone is not enough: a shopper who pays at an off-site gateway and
		// closes the tab never sees it, so the cart stayed open and was "abandoned" - and reminded -
		// after a paid order. The order itself is the reliable signal.
		add_action( 'woocommerce_thankyou', [ $this, 'mark_recovered' ], 20, 1 );
		add_action( 'woocommerce_payment_complete', [ $this, 'mark_recovered' ], 20, 1 );
		add_action( 'woocommerce_order_status_processing', [ $this, 'mark_recovered' ], 20, 1 );
		add_action( 'woocommerce_order_status_completed', [ $this, 'mark_recovered' ], 20, 1 );
		add_action( 'woocommerce_order_status_on-hold', [ $this, 'mark_recovered' ], 20, 1 );

		add_action( 'pulsecart_scan_abandoned_carts', [ $this, 'scan_abandoned' ] );
	}

	/**
	 * Emails are compared as typed by some databases and case-blind by others. Store one form.
	 */
	public static function normalize_email( string $email ): string {
		return strtolower( trim( $email ) );
	}

	/**
	 * How long after its last activity an abandoned cart still counts as "the same visit".
	 *
	 * Inside the window a returning shopper continues that cart and an order is a recovery.
	 * After it, the old cart is history: a new visit opens a new cart, which can be abandoned
	 * and reminded again, and a later order is not credited to a reminder sent weeks ago.
	 */
	public static function reopen_cutoff(): string {
		$days = max( 1, (int) apply_filters( 'pulsecart_cart_reopen_days', 7 ) );
		return gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
	}

	/**
	 * How long the cart link in a reminder keeps refilling the cart, counted from the cart's last
	 * activity. Longer than the reopen window, because a workflow may send its reminder later.
	 */
	public static function restore_cutoff(): string {
		$days = max( 1, (int) apply_filters( 'pulsecart_restore_link_days', 30 ) );
		return gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
	}

	/**
	 * The email address of whoever is shopping right now, or '' when it is not known yet.
	 */
	private function shopper_email( int $user_id ): string {
		$email = '';
		if ( $user_id ) {
			$user  = get_userdata( $user_id );
			$email = $user ? (string) $user->user_email : '';
		}
		if ( '' === $email && WC()->customer ) {
			$email = (string) WC()->customer->get_billing_email();
		}
		return self::normalize_email( $email );
	}

	public function mark_active(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$user_id = get_current_user_id();
		$email   = $this->shopper_email( $user_id );
		if ( '' === $email ) {
			return; // We can't follow up without an email.
		}

		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );

		// A shopper coming back to an abandoned cart - usually from the reminder email - updates that
		// same cart: it stays "abandoned", so the scan does not fire twice, and the order marks it
		// recovered. But only while the cart is recent. An abandoned cart used to be continued for
		// ever, so someone who abandoned once and never bought could never be reminded again.
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, last_activity, cart_hash FROM %i WHERE email = %s AND status IN ( %s, %s ) ORDER BY id DESC LIMIT 1', $table, $email, 'active', 'abandoned' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$continue = $existing && ( 'active' === $existing['status'] || (string) $existing['last_activity'] >= self::reopen_cutoff() );

		// The shopper emptied the cart: there is nothing left to remind them about. The saved copy
		// used to stay "active", was abandoned an hour later, and the reminder's link put back
		// the very products they had removed.
		if ( WC()->cart->is_empty() ) {
			if ( $continue ) {
				$wpdb->update( $table, [ 'status' => 'emptied', 'last_activity' => $now ], [ 'id' => (int) $existing['id'] ], [ '%s', '%s' ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			}
			return;
		}

		$cart_contents = WC()->cart->get_cart();
		$cart_total    = (float) WC()->cart->get_total( 'edit' );
		$cart_hash     = md5( (string) wp_json_encode( $cart_contents ) . '|' . $cart_total );

		// WooCommerce fires its cart hooks several times in one request, and again on every page
		// view. Write only when the cart changed, or once a minute to keep "last activity" fresh.
		if ( $continue && $cart_hash === (string) $existing['cart_hash'] && (string) $existing['last_activity'] >= gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ) ) {
			return;
		}

		$session_key = WC()->session ? (string) WC()->session->get_customer_id() : '';

		if ( $continue ) {
			$wpdb->update( $table, [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				'cart_contents' => wp_json_encode( $cart_contents ),
				'cart_total'    => $cart_total,
				'cart_hash'     => $cart_hash,
				'last_activity' => $now,
				'session_key'   => $session_key,
			], [ 'id' => (int) $existing['id'] ], [ '%s', '%f', '%s', '%s', '%s' ], [ '%d' ] );
		} else {
			$wpdb->insert( $table, [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				'user_id'       => (int) $user_id,
				'email'         => $email,
				'session_key'   => $session_key,
				'cart_hash'     => $cart_hash,
				'cart_contents' => wp_json_encode( $cart_contents ),
				'cart_total'    => $cart_total,
				'status'        => 'active',
				'last_activity' => $now,
				'created_at'    => $now,
			], [ '%d', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s' ] );

			// Two requests of the same shopper can arrive together and both find no open cart.
			// The later row steps back, or the shopper would be reminded twice.
			$mine  = (int) $wpdb->insert_id;
			$first = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM %i WHERE email = %s AND status = %s', $table, $email, 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $mine && $first && $first < $mine ) {
				$wpdb->delete( $table, [ 'id' => $mine ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			}
		}
	}

	/**
	 * Close the shopper's open carts once they have an order. Safe to call more than once.
	 *
	 * @param int|mixed $order_id Order ID, as passed by the WooCommerce hooks above.
	 */
	public function mark_recovered( $order_id ): void {
		$order_id = (int) $order_id;
		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		// The thank-you page is also shown for an order whose payment failed. Nothing was bought: the
		// cart stays open, and its reminder still goes out. (An order still waiting for its payment
		// does close the cart: reminding someone who is paying would be worse.)
		if ( $order->has_status( [ 'failed', 'cancelled' ] ) ) {
			return;
		}

		// A logged-in customer's cart is tracked under the account's address, but the order may carry
		// another billing address. Matching the billing address alone left that cart open, and the
		// customer got a reminder after paying. So: the billing address, the account's address,
		// and the account itself.
		$billing = self::normalize_email( (string) $order->get_billing_email() );
		$account = '';
		$user_id = (int) $order->get_customer_id();
		if ( $user_id ) {
			$user    = get_userdata( $user_id );
			$account = $user ? self::normalize_email( (string) $user->user_email ) : '';
		}
		if ( '' === $billing && '' === $account && ! $user_id ) {
			return;
		}

		global $wpdb;
		$table = self::table();
		$cutoff = self::reopen_cutoff();
		// Whose carts: the same three tests in both statements below (billing address, account
		// address, account). A test whose value is empty (an order without a billing email, a guest
		// order) matches nothing.

		// A cart that was marked "abandoned" is the only kind that can be *recovered*: the shopper
		// left, we emailed, they came back. Only a recent one, though - an order placed months later
		// was not won back by that reminder, and counting it inflated the recovery rate.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'UPDATE %i SET status = %s, recovered_order_id = %d WHERE ( ( %s <> \'\' AND email = %s ) OR ( %s <> \'\' AND email = %s ) OR ( %d > 0 AND user_id = %d ) ) AND status = %s AND last_activity >= %s',
				$table,
				'recovered',
				$order_id,
				$billing,
				$billing,
				$account,
				$account,
				$user_id,
				$user_id,
				'abandoned',
				$cutoff
			)
		);

		// A cart that was still active simply converted on its own. Close it out so the
		// abandoned-cart scan cannot pick it up minutes after the order, but do not count it as a
		// recovery - nothing was recovered.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'UPDATE %i SET status = %s, recovered_order_id = %d WHERE ( ( %s <> \'\' AND email = %s ) OR ( %s <> \'\' AND email = %s ) OR ( %d > 0 AND user_id = %d ) ) AND status = %s',
				$table,
				'converted',
				$order_id,
				$billing,
				$billing,
				$account,
				$account,
				$user_id,
				$user_id,
				'active'
			)
		);
	}

	public function scan_abandoned(): void {
		$threshold = max( 5, (int) get_option( 'pulsecart_cart_threshold_minutes', 60 ) );
		$cutoff    = gmdate( 'Y-m-d H:i:s', time() - ( $threshold * MINUTE_IN_SECONDS ) );

		global $wpdb;
		$table = self::table();

		// A cart nobody touched for much longer than that is old news: the site or the plugin was
		// switched off for a while. Close it without a reminder. "Much longer" is the reopen window,
		// and always at least a day more than the abandon time, whatever that is set to.
		$stale = min( self::reopen_cutoff(), gmdate( 'Y-m-d H:i:s', time() - ( $threshold * MINUTE_IN_SECONDS ) - DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE status = %s AND last_activity < %s', $table, 'abandoned', 'active', $stale ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email, cart_total FROM %i WHERE status = %s AND last_activity <= %s LIMIT %d', $table, 'active', $cutoff, 50 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( empty( $rows ) ) {
			return;
		}
		foreach ( $rows as $row ) {
			// Only the scan that actually flips the cart may fire the trigger. Two scans running
			// at once both held the same list, and each queued its own set of reminders.
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE id = %d AND status = %s', $table, 'abandoned', (int) $row['id'], 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( 1 !== (int) $changed ) {
				continue;
			}
			/**
			 * A tracked cart has just been marked abandoned.
			 *
			 * @param int    $cart_id
			 * @param string $email
			 * @param float  $cart_total
			 */
			do_action( 'pulsecart_trigger_cart_abandoned', (int) $row['id'], (string) $row['email'], (float) $row['cart_total'] );
		}
	}

	/**
	 * How long a cart is kept after its last activity, in days.
	 */
	public static function retention_days(): int {
		return max( 30, (int) apply_filters( 'pulsecart_cart_retention_days', 90 ) );
	}

	/**
	 * Delete carts older than the retention. Each row holds a shopper's email address and what was
	 * in the cart, and nothing ever removed them.
	 */
	public static function prune(): int {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( self::retention_days() * DAY_IN_SECONDS ) );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_activity < %s', $table, $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Stamp the moment a recovery email went out, so the Cart Recovery screen can show it.
	 */
	public static function mark_recovery_sent( int $cart_id ): void {
		if ( $cart_id <= 0 ) {
			return;
		}
		global $wpdb;
		$wpdb->update( self::table(), [ 'recovery_sent_at' => current_time( 'mysql', true ) ], [ 'id' => $cart_id ], [ '%s' ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Current status of one tracked cart, or '' if it no longer exists.
	 */
	public static function status_of( int $cart_id ): string {
		global $wpdb;
		$table = self::table();
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $table, $cart_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function counts_by_status(): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) as c FROM %i GROUP BY status', $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$out   = [ 'active' => 0, 'abandoned' => 0, 'recovered' => 0, 'converted' => 0, 'emptied' => 0 ];
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r['status'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * Translated name of a cart status, for the admin screens.
	 */
	public static function status_label( string $status ): string {
		$labels = [
			'active'    => __( 'Active', 'pulsecart-marketing-automator' ),
			'abandoned' => __( 'Abandoned', 'pulsecart-marketing-automator' ),
			'recovered' => __( 'Recovered', 'pulsecart-marketing-automator' ),
			'converted' => __( 'Converted', 'pulsecart-marketing-automator' ),
			'emptied'   => __( 'Emptied', 'pulsecart-marketing-automator' ),
		];
		return $labels[ $status ] ?? $status;
	}

	public static function recent( int $limit = 25 ): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email, cart_total, status, last_activity, recovered_order_id FROM %i ORDER BY id DESC LIMIT %d', $table, max( 1, min( 100, $limit ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return is_array( $rows ) ? $rows : [];
	}
}
