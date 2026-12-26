<?php
/**
 * Signed links placed in PulseCart emails: restore an abandoned cart on any device, and unsubscribe.
 *
 * Both are signed with the site's own salt (wp_hash), so a link only works for the cart or address it
 * was issued for and nothing has to be stored per email.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Email_Links {

	const RESTORE_ARG     = 'pulsecart_restore';
	const UNSUBSCRIBE_ARG = 'pulsecart_unsubscribe';

	public static function register(): void {
		// template_redirect: WooCommerce has loaded the visitor's cart and session by then.
		add_action( 'template_redirect', [ self::class, 'handle' ], 5 );
	}

	public static function optins_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'pulsecart_optins';
	}

	private static function sign( string $data, string $salt = 'pulsecart|' ): string {
		return substr( wp_hash( $salt . $data ), 0, 24 );
	}

	/**
	 * Other link formats that must keep working: the query arguments and signing prefix of a copy
	 * of this plugin that sent emails from this site before (its data was imported). People keep
	 * emails for a long time, and an unsubscribe link in one has to work.
	 *
	 * @return array<int, array{restore:string, unsubscribe:string, salt:string}>
	 */
	private static function formats(): array {
		$formats = [ [ 'restore' => self::RESTORE_ARG, 'unsubscribe' => self::UNSUBSCRIBE_ARG, 'salt' => 'pulsecart|' ] ];
		foreach ( (array) apply_filters( 'pulsecart_earlier_link_formats', [] ) as $format ) {
			if ( is_array( $format ) && isset( $format['restore'], $format['unsubscribe'], $format['salt'] ) ) {
				$formats[] = [
					'restore'     => sanitize_key( (string) $format['restore'] ),
					'unsubscribe' => sanitize_key( (string) $format['unsubscribe'] ),
					'salt'        => (string) $format['salt'],
				];
			}
		}
		return $formats;
	}

	public static function restore_url( int $cart_id, string $email ): string {
		$token = $cart_id . '.' . self::sign( 'restore|' . $cart_id . '|' . strtolower( trim( $email ) ) );
		return add_query_arg( self::RESTORE_ARG, $token, home_url( '/' ) );
	}

	public static function unsubscribe_url( string $email ): string {
		$email = strtolower( trim( $email ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe encoding of an email address for a link, not obfuscation.
		$token = rtrim( strtr( base64_encode( $email ), '+/', '-_' ), '=' ) . '.' . self::sign( 'unsub|' . $email );
		return add_query_arg( self::UNSUBSCRIBE_ARG, $token, home_url( '/' ) );
	}

	public static function is_unsubscribed( string $email ): bool {
		global $wpdb;
		$table  = self::optins_table();
		$status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE email = %s', $table, strtolower( trim( $email ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return 'unsubscribed' === $status;
	}

	/** Most recent unsubscribes, for the Customers screen. */
	public static function unsubscribed( int $limit = 50 ): array {
		global $wpdb;
		$table = self::optins_table();
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT email, updated_at FROM %i WHERE status = %s ORDER BY updated_at DESC LIMIT %d', $table, 'unsubscribed', max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function handle(): void {
		// The signed token is the credential here - these links arrive by email, so there is no nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		foreach ( self::formats() as $format ) {
			if ( isset( $_GET[ $format['restore'] ] ) ) {
				self::restore( sanitize_text_field( wp_unslash( $_GET[ $format['restore'] ] ) ), $format['salt'] );
			}
			if ( isset( $_GET[ $format['unsubscribe'] ] ) ) {
				self::unsubscribe( sanitize_text_field( wp_unslash( $_GET[ $format['unsubscribe'] ] ) ), $format['salt'] );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Refill the shopper's cart from the saved copy and send them to the cart page. Without this the
	 * reminder's link opened the plain cart page, which is empty for a guest on another device.
	 */
	private static function restore( string $token, string $salt ): void {
		$parts   = explode( '.', $token, 2 );
		$cart_id = absint( $parts[0] );
		$target  = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );

		global $wpdb;
		$table = Cart_Tracker::table();
		$row   = $cart_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT id, email, status, last_activity, cart_contents FROM %i WHERE id = %d', $table, $cart_id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$valid = $row && hash_equals( self::sign( 'restore|' . $cart_id . '|' . strtolower( trim( (string) $row['email'] ) ), $salt ), (string) ( $parts[1] ?? '' ) );

		// The link refills a cart only when all of this holds:
		// - the saved cart is still open and recent (the link stops working when the cart is bought,
		//   emptied, or untouched for 30 days);
		// - the visitor's own cart is empty (a link must never throw away what someone has in the cart).
		$open = $valid && in_array( $row['status'], [ 'active', 'abandoned' ], true ) && (string) $row['last_activity'] >= Cart_Tracker::restore_cutoff();
		if ( $open && function_exists( 'WC' ) && WC()->cart && WC()->cart->is_empty() ) {
			$items = json_decode( (string) $row['cart_contents'], true );
			if ( is_array( $items ) && $items ) {
				$session = WC()->session;
				if ( $session instanceof \WC_Session_Handler && ! $session->has_session() ) {
					$session->set_customer_session_cookie( true );
				}
				// A guest with no address yet gets the cart owner's, so the cart tracker ties the
				// refilled cart to the same shopper and the order is credited as a recovery. An
				// address the visitor already has is never replaced.
				if ( ! is_user_logged_in() && WC()->customer && '' === (string) WC()->customer->get_billing_email() ) {
					WC()->customer->set_billing_email( (string) $row['email'] );
					WC()->customer->save();
				}
				$added = 0;
				foreach ( $items as $item ) {
					$product_id = absint( $item['product_id'] ?? 0 );
					if ( $product_id <= 0 ) {
						continue;
					}
					try {
						$key = WC()->cart->add_to_cart(
							$product_id,
							max( 1, absint( $item['quantity'] ?? 1 ) ),
							absint( $item['variation_id'] ?? 0 ),
							is_array( $item['variation'] ?? null ) ? array_map( 'sanitize_text_field', $item['variation'] ) : []
						);
						$added += $key ? 1 : 0;
					} catch ( \Throwable $e ) {
						// A product that was deleted or sold out since: bring back the rest of the cart.
						continue;
					}
				}
				if ( $added > 0 ) {
					Log::info( 'cart.restore', sprintf( /* translators: %s: email */ __( 'Restored the saved cart for %s from a reminder link.', 'pulsecart-marketing-automator' ), (string) $row['email'] ), [ 'cart_id' => $cart_id ] );
				}
			}
		}
		nocache_headers();
		wp_safe_redirect( $target );
		exit;
	}

	private static function unsubscribe( string $token, string $salt ): void {
		$parts = explode( '.', $token, 2 );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reverses unsubscribe_url()'s URL-safe encoding of an email address.
		$email = strtolower( trim( (string) base64_decode( strtr( (string) $parts[0], '-_', '+/' ) ) ) );
		$valid = is_email( $email ) && hash_equals( self::sign( 'unsub|' . $email, $salt ), (string) ( $parts[1] ?? '' ) );
		$done  = false;

		// Only a POST unsubscribes: mail scanners open every link in an email, and a GET that
		// unsubscribed would remove people who never clicked. The page's button and the one-click
		// List-Unsubscribe-Post header that mail apps send are both POSTs.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( $valid && 'POST' === $method ) {
			self::set_unsubscribed( $email );
			$done = true;
		}
		self::render_page( $valid, $done || ( $valid && self::is_unsubscribed( $email ) ), $email );
		exit;
	}

	private static function set_unsubscribed( string $email ): void {
		global $wpdb;
		$table = self::optins_table();
		$now   = current_time( 'mysql', true );
		$id    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s', $table, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $id ) {
			$wpdb->update( $table, [ 'status' => 'unsubscribed', 'source' => 'email_link', 'updated_at' => $now ], [ 'id' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		} else {
			$user = get_user_by( 'email', $email );
			$wpdb->insert( $table, [ 'email' => $email, 'user_id' => $user ? (int) $user->ID : 0, 'source' => 'email_link', 'status' => 'unsubscribed', 'created_at' => $now, 'updated_at' => $now ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		}
		Log::info( 'unsubscribe', sprintf( /* translators: %s: email */ __( '%s unsubscribed from PulseCart emails.', 'pulsecart-marketing-automator' ), $email ) );
	}

	private static function render_page( bool $valid, bool $unsubscribed, string $email ): void {
		$site = get_bloginfo( 'name' );
		status_header( $valid ? 200 : 400 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
		<title><?php echo esc_html( $site ); ?></title></head>
		<body style="margin:0;background:#F8FAFC;font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#0F172A;">
		<div style="max-width:520px;margin:12vh auto;background:#fff;border-radius:14px;box-shadow:0 6px 24px rgba(15,23,42,.08);overflow:hidden;">
			<div style="padding:22px 28px;background:linear-gradient(135deg,#5B5BF7,#FF7A59);color:#fff;font-weight:700;font-size:18px;"><?php echo esc_html( $site ); ?></div>
			<div style="padding:28px;font-size:16px;line-height:1.6;">
			<?php if ( ! $valid ) : ?>
				<p style="margin:0;"><?php esc_html_e( 'This unsubscribe link is not valid. Please use the link from the most recent email you received.', 'pulsecart-marketing-automator' ); ?></p>
			<?php elseif ( $unsubscribed ) : ?>
				<p style="margin:0 0 8px;font-weight:700;"><?php esc_html_e( 'You are unsubscribed.', 'pulsecart-marketing-automator' ); ?></p>
				<p style="margin:0;color:#475569;">
					<?php
					/* translators: 1: email address, 2: store name */
					echo esc_html( sprintf( __( '%1$s will not receive these emails from %2$s any more.', 'pulsecart-marketing-automator' ), $email, $site ) );
					?>
				</p>
			<?php else : ?>
				<p style="margin:0 0 18px;">
					<?php
					/* translators: 1: email address, 2: store name */
					echo esc_html( sprintf( __( 'Stop sending these emails from %2$s to %1$s?', 'pulsecart-marketing-automator' ), $email, $site ) );
					?>
				</p>
				<form method="post"><button type="submit" style="background:#0F172A;color:#fff;border:0;border-radius:10px;padding:12px 22px;font-size:15px;font-weight:700;cursor:pointer;"><?php esc_html_e( 'Unsubscribe', 'pulsecart-marketing-automator' ); ?></button></form>
			<?php endif; ?>
			</div>
		</div>
		</body></html>
		<?php
	}
}
