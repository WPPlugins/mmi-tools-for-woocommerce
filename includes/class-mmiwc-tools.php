<?php
/**
 * The plugin's tools, their on/off switches and where those switches live:
 * WooCommerce → Settings → Products → Product edit screen.
 *
 * @package MMIWC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tool registry and settings section.
 */
final class MMIWC_Tools {

	const SECTION = 'mmiwc';

	/**
	 * Registered tools, keyed by id.
	 *
	 * @var array<string, array{label: string, description: string, load: callable}>
	 */
	private static $tools = array();

	/**
	 * Register the built-in tools, let add-ons add theirs, and start the switched-on ones.
	 */
	public static function init() {
		self::add(
			'make_product_image',
			array(
				'label'       => __( 'Move pictures between Product image and the gallery', 'mmi-tools-for-woocommerce' ),
				'description' => __( 'Drag a gallery picture onto Product image, or use its star button, to make it the main picture; the old main picture moves into the gallery. Drag the product image into the gallery to move it there and leave Product image empty.', 'mmi-tools-for-woocommerce' ),
				'load'        => array( 'MMIWC_Product_Images', 'init' ),
			)
		);
		self::add(
			'picture_details',
			array(
				'label'       => __( 'Picture details', 'mmi-tools-for-woocommerce' ),
				'description' => __( 'Show each picture\'s file name, size, dimensions and alt text, with a link to it in the Media Library, and a list view for the gallery.', 'mmi-tools-for-woocommerce' ),
				'load'        => array( 'MMIWC_Product_Images', 'init' ),
			)
		);

		/**
		 * Fires once the built-in tools are registered, so an add-on can register its own with MMIWC_Tools::add().
		 *
		 * audit-ok(dead-hook): extension point for add-on plugins, which live in other repos.
		 */
		do_action( 'mmiwc_register_tools' );

		// Two tools may share a loader; each loader hooks in only once.
		foreach ( self::$tools as $id => $tool ) {
			if ( self::enabled( $id ) ) {
				call_user_func( $tool['load'] );
			}
		}

		add_filter( 'woocommerce_get_sections_products', array( __CLASS__, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_products', array( __CLASS__, 'section_settings' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( MMIWC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Register a tool. Its switch appears in the settings section, on by default. Its loader must be safe to call twice.
	 *
	 * @param string $id   Lowercase id; the switch is stored as the option mmiwc_tool_{id}.
	 * @param array  $tool label, description, and load (a callable run on every request while the tool is on).
	 */
	public static function add( $id, array $tool ) {
		self::$tools[ sanitize_key( $id ) ] = array(
			'label'       => (string) $tool['label'],
			'description' => (string) $tool['description'],
			'load'        => $tool['load'],
		);
	}

	/**
	 * Whether a tool is switched on.
	 *
	 * @param string $id Tool id.
	 * @return bool
	 */
	public static function enabled( $id ) {
		return 'no' !== get_option( 'mmiwc_tool_' . $id, 'yes' );
	}

	/**
	 * @param array $sections Products tab sections.
	 * @return array
	 */
	public static function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'Product edit screen', 'mmi-tools-for-woocommerce' );
		return $sections;
	}

	/**
	 * @param array  $settings   Settings for the requested section.
	 * @param string $section_id Requested section.
	 * @return array
	 */
	public static function section_settings( $settings, $section_id ) {
		if ( self::SECTION !== $section_id ) {
			return $settings;
		}

		$settings = array(
			array(
				'title' => __( 'Product edit screen', 'mmi-tools-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'What MMI Tools for WooCommerce adds to the product edit screen. Turn off any tool you don\'t want.', 'mmi-tools-for-woocommerce' ),
				'id'    => 'mmiwc_tools',
			),
		);
		foreach ( self::$tools as $id => $tool ) {
			$settings[] = array(
				'title'   => $tool['label'],
				'desc'    => $tool['description'],
				'id'      => 'mmiwc_tool_' . $id,
				'type'    => 'checkbox',
				'default' => 'yes',
			);
		}
		$settings[] = array(
			'type' => 'sectionend',
			'id'   => 'mmiwc_tools',
		);

		return $settings;
	}

	/**
	 * @param array $links Plugins-list row links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'mmi-tools-for-woocommerce' ) . '</a>' );
		return $links;
	}
}
