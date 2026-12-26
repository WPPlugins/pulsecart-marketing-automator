<?php
/**
 * Customers page: the newest registered customers, and the addresses that unsubscribed.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_Customers {

	public static function render(): void {
		Admin::render_shell( __( 'Customers', 'pulsecart-marketing-automator' ), [ self::class, 'body' ] );
	}

	public static function body(): void {
		$customers = get_users( [
			'role__in' => [ 'customer' ],
			'number'   => 25,
			'orderby'  => 'registered',
			'order'    => 'DESC',
			'fields'   => [ 'ID', 'user_email', 'display_name', 'user_registered' ],
		] );
		?>
		<div class="pulsecart-card">
			<h2><?php esc_html_e( 'Recent customers', 'pulsecart-marketing-automator' ); ?></h2>
			<p class="pulsecart-muted"><?php esc_html_e( 'The 25 most recently registered customers. Guests who check out without an account are not listed here.', 'pulsecart-marketing-automator' ); ?></p>

			<?php if ( empty( $customers ) ) : ?>
				<div class="pulsecart-empty"><p><?php esc_html_e( 'No customers yet.', 'pulsecart-marketing-automator' ); ?></p></div>
			<?php else : ?>
				<table class="pulsecart-table">
					<thead><tr>
						<th><?php esc_html_e( 'Name', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Email', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Registered', 'pulsecart-marketing-automator' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $customers as $u ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $u->display_name ); ?></td>
								<td><?php echo esc_html( (string) $u->user_email ); ?></td>
								<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), (string) $u->user_registered ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<?php $unsubscribed = Email_Links::unsubscribed( 50 ); ?>
		<div class="pulsecart-card">
			<h2><?php esc_html_e( 'Unsubscribed', 'pulsecart-marketing-automator' ); ?></h2>
			<p class="pulsecart-muted"><?php esc_html_e( 'People who used the unsubscribe link in a PulseCart email. No workflow emails these addresses again.', 'pulsecart-marketing-automator' ); ?></p>
			<?php if ( empty( $unsubscribed ) ) : ?>
				<div class="pulsecart-empty"><p><?php esc_html_e( 'Nobody has unsubscribed.', 'pulsecart-marketing-automator' ); ?></p></div>
			<?php else : ?>
				<table class="pulsecart-table">
					<thead><tr>
						<th><?php esc_html_e( 'Email', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Unsubscribed', 'pulsecart-marketing-automator' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $unsubscribed as $row ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $row['email'] ); ?></td>
								<td><?php echo esc_html( get_date_from_gmt( (string) $row['updated_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
