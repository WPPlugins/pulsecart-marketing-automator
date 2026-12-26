<?php
/**
 * WooCommerce feature-compatibility declarations.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Compat {

	public static function declare_woocommerce_features( string $plugin_file ): void {
		add_action( 'before_woocommerce_init', static function () use ( $plugin_file ) {
			if ( ! class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
				return;
			}
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $plugin_file, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $plugin_file, true );
		} );
	}

	/**
	 * WooCommerce is loaded, and new enough. Call on plugins_loaded or later.
	 */
	public static function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' ) && version_compare( (string) WC_VERSION, '8.0', '>=' );
	}
}
