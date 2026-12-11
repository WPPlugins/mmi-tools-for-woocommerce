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
delete_option( 'mmiwc_tool_columns' );
delete_option( 'mmiwc_columns' );
foreach ( array( 'edit-product', 'edit-post', 'edit-page', 'upload', 'users' ) as $mmiwc_screen ) {
	delete_transient( 'mmiwc_columns_keys_' . $mmiwc_screen );
}
