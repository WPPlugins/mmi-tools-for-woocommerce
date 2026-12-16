<?php
/**
 * Bulk changes in steps, on the Products list.
 *
 * WordPress changes every selected product in one request when you press Update in Bulk edit, or
 * apply Move to Trash, Restore or Delete permanently. Each product's save runs every hook WooCommerce
 * and other plugins add (term counts, caches, stock, search indexes, syncs), so a few hundred products
 * can outrun PHP's time limit and hold the server's PHP workers until it does. The store stops
 * answering, and the products are left half changed with no record of which.
 *
 * Here a change to more than TAKE_OVER_AT products becomes a job. Its products are saved a few at a
 * time, one short request after another, with a pause between them that grows with how long each one
 * took, so shoppers keep getting served. A step saves each product through the same WordPress function
 * the list uses (bulk_edit_posts(), wp_trash_post() and so on) with the same form, so WooCommerce's and
 * other plugins' bulk edit fields are saved exactly as they would be. The page shows progress, can pause,
 * continue and stop, and lists every product that wasn't changed and why.
 *
 * A job is kept in two options: mmiwc_bulk_job_{id} (its state, written once per product) and
 * mmiwc_bulk_ids_{id} (its products, written once). The job's position moves past a product only once
 * it has been saved, and a product the server died on is reported, never saved twice: a bulk edit
 * such as "raise prices by 10%" must not run on the same product twice.
 *
 * It also lets the list select every product that matches it, across all its pages.
 *
 * @package MMIWC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs bulk changes on the Products list in steps.
 */
final class MMIWC_Bulk {

	/** Nonce action for the requests. */
	const NONCE = 'mmiwc_bulk';

	/** The list it works on. */
	const SCREEN = 'edit-product';

	/** Changes to more products than this run in steps; smaller ones are left to WordPress. */
	const TAKE_OVER_AT = 20;

	/** Most products one job may change. */
	const MAX_ITEMS = 5000;

	/** A step stops starting new products after this many seconds, or this many products. */
	const STEP_SECONDS = 8;
	const STEP_MAX     = 25;

	/** One-minute load average above which steps change one product and wait longer. */
	const BUSY_LOAD = 2.5;

	/**
	 * A job runs on the form of the page it was started from, whose security tokens last 12 to 24 hours,
	 * so it may only be continued for 12.
	 */
	const MAX_AGE = 12 * HOUR_IN_SECONDS;

	/** Jobs are forgotten this long after they last changed. */
	const KEEP = 7 * DAY_IN_SECONDS;

	/** Products listed as not changed, at most; the rest are counted. */
	const MAX_LISTED = 200;

	/** Option prefixes: a job's state, its products. */
	const JOB = 'mmiwc_bulk_job_';
	const IDS = 'mmiwc_bulk_ids_';

	/** Option listing every job: id => user id. */
	const INDEX = 'mmiwc_bulk_jobs';

	/** What a job can do: the list's own bulk actions. */
	const KINDS = array( 'edit', 'trash', 'untrash', 'delete' );

	/**
	 * Hook in. Safe to call twice.
	 */
	public static function init() {
		static $done = false;
		if ( $done || ! is_admin() ) {
			return;
		}
		$done = true;

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_mmiwc_bulk_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_mmiwc_bulk_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'wp_ajax_mmiwc_bulk_stop', array( __CLASS__, 'ajax_stop' ) );
		add_action( 'wp_ajax_mmiwc_bulk_dismiss', array( __CLASS__, 'ajax_dismiss' ) );
	}

	/* ── The Products list ─────────────────────────────────────────────── */

	/**
	 * On the Products list: the script, the number of products the list matches, and this person's jobs.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue( $hook ) {
		if ( 'edit.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || self::SCREEN !== $screen->id || ! current_user_can( mmiwc_capability() ) ) {
			return;
		}
		global $wp_query; // edit.php runs the list's query before it prints the page.

		wp_enqueue_style( 'mmiwc-bulk', MMIWC_URL . 'assets/css/bulk.css', array(), mmiwc_asset_version( 'assets/css/bulk.css' ) );
		wp_enqueue_script( 'mmiwc-bulk', MMIWC_URL . 'assets/js/bulk.js', array( 'jquery', 'wp-i18n', 'wp-a11y' ), mmiwc_asset_version( 'assets/js/bulk.js' ), true );
		wp_set_script_translations( 'mmiwc-bulk', 'mmi-tools-for-woocommerce' );
		wp_localize_script(
			'mmiwc-bulk',
			'mmiwcBulk',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE ),
				'screen'     => self::SCREEN,
				'takeOverAt' => self::TAKE_OVER_AT,
				'maxItems'   => self::MAX_ITEMS,
				'found'      => isset( $wp_query->found_posts ) ? (int) $wp_query->found_posts : 0,
				'editUrl'    => admin_url( 'post.php?action=edit&post=' ),
				'jobs'       => self::jobs_of( get_current_user_id() ),
			)
		);
	}

	/* ── Requests ──────────────────────────────────────────────────────── */

	/**
	 * Start a job from the list's form.
	 *
	 * POST: kind (edit, trash, untrash, delete); form (the list's form as a query string, without the
	 * selected products); scope 'page' with ids[], or 'all' with list (the list's query string) and found
	 * (how many products the list said it matched).
	 */
	public static function ajax_start() {
		self::verify_request();

		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			self::fail( __( 'That bulk action can\'t run in steps.', 'mmi-tools-for-woocommerce' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed like WordPress parses the list's own request; each value is sanitized by the WordPress function that saves it.
		$form = self::parse_query( isset( $_POST['form'] ) ? wp_unslash( $_POST['form'] ) : '' );
		// The check WordPress makes before any bulk action on the list (check_admin_referer( 'bulk-posts' )).
		if ( ! wp_verify_nonce( isset( $form['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $form['_wpnonce'] ) ) : '', 'bulk-posts' ) ) {
			self::fail( __( 'This page has been open too long. Reload it and try again.', 'mmi-tools-for-woocommerce' ) );
		}
		if ( 'edit' === $kind && empty( $form['bulk_edit'] ) ) {
			self::fail( __( 'The Bulk edit form wasn\'t sent. Reload the page and try again.', 'mmi-tools-for-woocommerce' ) );
		}

		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'page';
		if ( 'all' === $scope ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the list's own query string, run through the list's own query function.
			$list  = self::parse_query( isset( $_POST['list'] ) ? wp_unslash( $_POST['list'] ) : '' );
			$found = isset( $_POST['found'] ) ? absint( $_POST['found'] ) : 0;
			$ids   = self::matching_ids( $list, $found );
			if ( is_wp_error( $ids ) ) {
				self::fail( $ids->get_error_message() );
			}
		} else {
			$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		}
		$ids = self::products_only( $ids );
		if ( ! $ids ) {
			self::fail( __( 'None of the selected items is a product.', 'mmi-tools-for-woocommerce' ) );
		}
		if ( count( $ids ) > self::MAX_ITEMS ) {
			/* translators: %s: most products one bulk change may change */
			self::fail( sprintf( __( 'One bulk change can change at most %s products. Filter the list to fewer and try again.', 'mmi-tools-for-woocommerce' ), number_format_i18n( self::MAX_ITEMS ) ) );
		}

		// What the steps don't need, or set themselves.
		unset( $form['post'], $form['_wp_http_referer'], $form['paged'] );
		$form['post_type'] = 'product';

		if ( ! self::lock( 15 ) ) {
			self::fail( __( 'Another bulk change is busy. Try again in a moment.', 'mmi-tools-for-woocommerce' ) );
		}
		self::forget_old();
		$id  = str_replace( '-', '', wp_generate_uuid4() );
		$job = array(
			'id'      => $id,
			'user'    => get_current_user_id(),
			'kind'    => $kind,
			'status'  => ( 'edit' === $kind && isset( $form['_status'] ) ) ? sanitize_key( wp_unslash( $form['_status'] ) ) : '',
			'total'   => count( $ids ),
			'pos'     => 0,
			'changed' => 0,
			'current' => 0,
			'notes'   => array(),
			'more'    => 0,
			'state'   => 'running',
			'created' => time(),
			'updated' => time(),
			'form'    => 'edit' === $kind ? $form : array(),
		);
		add_option( self::IDS . $id, $ids, '', false );
		add_option( self::JOB . $id, $job, '', false );
		$index        = (array) get_option( self::INDEX, array() );
		$index[ $id ] = $job['user'];
		update_option( self::INDEX, $index, false );
		self::unlock();

		wp_send_json_success( self::summary( $job ) );
	}

	/**
	 * Change the job's next products, for at most STEP_SECONDS, and say how long to wait before the next step.
	 */
	public static function ajax_step() {
		self::verify_request();
		$id = self::job_id();
		ignore_user_abort( true ); // A closed tab mustn't stop a product half saved.

		if ( ! self::lock( 0 ) ) {
			wp_send_json_success(
				array(
					'waiting' => __( 'Waiting for another bulk change to finish its step.', 'mmi-tools-for-woocommerce' ),
					'wait'    => 3000,
				)
			);
		}
		$job = self::own_job( $id );
		if ( 'running' !== $job['state'] ) {
			self::unlock();
			wp_send_json_success( self::summary( $job ) );
		}
		if ( time() - $job['created'] > self::MAX_AGE ) {
			$job['state'] = 'expired';
			self::save( $job );
			self::unlock();
			wp_send_json_success( self::summary( $job ) );
		}

		$ids = (array) get_option( self::IDS . $id, array() );
		if ( $job['current'] ) {
			// The last step ended while saving this product (a time-out or a fatal error): report it, don't save it again.
			self::note( $job, (int) $job['current'], __( 'The server stopped while saving this product, so it was skipped. Open it to check whether the change was saved.', 'mmi-tools-for-woocommerce' ) );
			++$job['pos'];
			$job['current'] = 0;
		}

		$busy  = self::busy();
		$limit = $busy ? 1 : self::STEP_MAX;
		$cap   = self::memory_cap();
		$start = microtime( true );
		$count = 0;

		wp_defer_term_counting( true ); // Count each term once per step, not once per product.
		while ( $job['pos'] < count( $ids ) && $count < $limit && ( microtime( true ) - $start ) < self::STEP_SECONDS && ( ! $cap || memory_get_usage() < $cap ) ) {
			$post_id        = (int) $ids[ $job['pos'] ];
			$job['current'] = $post_id;
			self::save( $job );

			$problem = self::apply( $job, $post_id );
			if ( '' === $problem ) {
				++$job['changed'];
			} else {
				self::note( $job, $post_id, $problem );
			}
			++$job['pos'];
			$job['current'] = 0;
			++$count;
		}
		wp_defer_term_counting( false );

		if ( $job['pos'] >= count( $ids ) ) {
			$job['state'] = 'done';
		}
		self::save( $job );
		self::unlock();

		$seconds = microtime( true ) - $start;
		$summary = self::summary( $job );
		// Rest between steps for half as long as the step took, so shoppers' pages get the server too.
		$summary['wait'] = $busy ? 5000 : max( 1000, (int) round( $seconds * 500 ) );
		$summary['busy'] = $busy;
		wp_send_json_success( $summary );
	}

	/**
	 * Stop a job. Products not reached yet stay as they are.
	 */
	public static function ajax_stop() {
		self::verify_request();
		$id = self::job_id();
		if ( ! self::lock( 15 ) ) {
			self::fail( __( 'A step is still saving. Try again in a moment.', 'mmi-tools-for-woocommerce' ) );
		}
		$job = self::own_job( $id );
		if ( 'running' === $job['state'] ) {
			$job['state'] = 'stopped';
			self::save( $job );
		}
		self::unlock();
		wp_send_json_success( self::summary( $job ) );
	}

	/**
	 * Forget a job that has ended.
	 */
	public static function ajax_dismiss() {
		self::verify_request();
		$id = self::job_id();
		if ( ! self::lock( 15 ) ) {
			self::fail( __( 'A step is still saving. Try again in a moment.', 'mmi-tools-for-woocommerce' ) );
		}
		$job = self::own_job( $id );
		if ( 'running' === $job['state'] ) {
			self::unlock();
			self::fail( __( 'Stop the bulk change before you dismiss it.', 'mmi-tools-for-woocommerce' ) );
		}
		self::forget( $id );
		self::unlock();
		wp_send_json_success();
	}

	/* ── Saving one product ────────────────────────────────────────────── */

	/**
	 * Change one product as the list's own bulk action would.
	 *
	 * @param array $job     The job.
	 * @param int   $post_id Product id.
	 * @return string '' when changed, otherwise why not.
	 */
	private static function apply( array $job, $post_id ) {
		if ( ! get_post( $post_id ) ) {
			return __( 'The product no longer exists.', 'mmi-tools-for-woocommerce' );
		}
		try {
			if ( 'edit' === $job['kind'] ) {
				return self::apply_edit( $job['form'], $post_id );
			}
			if ( ! current_user_can( 'delete_post', $post_id ) ) {
				return __( 'You aren\'t allowed to change this product.', 'mmi-tools-for-woocommerce' );
			}
			if ( 'trash' === $job['kind'] ) {
				$editor = wp_check_post_lock( $post_id );
				if ( $editor ) {
					return self::locked_by( $editor );
				}
				return wp_trash_post( $post_id ) ? '' : __( 'WordPress couldn\'t move it to the Trash.', 'mmi-tools-for-woocommerce' );
			}
			if ( 'untrash' === $job['kind'] ) {
				return wp_untrash_post( $post_id ) ? '' : __( 'WordPress couldn\'t restore it.', 'mmi-tools-for-woocommerce' );
			}
			return wp_delete_post( $post_id ) ? '' : __( 'WordPress couldn\'t delete it.', 'mmi-tools-for-woocommerce' );
		} catch ( \Throwable $e ) {
			/* translators: %s: the error's message */
			return sprintf( __( 'Error: %s', 'mmi-tools-for-woocommerce' ), $e->getMessage() );
		}
	}

	/**
	 * Save one product through bulk_edit_posts(), with the Bulk edit form in the request as the list sent it,
	 * so WooCommerce's and other plugins' bulk edit fields, which read the request, are saved too.
	 *
	 * @param array $form    The list's form, slashed as WordPress keeps a request.
	 * @param int   $post_id Product id.
	 * @return string '' when changed, otherwise why not.
	 */
	private static function apply_edit( array $form, $post_id ) {
		$data         = $form;
		$data['post'] = array( $post_id );
		if ( isset( $data['woocommerce_quick_edit_nonce'] ) ) {
			// WooCommerce saves its bulk edit fields only with a fresh token; this request's own checks stand in for the page's.
			$data['woocommerce_quick_edit_nonce'] = wp_create_nonce( 'woocommerce_quick_edit_nonce' );
		}

		$request  = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- kept to put back; verified in verify_request().
		$get      = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- kept to put back.
		$_REQUEST = $data;
		$_GET     = $data;
		try {
			$result = bulk_edit_posts( $data );
		} finally {
			$_REQUEST = $request;
			$_GET     = $get;
		}

		if ( in_array( $post_id, array_map( 'intval', (array) $result['updated'] ), true ) ) { // audit-ok: holds this one product's id at most
			return '';
		}
		if ( in_array( $post_id, array_map( 'intval', (array) $result['locked'] ), true ) ) { // audit-ok: holds this one product's id at most
			return self::locked_by( wp_check_post_lock( $post_id ) );
		}
		return __( 'You aren\'t allowed to change this product.', 'mmi-tools-for-woocommerce' );
	}

	/**
	 * @param int|false $user_id Who has the product open.
	 * @return string
	 */
	private static function locked_by( $user_id ) {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user
			/* translators: %s: a person's name */
			? sprintf( __( '%s is editing it.', 'mmi-tools-for-woocommerce' ), $user->display_name )
			: __( 'Someone is editing it.', 'mmi-tools-for-woocommerce' );
	}

	/* ── Which products ────────────────────────────────────────────────── */

	/**
	 * Every product the list matches, across all its pages, found by running the list's own query again
	 * with the list's own filters (WordPress's, WooCommerce's and other plugins'), unpaged. Refused unless
	 * it finds exactly as many as the list showed, so it never acts on products the list didn't.
	 *
	 * @param array $list  The list's query string, parsed.
	 * @param int   $found How many products the list said it matched.
	 * @return int[]|WP_Error
	 */
	private static function matching_ids( array $list, $found ) {
		if ( $found < 1 ) {
			return new WP_Error( 'mmiwc_bulk', __( 'The list is empty.', 'mmi-tools-for-woocommerce' ) );
		}
		if ( $found > self::MAX_ITEMS ) {
			/* translators: %s: most products one bulk change may change */
			return new WP_Error( 'mmiwc_bulk', sprintf( __( 'One bulk change can change at most %s products. Filter the list to fewer and try again.', 'mmi-tools-for-woocommerce' ), number_format_i18n( self::MAX_ITEMS ) ) );
		}
		global $wp_query, $pagenow, $typenow;

		$list['post_type'] = 'product';
		$saved             = array( $_GET, $_REQUEST, $_POST, $pagenow, $typenow ); // phpcs:ignore WordPress.Security.NonceVerification -- kept to put back; verified in verify_request().
		$_GET              = $list;
		$_REQUEST          = $list;
		$_POST             = array();
		$pagenow           = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the list's filters look for their own page; put back below.
		$typenow           = 'product'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- as above.
		set_current_screen( self::SCREEN );

		$unpaged = static function ( $query ) {
			if ( $query->is_main_query() ) {
				$query->set( 'fields', 'ids' );
				$query->set( 'posts_per_page', -1 );
				$query->set( 'nopaging', true );
			}
		};
		add_action( 'pre_get_posts', $unpaged, PHP_INT_MAX );
		try {
			wp_edit_posts_query( $list );
			$ids = array_map( 'intval', (array) $wp_query->posts );
		} finally {
			remove_action( 'pre_get_posts', $unpaged, PHP_INT_MAX );
			list( $_GET, $_REQUEST, $_POST, $pagenow, $typenow ) = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- putting back what was saved above.
		}

		if ( count( $ids ) !== $found ) {
			return new WP_Error(
				'mmiwc_bulk',
				sprintf(
					/* translators: 1: products found now, 2: products the list showed */
					__( 'The list now matches %1$s products, not the %2$s it showed. Reload it and select again, or select the products page by page.', 'mmi-tools-for-woocommerce' ),
					number_format_i18n( count( $ids ) ),
					number_format_i18n( $found )
				)
			);
		}
		return $ids;
	}

	/**
	 * The ids that are products, in the order given, each once.
	 *
	 * @param int[] $ids Ids.
	 * @return int[]
	 */
	private static function products_only( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids || count( $ids ) > self::MAX_ITEMS ) {
			return $ids ? array_slice( $ids, 0, self::MAX_ITEMS + 1 ) : array(); // too many: the caller refuses
		}
		$products = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$in       = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$products = array_merge(
				$products,
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one query per 1,000 ids; $in is only %d placeholders.
				$wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND ID IN ($in)", $chunk ) )
			);
		}
		$is_product = array_flip( array_map( 'intval', $products ) );
		return array_values(
			array_filter(
				$ids,
				static function ( $id ) use ( $is_product ) {
					return isset( $is_product[ $id ] );
				}
			)
		);
	}

	/* ── Jobs ──────────────────────────────────────────────────────────── */

	/**
	 * A person's jobs, newest first, as the page shows them.
	 *
	 * @param int $user_id User id.
	 * @return array[]
	 */
	private static function jobs_of( $user_id ) {
		$jobs = array();
		foreach ( (array) get_option( self::INDEX, array() ) as $id => $owner ) {
			if ( (int) $owner !== (int) $user_id ) {
				continue;
			}
			$job = get_option( self::JOB . $id );
			if ( is_array( $job ) ) {
				$jobs[] = self::summary( $job );
			}
		}
		usort(
			$jobs,
			static function ( $a, $b ) {
				return $b['created'] - $a['created'];
			}
		);
		return $jobs;
	}

	/**
	 * What the page needs to show a job.
	 *
	 * @param array $job The job.
	 * @return array
	 */
	private static function summary( array $job ) {
		$statuses = get_post_statuses();
		return array(
			'id'      => $job['id'],
			'kind'    => $job['kind'],
			'status'  => isset( $statuses[ $job['status'] ] ) ? $statuses[ $job['status'] ] : '',
			'publish' => 'publish' === $job['status'],
			'total'   => (int) $job['total'],
			'done'    => (int) $job['pos'],
			'changed' => (int) $job['changed'],
			'notes'   => $job['notes'],
			'more'    => (int) $job['more'],
			'state'   => $job['state'],
			'created' => (int) $job['created'],
			'seconds' => max( 0, (int) $job['updated'] - (int) $job['created'] ),
		);
	}

	/**
	 * Record a product that wasn't changed.
	 *
	 * @param array  $job     The job, changed in place.
	 * @param int    $post_id Product id.
	 * @param string $reason  Why.
	 */
	private static function note( array &$job, $post_id, $reason ) {
		if ( count( $job['notes'] ) >= self::MAX_LISTED ) {
			++$job['more'];
			return;
		}
		$job['notes'][] = array(
			'id'     => (int) $post_id,
			'title'  => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
			'reason' => $reason,
		);
	}

	/**
	 * @param array $job The job.
	 */
	private static function save( array $job ) {
		$job['updated'] = time();
		update_option( self::JOB . $job['id'], $job, false );
	}

	/**
	 * The requested job, if it is this person's; otherwise the request ends.
	 *
	 * @param string $id Job id.
	 * @return array
	 */
	private static function own_job( $id ) {
		$job = get_option( self::JOB . $id );
		if ( ! is_array( $job ) ) {
			self::unlock();
			self::fail( __( 'That bulk change is no longer kept. Reload the page.', 'mmi-tools-for-woocommerce' ), 404 );
		}
		if ( (int) $job['user'] !== get_current_user_id() ) {
			self::unlock();
			self::fail( __( 'Only the person who started a bulk change can run it.', 'mmi-tools-for-woocommerce' ), 403 );
		}
		return $job;
	}

	/**
	 * @param string $id Job id.
	 */
	private static function forget( $id ) {
		delete_option( self::JOB . $id );
		delete_option( self::IDS . $id );
		$index = (array) get_option( self::INDEX, array() );
		unset( $index[ $id ] );
		update_option( self::INDEX, $index, false );
	}

	/**
	 * Forget jobs nobody has touched for KEEP. Called with the lock held.
	 */
	private static function forget_old() {
		foreach ( array_keys( (array) get_option( self::INDEX, array() ) ) as $id ) {
			$job = get_option( self::JOB . $id );
			if ( ! is_array( $job ) || time() - (int) $job['updated'] > self::KEEP ) {
				self::forget( $id );
			}
		}
	}

	/* ── Requests, locks and load ──────────────────────────────────────── */

	/**
	 * Every request: the nonce, and someone who may edit products.
	 */
	private static function verify_request() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( mmiwc_capability() ) || ! current_user_can( 'edit_products' ) ) {
			self::fail( __( 'You aren\'t allowed to change products.', 'mmi-tools-for-woocommerce' ), 403 );
		}
	}

	/** @return string The requested job's id. */
	private static function job_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_request().
		$id = isset( $_POST['job'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['job'] ) ) ) ) : '';
		if ( 32 !== strlen( $id ) ) {
			self::fail( __( 'That bulk change wasn\'t found.', 'mmi-tools-for-woocommerce' ), 400 );
		}
		return $id;
	}

	/**
	 * A query string parsed as WordPress parses a request, slashes included, which the functions that save
	 * a bulk edit expect.
	 *
	 * @param string $query Query string, unslashed.
	 * @return array
	 */
	private static function parse_query( $query ) {
		$query = ltrim( (string) $query, '?' );
		if ( '' === $query || strlen( $query ) > 65536 ) {
			return array();
		}
		$data = array();
		wp_parse_str( $query, $data );
		return wp_slash( $data );
	}

	/**
	 * Take the site's one bulk change lock, so two jobs' steps (two tabs, two people) never run at once.
	 * MySQL holds it for the connection, so it ends with the request even if PHP dies.
	 *
	 * @param int $wait Seconds to wait for it.
	 * @return bool
	 */
	private static function lock( $wait ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- GET_LOCK takes a MySQL lock; there is no data to read through WP's API or cache.
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name(), $wait ) );
		return null === $got || '1' === (string) $got; // null: the database can't lock; run unlocked rather than never.
	}

	/** Release the lock. */
	private static function unlock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- RELEASE_LOCK frees the MySQL lock; there is no data to read through WP's API or cache.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
	}

	/** @return string The lock's name: one per site, even with several sites in one database server. */
	private static function lock_name() {
		global $wpdb;
		return 'mmiwc_bulk_' . substr( md5( DB_NAME . '|' . $wpdb->prefix ), 0, 16 );
	}

	/**
	 * Whether the server is busy: then a step changes one product and waits longer.
	 *
	 * @return bool
	 */
	private static function busy() {
		if ( ! function_exists( 'sys_getloadavg' ) ) {
			return false;
		}
		$load = sys_getloadavg();
		/**
		 * Filters the one-minute load average above which bulk changes slow down.
		 *
		 * @param float $load Default 2.5.
		 */
		return is_array( $load ) && $load[0] > (float) apply_filters( 'mmiwc_bulk_busy_load', self::BUSY_LOAD );
	}

	/** @return int Memory a step may use before it stops starting products (0: no limit). */
	private static function memory_cap() {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		return $limit > 0 ? (int) ( $limit * 0.7 ) : 0;
	}

	/**
	 * End the request with an error the page shows.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private static function fail( $message, $status = 400 ) {
		wp_send_json_error( array( 'message' => $message ), $status );
	}
}
