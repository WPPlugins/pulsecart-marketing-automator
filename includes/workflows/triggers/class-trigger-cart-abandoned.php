<?php
/**
 * Cart abandoned trigger. Fired by Cart_Tracker after the configured threshold.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Trigger_Cart_Abandoned extends Abstract_Trigger {

	public function key(): string {
		return 'cart_abandoned';
	}

	public function label(): string {
		return __( 'Cart abandoned', 'pulsecart-marketing-automator' );
	}

	public function register(): void {
		add_action( 'pulsecart_trigger_cart_abandoned', [ $this, 'on_abandoned' ], 10, 3 );
	}

	/**
	 * @param int|mixed    $cart_id
	 * @param string|mixed $email
	 * @param float|mixed  $cart_total
	 */
	public function on_abandoned( $cart_id, $email, $cart_total = 0 ): void {
		$cart_id = (int) $cart_id;
		if ( $cart_id <= 0 ) {
			return;
		}
		$this->fire( $cart_id, [ 'email' => (string) $email, 'cart_id' => $cart_id, 'cart_total' => (float) $cart_total ] );
	}

	/**
	 * A workflow can be kept for bigger carts only: "Only for carts of at least".
	 */
	public function matches( Workflow $workflow, array $payload ): bool {
		$minimum = (float) ( $workflow->config['min_cart_total'] ?? 0 );
		return $minimum <= 0 || (float) ( $payload['cart_total'] ?? 0 ) >= $minimum;
	}

	public function default_subject(): string {
		/* translators: {site_name} is a merge tag: keep it exactly as it is. */
		return __( 'You left something behind at {site_name}', 'pulsecart-marketing-automator' );
	}

	public function default_body(): string {
		/* translators: {first_name}, {cart_url} and {site_name} are merge tags: keep them exactly as they are. */
		return __( "Hi {first_name},\n\nWe noticed you left some items in your cart. Your basket is still waiting for you:\n\n{cart_url}\n\nIf you have any questions just reply to this email.\n\nThanks,\n{site_name}", 'pulsecart-marketing-automator' );
	}

	/**
	 * In a cart reminder, {cart_url} refills that shopper's saved cart on whatever device they
	 * open it on. The plain cart page is empty for a guest who reads the email somewhere else.
	 */
	public function merge_tags( array $tags, int $object_id, array $payload ): array {
		if ( ! empty( $payload['cart_id'] ) && ! empty( $payload['email'] ) ) {
			$tags['{cart_url}'] = Email_Links::restore_url( (int) $payload['cart_id'], (string) $payload['email'] );
		}
		return $tags;
	}

	public function render_fields( ?Workflow $workflow ): void {
		$minimum = $workflow ? (float) ( $workflow->config['min_cart_total'] ?? 0 ) : 0.0;
		?>
		<div class="pulsecart-field">
			<label for="pulsecart-min-total"><?php esc_html_e( 'Only for carts of at least', 'pulsecart-marketing-automator' ); ?></label>
			<input type="number" id="pulsecart-min-total" name="config[min_cart_total]" min="0" step="0.01" value="<?php echo esc_attr( $minimum > 0 ? (string) $minimum : '' ); ?>" placeholder="0">
			<p class="pulsecart-help"><?php esc_html_e( 'The cart total, in your store currency. Leave empty to send this reminder for every abandoned cart.', 'pulsecart-marketing-automator' ); ?></p>
		</div>
		<?php
	}

	public function config_fields(): array {
		return [ 'min_cart_total' ];
	}

	public function sanitize_config( array $raw ): array {
		$minimum = isset( $raw['min_cart_total'] ) && is_numeric( $raw['min_cart_total'] ) ? (float) $raw['min_cart_total'] : 0.0;
		return [ 'min_cart_total' => max( 0.0, round( $minimum, 2 ) ) ];
	}
}
