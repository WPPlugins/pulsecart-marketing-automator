<?php
/**
 * Send-email action. Renders the bundled template with merge tags.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Action_Send_Email extends Abstract_Action {

	public function key(): string {
		return 'send_email';
	}

	public function label(): string {
		return __( 'Send email', 'pulsecart-marketing-automator' );
	}

	public function execute( Workflow $workflow, int $object_id, array $payload ): bool|\WP_Error {
		$email = isset( $payload['email'] ) ? sanitize_email( (string) $payload['email'] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			// Permanent: the address was captured when the job was queued, so waiting
			// five minutes and trying again cannot conjure one up.
			return new \WP_Error( 'pulsecart_no_email', __( 'No valid email address on the payload.', 'pulsecart-marketing-automator' ) );
		}

		// Someone who used the unsubscribe link gets nothing more from any workflow.
		if ( Email_Links::is_unsubscribed( $email ) ) {
			/* translators: %s: email */
			Log::info( 'action.send_email', sprintf( __( 'Skipped %s: this address has unsubscribed.', 'pulsecart-marketing-automator' ), $email ), [ 'workflow_id' => $workflow->id, 'object_id' => $object_id ] );
			return true;
		}

		// Cart reminders are queued with a delay. If the shopper has bought in the meantime, the
		// reminder is out of date: a customer who just ordered used to get "still thinking it over?".
		if ( ! empty( $payload['cart_id'] ) ) {
			$cart_status = Cart_Tracker::status_of( (int) $payload['cart_id'] );
			if ( 'abandoned' !== $cart_status ) {
				// Bought, emptied, or so old that the cart itself has been deleted.
				$state = '' === $cart_status ? __( 'Deleted', 'pulsecart-marketing-automator' ) : Cart_Tracker::status_label( $cart_status );
				/* translators: 1: email, 2: cart status, already translated, such as "Recovered" */
				Log::info( 'action.send_email', sprintf( __( 'Skipped the reminder to %1$s: the cart is no longer abandoned (%2$s).', 'pulsecart-marketing-automator' ), $email, $state ), [ 'workflow_id' => $workflow->id, 'object_id' => $object_id ] );
				return true;
			}
		}

		// An empty field means "use the default", and the default comes from the trigger.
		$trigger = Workflow_Engine::instance()->trigger( $workflow->trigger_key );
		if ( ! $trigger ) {
			return new \WP_Error( 'pulsecart_unknown_trigger', __( 'The workflow\'s trigger is not registered.', 'pulsecart-marketing-automator' ) );
		}
		$subject_tpl = trim( (string) ( $workflow->config['email_subject'] ?? '' ) );
		if ( '' === $subject_tpl ) {
			$subject_tpl = $trigger->default_subject();
		}
		$body_tpl = (string) ( $workflow->config['email_body'] ?? '' );
		if ( '' === trim( $body_tpl ) ) {
			$body_tpl = $trigger->default_body();
		}

		$tags = $trigger->merge_tags( $this->merge_tags( $payload ), $object_id, $payload );
		if ( '' === trim( (string) $tags['{first_name}'] ) ) {
			// A guest has no name on record: "Hi there," reads better than "Hi ,".
			$tags['{first_name}'] = _x( 'there', 'used in place of the first name when it is not known, as in "Hi there,"', 'pulsecart-marketing-automator' );
		}
		$subject = $this->render( $subject_tpl, $tags );
		$body    = $this->render_html( $body_tpl, $tags );

		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		$from    = self::from_header();
		if ( '' !== $from ) {
			$headers[] = $from;
		}
		// One-click unsubscribe (RFC 8058), which Gmail and Yahoo expect from anyone sending follow-ups.
		$headers[] = sprintf( 'List-Unsubscribe: <%s>', $tags['{unsubscribe_url}'] );
		$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';

		$ok = wp_mail( $email, wp_strip_all_tags( $subject ), $body, $headers );
		if ( $ok && ! empty( $payload['cart_id'] ) ) {
			Cart_Tracker::mark_recovery_sent( (int) $payload['cart_id'] );
		}
		if ( $ok ) {
			Log::success( 'action.send_email', sprintf( /* translators: %s: email */ __( 'Sent email to %s.', 'pulsecart-marketing-automator' ), $email ), [ 'workflow_id' => $workflow->id, 'object_id' => $object_id ] );
		} else {
			Log::error( 'action.send_email', sprintf( /* translators: %s: email */ __( 'wp_mail() returned false for %s.', 'pulsecart-marketing-automator' ), $email ), [ 'workflow_id' => $workflow->id ] );
		}
		return (bool) $ok;
	}

	/**
	 * The From header, or '' to leave the sender to WordPress.
	 *
	 * An emptied or invalid "From email" setting used to produce "From: Name <>", which the mailer
	 * rejects - so every email failed until someone noticed. The name loses the characters that
	 * would break the header.
	 */
	public static function from_header(): string {
		$address = sanitize_email( (string) get_option( 'pulsecart_email_from_address', '' ) );
		if ( '' === $address || ! is_email( $address ) ) {
			return '';
		}
		$name = (string) get_option( 'pulsecart_email_from_name', '' );
		if ( '' === trim( $name ) ) {
			$name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}
		$name = trim( (string) preg_replace( '/[\r\n<>"]+/', ' ', $name ) );
		return '' === $name ? sprintf( 'From: %s', $address ) : sprintf( 'From: %s <%s>', $name, $address );
	}

	/**
	 * The merge tags every email has. A trigger may add to or change them.
	 *
	 * @return array<string, string>
	 */
	private function merge_tags( array $payload ): array {
		$email = (string) ( $payload['email'] ?? '' );
		$tags  = [
			'{site_name}'       => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'{site_url}'        => home_url(),
			'{customer_email}'  => $email,
			'{first_name}'      => '',
			'{cart_url}'        => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart' ),
			'{shop_url}'        => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop' ),
			'{unsubscribe_url}' => Email_Links::unsubscribe_url( $email ),
		];

		if ( '' !== $email ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				$tags['{first_name}'] = (string) $user->first_name;
			}
		}
		return $tags;
	}

	private function render( string $template, array $tags ): string {
		return strtr( $template, $tags );
	}

	private function render_html( string $template, array $tags ): string {
		// The body is typed as plain text (or light HTML) but sent as an HTML email, so line breaks
		// become paragraphs and bare links become clickable. Tag values are escaped: a first name
		// is the customer's own input.
		$safe = [];
		foreach ( $tags as $tag => $value ) {
			$safe[ $tag ] = str_ends_with( $tag, '_url}' ) ? esc_url( (string) $value ) : esc_html( (string) $value );
		}
		// The text was cleaned when the workflow was saved; a workflow copied in from an earlier copy
		// of the plugin never went through that form, so it is cleaned here as well.
		$content                   = wp_kses_post( wpautop( make_clickable( $this->render( $template, $safe ) ) ) );
		$pulsecart_unsubscribe_url = (string) ( $safe['{unsubscribe_url}'] ?? '' ); // Read by the wrapper's footer.
		$wrapper                   = PULSECART_PLUGIN_DIR . 'templates/emails/wrapper.php';
		if ( is_readable( $wrapper ) ) {
			ob_start();
			include $wrapper;
			$wrapped = (string) ob_get_clean();
			return str_replace( '{{content}}', $content, $wrapped );
		}
		return $content;
	}
}
