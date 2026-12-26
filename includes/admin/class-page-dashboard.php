<?php
/**
 * Dashboard page.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_Dashboard {

	public static function render(): void {
		Admin::render_shell( __( 'Dashboard', 'pulsecart-marketing-automator' ), [ self::class, 'body' ] );
	}

	public static function body(): void {
		$cart_counts = Cart_Tracker::counts_by_status();
		$wf_active   = Workflow::active_count();
		$queue_pending = Queue::instance()->pending_count();
		?>
		<section class="pulsecart-grid pulsecart-grid-4">
			<?php
			self::stat_card( __( 'Active workflows', 'pulsecart-marketing-automator' ), (string) $wf_active, 'primary' );
			self::stat_card( __( 'Carts active', 'pulsecart-marketing-automator' ), (string) $cart_counts['active'], 'info' );
			self::stat_card( __( 'Carts abandoned', 'pulsecart-marketing-automator' ), (string) $cart_counts['abandoned'], 'warning' );
			self::stat_card( __( 'Carts recovered', 'pulsecart-marketing-automator' ), (string) $cart_counts['recovered'], 'success' );
			?>
		</section>

		<section class="pulsecart-grid pulsecart-grid-2 pulsecart-mt-24">
			<div class="pulsecart-card">
				<h2><?php esc_html_e( 'Queue', 'pulsecart-marketing-automator' ); ?></h2>
				<p class="pulsecart-muted">
					<?php
						printf(
							/* translators: %d: pending queue items */
							esc_html( _n( '%d email is waiting. The queue runs every minute.', '%d emails are waiting. The queue runs every minute.', $queue_pending, 'pulsecart-marketing-automator' ) ),
							(int) $queue_pending
						);
					?>
				</p>
				<a class="pulsecart-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=pulsecart-marketing-automator-logs' ) ); ?>">
					<?php esc_html_e( 'View activity logs', 'pulsecart-marketing-automator' ); ?>
				</a>
			</div>
			<div class="pulsecart-card pulsecart-card-accent">
				<h2><?php esc_html_e( 'Quick start', 'pulsecart-marketing-automator' ); ?></h2>
				<ol class="pulsecart-steps">
					<li><?php esc_html_e( 'Set your sender details in Settings.', 'pulsecart-marketing-automator' ); ?></li>
					<li><?php esc_html_e( 'Create a workflow: write the email and choose how long to wait before it is sent.', 'pulsecart-marketing-automator' ); ?></li>
					<li><?php esc_html_e( 'Activate it. Reminders go out through the queue, a few each minute.', 'pulsecart-marketing-automator' ); ?></li>
				</ol>
				<a class="pulsecart-btn pulsecart-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pulsecart-marketing-automator-workflows&action=new' ) ); ?>">
					<?php esc_html_e( 'Create a workflow', 'pulsecart-marketing-automator' ); ?>
				</a>
			</div>
		</section>

		<section class="pulsecart-card pulsecart-mt-24">
			<h2><?php esc_html_e( 'Recent logs', 'pulsecart-marketing-automator' ); ?></h2>
			<?php self::recent_logs(); ?>
		</section>
		<?php
	}

	private static function stat_card( string $label, string $value, string $tone ): void {
		$tone = in_array( $tone, [ 'primary', 'info', 'success', 'warning', 'danger' ], true ) ? $tone : 'primary';
		?>
		<div class="pulsecart-stat pulsecart-stat-<?php echo esc_attr( $tone ); ?>">
			<span class="pulsecart-stat-dot" aria-hidden="true"></span>
			<div class="pulsecart-stat-label"><?php echo esc_html( $label ); ?></div>
			<div class="pulsecart-stat-value"><?php echo esc_html( $value ); ?></div>
		</div>
		<?php
	}

	private static function recent_logs(): void {
		$rows = Log::fetch( 10 );
		if ( empty( $rows ) ) {
			echo '<div class="pulsecart-empty"><p>' . esc_html__( 'No activity yet. Logs appear here once a workflow runs.', 'pulsecart-marketing-automator' ) . '</p></div>';
			return;
		}
		echo '<table class="pulsecart-table"><thead><tr>';
		echo '<th>' . esc_html__( 'When', 'pulsecart-marketing-automator' ) . '</th>';
		echo '<th>' . esc_html__( 'Level', 'pulsecart-marketing-automator' ) . '</th>';
		echo '<th>' . esc_html__( 'Source', 'pulsecart-marketing-automator' ) . '</th>';
		echo '<th>' . esc_html__( 'Message', 'pulsecart-marketing-automator' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$level = (string) $row['level'];
			echo '<tr>';
			echo '<td>' . esc_html( get_date_from_gmt( (string) $row['created_at'], 'Y-m-d H:i' ) ) . '</td>';
			echo '<td><span class="pulsecart-pill pulsecart-pill-' . esc_attr( sanitize_key( $level ) ) . '">' . esc_html( Log::level_label( $level ) ) . '</span></td>';
			echo '<td><code>' . esc_html( (string) $row['source'] ) . '</code></td>';
			echo '<td>' . esc_html( (string) $row['message'] ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
