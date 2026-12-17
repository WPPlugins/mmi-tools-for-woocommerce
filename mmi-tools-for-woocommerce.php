<?php
/**
 * Plugin Name:       MMI Tools for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/mmi-tools-for-woocommerce/
 * Description:       Faster product pictures on the product edit screen, and the columns you choose on the Products list: drag pictures between Product image and the gallery, see each picture's details, add, remove, reorder, rename and size list columns; and bulk changes to hundreds of products that run in steps instead of timing out.
 * Version:           1.4.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            MannMade Solutions
 * Author URI:        https://mannmade.us/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mmi-tools-for-woocommerce
 * WC requires at least: 9.0
 * WC tested up to:   11.4
 *
 * @package MMIWC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MMIWC_VERSION', '1.4.2' );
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

/**
 * The ?ver= of one of the plugin's own CSS or JS files: the plugin's version and the file's time, so a
 * changed file reaches browsers and caches even before the version goes up.
 *
 * @param string $file Path inside the plugin, e.g. assets/css/columns.css.
 * @return string
 */
function mmiwc_asset_version( $file ) {
	$path = MMIWC_PATH . $file;
	return MMIWC_VERSION . ( is_file( $path ) ? '.' . filemtime( $path ) : '' );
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
		require_once MMIWC_PATH . 'includes/class-mmiwc-columns.php';
		require_once MMIWC_PATH . 'includes/class-mmiwc-bulk.php';
		MMIWC_Tools::init();
	}
);
