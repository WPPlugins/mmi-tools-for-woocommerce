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
delete_option( 'mmiwc_tool_bulk' );
delete_option( 'mmiwc_columns' );
foreach ( array( 'edit-product', 'edit-post', 'edit-page', 'upload', 'users' ) as $mmiwc_screen ) {
	delete_transient( 'mmiwc_columns_keys_' . $mmiwc_screen );
}

// Bulk changes in steps: every job's two options and their list.
foreach ( array_keys( (array) get_option( 'mmiwc_bulk_jobs', array() ) ) as $mmiwc_job ) {
	delete_option( 'mmiwc_bulk_job_' . $mmiwc_job );
	delete_option( 'mmiwc_bulk_ids_' . $mmiwc_job );
}
delete_option( 'mmiwc_bulk_jobs' );
