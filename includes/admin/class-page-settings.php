<?php
/**
 * Settings page.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_Settings {

	private const FIELDS = [
		'pulsecart_email_from_name'         => [ 'type' => 'text',     'default' => '' ],
		'pulsecart_email_from_address'      => [ 'type' => 'email',    'default' => '' ],
		'pulsecart_cart_threshold_minutes'  => [ 'type' => 'int',      'default' => 60,  'min' => 5,  'max' => 10080 ],
		'pulsecart_log_retention_days'      => [ 'type' => 'int',      'default' => 7,   'min' => 1,  'max' => Log::RETENTION_MAX ],
		'pulsecart_send_rate_per_minute'    => [ 'type' => 'int',      'default' => 30,  'min' => 1,  'max' => 600 ],
		'pulsecart_circuit_breaker_enabled' => [ 'type' => 'bool',     'default' => true ],
		'pulsecart_remove_data_on_uninstall'=> [ 'type' => 'bool',     'default' => false ],
	];

	public static function render(): void {
		Admin::render_shell( __( 'Settings', 'pulsecart-marketing-automator' ), [ self::class, 'body' ] );
	}

	public static function body(): void {
		Admin::render_flash();
		?>
		<div class="pulsecart-card">
			<h2><?php esc_html_e( 'General settings', 'pulsecart-marketing-automator' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pulsecart-form">
				<?php wp_nonce_field( 'pulsecart_save_settings' ); ?>
				<input type="hidden" name="action" value="pulsecart_save_settings">

				<div class="pulsecart-field-row">
					<div class="pulsecart-field">
						<label for="pulsecart-from-name"><?php esc_html_e( 'From name', 'pulsecart-marketing-automator' ); ?></label>
						<input type="text" id="pulsecart-from-name" name="pulsecart_email_from_name" value="<?php echo esc_attr( (string) get_option( 'pulsecart_email_from_name', get_bloginfo( 'name' ) ) ); ?>">
					</div>
					<div class="pulsecart-field">
						<label for="pulsecart-from-address"><?php esc_html_e( 'From email', 'pulsecart-marketing-automator' ); ?></label>
						<input type="email" id="pulsecart-from-address" name="pulsecart_email_from_address" value="<?php echo esc_attr( (string) get_option( 'pulsecart_email_from_address', get_option( 'admin_email' ) ) ); ?>">
						<p class="pulsecart-help"><?php esc_html_e( 'Leave empty to send from the address WordPress uses for its own emails.', 'pulsecart-marketing-automator' ); ?></p>
					</div>
				</div>

				<div class="pulsecart-field-row">
					<div class="pulsecart-field">
						<label for="pulsecart-threshold"><?php esc_html_e( 'Abandon cart after (minutes)', 'pulsecart-marketing-automator' ); ?></label>
						<input type="number" id="pulsecart-threshold" min="5" max="10080" name="pulsecart_cart_threshold_minutes" value="<?php echo esc_attr( (string) (int) get_option( 'pulsecart_cart_threshold_minutes', 60 ) ); ?>">
					</div>
					<div class="pulsecart-field">
						<label for="pulsecart-retention"><?php esc_html_e( 'Log retention (days)', 'pulsecart-marketing-automator' ); ?></label>
						<input type="number" id="pulsecart-retention" min="1" max="<?php echo esc_attr( (string) Log::RETENTION_MAX ); ?>" name="pulsecart_log_retention_days" value="<?php echo esc_attr( (string) Log::retention_days() ); ?>">
						<p class="pulsecart-help"><?php esc_html_e( 'Activity log entries and finished queue jobs older than this are deleted once a day.', 'pulsecart-marketing-automator' ); ?></p>
					</div>
					<div class="pulsecart-field">
						<label for="pulsecart-rate"><?php esc_html_e( 'Send rate cap (per minute)', 'pulsecart-marketing-automator' ); ?></label>
						<input type="number" id="pulsecart-rate" min="1" max="600" name="pulsecart_send_rate_per_minute" value="<?php echo esc_attr( (string) (int) get_option( 'pulsecart_send_rate_per_minute', 30 ) ); ?>">
					</div>
				</div>

				<div class="pulsecart-field">
					<label class="pulsecart-checkbox">
						<input type="checkbox" name="pulsecart_circuit_breaker_enabled" value="1" <?php checked( (bool) get_option( 'pulsecart_circuit_breaker_enabled', true ) ); ?>>
						<span><?php esc_html_e( 'Pause sending for 15 minutes when 5 emails in a row fail (circuit breaker), so a mail outage does not use up every retry.', 'pulsecart-marketing-automator' ); ?></span>
					</label>
				</div>

				<div class="pulsecart-field">
					<label class="pulsecart-checkbox">
						<input type="checkbox" name="pulsecart_remove_data_on_uninstall" value="1" <?php checked( (bool) get_option( 'pulsecart_remove_data_on_uninstall', false ) ); ?>>
						<span><?php esc_html_e( 'Remove all plugin data when this plugin is deleted.', 'pulsecart-marketing-automator' ); ?></span>
					</label>
				</div>

				<div class="pulsecart-form-actions">
					<button type="submit" class="pulsecart-btn pulsecart-btn-primary"><?php esc_html_e( 'Save settings', 'pulsecart-marketing-automator' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'pulsecart-marketing-automator' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'pulsecart_save_settings' );

		foreach ( self::FIELDS as $key => $cfg ) {
			// One scalar per field; each branch below then applies the sanitiser for its type.
			$raw = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			switch ( $cfg['type'] ) {
				case 'text':
					update_option( $key, $raw, false );
					break;
				case 'email':
					$email = sanitize_email( $raw );
					update_option( $key, is_email( $email ) ? $email : '', false );
					break;
				case 'int':
					$min = (int) ( $cfg['min'] ?? 0 );
					$max = (int) ( $cfg['max'] ?? PHP_INT_MAX );
					update_option( $key, max( $min, min( $max, absint( $raw ) ) ), false );
					break;
				case 'bool':
					update_option( $key, '' !== $raw && '0' !== $raw, false );
					break;
			}
		}
		Admin::flash( __( 'Settings saved.', 'pulsecart-marketing-automator' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=pulsecart-marketing-automator-settings' ) );
		exit;
	}
}
