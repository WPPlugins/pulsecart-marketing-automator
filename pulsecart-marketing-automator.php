<?php
/**
 * Plugin Name:       PulseCart Marketing Automator
 * Plugin URI:        https://excesspronet.com/pulsecart-marketing-automator-free/
 * Description:       Abandoned-cart recovery for WooCommerce: tracks carts, sends reminder emails that bring the cart back on any device, and shows what was recovered.
 * Version:           1.3.2
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            Excess Pro Net LLC
 * Author URI:        https://excesspronet.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pulsecart-marketing-automator
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 *
 * @package PulseCart
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'PULSECART_VERSION' ) ) {
	return;
}

define( 'PULSECART_VERSION', '1.3.2' );
define( 'PULSECART_PLUGIN_FILE', __FILE__ );
define( 'PULSECART_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PULSECART_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PULSECART_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once PULSECART_PLUGIN_DIR . 'includes/compat/class-compat.php';
require_once PULSECART_PLUGIN_DIR . 'includes/class-installer.php';
require_once PULSECART_PLUGIN_DIR . 'includes/class-plugin.php';
require_once PULSECART_PLUGIN_DIR . 'includes/class-bootstrap.php';

\PulseCart\Compat::declare_woocommerce_features( __FILE__ );

register_activation_hook( __FILE__, [ '\\PulseCart\\Bootstrap', 'activate' ] );
register_deactivation_hook( __FILE__, [ '\\PulseCart\\Installer', 'deactivate' ] );

add_action( 'plugins_loaded', [ '\\PulseCart\\Bootstrap', 'start' ], 20 );
