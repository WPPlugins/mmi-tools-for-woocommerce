<?php
/**
 * Column layout for admin lists: the Products list first, and the Posts, Pages, Media and Users lists.
 *
 * Someone who manages WooCommerce sets, for everyone, which columns a list shows, in what order, under
 * what heading and how wide, and adds columns of their own (a product field, a taxonomy, a custom field).
 * The editor sits in the list's own Screen Options panel, under WordPress's per-person column boxes,
 * which keep working: anyone can still hide a column just for themselves.
 *
 * WordPress builds every list's columns through manage_{screen}_columns; the layout is applied there,
 * last, so columns that WordPress, WooCommerce and other plugins add are all in it. A column another
 * plugin adds later, after a layout was saved, shows at the end until someone places it.
 *
 * The layouts are one option, mmiwc_columns, keyed by screen id. A screen with no saved layout is left
 * exactly as WordPress draws it.
 *
 * @package MMIWC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies the saved column layouts and serves the editor.
 */
final class MMIWC_Columns {

	/** The option holding every screen's layout. */
	const OPTION = 'mmiwc_columns';

	/** Nonce action for the editor's requests. */
	const NONCE = 'mmiwc_columns';

	/** Prefix of a column the layout adds (taxonomy columns use WordPress's own taxonomy-{name} key). */
	const ADDED_PREFIX = 'mmiwc_';

	/** Most columns a layout may add to one list. */
	const MAX_ADDED = 30;

	/** Narrowest and widest column width, in pixels. */
	const MIN_WIDTH = 40;
	const MAX_WIDTH = 1200;

	/** Longest heading, in characters. */
	const MAX_LABEL = 60;

	/** Characters of a long value a cell shows before it is cut (the whole value is in its tooltip). */
	const VALUE_CHARS = 120;

	/** How many of the newest records the custom field suggestions are read from, and for how long they are kept. */
	const KEY_SAMPLE  = 200;
	const KEY_TTL     = HOUR_IN_SECONDS;
	const KEY_MAX     = 400;
	const KEY_PATTERN = '/^[A-Za-z0-9_\-.:]{1,191}$/';

	/**
	 * Custom fields that may hold secrets (passwords, tokens, licence keys, sessions) are never offered or
	 * shown, whoever can see the list.
	 */
	const SENSITIVE_KEY = '/pass|token|secret|session|nonce|hash|auth|licen[cs]e|private|capabilit|user_level|(^|[_\-.])key($|[_\-.])/i';

	/**
	 * Width, in pixels, of a column that has none of its own: [fitting the screen, scrolling sideways].
	 * Once a list has a layout every shown column has a width, so none can be squeezed to nothing: WordPress's
	 * fixed table layout gives a column without one only what the others leave over, and with many columns
	 * (WooCommerce sizes some in percent) that is zero. When fitting, these are each column's least width:
	 * spare room is shared out, and the list scrolls sideways only when even these don't fit.
	 */
	const DEFAULT_WIDTH = array( 90, 140 ); // plus the cell's own padding (about 20px)

	/**
	 * The same for columns whose content needs another width. WooCommerce sizes these in its own stylesheet;
	 * the values follow it.
	 */
	const COLUMN_WIDTHS = array(
		'thumb'        => array( 52, 52 ),
		'featured'     => array( 48, 48 ),
		'product_type' => array( 48, 48 ),
		'comments'     => array( 70, 70 ),
		'price'        => array( 90, 100 ),
		'is_in_stock'  => array( 110, 120 ),
		'name'         => array( 180, 280 ),
		'title'        => array( 180, 280 ),
		'username'     => array( 180, 240 ),
		'email'        => array( 180, 220 ),
	);

	/** WordPress's checkbox column is 2.2em wide (list-tables.css). */
	const CHECKBOX_WIDTH = '2.2em';

	/** Narrow screens show WordPress's stacked list; widths apply only above its breakpoint. */
	const WIDE_SCREEN = '(min-width: 783px)';

	/**
	 * Columns each screen had before its layout was applied, for the editor.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $natural = array();

	/**
	 * Every saved layout, read once per request.
	 *
	 * @var array|null
	 */
	private static $layouts = null;

	/**
	 * The query being sorted by a custom field, and how.
	 *
	 * @var array{query: object, meta: string, num: bool, table: string}|null
	 */
	private static $sorting = null;

	/**
	 * Columns whose pictures are already loaded for this page of rows.
	 *
	 * @var array<string, bool>
	 */
	private static $primed = array();

	/**
	 * Hook in. Safe to call twice.
	 */
	public static function init() {
		static $done = false;
		if ( $done || ! is_admin() ) {
			return;
		}
		$done = true;

		foreach ( self::screens() as $screen_id => $screen ) {
			add_filter(
				"manage_{$screen_id}_columns",
				static function ( $columns ) use ( $screen_id ) {
					return MMIWC_Columns::apply_layout( $screen_id, (array) $columns );
				},
				PHP_INT_MAX - 10
			);
			add_filter(
				"manage_{$screen_id}_sortable_columns",
				static function ( $sortable ) use ( $screen_id ) {
					return MMIWC_Columns::sortable( $screen_id, (array) $sortable );
				},
				PHP_INT_MAX - 10
			);
			if ( 'post' === $screen['kind'] ) {
				add_action(
					"manage_{$screen['post_type']}_posts_custom_column",
					static function ( $column, $post_id ) use ( $screen_id ) {
						echo MMIWC_Columns::cell( $screen_id, (string) $column, (int) $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cell() escapes everything it returns.
					},
					10,
					2
				);
			}
		}
		add_action(
			'manage_media_custom_column',
			static function ( $column, $post_id ) {
				echo MMIWC_Columns::cell( 'upload', (string) $column, (int) $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cell() escapes everything it returns.
			},
			10,
			2
		);
		add_filter(
			'manage_users_custom_column',
			static function ( $output, $column, $user_id ) {
				$cell = MMIWC_Columns::cell( 'users', (string) $column, (int) $user_id );
				return '' === $cell ? $output : $cell;
			},
			10,
			3
		);

		add_action( 'pre_get_posts', array( __CLASS__, 'sort_posts' ) );
		add_action( 'pre_get_users', array( __CLASS__, 'sort_users' ) );
		add_filter( 'screen_settings', array( __CLASS__, 'editor' ), 10, 2 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_mmiwc_columns_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_mmiwc_columns_keys', array( __CLASS__, 'ajax_keys' ) );
	}

	/* ── Screens and what can be added to them ───────────────────────── */

	/**
	 * The lists whose columns can be managed, keyed by screen id.
	 *
	 * @return array<string, array{kind: string, post_type: string, meta: string}>
	 */
	public static function screens() {
		return array(
			'edit-product' => array(
				'kind'      => 'post',
				'post_type' => 'product',
				'meta'      => 'post',
			),
			'edit-post'    => array(
				'kind'      => 'post',
				'post_type' => 'post',
				'meta'      => 'post',
			),
			'edit-page'    => array(
				'kind'      => 'post',
				'post_type' => 'page',
				'meta'      => 'post',
			),
			'upload'       => array(
				'kind'      => 'media',
				'post_type' => 'attachment',
				'meta'      => 'post',
			),
			'users'        => array(
				'kind'      => 'user',
				'post_type' => '',
				'meta'      => 'user',
			),
		);
	}

	/**
	 * How a custom field's value can be shown.
	 *
	 * @return array<string, string>
	 */
	private static function formats() {
		return array(
			'text'    => __( 'Text', 'mmi-tools-for-woocommerce' ),
			'number'  => __( 'Number', 'mmi-tools-for-woocommerce' ),
			'price'   => __( 'Price', 'mmi-tools-for-woocommerce' ),
			'date'    => __( 'Date', 'mmi-tools-for-woocommerce' ),
			'yesno'   => __( 'Yes or no', 'mmi-tools-for-woocommerce' ),
			'picture' => __( 'Picture (attachment ID)', 'mmi-tools-for-woocommerce' ),
		);
	}

	/**
	 * Ready-made columns a screen can add. Each has a label and a group, and either a custom field it
	 * shows (meta + format) or its own render callback; sort is how its heading sorts
	 * (by: a core orderby; meta + num: a custom field), absent when it can't sort.
	 *
	 * @param string $screen_id Screen id.
	 * @return array<string, array>
	 */
	private static function fields( $screen_id ) {
		static $cache = array();
		if ( isset( $cache[ $screen_id ] ) ) {
			return $cache[ $screen_id ];
		}
		$screens = self::screens();
		$kind    = $screens[ $screen_id ]['kind'];
		$details = __( 'Details', 'mmi-tools-for-woocommerce' );
		$fields  = array();

		if ( 'post' === $kind || 'media' === $kind ) {
			$fields['id'] = array(
				'label'  => __( 'ID', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return (string) (int) $id;
				},
				'sort'   => array( 'by' => 'ID' ),
			);
		}

		if ( 'post' === $kind ) {
			$fields['slug']     = array(
				'label'  => __( 'Slug', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return esc_html( urldecode( (string) get_post_field( 'post_name', $id ) ) );
				},
				'sort'   => array( 'by' => 'name' ),
			);
			$fields['modified'] = array(
				'label'  => __( 'Last modified', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return esc_html( (string) get_the_modified_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $id ) );
				},
				'sort'   => array( 'by' => 'modified' ),
			);
			$fields['author']   = array(
				'label'  => __( 'Author', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return esc_html( (string) get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $id ) ) );
				},
				'sort'   => array( 'by' => 'author' ),
			);
			$fields['excerpt']  = array(
				'label'  => 'product' === $screens[ $screen_id ]['post_type'] ? __( 'Short description', 'mmi-tools-for-woocommerce' ) : __( 'Excerpt', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return self::text( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $id ) ) );
				},
			);
			$fields['order']    = array(
				'label'  => __( 'Menu order', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return (string) (int) get_post_field( 'menu_order', $id );
				},
				'sort'   => array( 'by' => 'menu_order' ),
			);
			if ( 'product' !== $screens[ $screen_id ]['post_type'] ) {
				$fields['featured_image'] = array(
					'label'  => __( 'Featured image', 'mmi-tools-for-woocommerce' ),
					'group'  => $details,
					'render' => static function ( $id ) {
						$image = get_the_post_thumbnail( $id, array( 40, 40 ) );
						return $image ? $image : self::empty_cell();
					},
				);
			}
		}

		if ( 'edit-product' === $screen_id ) {
			$fields = array_merge( self::product_fields(), $fields );
		}

		if ( 'media' === $kind ) {
			$fields['file_name']  = array(
				'label'  => __( 'File name', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return esc_html( wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ) );
				},
				'sort'   => array(
					'meta' => '_wp_attached_file',
					'num'  => false,
				),
			);
			$fields['dimensions'] = array(
				'label'  => __( 'Dimensions', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					$meta = wp_get_attachment_metadata( $id );
					if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
						return self::empty_cell();
					}
					/* translators: 1: width in pixels, 2: height in pixels */
					return esc_html( sprintf( __( '%1$s × %2$s', 'mmi-tools-for-woocommerce' ), number_format_i18n( (int) $meta['width'] ), number_format_i18n( (int) $meta['height'] ) ) );
				},
			);
			$fields['file_size']  = array(
				'label'  => __( 'File size', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					$meta = wp_get_attachment_metadata( $id );
					return empty( $meta['filesize'] ) ? self::empty_cell() : esc_html( (string) size_format( (int) $meta['filesize'] ) );
				},
			);
			$fields['alt_text']   = array(
				'label'  => __( 'Alt text', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'meta'   => '_wp_attachment_image_alt',
				'format' => 'text',
				'sort'   => array(
					'meta' => '_wp_attachment_image_alt',
					'num'  => false,
				),
			);
			$fields['caption']    = array(
				'label'  => __( 'Caption', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return self::text( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $id ) ) );
				},
			);
			$fields['mime_type']  = array(
				'label'  => __( 'File type', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return esc_html( (string) get_post_mime_type( $id ) );
				},
			);
		}

		if ( 'user' === $kind ) {
			$fields = self::user_fields();
		}

		$cache[ $screen_id ] = $fields;
		return $fields;
	}

	/**
	 * Product fields for the Products list.
	 *
	 * @return array<string, array>
	 */
	private static function product_fields() {
		$group = __( 'WooCommerce', 'mmi-tools-for-woocommerce' );
		$numeric = static function ( $meta ) {
			return array(
				'meta' => $meta,
				'num'  => true,
			);
		};
		return array(
			'regular_price'      => array(
				'label'  => __( 'Regular price', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'meta'   => '_regular_price',
				'format' => 'price',
				'sort'   => $numeric( '_regular_price' ),
			),
			'sale_price'         => array(
				'label'  => __( 'Sale price', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'meta'   => '_sale_price',
				'format' => 'price',
				'sort'   => $numeric( '_sale_price' ),
			),
			'sale_dates'         => array(
				'label'  => __( 'Sale dates', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$from = (int) get_post_meta( $id, '_sale_price_dates_from', true );
					$to   = (int) get_post_meta( $id, '_sale_price_dates_to', true );
					if ( ! $from && ! $to ) {
						return self::empty_cell();
					}
					$format = get_option( 'date_format' );
					/* translators: 1: sale start date, 2: sale end date */
					return esc_html( sprintf( __( '%1$s – %2$s', 'mmi-tools-for-woocommerce' ), $from ? date_i18n( $format, $from ) : '…', $to ? date_i18n( $format, $to ) : '…' ) );
				},
				'sort'   => $numeric( '_sale_price_dates_to' ),
			),
			'stock_quantity'     => array(
				'label'  => __( 'Stock quantity', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					if ( 'yes' !== get_post_meta( $id, '_manage_stock', true ) ) {
						return self::empty_cell();
					}
					return self::format( get_post_meta( $id, '_stock', true ), 'number' );
				},
				'sort'   => $numeric( '_stock' ),
			),
			'backorders'         => array(
				'label'  => __( 'Backorders', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$options = wc_get_product_backorder_options();
					$value   = (string) get_post_meta( $id, '_backorders', true );
					return isset( $options[ $value ] ) ? esc_html( $options[ $value ] ) : self::empty_cell();
				},
			),
			'weight'             => array(
				'label'  => __( 'Weight', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$weight = get_post_meta( $id, '_weight', true );
					return is_numeric( $weight ) ? esc_html( wc_format_weight( $weight ) ) : self::empty_cell();
				},
				'sort'   => $numeric( '_weight' ),
			),
			'dimensions'         => array(
				'label'  => __( 'Dimensions', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$size = array(
						'length' => get_post_meta( $id, '_length', true ),
						'width'  => get_post_meta( $id, '_width', true ),
						'height' => get_post_meta( $id, '_height', true ),
					);
					return array_filter( $size, 'strlen' ) ? esc_html( wc_format_dimensions( $size ) ) : self::empty_cell();
				},
			),
			'total_sales'        => array(
				'label'  => __( 'Total sales', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'meta'   => 'total_sales',
				'format' => 'number',
				'sort'   => $numeric( 'total_sales' ),
			),
			'product_type'       => array(
				'label'  => __( 'Product type', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$type  = WC_Product_Factory::get_product_type( $id );
					$types = wc_get_product_types();
					return $type ? esc_html( isset( $types[ $type ] ) ? $types[ $type ] : $type ) : self::empty_cell();
				},
			),
			'catalog_visibility' => array(
				'label'  => __( 'Catalog visibility', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$product = wc_get_product( $id );
					$options = wc_get_product_visibility_options();
					$value   = $product ? $product->get_catalog_visibility( 'edit' ) : '';
					return isset( $options[ $value ] ) ? esc_html( $options[ $value ] ) : self::empty_cell();
				},
			),
			'tax_status'         => array(
				'label'  => __( 'Tax status', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$options = array(
						'taxable'  => __( 'Taxable', 'mmi-tools-for-woocommerce' ),
						'shipping' => __( 'Shipping only', 'mmi-tools-for-woocommerce' ),
						'none'     => __( 'None', 'mmi-tools-for-woocommerce' ),
					);
					$value   = (string) get_post_meta( $id, '_tax_status', true );
					return isset( $options[ $value ] ) ? esc_html( $options[ $value ] ) : self::empty_cell();
				},
			),
			'tax_class'          => array(
				'label'  => __( 'Tax class', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'render' => static function ( $id ) {
					$options = wc_get_product_tax_class_options();
					$value   = (string) get_post_meta( $id, '_tax_class', true );
					return esc_html( isset( $options[ $value ] ) ? $options[ $value ] : $value );
				},
			),
			'virtual'            => array(
				'label'  => __( 'Virtual', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'meta'   => '_virtual',
				'format' => 'yesno',
			),
			'downloadable'       => array(
				'label'  => __( 'Downloadable', 'mmi-tools-for-woocommerce' ),
				'group'  => $group,
				'meta'   => '_downloadable',
				'format' => 'yesno',
			),
		);
	}

	/**
	 * Fields for the Users list, WooCommerce's customer details among them.
	 *
	 * @return array<string, array>
	 */
	private static function user_fields() {
		$details  = __( 'Details', 'mmi-tools-for-woocommerce' );
		$customer = __( 'WooCommerce customer', 'mmi-tools-for-woocommerce' );
		$user     = static function ( $field ) {
			return static function ( $id ) use ( $field ) {
				$user = get_userdata( $id );
				return $user && '' !== (string) $user->$field ? esc_html( (string) $user->$field ) : self::empty_cell();
			};
		};
		$fields   = array(
			'id'           => array(
				'label'  => __( 'ID', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					return (string) (int) $id;
				},
				'sort'   => array( 'by' => 'ID' ),
			),
			'display_name' => array(
				'label'  => __( 'Display name', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => $user( 'display_name' ),
				'sort'   => array( 'by' => 'display_name' ),
			),
			'registered'   => array(
				'label'  => __( 'Registered', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => static function ( $id ) {
					$user = get_userdata( $id );
					return $user ? esc_html( (string) mysql2date( get_option( 'date_format' ), $user->user_registered ) ) : self::empty_cell();
				},
				'sort'   => array( 'by' => 'registered' ),
			),
			'website'      => array(
				'label'  => __( 'Website', 'mmi-tools-for-woocommerce' ),
				'group'  => $details,
				'render' => $user( 'user_url' ),
				'sort'   => array( 'by' => 'url' ),
			),
		);
		foreach ( array(
			'first_name'       => __( 'First name', 'mmi-tools-for-woocommerce' ),
			'last_name'        => __( 'Last name', 'mmi-tools-for-woocommerce' ),
			'billing_company'  => __( 'Company', 'mmi-tools-for-woocommerce' ),
			'billing_phone'    => __( 'Phone', 'mmi-tools-for-woocommerce' ),
			'billing_city'     => __( 'City', 'mmi-tools-for-woocommerce' ),
			'billing_postcode' => __( 'Postcode / ZIP', 'mmi-tools-for-woocommerce' ),
			'billing_country'  => __( 'Country', 'mmi-tools-for-woocommerce' ),
		) as $meta => $label ) {
			$fields[ $meta ] = array(
				'label'  => $label,
				'group'  => 0 === strpos( $meta, 'billing_' ) ? $customer : $details,
				'meta'   => $meta,
				'format' => 'text',
				'sort'   => array(
					'meta' => $meta,
					'num'  => false,
				),
			);
		}
		$fields['billing_country']['render'] = static function ( $id ) {
			$code      = (string) get_user_meta( $id, 'billing_country', true );
			$countries = WC()->countries ? WC()->countries->get_countries() : array();
			return '' === $code ? self::empty_cell() : esc_html( isset( $countries[ $code ] ) ? html_entity_decode( $countries[ $code ] ) : $code );
		};
		return $fields;
	}

	/**
	 * Taxonomies a posts list can add as a column, keyed by taxonomy name.
	 *
	 * @param string $screen_id Screen id.
	 * @return array<string, string> Name => label.
	 */
	private static function taxonomies( $screen_id ) {
		$screens = self::screens();
		if ( 'post' !== $screens[ $screen_id ]['kind'] ) {
			return array();
		}
		$taxonomies = array();
		foreach ( get_object_taxonomies( $screens[ $screen_id ]['post_type'], 'objects' ) as $taxonomy ) {
			if ( $taxonomy->show_ui || 'product_shipping_class' === $taxonomy->name ) {
				$taxonomies[ $taxonomy->name ] = $taxonomy->labels->name;
			}
		}
		return $taxonomies;
	}

	/* ── Saved layouts ────────────────────────────────────────────────── */

	/**
	 * A screen's saved layout, or null when it has none.
	 *
	 * @param string $screen_id Screen id.
	 * @return array{columns: array, fit: string}|null
	 */
	private static function layout( $screen_id ) {
		if ( null === self::$layouts ) {
			$saved         = get_option( self::OPTION, array() );
			self::$layouts = is_array( $saved ) ? $saved : array();
		}
		return isset( self::$layouts[ $screen_id ]['columns'] ) && is_array( self::$layouts[ $screen_id ]['columns'] ) ? self::$layouts[ $screen_id ] : null;
	}

	/**
	 * The columns a screen's layout adds, keyed by column key.
	 *
	 * @param string $screen_id Screen id.
	 * @return array<string, array>
	 */
	private static function added( $screen_id ) {
		$layout = self::layout( $screen_id );
		$added  = array();
		foreach ( $layout ? $layout['columns'] : array() as $column ) {
			if ( ! empty( $column['type'] ) ) {
				$added[ $column['key'] ] = $column;
			}
		}
		return $added;
	}

	/**
	 * The column WordPress puts a row's links under, which can't be taken out.
	 *
	 * @param string $screen_id Screen id.
	 * @return string
	 */
	private static function primary( $screen_id ) {
		$screens = self::screens();
		$default = 'user' === $screens[ $screen_id ]['kind'] ? 'username' : 'title';
		/** This filter is documented in wp-admin/includes/class-wp-list-table.php */
		return (string) apply_filters( 'list_table_primary_column', $default, $screen_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's hook.
	}

	/**
	 * Whether an added column can still be drawn (its taxonomy or field may have gone).
	 *
	 * @param string $screen_id Screen id.
	 * @param array  $column    Saved column.
	 * @return bool
	 */
	private static function available( $screen_id, array $column ) {
		switch ( $column['type'] ) {
			case 'taxonomy':
				return isset( self::taxonomies( $screen_id )[ $column['source'] ] );
			case 'field':
				return isset( self::fields( $screen_id )[ $column['source'] ] );
			case 'meta':
				return self::meta_key_allowed( $column['source'] );
		}
		return false;
	}

	/**
	 * Whether a custom field may be shown.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function meta_key_allowed( $key ) {
		return (bool) preg_match( self::KEY_PATTERN, $key ) && ! preg_match( self::SENSITIVE_KEY, $key );
	}

	/* ── The list's columns ───────────────────────────────────────────── */

	/**
	 * manage_{screen}_columns, last: the saved order, headings and choices.
	 *
	 * @param string $screen_id Screen id.
	 * @param array  $columns   Every column WordPress and plugins gave the list.
	 * @return array
	 */
	public static function apply_layout( $screen_id, array $columns ) {
		self::$natural[ $screen_id ] = $columns;
		$layout                      = self::layout( $screen_id );
		if ( ! $layout ) {
			return $columns;
		}

		$primary = self::primary( $screen_id );
		$placed  = array();
		$out     = array();
		if ( isset( $columns['cb'] ) ) {
			$out['cb'] = $columns['cb'];
		}
		foreach ( $layout['columns'] as $column ) {
			$key            = $column['key'];
			$placed[ $key ] = true;
			$label          = '' !== $column['label'] ? esc_html( $column['label'] ) : '';
			if ( ! empty( $column['type'] ) ) {
				if ( self::available( $screen_id, $column ) ) {
					$out[ $key ] = '' !== $label ? $label : esc_html( self::added_name( $screen_id, $column ) );
				}
				continue;
			}
			if ( ! isset( $columns[ $key ] ) || 'cb' === $key || ( empty( $column['show'] ) && $primary !== $key ) ) {
				continue;
			}
			$out[ $key ] = '' !== $label ? $label : $columns[ $key ];
		}
		// A column added to the list after the layout was saved shows at the end until someone places it.
		foreach ( $columns as $key => $label ) {
			if ( ! isset( $placed[ $key ] ) && ! isset( $out[ $key ] ) ) {
				$out[ $key ] = $label;
			}
		}
		return $out;
	}

	/**
	 * The heading an added column has when nobody gave it one.
	 *
	 * @param string $screen_id Screen id.
	 * @param array  $column    Saved column.
	 * @return string
	 */
	private static function added_name( $screen_id, array $column ) {
		if ( 'taxonomy' === $column['type'] ) {
			$taxonomies = self::taxonomies( $screen_id );
			return isset( $taxonomies[ $column['source'] ] ) ? $taxonomies[ $column['source'] ] : $column['source'];
		}
		if ( 'field' === $column['type'] ) {
			$fields = self::fields( $screen_id );
			return isset( $fields[ $column['source'] ] ) ? $fields[ $column['source'] ]['label'] : $column['source'];
		}
		return $column['source'];
	}

	/**
	 * Added columns that can sort get a sortable heading.
	 *
	 * @param string $screen_id Screen id.
	 * @param array  $sortable  Sortable columns.
	 * @return array
	 */
	public static function sortable( $screen_id, array $sortable ) {
		foreach ( self::added( $screen_id ) as $key => $column ) {
			if ( self::sort_spec( $screen_id, $column ) ) {
				$sortable[ $key ] = array( $key, false );
			}
		}
		return $sortable;
	}

	/**
	 * How an added column sorts, or null when it can't.
	 *
	 * @param string $screen_id Screen id.
	 * @param array  $column    Saved column.
	 * @return array|null
	 */
	private static function sort_spec( $screen_id, array $column ) {
		if ( 'meta' === $column['type'] ) {
			return array(
				'meta' => $column['source'],
				'num'  => in_array( $column['format'], array( 'number', 'price' ), true ),
			);
		}
		if ( 'field' === $column['type'] ) {
			$fields = self::fields( $screen_id );
			return isset( $fields[ $column['source'] ]['sort'] ) ? $fields[ $column['source'] ]['sort'] : null;
		}
		return null; // A taxonomy column filters by term when a term is clicked; it has no order of its own.
	}

	/**
	 * An added column's sort, when the request asks for one on the current list.
	 *
	 * @param string $orderby Requested orderby.
	 * @return array|null Sort spec.
	 */
	private static function requested_sort( $orderby ) {
		if ( ! is_string( $orderby ) || 0 !== strpos( $orderby, self::ADDED_PREFIX ) || ! function_exists( 'get_current_screen' ) ) {
			return null;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! isset( self::screens()[ $screen->id ] ) ) {
			return null;
		}
		$added = self::added( $screen->id );
		return isset( $added[ $orderby ] ) ? self::sort_spec( $screen->id, $added[ $orderby ] ) : null;
	}

	/**
	 * Sort a posts or media list by an added column.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function sort_posts( $query ) {
		if ( ! $query->is_main_query() ) {
			return;
		}
		$spec = self::requested_sort( $query->get( 'orderby' ) );
		if ( ! $spec ) {
			return;
		}
		if ( isset( $spec['by'] ) ) {
			$query->set( 'orderby', $spec['by'] );
			return;
		}
		self::$sorting = array(
			'query' => $query,
			'meta'  => $spec['meta'],
			'num'   => $spec['num'],
			'table' => 'post',
		);
		$query->set( 'orderby', 'ID' ); // Replaced in posts_orderby; a plain value keeps other plugins' orderby handling out.
		add_filter( 'posts_orderby', array( __CLASS__, 'posts_orderby' ), PHP_INT_MAX - 10, 2 );
	}

	/**
	 * Sort a users list by an added column.
	 *
	 * @param WP_User_Query $query Query.
	 */
	public static function sort_users( $query ) {
		$spec = self::requested_sort( $query->get( 'orderby' ) );
		if ( ! $spec ) {
			return;
		}
		if ( isset( $spec['by'] ) ) {
			$query->set( 'orderby', $spec['by'] );
			return;
		}
		self::$sorting = array(
			'query' => $query,
			'meta'  => $spec['meta'],
			'num'   => $spec['num'],
			'table' => 'user',
		);
		add_action( 'pre_user_query', array( __CLASS__, 'users_orderby' ), PHP_INT_MAX - 10 );
	}

	/**
	 * ORDER BY a custom field. Records without the field (or with it empty) come last either way, so
	 * sorting never drops a record from the list, and ties keep a steady order by ID.
	 *
	 * @param string $id_column Fully qualified ID column of the list's table.
	 * @param string $direction ASC or DESC.
	 * @return string
	 */
	private static function meta_order_sql( $id_column, $direction ) {
		global $wpdb;
		$direction = 'DESC' === strtoupper( (string) $direction ) ? 'DESC' : 'ASC';
		if ( 'user' === self::$sorting['table'] ) {
			$value = $wpdb->prepare( "(SELECT MIN(mmiwc_m.meta_value) FROM {$wpdb->usermeta} mmiwc_m WHERE mmiwc_m.user_id = {$id_column} AND mmiwc_m.meta_key = %s)", self::$sorting['meta'] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names come from $wpdb.
		} else {
			$value = $wpdb->prepare( "(SELECT MIN(mmiwc_m.meta_value) FROM {$wpdb->postmeta} mmiwc_m WHERE mmiwc_m.post_id = {$id_column} AND mmiwc_m.meta_key = %s)", self::$sorting['meta'] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names come from $wpdb.
		}
		$sorted = self::$sorting['num'] ? "CAST({$value} AS DECIMAL(30,6))" : $value;
		return "ISNULL(NULLIF({$value}, '')) ASC, {$sorted} {$direction}, {$id_column} {$direction}";
	}

	/**
	 * @param string   $orderby ORDER BY clause.
	 * @param WP_Query $query   Query.
	 * @return string
	 */
	public static function posts_orderby( $orderby, $query ) {
		if ( ! self::$sorting || self::$sorting['query'] !== $query ) {
			return $orderby;
		}
		global $wpdb;
		remove_filter( 'posts_orderby', array( __CLASS__, 'posts_orderby' ), PHP_INT_MAX - 10 );
		$sql           = self::meta_order_sql( "{$wpdb->posts}.ID", $query->get( 'order' ) );
		self::$sorting = null;
		return $sql;
	}

	/**
	 * @param WP_User_Query $query Query.
	 */
	public static function users_orderby( $query ) {
		if ( ! self::$sorting || self::$sorting['query'] !== $query ) {
			return;
		}
		global $wpdb;
		remove_action( 'pre_user_query', array( __CLASS__, 'users_orderby' ), PHP_INT_MAX - 10 );
		$query->query_orderby = 'ORDER BY ' . self::meta_order_sql( "{$wpdb->users}.ID", $query->get( 'order' ) );
		self::$sorting        = null;
	}

	/* ── Cells ────────────────────────────────────────────────────────── */

	/**
	 * An added column's cell, escaped, or '' when the column isn't one of the layout's.
	 *
	 * @param string $screen_id Screen id.
	 * @param string $key       Column key.
	 * @param int    $id        Post, attachment or user ID.
	 * @return string
	 */
	public static function cell( $screen_id, $key, $id ) {
		if ( 0 !== strpos( $key, self::ADDED_PREFIX ) ) {
			return '';
		}
		$added = self::added( $screen_id );
		if ( ! isset( $added[ $key ] ) ) {
			return '';
		}
		$column = $added[ $key ];
		$screen = self::screens()[ $screen_id ];

		if ( 'meta' === $column['type'] ) {
			if ( ! self::meta_key_allowed( $column['source'] ) ) {
				return self::empty_cell();
			}
			if ( 'picture' === $column['format'] ) {
				self::prime_pictures( $key, $screen['meta'], $column['source'] );
			}
			return self::format( get_metadata( $screen['meta'], $id, $column['source'], true ), $column['format'] );
		}
		if ( 'field' === $column['type'] ) {
			$fields = self::fields( $screen_id );
			if ( ! isset( $fields[ $column['source'] ] ) ) {
				return self::empty_cell();
			}
			$field = $fields[ $column['source'] ];
			if ( isset( $field['render'] ) ) {
				if ( 'featured_image' === $column['source'] && empty( self::$primed[ $key ] ) ) {
					self::$primed[ $key ] = true;
					update_post_thumbnail_cache();
				}
				return (string) call_user_func( $field['render'], $id );
			}
			return self::format( get_metadata( $screen['meta'], $id, $field['meta'], true ), $field['format'] );
		}
		return '';
	}

	/**
	 * Load every picture a page of rows shows in one column with one query, not one per row.
	 *
	 * @param string $key       Column key.
	 * @param string $meta_type post or user.
	 * @param string $meta_key  Custom field holding attachment IDs.
	 */
	private static function prime_pictures( $key, $meta_type, $meta_key ) {
		if ( ! empty( self::$primed[ $key ] ) ) {
			return;
		}
		self::$primed[ $key ] = true;
		global $wp_query;
		$ids = 'post' === $meta_type && $wp_query instanceof WP_Query ? wp_list_pluck( $wp_query->posts, 'ID' ) : array();
		$pictures = array();
		foreach ( $ids as $id ) {
			$value = get_post_meta( $id, $meta_key, true );
			if ( is_numeric( $value ) && (int) $value > 0 ) {
				$pictures[] = (int) $value;
			}
		}
		if ( $pictures ) {
			_prime_post_caches( array_unique( $pictures ), false, true );
		}
	}

	/**
	 * A custom field's value as the column's format shows it, escaped.
	 *
	 * @param mixed  $value  Stored value.
	 * @param string $format Format id.
	 * @return string
	 */
	private static function format( $value, $format ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			$value = implode( wp_get_list_item_separator(), array_filter( (array) $value, 'is_scalar' ) );
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return 'yesno' === $format ? esc_html__( 'No', 'mmi-tools-for-woocommerce' ) : self::empty_cell();
		}
		switch ( $format ) {
			case 'number':
				if ( is_numeric( $value ) ) {
					$decimals = false === strpos( $value, '.' ) ? 0 : min( 4, strlen( substr( strrchr( $value, '.' ), 1 ) ) );
					return esc_html( number_format_i18n( (float) $value, $decimals ) );
				}
				break;
			case 'price':
				if ( is_numeric( $value ) ) {
					return wp_kses_post( wc_price( (float) $value ) );
				}
				break;
			case 'date':
				// Nine or more digits is a timestamp; fewer (20261210) is a date written as digits.
				$time = ctype_digit( $value ) && strlen( $value ) > 8 ? (int) $value : strtotime( $value );
				if ( $time ) {
					return esc_html( date_i18n( get_option( 'date_format' ), $time ) );
				}
				break;
			case 'yesno':
				$yes = in_array( strtolower( $value ), array( 'yes', '1', 'true', 'on' ), true );
				return $yes ? esc_html__( 'Yes', 'mmi-tools-for-woocommerce' ) : esc_html__( 'No', 'mmi-tools-for-woocommerce' );
			case 'picture':
				if ( ctype_digit( $value ) ) {
					$image = wp_get_attachment_image( (int) $value, array( 40, 40 ) );
					if ( $image ) {
						return $image;
					}
				}
				break;
		}
		return self::text( $value );
	}

	/**
	 * Text, cut to VALUE_CHARS with the whole value in its tooltip.
	 *
	 * @param string $value Plain text.
	 * @return string
	 */
	private static function text( $value ) {
		$value = trim( $value );
		if ( '' === $value ) {
			return self::empty_cell();
		}
		$short = wp_html_excerpt( $value, self::VALUE_CHARS, '…' );
		if ( $short === $value ) {
			return esc_html( $value );
		}
		return '<span title="' . esc_attr( $value ) . '">' . esc_html( $short ) . '</span>';
	}

	/**
	 * WordPress's own empty cell.
	 *
	 * @return string
	 */
	private static function empty_cell() {
		return '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No value', 'mmi-tools-for-woocommerce' ) . '</span>';
	}

	/* ── Widths ───────────────────────────────────────────────────────── */

	/**
	 * Every column's width, in pixels: its own from the layout, or the default for the layout's fit.
	 *
	 * @param string $screen_id Screen id.
	 * @param array  $layout    Saved layout.
	 * @return array<string, int>
	 */
	private static function widths( $screen_id, array $layout ) {
		$mode    = 'scroll' === $layout['fit'] ? 1 : 0;
		$columns = get_column_headers( $screen_id );
		$set     = array();
		foreach ( $layout['columns'] as $column ) {
			$set[ $column['key'] ] = (int) $column['width'];
		}
		$widths = array();
		foreach ( array_keys( $columns ) as $key ) {
			if ( 'cb' === $key ) {
				continue;
			}
			$width = isset( $set[ $key ] ) ? $set[ $key ] : 0;
			if ( ! $width ) {
				$width = isset( self::COLUMN_WIDTHS[ $key ] ) ? self::COLUMN_WIDTHS[ $key ][ $mode ] : self::DEFAULT_WIDTH[ $mode ];
			}
			$widths[ $key ] = $width;
		}
		return $widths;
	}

	/**
	 * The width rules. They are generated because column keys exist only at runtime (other plugins add
	 * them); each sets a width, and everything else is in columns.css. !important answers WooCommerce's
	 * own !important widths on its category and tag columns.
	 *
	 * --mmiwc-table-width is the shown columns' total: the table's least width when fitting the screen,
	 * its width when scrolling sideways (columns.css).
	 *
	 * @param array<string, int> $widths Column widths.
	 * @param array              $hidden Columns this person hid.
	 * @param bool               $has_cb Whether the list has a checkbox column.
	 * @return string
	 */
	private static function width_css( array $widths, array $hidden, $has_cb ) {
		$rules  = array();
		$total  = 0;
		$hidden = array_flip( $hidden );
		foreach ( $widths as $key => $width ) {
			if ( ! $width || ! preg_match( '/^[A-Za-z0-9_\-]+$/', (string) $key ) ) {
				continue;
			}
			$rules[] = sprintf( 'body table.wp-list-table .column-%1$s{width:%2$dpx!important}', $key, $width );
			if ( ! isset( $hidden[ $key ] ) ) {
				$total += $width;
			}
		}
		$rules[] = sprintf( 'body table.wp-list-table{--mmiwc-table-width:calc(%1$s + %2$dpx)}', $has_cb ? self::CHECKBOX_WIDTH : '0px', $total );
		return '@media screen and ' . self::WIDE_SCREEN . '{' . implode( '', $rules ) . '}';
	}

	/* ── Assets and the editor ────────────────────────────────────────── */

	/**
	 * The current screen, when it is one of the managed lists showing as a table.
	 *
	 * @return string Screen id, or ''.
	 */
	private static function current_list() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! isset( self::screens()[ $screen->id ] ) ) {
			return '';
		}
		// The Media Library's grid has no table; its list view does.
		if ( 'upload' === $screen->id && 'list' !== get_user_option( 'media_library_mode', get_current_user_id() ) ) {
			return '';
		}
		return $screen->id;
	}

	/**
	 * @param string $classes Admin body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen_id = self::current_list();
		$layout    = $screen_id ? self::layout( $screen_id ) : null;
		if ( $layout ) {
			$classes .= 'scroll' === $layout['fit'] ? ' mmiwc-columns-managed mmiwc-columns-scroll' : ' mmiwc-columns-managed';
		}
		return $classes;
	}

	/**
	 * Styles for a list with a layout, and the editor for those who may change it.
	 */
	public static function enqueue() {
		$screen_id = self::current_list();
		if ( ! $screen_id ) {
			return;
		}
		$layout   = self::layout( $screen_id );
		$can_edit = current_user_can( MMIWC_Tools::capability() );
		if ( ! $layout && ! $can_edit ) {
			return;
		}

		wp_enqueue_style( 'mmiwc-columns', MMIWC_URL . 'assets/css/columns.css', array(), mmiwc_asset_version( 'assets/css/columns.css' ) );
		$widths  = array();
		$columns = get_column_headers( $screen_id ); // Also records the list's own columns for the editor.
		if ( $layout ) {
			$widths = self::widths( $screen_id, $layout );
			wp_add_inline_style( 'mmiwc-columns', self::width_css( $widths, get_hidden_columns( $screen_id ), isset( $columns['cb'] ) ) );
		}

		wp_enqueue_script( 'mmiwc-columns', MMIWC_URL . 'assets/js/columns.js', $can_edit ? array( 'jquery', 'jquery-ui-sortable', 'wp-a11y' ) : array( 'jquery' ), mmiwc_asset_version( 'assets/js/columns.js' ), true );
		wp_localize_script(
			'mmiwc-columns',
			'mmiwcColumns',
			array(
				'managed'       => (bool) $layout,
				'widths'        => (object) $widths,
				'checkboxWidth' => isset( $columns['cb'] ) ? self::CHECKBOX_WIDTH : '0px',
				'editor'        => $can_edit ? self::editor_data( $screen_id, $layout ) : null,
			)
		);
	}

	/**
	 * What the editor starts from: the saved layout, with the list's own columns it doesn't place yet.
	 *
	 * @param string     $screen_id Screen id.
	 * @param array|null $layout    Saved layout.
	 * @return array
	 */
	private static function editor_data( $screen_id, $layout ) {
		$natural = isset( self::$natural[ $screen_id ] ) ? self::$natural[ $screen_id ] : array();
		unset( $natural['cb'] );
		$names = array();
		foreach ( $natural as $key => $label ) {
			$name          = trim( wp_strip_all_tags( (string) $label ) );
			$names[ $key ] = '' !== $name ? $name : ucwords( str_replace( array( '_', '-' ), ' ', (string) $key ) );
		}

		$rows   = array();
		$placed = array();
		foreach ( $layout ? $layout['columns'] : array() as $column ) {
			if ( ! empty( $column['type'] ) ) {
				if ( self::available( $screen_id, $column ) ) {
					$column['name'] = self::added_name( $screen_id, $column );
					$rows[]         = $column;
				}
				$placed[ $column['key'] ] = true;
				continue;
			}
			if ( isset( $names[ $column['key'] ] ) ) {
				$column['name']           = $names[ $column['key'] ];
				$rows[]                   = $column;
				$placed[ $column['key'] ] = true;
			}
		}
		foreach ( $names as $key => $name ) {
			if ( ! isset( $placed[ $key ] ) ) {
				$rows[] = array(
					'key'   => (string) $key,
					'name'  => $name,
					'label' => '',
					'width' => 0,
					'show'  => true,
				);
			}
		}

		$catalog = array();
		foreach ( self::fields( $screen_id ) as $id => $field ) {
			$catalog[ $field['group'] ][] = array(
				'type'   => 'field',
				'source' => (string) $id,
				'label'  => $field['label'],
			);
		}
		foreach ( self::taxonomies( $screen_id ) as $name => $label ) {
			if ( ! isset( $natural[ 'taxonomy-' . $name ] ) ) {
				$catalog[ __( 'Taxonomies', 'mmi-tools-for-woocommerce' ) ][] = array(
					'type'   => 'taxonomy',
					'source' => (string) $name,
					'label'  => $label,
				);
			}
		}
		$groups = array();
		foreach ( $catalog as $group => $options ) {
			$groups[] = array(
				'label'   => $group,
				'options' => $options,
			);
		}

		return array(
			'screen'   => $screen_id,
			'primary'  => self::primary( $screen_id ),
			'natural'  => array_map( 'strval', array_keys( $names ) ),
			'columns'  => $rows,
			'fit'      => $layout ? $layout['fit'] : 'screen',
			'saved'    => (bool) $layout,
			'catalog'  => $groups,
			'formats'  => self::formats(),
			'limits'   => array(
				'maxAdded' => self::MAX_ADDED,
				'minWidth' => self::MIN_WIDTH,
				'maxWidth' => self::MAX_WIDTH,
				'maxLabel' => self::MAX_LABEL,
			),
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( self::NONCE ),
			'i18n'     => array(
				'column'        => __( 'Column', 'mmi-tools-for-woocommerce' ),
				'added'         => __( 'Added', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'labelFor'      => __( 'Heading for %s', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'widthFor'      => __( 'Width of %s, in pixels', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'showFor'       => __( 'Show %s', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'formatFor'     => __( 'How %s shows its value', 'mmi-tools-for-woocommerce' ),
				'auto'          => __( 'Default', 'mmi-tools-for-woocommerce' ),
				'shown'         => __( 'Shown', 'mmi-tools-for-woocommerce' ),
				'alwaysShown'   => __( 'Always shown: each row\'s links are in this column.', 'mmi-tools-for-woocommerce' ),
				'remove'        => __( 'Remove', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'removeFor'     => __( 'Remove %s', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'moveUp'        => __( 'Move %s up', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'moveDown'      => __( 'Move %s down', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'drag'          => __( 'Drag to move %s', 'mmi-tools-for-woocommerce' ),
				'customField'   => __( 'Custom field…', 'mmi-tools-for-woocommerce' ),
				'customGroup'   => __( 'Any field', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: custom field name */
				'fieldNamed'    => __( 'Custom field %s', 'mmi-tools-for-woocommerce' ),
				'keyNeeded'     => __( 'Type the custom field\'s name.', 'mmi-tools-for-woocommerce' ),
				'keyInvalid'    => __( 'That field name has characters a field name can\'t have.', 'mmi-tools-for-woocommerce' ),
				'keyPrivate'    => __( 'That field looks like it holds a password, key or token, so it can\'t be shown in a list.', 'mmi-tools-for-woocommerce' ),
				'chooseColumn'  => __( 'Choose a column to add.', 'mmi-tools-for-woocommerce' ),
				'alreadyThere'  => __( 'That column is already in the list.', 'mmi-tools-for-woocommerce' ),
				/* translators: %d: most columns that can be added */
				'tooMany'       => __( 'A list can have at most %d added columns.', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'addedColumn'   => __( '%s added at the end. Save to show it in the list.', 'mmi-tools-for-woocommerce' ),
				/* translators: %s: column name */
				'removedColumn' => __( '%s removed. Save to take it out of the list.', 'mmi-tools-for-woocommerce' ),
				/* translators: 1: lowest width, 2: highest width */
				'widthRange'    => __( 'Widths go from %1$d to %2$d pixels; leave a width empty for the list\'s own.', 'mmi-tools-for-woocommerce' ),
				'startedOver'   => __( 'Back to the list\'s own columns. Save to use them.', 'mmi-tools-for-woocommerce' ),
				'saving'        => __( 'Saving…', 'mmi-tools-for-woocommerce' ),
				'saved'         => __( 'Saved. Showing the list with its new columns…', 'mmi-tools-for-woocommerce' ),
				'failed'        => __( 'The layout wasn\'t saved. Try again.', 'mmi-tools-for-woocommerce' ),
				'loadingKeys'   => __( 'Loading field names…', 'mmi-tools-for-woocommerce' ),
			),
		);
	}

	/**
	 * The editor, in the list's Screen Options panel. The script fills in the rows.
	 *
	 * @param string    $settings Screen settings HTML so far.
	 * @param WP_Screen $screen   Screen.
	 * @return string
	 */
	public static function editor( $settings, $screen ) {
		if ( ! $screen || self::current_list() !== $screen->id || ! current_user_can( MMIWC_Tools::capability() ) ) {
			return $settings;
		}
		ob_start();
		?>
		<fieldset class="mmiwc-columns" id="mmiwc-columns" hidden>
			<legend><?php esc_html_e( 'Column layout for everyone', 'mmi-tools-for-woocommerce' ); ?></legend>
			<p class="mmiwc-columns-intro"><?php esc_html_e( 'Choose the columns this list shows to everyone, their order, headings and widths, and add columns of your own. The boxes above still hide a column just for you.', 'mmi-tools-for-woocommerce' ); ?></p>
			<?php // No .widefat: core's inline-edit-post.js puts its bulk editor in the first `table.widefat tbody` and takes quick edit's colspan from the first `.widefat` thead, and this table comes before the list's. ?>
			<table class="striped mmiwc-columns-table">
				<thead>
					<tr>
						<th scope="col" class="mmiwc-col-handle"><span class="screen-reader-text"><?php esc_html_e( 'Order', 'mmi-tools-for-woocommerce' ); ?></span></th>
						<th scope="col"><?php esc_html_e( 'Column', 'mmi-tools-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Heading', 'mmi-tools-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Width (px)', 'mmi-tools-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'In the list', 'mmi-tools-for-woocommerce' ); ?></th>
						<th scope="col" class="mmiwc-col-move"><span class="screen-reader-text"><?php esc_html_e( 'Move', 'mmi-tools-for-woocommerce' ); ?></span></th>
					</tr>
				</thead>
				<tbody class="mmiwc-columns-rows"></tbody>
			</table>
			<div class="mmiwc-columns-add">
				<label for="mmiwc-add-type"><?php esc_html_e( 'Add a column', 'mmi-tools-for-woocommerce' ); ?></label>
				<select id="mmiwc-add-type" class="mmiwc-add-type"></select>
				<span class="mmiwc-add-meta" hidden>
					<label class="screen-reader-text" for="mmiwc-add-key"><?php esc_html_e( 'Custom field name', 'mmi-tools-for-woocommerce' ); ?></label>
					<input type="text" id="mmiwc-add-key" class="mmiwc-add-key" list="mmiwc-meta-keys" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'Field name, e.g. _sale_price', 'mmi-tools-for-woocommerce' ); ?>" />
					<datalist id="mmiwc-meta-keys"></datalist>
					<label class="screen-reader-text" for="mmiwc-add-format"><?php esc_html_e( 'Show the value as', 'mmi-tools-for-woocommerce' ); ?></label>
					<select id="mmiwc-add-format" class="mmiwc-add-format"></select>
				</span>
				<button type="button" class="button mmiwc-add-button"><?php esc_html_e( 'Add', 'mmi-tools-for-woocommerce' ); ?></button>
			</div>
			<fieldset class="mmiwc-columns-fit">
				<legend><?php esc_html_e( 'When the columns don\'t fit the screen', 'mmi-tools-for-woocommerce' ); ?></legend>
				<label><input type="radio" name="mmiwc-columns-fit" value="screen" /> <?php esc_html_e( 'Squeeze them to fit, as WordPress does', 'mmi-tools-for-woocommerce' ); ?></label>
				<label><input type="radio" name="mmiwc-columns-fit" value="scroll" /> <?php esc_html_e( 'Keep each column\'s width and scroll the list sideways', 'mmi-tools-for-woocommerce' ); ?></label>
			</fieldset>
			<div class="mmiwc-columns-actions">
				<button type="button" class="button button-primary mmiwc-columns-save"><?php esc_html_e( 'Save column layout', 'mmi-tools-for-woocommerce' ); ?></button>
				<button type="button" class="button mmiwc-columns-reset"><?php esc_html_e( 'Start over', 'mmi-tools-for-woocommerce' ); ?></button>
				<span class="spinner"></span>
				<span class="mmiwc-columns-status" role="status" aria-live="polite"></span>
			</div>
		</fieldset>
		<?php
		return $settings . ob_get_clean();
	}

	/* ── Saving ───────────────────────────────────────────────────────── */

	/**
	 * Checks a request from the editor and returns its screen id.
	 *
	 * @return string
	 */
	private static function verify_request() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( MMIWC_Tools::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to change column layouts.', 'mmi-tools-for-woocommerce' ) ), 403 );
		}
		$screen_id = isset( $_POST['screen'] ) ? sanitize_key( wp_unslash( $_POST['screen'] ) ) : '';
		if ( ! isset( self::screens()[ $screen_id ] ) ) {
			wp_send_json_error( array( 'message' => __( 'That list\'s columns can\'t be changed here.', 'mmi-tools-for-woocommerce' ) ), 400 );
		}
		return $screen_id;
	}

	/**
	 * Save a screen's layout, or forget it (reset).
	 */
	public static function ajax_save() {
		$screen_id = self::verify_request();
		$layouts   = get_option( self::OPTION, array() );
		$layouts   = is_array( $layouts ) ? $layouts : array();

		if ( ! empty( $_POST['reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request() above checked the nonce and capability.
			unset( $layouts[ $screen_id ] );
		} else {
			$raw    = isset( $_POST['layout'] ) ? json_decode( wp_unslash( $_POST['layout'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- JSON, every value sanitized in sanitize_layout(); verify_request() checked the nonce.
			$layout = is_array( $raw ) ? self::sanitize_layout( $screen_id, $raw ) : null;
			if ( ! $layout ) {
				wp_send_json_error( array( 'message' => __( 'The layout couldn\'t be read.', 'mmi-tools-for-woocommerce' ) ), 400 );
			}
			$layouts[ $screen_id ] = $layout;
		}

		if ( $layouts ) {
			update_option( self::OPTION, $layouts, false );
		} else {
			delete_option( self::OPTION );
		}
		wp_send_json_success();
	}

	/**
	 * Keep only what the editor may set.
	 *
	 * @param string $screen_id Screen id.
	 * @param array  $raw       Decoded layout.
	 * @return array|null
	 */
	private static function sanitize_layout( $screen_id, array $raw ) {
		if ( ! isset( $raw['columns'] ) || ! is_array( $raw['columns'] ) ) {
			return null;
		}
		$formats    = self::formats();
		$fields     = self::fields( $screen_id );
		$taxonomies = self::taxonomies( $screen_id );
		$columns    = array();
		$seen       = array();
		$added      = 0;

		foreach ( array_slice( $raw['columns'], 0, 200 ) as $column ) {
			if ( ! is_array( $column ) || ! isset( $column['key'] ) ) {
				continue;
			}
			$key   = (string) $column['key'];
			$width = isset( $column['width'] ) ? absint( $column['width'] ) : 0;
			$clean = array(
				'key'   => $key,
				'label' => isset( $column['label'] ) ? mb_substr( sanitize_text_field( (string) $column['label'] ), 0, self::MAX_LABEL ) : '',
				'width' => $width ? max( self::MIN_WIDTH, min( self::MAX_WIDTH, $width ) ) : 0,
				'show'  => ! empty( $column['show'] ),
			);
			$type  = isset( $column['type'] ) ? (string) $column['type'] : '';

			if ( '' !== $type ) {
				$source = isset( $column['source'] ) ? (string) $column['source'] : '';
				if ( 'taxonomy' === $type && isset( $taxonomies[ $source ] ) ) {
					$clean['key'] = 'taxonomy-' . $source;
				} elseif ( 'field' === $type && isset( $fields[ $source ] ) ) {
					$clean['key'] = self::added_key( $key );
				} elseif ( 'meta' === $type && self::meta_key_allowed( $source ) ) {
					$clean['key']    = self::added_key( $key );
					$clean['format'] = isset( $column['format'], $formats[ $column['format'] ] ) ? (string) $column['format'] : 'text';
				} else {
					continue;
				}
				if ( ++$added > self::MAX_ADDED ) {
					continue;
				}
				$clean['type']   = $type;
				$clean['source'] = $source;
				$clean['show']   = true;
			} elseif ( ! preg_match( '/^[A-Za-z0-9_\-]{1,100}$/', $key ) || 'cb' === $key || 0 === strpos( $key, self::ADDED_PREFIX ) ) {
				continue;
			}

			if ( isset( $seen[ $clean['key'] ] ) ) {
				continue;
			}
			$seen[ $clean['key'] ] = true;
			$columns[]             = $clean;
		}

		return array(
			'columns' => $columns,
			'fit'     => isset( $raw['fit'] ) && 'scroll' === $raw['fit'] ? 'scroll' : 'screen',
		);
	}

	/**
	 * An added column's key: the editor's own when it is well formed, so people's per-person
	 * Screen Options choices for it survive a save; a new one otherwise.
	 *
	 * @param string $key Key from the editor.
	 * @return string
	 */
	private static function added_key( $key ) {
		return preg_match( '/^' . self::ADDED_PREFIX . '[a-z0-9]{6,12}$/', $key ) ? $key : self::ADDED_PREFIX . strtolower( wp_generate_password( 8, false ) );
	}

	/**
	 * Custom field names to suggest, read from the newest records of the list's kind.
	 */
	public static function ajax_keys() {
		$screen_id = self::verify_request();
		$cache_key = 'mmiwc_columns_keys_' . $screen_id;
		$keys      = get_transient( $cache_key );

		if ( ! is_array( $keys ) ) {
			global $wpdb;
			$screen = self::screens()[ $screen_id ];
			if ( 'user' === $screen['meta'] ) {
				$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} ORDER BY ID DESC LIMIT %d", self::KEY_SAMPLE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bounded sample, cached in a transient below.
				$keys = $ids ? $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE user_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') LIMIT %d', array_merge( array_map( 'intval', $ids ), array( self::KEY_MAX ) ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d placeholder per ID; cached below.
			} else {
				$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID DESC LIMIT %d", $screen['post_type'], self::KEY_SAMPLE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bounded sample, cached in a transient below.
				$keys = $ids ? $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') LIMIT %d', array_merge( array_map( 'intval', $ids ), array( self::KEY_MAX ) ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d placeholder per ID; cached below.
			}
			$keys = array_values(
				array_filter(
					array_map( 'strval', (array) $keys ),
					static function ( $key ) {
						return self::meta_key_allowed( $key );
					}
				)
			);
			sort( $keys, SORT_NATURAL | SORT_FLAG_CASE );
			set_transient( $cache_key, $keys, self::KEY_TTL );
		}
		wp_send_json_success( array( 'keys' => $keys ) );
	}
}
