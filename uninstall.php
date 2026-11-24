<?php
/**
 * Removes the plugin's settings when it is deleted from the Plugins screen.
 *
 * @package MMIWC
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mmiwc_tool_make_product_image' );
delete_option( 'mmiwc_tool_picture_details' );
