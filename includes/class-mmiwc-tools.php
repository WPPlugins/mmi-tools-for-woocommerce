<?php
/**
 * The plugin's tools and their on/off switches.
 *
 * Every tool is managed in one place, WooCommerce → MMI Tools (a page of its own, listed in the
 * sidebar), grouped by the screen it works on. The switches of the tools for product screens also
 * show in WooCommerce → Settings → Products → MMI Tools, where store owners look for them. Both save
 * the same option, mmiwc_tool_{id} ('yes' or 'no', on by default).
 *
 * @package MMIWC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tool registry, the MMI Tools page and the WooCommerce settings section.
 */
final class MMIWC_Tools {

	/** WooCommerce → Settings → Products section id. */
	const SECTION = 'mmiwc';

	/** The MMI Tools page's slug, under the WooCommerce menu. */
	const PAGE = 'mmiwc';

	/** The Settings API group the page saves. */
	const GROUP = 'mmiwc_tools';

	/**
	 * Registered tools, keyed by id.
	 *
	 * @var array<string, array{label: string, description: string, load: callable, where: string, link: string}>
	 */
	private static $tools = array();

	/**
	 * Register the built-in tools, let add-ons add theirs, and start the switched-on ones.
	 */
	public static function init() {
		$edit_screen = __( 'Product edit screen', 'mmi-tools-for-woocommerce' );
		self::add(
			'make_product_image',
			array(
				'label'       => __( 'Move pictures between Product image and the gallery', 'mmi-tools-for-woocommerce' ),
				'description' => __( 'Drag a gallery picture onto Product image, or use its star button, to make it the main picture; the old main picture moves into the gallery. Drag the product image into the gallery to move it there and leave Product image empty.', 'mmi-tools-for-woocommerce' ),
				'load'        => array( 'MMIWC_Product_Images', 'init' ),
				'where'       => $edit_screen,
			)
		);
		self::add(
			'picture_details',
			array(
				'label'       => __( 'Picture details', 'mmi-tools-for-woocommerce' ),
				'description' => __( 'Show each picture\'s file name, size, dimensions and alt text, with a link to it in the Media Library, and a list view for the gallery.', 'mmi-tools-for-woocommerce' ),
				'load'        => array( 'MMIWC_Product_Images', 'init' ),
				'where'       => $edit_screen,
			)
		);
		self::add(
			'columns',
			array(
				'label'       => __( 'Column layout', 'mmi-tools-for-woocommerce' ),
				'description' => __( 'Choose the columns of the Products list for everyone: add product fields, taxonomies and custom fields, remove, reorder and rename columns, set their widths, and keep a wide list scrolling sideways instead of squeezed. Works the same on the Posts, Pages, Media and Users lists. Open Screen Options on the list to change it.', 'mmi-tools-for-woocommerce' ),
				'load'        => array( 'MMIWC_Columns', 'init' ),
				'where'       => __( 'Products list and other admin lists', 'mmi-tools-for-woocommerce' ),
				'link'        => admin_url( 'edit.php?post_type=product' ),
			)
		);

		self::add(
			'bulk',
			array(
				'label'       => __( 'Bulk changes in steps', 'mmi-tools-for-woocommerce' ),
				'description' => __( 'When Bulk edit (publishing, for example), Move to Trash, Restore or Delete permanently would change more than 20 products, they are changed a few at a time with a progress bar, instead of all in one request that can time out and stop the store answering. Pause, continue or stop it; products that weren\'t changed are listed with the reason. Check every row on the Products list to select all the products it matches, across all its pages.', 'mmi-tools-for-woocommerce' ),
				'load'        => array( 'MMIWC_Bulk', 'init' ),
				'where'       => __( 'Products list and other admin lists', 'mmi-tools-for-woocommerce' ),
				'link'        => admin_url( 'edit.php?post_type=product' ),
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

		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'capability' ) );
		add_filter( 'woocommerce_get_sections_products', array( __CLASS__, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_products', array( __CLASS__, 'section_settings' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( MMIWC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Register a tool. Its switch appears on the MMI Tools page, on by default. Its loader must be safe to call twice.
	 * A tool registered after the built-in ones have started (an add-on loading late) starts itself here when on.
	 *
	 * @param string $id   Lowercase id; the switch is stored as the option mmiwc_tool_{id}.
	 * @param array  $tool label, description, load (a callable run on every request while the tool is on),
	 *                     where (the screen it works on, which groups it on the page), link (optional: that screen's URL).
	 */
	public static function add( $id, array $tool ) {
		$id                 = sanitize_key( $id );
		self::$tools[ $id ] = array(
			'label'       => (string) $tool['label'],
			'description' => (string) $tool['description'],
			'load'        => $tool['load'],
			'where'       => (string) ( $tool['where'] ?? __( 'Other tools', 'mmi-tools-for-woocommerce' ) ),
			'link'        => (string) ( $tool['link'] ?? '' ),
		);
		if ( did_action( 'mmiwc_register_tools' ) && self::enabled( $id ) ) {
			call_user_func( $tool['load'] );
		}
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
	 * Who may change the switches: anyone who manages WooCommerce.
	 *
	 * @return string
	 */
	public static function capability() {
		return 'manage_woocommerce';
	}

	/* ── The MMI Tools page ────────────────────────────────────────────── */

	/**
	 * WooCommerce → MMI Tools.
	 */
	public static function add_page() {
		add_submenu_page(
			'woocommerce',
			__( 'MMI Tools for WooCommerce', 'mmi-tools-for-woocommerce' ),
			__( 'MMI Tools', 'mmi-tools-for-woocommerce' ),
			self::capability(),
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * One option per tool, saved through options.php.
	 */
	public static function register_settings() {
		foreach ( array_keys( self::$tools ) as $id ) {
			register_setting(
				self::GROUP,
				'mmiwc_tool_' . $id,
				array(
					'type'              => 'string',
					'default'           => 'yes',
					'sanitize_callback' => array( __CLASS__, 'sanitize_switch' ),
				)
			);
		}
	}

	/**
	 * An unticked box sends nothing, which turns the tool off.
	 *
	 * @param mixed $value Submitted value.
	 * @return string 'yes' or 'no'.
	 */
	public static function sanitize_switch( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * The page: every tool, grouped by the screen it works on, with its switch.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage these tools.', 'mmi-tools-for-woocommerce' ) );
		}
		$groups = array();
		foreach ( self::$tools as $id => $tool ) {
			$groups[ $tool['where'] ][ $id ] = $tool;
		}
		?>
		<?php // audit-ok: a WordPress.org plugin carries no MMI shared library or mmi-suite-common.css, so it uses WordPress's own admin page shell. ?>
		<div class="wrap mmiwc-settings">
			<h1><?php esc_html_e( 'MMI Tools for WooCommerce', 'mmi-tools-for-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'Every tool the plugin adds to WooCommerce, by the screen it works on. Each works where you already are; turn off any you don\'t want.', 'mmi-tools-for-woocommerce' ); ?></p>
			<?php settings_errors(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
				<?php settings_fields( self::GROUP ); ?>
				<?php foreach ( $groups as $where => $tools ) : ?>
					<h2><?php echo esc_html( $where ); ?></h2>
					<table class="form-table" role="presentation">
						<tbody>
							<?php foreach ( $tools as $id => $tool ) : ?>
								<tr>
									<th scope="row"><label for="mmiwc-tool-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $tool['label'] ); ?></label></th>
									<td>
										<label>
											<input type="checkbox" id="mmiwc-tool-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( 'mmiwc_tool_' . $id ); ?>" value="yes" <?php checked( self::enabled( $id ) ); ?> />
											<?php esc_html_e( 'On', 'mmi-tools-for-woocommerce' ); ?>
										</label>
										<p class="description"><?php echo esc_html( $tool['description'] ); ?></p>
										<?php if ( '' !== $tool['link'] ) : ?>
											<p><a href="<?php echo esc_url( $tool['link'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: screen name */ __( 'Open the %s', 'mmi-tools-for-woocommerce' ), $where ) ); ?></a></p>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endforeach; ?>
				<?php submit_button(); ?>
			</form>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to mannmade.us */
					esc_html__( 'MMI Tools for WooCommerce is made by %s, which builds more tools for WooCommerce stores.', 'mmi-tools-for-woocommerce' ),
					'<a href="' . esc_url( 'https://mannmade.us/' ) . '">MannMade Solutions</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/* ── WooCommerce → Settings → Products → MMI Tools ─────────────────── */

	/**
	 * @param array $sections Products tab sections.
	 * @return array
	 */
	public static function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'MMI Tools', 'mmi-tools-for-woocommerce' );
		return $sections;
	}

	/**
	 * The same switches, where store owners look for product settings.
	 *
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
				'title' => __( 'MMI Tools', 'mmi-tools-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to the MMI Tools page */
					__( 'What MMI Tools for WooCommerce adds to your product screens. Turn off any tool you don\'t want. Every tool is also listed on %s.', 'mmi-tools-for-woocommerce' ),
					'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'WooCommerce → MMI Tools', 'mmi-tools-for-woocommerce' ) . '</a>'
				),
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

	/** The MMI Tools page. */
	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * @param array $links Plugins-list row links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'mmi-tools-for-woocommerce' ) . '</a>' );
		return $links;
	}
}
