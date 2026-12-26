<?php
/**
 * Logs & Activity page.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_Logs {

	public static function render(): void {
		Admin::render_shell( __( 'Logs & Activity', 'pulsecart-marketing-automator' ), [ self::class, 'body' ] );
	}

	public static function body(): void {
		$levels = array_merge( [ '' => __( 'All', 'pulsecart-marketing-automator' ) ], Log::levels() );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a filter and a page number, nothing is changed.
		$level = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : '';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $levels[ $level ] ) ) {
			$level = '';
		}
		$per_page  = 50;
		$total     = Log::count( $level );
		$pages     = max( 1, (int) ceil( $total / $per_page ) );
		$paged     = min( $paged, $pages );
		$rows      = Log::fetch( $per_page, ( $paged - 1 ) * $per_page, $level );
		$retention = Log::retention_days();
		?>
		<div class="pulsecart-card">
			<div class="pulsecart-card-head">
				<div>
					<h2><?php esc_html_e( 'Activity logs', 'pulsecart-marketing-automator' ); ?></h2>
					<p class="pulsecart-muted">
						<?php
						printf(
							/* translators: %s: number of log entries */
							esc_html( _n( '%s entry.', '%s entries.', $total, 'pulsecart-marketing-automator' ) ),
							esc_html( number_format_i18n( $total ) )
						);
						echo ' ';
						printf(
							/* translators: %d: retention period in days */
							esc_html( _n( 'Entries are kept for %d day.', 'Entries are kept for %d days.', $retention, 'pulsecart-marketing-automator' ) ),
							(int) $retention
						);
						?>
					</p>
				</div>
				<form method="get" class="pulsecart-inline-form">
					<input type="hidden" name="page" value="pulsecart-marketing-automator-logs">
					<select name="level" data-pulsecart-autosubmit aria-label="<?php esc_attr_e( 'Show entries of this level', 'pulsecart-marketing-automator' ); ?>">
						<?php foreach ( $levels as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $level, $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button class="pulsecart-btn pulsecart-btn-sm" type="submit" data-pulsecart-nojs><?php esc_html_e( 'Filter', 'pulsecart-marketing-automator' ); ?></button>
				</form>
			</div>

			<?php if ( empty( $rows ) ) : ?>
				<div class="pulsecart-empty"><p><?php esc_html_e( 'No logs match this filter yet.', 'pulsecart-marketing-automator' ); ?></p></div>
			<?php else : ?>
				<table class="pulsecart-table">
					<thead><tr>
						<th><?php esc_html_e( 'When', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Level', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Source', 'pulsecart-marketing-automator' ); ?></th>
						<th><?php esc_html_e( 'Message', 'pulsecart-marketing-automator' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( get_date_from_gmt( (string) $row['created_at'], 'Y-m-d H:i:s' ) ); ?></td>
								<td><span class="pulsecart-pill pulsecart-pill-<?php echo esc_attr( sanitize_key( (string) $row['level'] ) ); ?>"><?php echo esc_html( $levels[ (string) $row['level'] ] ?? (string) $row['level'] ); ?></span></td>
								<td><code><?php echo esc_html( (string) $row['source'] ); ?></code></td>
								<td><?php echo esc_html( (string) $row['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php self::pagination( $paged, $pages, $level ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function pagination( int $paged, int $pages, string $level ): void {
		if ( $pages < 2 ) {
			return;
		}
		$base = admin_url( 'admin.php?page=pulsecart-marketing-automator-logs' );
		if ( '' !== $level ) {
			$base = add_query_arg( 'level', $level, $base );
		}
		?>
		<nav class="pulsecart-pagination" aria-label="<?php esc_attr_e( 'Log pages', 'pulsecart-marketing-automator' ); ?>">
			<?php if ( $paged > 1 ) : ?>
				<a class="pulsecart-btn pulsecart-btn-sm" href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1, $base ) ); ?>" rel="prev">&larr; <?php esc_html_e( 'Newer', 'pulsecart-marketing-automator' ); ?></a>
			<?php else : ?>
				<span class="pulsecart-btn pulsecart-btn-sm is-disabled" aria-disabled="true">&larr; <?php esc_html_e( 'Newer', 'pulsecart-marketing-automator' ); ?></span>
			<?php endif; ?>
			<span class="pulsecart-pagination-count">
				<?php
				printf(
					/* translators: 1: current page, 2: total pages */
					esc_html__( 'Page %1$d of %2$d', 'pulsecart-marketing-automator' ),
					(int) $paged,
					(int) $pages
				);
				?>
			</span>
			<?php if ( $paged < $pages ) : ?>
				<a class="pulsecart-btn pulsecart-btn-sm" href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1, $base ) ); ?>" rel="next"><?php esc_html_e( 'Older', 'pulsecart-marketing-automator' ); ?> &rarr;</a>
			<?php else : ?>
				<span class="pulsecart-btn pulsecart-btn-sm is-disabled" aria-disabled="true"><?php esc_html_e( 'Older', 'pulsecart-marketing-automator' ); ?> &rarr;</span>
			<?php endif; ?>
		</nav>
		<?php
	}
}
