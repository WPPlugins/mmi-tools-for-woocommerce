<?php
/**
 * Product image and Product gallery boxes on the product edit screen:
 * make a gallery picture the product image, and show what each picture is.
 *
 * Everything happens in the browser on WooCommerce's and WordPress's own fields
 * (#_thumbnail_id, #product_image_gallery); both are saved by the normal Update.
 *
 * @package MMIWC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the product picture tools on the product edit screen.
 */
final class MMIWC_Product_Images {

	/**
	 * Hook in once, whichever of the two tools started it.
	 */
	public static function init() {
		if ( ! has_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) ) ) {
			// After WooCommerce registers wc-admin-product-meta-boxes (priority 10), which this script needs.
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		}
	}

	/**
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type || ! current_user_can( mmiwc_capability() ) ) {
			return;
		}
		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return;
		}

		wp_enqueue_style( 'mmiwc-product-images', MMIWC_URL . 'assets/css/product-images.css', array(), mmiwc_asset_version( 'assets/css/product-images.css' ) );
		wp_enqueue_script(
			'mmiwc-product-images',
			MMIWC_URL . 'assets/js/product-images.js',
			array( 'jquery', 'jquery-ui-droppable', 'wc-admin-product-meta-boxes', 'media-editor', 'wp-a11y' ),
			mmiwc_asset_version( 'assets/js/product-images.js' ),
			true
		);
		wp_localize_script(
			'mmiwc-product-images',
			'mmiwcProductImages',
			array(
				'tools'  => array(
					'makeProductImage' => MMIWC_Tools::enabled( 'make_product_image' ),
					'details'          => MMIWC_Tools::enabled( 'picture_details' ),
				),
				'images' => self::pictures( array_merge( array( (int) $product->get_image_id( 'edit' ) ), $product->get_gallery_image_ids( 'edit' ) ) ),
				'i18n'   => array(
					'makeProductImage' => __( 'Make product image', 'mmi-tools-for-woocommerce' ),
					'dropHint'         => __( 'Drop to make this the product image', 'mmi-tools-for-woocommerce' ),
					'changed'          => __( 'Product image changed. It is saved when you update the product.', 'mmi-tools-for-woocommerce' ),
					'movedToGallery'   => __( 'Product image moved into the gallery. It is saved when you update the product.', 'mmi-tools-for-woocommerce' ),
					'undo'             => __( 'Undo', 'mmi-tools-for-woocommerce' ),
					'undone'           => __( 'Change undone.', 'mmi-tools-for-woocommerce' ),
					'copyName'         => __( 'Copy file name', 'mmi-tools-for-woocommerce' ),
					'copied'           => __( 'File name copied', 'mmi-tools-for-woocommerce' ),
					'altYes'           => __( 'Has alt text', 'mmi-tools-for-woocommerce' ),
					'altNo'            => __( 'No alt text', 'mmi-tools-for-woocommerce' ),
					/* translators: %s: attachment ID */
					'id'               => __( 'ID %s', 'mmi-tools-for-woocommerce' ),
					'open'             => __( 'Open in Media Library', 'mmi-tools-for-woocommerce' ),
					'view'             => __( 'Gallery view', 'mmi-tools-for-woocommerce' ),
					'thumbnails'       => __( 'Thumbnails', 'mmi-tools-for-woocommerce' ),
					'list'             => __( 'List', 'mmi-tools-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * What the screen shows for each picture, keyed by attachment ID. Reads attachment
	 * metadata only: no disk access, one primed query for the whole set.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array<int, array>
	 */
	private static function pictures( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, false, true );

		$pictures = array();
		foreach ( $ids as $id ) {
			$attachment = get_post( $id );
			if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
				continue;
			}
			$meta  = wp_get_attachment_metadata( $id );
			$meta  = is_array( $meta ) ? $meta : array();
			$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );

			$pictures[ $id ] = array(
				'id'     => $id,
				'file'   => wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ),
				'width'  => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
				'height' => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
				'size'   => isset( $meta['filesize'] ) ? (string) size_format( (int) $meta['filesize'] ) : '',
				'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'thumb'  => $thumb ? $thumb : '',
				'edit'   => current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : '',
			);
		}
		return $pictures;
	}
}
