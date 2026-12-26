<?php
/**
 * Privacy tools. The plugin stores shoppers' email addresses and carts, so it tells the site owner
 * what to put in the privacy policy and answers WordPress' "export" and "erase personal data" requests.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Privacy {

	public static function register(): void {
		add_action( 'admin_init', [ self::class, 'add_policy_text' ] );
		add_filter( 'wp_privacy_personal_data_exporters', [ self::class, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ self::class, 'register_eraser' ] );
	}

	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'When a shopper whose email address is known to the shop (a logged-in customer, or a guest who has given it at checkout) has products in the cart, this site stores the email address, the cart contents and the time of the last change, so that it can send a reminder if the cart is left behind.', 'pulsecart-marketing-automator' ) . '</p>';
		$text .= '<p>' . esc_html__( 'The emails are sent by this site itself. Each one has an unsubscribe link; an address that unsubscribes is kept on a list so that it is never emailed again. An activity log records which emails were sent and to which address.', 'pulsecart-marketing-automator' ) . '</p>';
		$text .= '<p>' . esc_html(
			sprintf(
				/* translators: 1: days carts are kept, 2: days log entries are kept */
				__( 'Nothing is sent to an outside service. Saved carts are deleted %1$d days after their last change. Activity log entries and finished queue entries are deleted after %2$d days (set in the plugin settings).', 'pulsecart-marketing-automator' ),
				Cart_Tracker::retention_days(),
				Log::retention_days()
			)
		) . '</p>';
		wp_add_privacy_policy_content( __( 'PulseCart Marketing Automator', 'pulsecart-marketing-automator' ), wp_kses_post( $text ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $exporters
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( $exporters ): array {
		$exporters                                  = (array) $exporters;
		$exporters['pulsecart-marketing-automator'] = [
			'exporter_friendly_name' => __( 'PulseCart carts and email preferences', 'pulsecart-marketing-automator' ),
			'callback'               => [ self::class, 'export' ],
		];
		return $exporters;
	}

	/**
	 * @param array<string, array<string, mixed>> $erasers
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( $erasers ): array {
		$erasers                                  = (array) $erasers;
		$erasers['pulsecart-marketing-automator'] = [
			'eraser_friendly_name' => __( 'PulseCart carts and email activity', 'pulsecart-marketing-automator' ),
			'callback'             => [ self::class, 'erase' ],
		];
		return $erasers;
	}

	/**
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( string $email, int $page = 1 ): array {
		global $wpdb;
		$email = Cart_Tracker::normalize_email( $email );
		$data  = [];

		$carts = Cart_Tracker::table();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, status, cart_total, cart_contents, last_activity, recovery_sent_at FROM %i WHERE email = %s ORDER BY id DESC LIMIT %d', $carts, $email, 200 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $rows as $row ) {
			$data[] = [
				'group_id'    => 'pulsecart-carts',
				'group_label' => __( 'PulseCart tracked carts', 'pulsecart-marketing-automator' ),
				'item_id'     => 'pulsecart-cart-' . (int) $row['id'],
				'data'        => [
					[ 'name' => __( 'Status', 'pulsecart-marketing-automator' ), 'value' => Cart_Tracker::status_label( (string) $row['status'] ) ],
					[ 'name' => __( 'Cart total', 'pulsecart-marketing-automator' ), 'value' => (string) $row['cart_total'] ],
					[ 'name' => __( 'Products (ID x quantity)', 'pulsecart-marketing-automator' ), 'value' => self::cart_summary( (string) $row['cart_contents'] ) ],
					[ 'name' => __( 'Last activity (UTC)', 'pulsecart-marketing-automator' ), 'value' => (string) $row['last_activity'] ],
					[ 'name' => __( 'Reminder sent (UTC)', 'pulsecart-marketing-automator' ), 'value' => (string) $row['recovery_sent_at'] ],
				],
			];
		}

		if ( Email_Links::is_unsubscribed( $email ) ) {
			$data[] = [
				'group_id'    => 'pulsecart-preferences',
				'group_label' => __( 'PulseCart email preferences', 'pulsecart-marketing-automator' ),
				'item_id'     => 'pulsecart-unsubscribed',
				'data'        => [
					[ 'name' => __( 'PulseCart emails', 'pulsecart-marketing-automator' ), 'value' => __( 'Unsubscribed', 'pulsecart-marketing-automator' ) ],
				],
			];
		}

		return [ 'data' => $data, 'done' => true ];
	}

	private static function cart_summary( string $json ): string {
		$out = [];
		foreach ( (array) json_decode( $json, true ) as $item ) {
			if ( is_array( $item ) && ! empty( $item['product_id'] ) ) {
				$out[] = absint( $item['variation_id'] ?? 0 ) ? absint( $item['variation_id'] ) . ' x ' . absint( $item['quantity'] ?? 1 ) : absint( $item['product_id'] ) . ' x ' . absint( $item['quantity'] ?? 1 );
			}
		}
		return implode( ', ', $out );
	}

	/**
	 * Remove a person's carts, the emails still waiting for them and the log lines naming them.
	 * The unsubscribe record is kept on purpose: deleting it would let the site email them again.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email, int $page = 1 ): array {
		global $wpdb;
		$email = Cart_Tracker::normalize_email( $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return [ 'items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true ];
		}

		$removed = 0;
		$more    = false;
		/**
		 * Table-name prefixes (after $wpdb->prefix) that hold this plugin's data. A copy of the
		 * plugin that was imported from adds its own, so an erased person is erased there too.
		 *
		 * @param string[] $prefixes
		 */
		$prefixes = array_unique( array_map( 'sanitize_key', (array) apply_filters( 'pulsecart_data_prefixes', [ 'pulsecart_' ] ) ) );
		$prefixes = array_filter( $prefixes, static fn( $prefix ) => 1 === preg_match( '/^[a-z0-9]{3,20}_$/', $prefix ) );
		foreach ( $prefixes as $prefix ) {
			$carts = $wpdb->prefix . $prefix . 'carts';
			$queue = $wpdb->prefix . $prefix . 'queue';
			$logs  = $wpdb->prefix . $prefix . 'logs';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $carts ) ) ) ) {
				continue;
			}

			$removed += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email = %s', $carts, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			// Queue rows keep the address inside their JSON payload.
			$like     = '%' . $wpdb->esc_like( '"email":' . wp_json_encode( $email ) ) . '%';
			$removed += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE payload LIKE %s', $queue, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			// Log lines name the address in their text. LIKE finds candidates; the exact check
			// below keeps "a@b.com" from also deleting the lines of "xa@b.com".
			$like = '%' . $wpdb->esc_like( $email ) . '%';
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, message FROM %i WHERE message LIKE %s LIMIT %d', $logs, $like, 2000 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$found = 0;
			foreach ( $rows as $row ) {
				if ( preg_match( '/(?<![A-Za-z0-9._%+-])' . preg_quote( $email, '/' ) . '(?!\.?[A-Za-z0-9-])/i', (string) $row['message'] ) ) {
					$removed += (int) $wpdb->delete( $logs, [ 'id' => (int) $row['id'] ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					++$found;
				}
			}
			// A full page of candidates of which some were removed: there may be more. WordPress calls again.
			if ( 2000 === count( $rows ) && $found > 0 ) {
				$more = true;
			}
		}

		$retained = Email_Links::is_unsubscribed( $email );
		$messages = [];
		if ( $retained ) {
			$messages[] = __( 'PulseCart kept the record that this address unsubscribed, so that it is never emailed again.', 'pulsecart-marketing-automator' );
		}

		return [
			'items_removed'  => $removed > 0,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => ! $more,
		];
	}
}
