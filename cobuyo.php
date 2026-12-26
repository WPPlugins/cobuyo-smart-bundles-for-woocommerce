<?php
/**
 * Plugin Name:       Cobuyo Smart Bundles for WooCommerce
 * Description:       Shows "Frequently bought together" bundles on product pages, learns pairs from your real orders, adds every item to the cart in one click, gives bundle discounts and reports the revenue it brings.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Cobuyo
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cobuyo-smart-bundles-for-woocommerce
 * Domain Path:       /languages
 *
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;


/*
|--------------------------------------------------------------------------
| Constants
|--------------------------------------------------------------------------
*/
define( 'COBUYO_VERSION', '1.0.0' );
define( 'COBUYO_DB_VERSION', '1.0.0' );
define( 'COBUYO_FILE', __FILE__ );
define( 'COBUYO_PATH', plugin_dir_path( __FILE__ ) );
define( 'COBUYO_URL', plugin_dir_url( __FILE__ ) );


/*
|--------------------------------------------------------------------------
| WooCommerce feature compatibility
|--------------------------------------------------------------------------
| Orders are read through the WooCommerce CRUD API only, so the plugin
| works with High-Performance Order Storage and the Cart/Checkout blocks.
*/
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', COBUYO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', COBUYO_FILE, true );
		}
	}
);


/*
|--------------------------------------------------------------------------
| Load the plugin
|--------------------------------------------------------------------------
*/
require_once COBUYO_PATH . 'includes/class-cobuyo-plugin.php';

register_activation_hook( COBUYO_FILE, array( 'Cobuyo_Plugin', 'activate' ) );
register_deactivation_hook( COBUYO_FILE, array( 'Cobuyo_Plugin', 'deactivate' ) );

// Start on "init" (priority 0) so translations load at the right time.
add_action( 'init', array( 'Cobuyo_Plugin', 'instance' ), 0 );
