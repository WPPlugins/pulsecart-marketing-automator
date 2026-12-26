<?php
/**
 * Cart Recovery page: lists recent carts, status, totals.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_Cart_Recovery {

	public static function render(): void {
		Admin::render_shell( __( 'Cart Recovery', 'pulsecart-marketing-automator' ), [ self::class, 'body' ] );
	}

	public static function body(): void {
		$counts = Cart_Tracker::counts_by_status();
		$rows   = Cart_Tracker::recent( 50 );
		?>
		<section class="pulsecart-grid pulsecart-grid-3">
			<div class="pulsecart-stat pulsecart-stat-info">
				<span class="pulsecart-stat-dot" aria-hidden="true"></span>
				<div class="pulsecart-stat-label"><?php esc_html_e( 'Active', 'pulsecart-marketing-automator' ); ?></div>
				<div class="pulsecart-stat-value"><?php echo (int) $counts['active']; ?></div>
			</div>
			<div class="pulsecart-stat pulsecart-stat-warning">
				<span class="pulsecart-stat-dot" aria-hidden="true"></span>
				<div class="pulsecart-stat-label"><?php esc_html_e( 'Abandoned', 'pulsecart-marketing-automator' ); ?></div>
				<div class="pulsecart-stat-value"><?php echo (int) $counts['abandoned']; ?></div>
			</div>
			<div class="pulsecart-stat pulsecart-stat-success">
				<span class="pulsecart-stat-dot" aria-hidden="true"></span>
				<div class="pulsecart-stat-label"><?php esc_html_e( 'Recovered', 'pulsecart-marketing-automator' ); ?></div>
				<div class="pulsecart-stat-value"><?php echo (int) $counts['recovered']; ?></div>
			</div>
		</section>

		<section class="pulsecart-card pulsecart-mt-24">
			<h2><?php esc_html_e( 'Recent carts', 'pulsecart-marketing-automator' ); ?></h2>
			<?php if ( empty( $rows ) ) : ?>
				<div class="pulsecart-empty"><p><?php esc_html_e( 'No carts tracked yet. A cart appears here once a shopper with a known email address adds something to it.', 'pulsecart-marketing-automator' ); ?></p></div>
			<?php else : ?>
				<table class="pulsecart-table">
					<thead><tr>
						<th><?php esc_html_e( 'ID', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Customer', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Total', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Status', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Last activity', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Recovered order', 'pulsecart-marketing-automator' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $rows as $r ) :
							$status = (string) $r['status'];
							$tone   = 'recovered' === $status
								? 'success'
								: ( 'abandoned' === $status ? 'warning' : ( 'active' === $status ? 'info' : 'muted' ) );
							?>
							<tr>
								<td class="pulsecart-num">#<?php echo (int) $r['id']; ?></td>
								<td><?php echo esc_html( (string) $r['email'] ); ?></td>
								<td class="pulsecart-num"><?php echo wp_kses_post( function_exists( 'wc_price' ) ? wc_price( (float) $r['cart_total'] ) : esc_html( number_format_i18n( (float) $r['cart_total'], 2 ) ) ); ?></td>
								<td><span class="pulsecart-pill pulsecart-pill-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( Cart_Tracker::status_label( $status ) ); ?></span></td>
								<td><?php echo esc_html( get_date_from_gmt( (string) $r['last_activity'], 'Y-m-d H:i' ) ); ?></td>
								<td class="pulsecart-num"><?php echo esc_html( $r['recovered_order_id'] ? '#' . (int) $r['recovered_order_id'] : '—' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}
}
