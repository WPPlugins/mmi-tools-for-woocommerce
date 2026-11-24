<?php
/**
 * Plugin Name:       MMI Tools for WooCommerce
 * Plugin URI:        https://mannmade.us/plugins/mmi-tools-for-woocommerce/
 * Description:       Faster product pictures on the product edit screen: drag a gallery picture onto Product image to make it the main picture, and see each picture's file name, size and alt text.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            MannMade Solutions
 * Author URI:        https://mannmade.us/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mmi-tools-for-woocommerce
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 *
 * @package MMIWC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MMIWC_VERSION', '1.0.0' );
define( 'MMIWC_FILE', __FILE__ );
define( 'MMIWC_PATH', plugin_dir_path( __FILE__ ) );
define( 'MMIWC_URL', plugin_dir_url( __FILE__ ) );

/**
 * The one capability that opens the plugin's tools on the product edit screen.
 *
 * @return string
 */
function mmiwc_capability() {
	/**
	 * Filters the capability a user needs to use the product edit screen tools.
	 *
	 * @param string $capability Default 'edit_products'.
	 */
	return (string) apply_filters( 'mmiwc_required_capability', 'edit_products' );
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return; // Requires Plugins: woocommerce keeps this from activating without it.
		}
		require_once MMIWC_PATH . 'includes/class-mmiwc-tools.php';
		require_once MMIWC_PATH . 'includes/class-mmiwc-product-images.php';
		MMIWC_Tools::init();
	}
);
