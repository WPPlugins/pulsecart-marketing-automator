<?php
/**
 * Reports page: cart counts and the recovery rate.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_Reports {

	public static function render(): void {
		Admin::render_shell( __( 'Reports', 'pulsecart-marketing-automator' ), [ self::class, 'body' ] );
	}

	public static function body(): void {
		$counts = Cart_Tracker::counts_by_status();
		$total  = array_sum( $counts );

		// Of the carts that were actually abandoned, how many came back? Dividing by
		// every cart ever tracked (as this used to) makes the rate fall as the store
		// gets busier, which says nothing about how well recovery is working.
		$recoverable = $counts['abandoned'] + $counts['recovered'];
		$rate        = $recoverable > 0 ? round( ( $counts['recovered'] / $recoverable ) * 100, 1 ) : 0.0;
		?>
		<section class="pulsecart-grid pulsecart-grid-3">
			<div class="pulsecart-stat pulsecart-stat-primary">
				<span class="pulsecart-stat-dot" aria-hidden="true"></span>
				<div class="pulsecart-stat-label"><?php esc_html_e( 'Carts tracked', 'pulsecart-marketing-automator' ); ?></div>
				<div class="pulsecart-stat-value"><?php echo (int) $total; ?></div>
			</div>
			<div class="pulsecart-stat pulsecart-stat-success">
				<span class="pulsecart-stat-dot" aria-hidden="true"></span>
				<div class="pulsecart-stat-label"><?php esc_html_e( 'Recovery rate', 'pulsecart-marketing-automator' ); ?></div>
				<p class="pulsecart-help"><?php esc_html_e( 'of abandoned carts', 'pulsecart-marketing-automator' ); ?></p>
				<div class="pulsecart-stat-value"><?php echo esc_html( (string) $rate ); ?>%</div>
			</div>
			<div class="pulsecart-stat pulsecart-stat-info">
				<span class="pulsecart-stat-dot" aria-hidden="true"></span>
				<div class="pulsecart-stat-label"><?php esc_html_e( 'Active workflows', 'pulsecart-marketing-automator' ); ?></div>
				<div class="pulsecart-stat-value"><?php echo (int) Workflow::active_count(); ?></div>
			</div>
		</section>
		<p class="pulsecart-muted">
			<?php
			printf(
				/* translators: %d: number of days carts are kept */
				esc_html( _n( 'These numbers cover carts from the last %d day: older carts are deleted.', 'These numbers cover carts from the last %d days: older carts are deleted.', Cart_Tracker::retention_days(), 'pulsecart-marketing-automator' ) ),
				(int) Cart_Tracker::retention_days()
			);
			?>
		</p>

		<?php
	}
}
