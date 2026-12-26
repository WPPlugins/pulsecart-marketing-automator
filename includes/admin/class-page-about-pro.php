<?php
/**
 * "About Pro" page: the one place where this plugin describes the separate plugin PulseCart Marketing Automator Pro.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_About_Pro {

	private const PRO_URL = 'https://excesspronet.com/plugins/pulsecart-marketing-automator/';

	/**
	 * @param array<int, array<string, mixed>> $pages
	 * @return array<int, array<string, mixed>>
	 */
	public static function add_page( $pages ): array {
		$pages   = (array) $pages;
		$pages[] = [
			'slug'     => Admin::PARENT_SLUG . '-about-pro',
			'label'    => __( 'About Pro', 'pulsecart-marketing-automator' ),
			'callback' => [ self::class, 'render' ],
			'tab'      => false,
		];
		return $pages;
	}

	/**
	 * @param array<int|string, string> $links
	 * @return array<int|string, string>
	 */
	public static function add_link( $links ): array {
		$links   = (array) $links;
		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . Admin::PARENT_SLUG . '-about-pro' ) ),
			esc_html__( 'About Pro', 'pulsecart-marketing-automator' )
		);
		return $links;
	}

	public static function render(): void {
		Admin::render_shell( __( 'About Pro', 'pulsecart-marketing-automator' ), [ self::class, 'body' ] );
	}

	public static function body(): void {
		?>
		<div class="pulsecart-card">
			<h2><?php esc_html_e( 'PulseCart Marketing Automator Pro', 'pulsecart-marketing-automator' ); ?></h2>
			<p><?php esc_html_e( 'This plugin is a complete abandoned-cart recovery tool. PulseCart Marketing Automator Pro is a separate plugin from the same author that also sends emails after the sale:', 'pulsecart-marketing-automator' ); ?></p>
			<ul class="pulsecart-list">
				<li><?php esc_html_e( 'Order follow-ups: an email when an order reaches the status you choose, such as processing, completed or refunded.', 'pulsecart-marketing-automator' ); ?></li>
				<li><?php esc_html_e( 'Review requests: an email a set time after an order is completed.', 'pulsecart-marketing-automator' ); ?></li>
			</ul>
			<p class="pulsecart-muted"><?php esc_html_e( 'Pro runs on its own. When you activate it, it copies your cart reminders, carts and settings across and switches this plugin off.', 'pulsecart-marketing-automator' ); ?></p>
			<p>
				<a class="pulsecart-btn pulsecart-btn-primary" href="<?php echo esc_url( self::PRO_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See PulseCart Pro', 'pulsecart-marketing-automator' ); ?></a>
			</p>
		</div>
		<?php
	}
}
