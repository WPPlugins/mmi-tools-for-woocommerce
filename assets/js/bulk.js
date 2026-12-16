/**
 * MMI Tools for WooCommerce: bulk changes in steps, on the Products list.
 *
 * When Bulk edit's Update, or Move to Trash, Restore or Delete permanently, is about to change more than
 * config.takeOverAt products (or every product the list matches), the list's form is sent to the server as
 * a job instead, and this page runs it one short step at a time: a panel shows progress, can pause,
 * continue and stop, and lists the products that weren't changed. Smaller changes are left to WordPress.
 *
 * Steps run one at a time, never two at once, with the rest the server asks for between them. A step the
 * server didn't answer is retried after a growing wait; five in a row pause the job.
 *
 * It also adds "Select all N products in this list" when every row of the page is checked.
 */
( function ( $, wp ) {
	'use strict';

	const config = window.mmiwcBulk;
	if ( ! config || ! wp || ! wp.i18n ) {
		return;
	}
	const { __, _n, sprintf } = wp.i18n;

	const SELECTORS = {
		form: '#posts-filter',
		rowBoxes: '#the-list .check-column input[type="checkbox"]',
		checkBoxes: '#posts-filter .check-column input[type="checkbox"]',
		tablenavTop: '.tablenav.top',
		headerEnd: '.wp-header-end',
		bulkTitles: '#bulk-titles',
		bulkRemove: '#bulk-titles .ntdelbutton',
		selectBar: '.mmiwc-bulk-select',
		allNote: '.mmiwc-bulk-all-note',
	};

	/** The list's own bulk actions this takes over, besides Bulk edit's Update. */
	const ACTIONS = [ 'trash', 'untrash', 'delete' ];

	const THRESHOLDS = {
		retryMs: 5000, // first wait after a step the server didn't answer; grows with each one
		maxMisses: 5, // steps in a row the server didn't answer before the job pauses
	};

	const number = ( n ) => Number( n ).toLocaleString();
	const panels = [];
	let allMatching = false;

	/* ── Select every product the list matches ─────────────────────────── */

	/**
	 * Redraw the "select all products in this list" bar above the table, and Bulk edit's
	 * note, from the ticked rows. Untick one row and the whole-list choice is dropped.
	 */
	function refreshSelection() {
		const $rows = $( SELECTORS.rowBoxes );
		const checked = $rows.filter( ':checked' ).length;
		const wholePage = $rows.length > 0 && checked === $rows.length;
		if ( ! wholePage ) {
			allMatching = false;
		}
		$( SELECTORS.selectBar ).remove();
		$( SELECTORS.allNote ).remove();
		if ( ! wholePage || config.found <= $rows.length ) {
			return;
		}

		const $bar = $( '<div class="mmiwc-bulk-select"></div>' );
		const $button = $( '<button type="button" class="button-link"></button>' );
		if ( allMatching ) {
			$bar.append(
				$( '<span></span>' ).text( sprintf( /* translators: %s: number of products */ _n( 'The %s product in this list is selected.', 'All %s products in this list are selected.', config.found, 'mmi-tools-for-woocommerce' ), number( config.found ) ) ),
				' ',
				$button.text( __( 'Select only this page', 'mmi-tools-for-woocommerce' ) )
			);
			$button.on( 'click', () => {
				allMatching = false;
				refreshSelection();
			} );
		} else {
			$bar.append(
				$( '<span></span>' ).text( sprintf( /* translators: %s: number of products */ _n( 'The %s product on this page is selected.', 'All %s products on this page are selected.', $rows.length, 'mmi-tools-for-woocommerce' ), number( $rows.length ) ) ),
				' ',
				$button.text( sprintf( /* translators: %s: number of products */ __( 'Select all %s products in this list', 'mmi-tools-for-woocommerce' ), number( config.found ) ) )
			);
			$button.on( 'click', () => {
				allMatching = true;
				refreshSelection();
				wp.a11y.speak( sprintf( /* translators: %s: number of products */ __( 'All %s products in this list are selected.', 'mmi-tools-for-woocommerce' ), number( config.found ) ) );
			} );
		}
		$( SELECTORS.tablenavTop ).first().after( $bar );

		if ( allMatching ) {
			$( SELECTORS.bulkTitles ).before(
				$( '<p class="mmiwc-bulk-all-note"></p>' ).text( sprintf( /* translators: %s: number of products */ __( 'This change applies to all %s products in this list, not only the ones named here.', 'mmi-tools-for-woocommerce' ), number( config.found ) ) )
			);
		}
	}

	$( document ).on( 'click change', SELECTORS.checkBoxes, () => window.setTimeout( refreshSelection, 0 ) );
	// Removing a product from Bulk edit's list unticks its row without an event: the whole list is no longer selected.
	$( document ).on( 'click', SELECTORS.bulkRemove, () => window.setTimeout( refreshSelection, 0 ) );
	// Bulk edit's row is drawn when it opens; name the whole list in it when that is what's selected.
	$( document ).on( 'click', '#doaction, #doaction2', () => window.setTimeout( refreshSelection, 0 ) );

	/* ── Taking over the list's bulk actions ───────────────────────────── */

	/**
	 * Which of our bulk actions a submit button starts: 'edit' for Bulk edit's Update, the
	 * chosen action for Apply, or '' when the list's own handling should run.
	 *
	 * @param {HTMLElement|undefined} submitter The button that submitted the form.
	 * @return {string} The action, or ''.
	 */
	function kindOf( submitter ) {
		if ( ! submitter ) {
			return '';
		}
		if ( 'bulk_edit' === submitter.id ) {
			return 'edit';
		}
		if ( 'doaction' === submitter.id || 'doaction2' === submitter.id ) {
			const action = $( 'select[name="' + ( 'doaction2' === submitter.id ? 'action2' : 'action' ) + '"]' ).val();
			return ACTIONS.includes( action ) ? action : '';
		}
		return '';
	}

	$( document ).on( 'submit', SELECTORS.form, function ( event ) {
		const submitter = event.originalEvent && event.originalEvent.submitter;
		const kind = kindOf( submitter );
		if ( ! kind ) {
			return;
		}
		const ids = $( SELECTORS.rowBoxes ).filter( ':checked' ).map( ( i, box ) => box.value ).get();
		if ( ! allMatching && ids.length <= config.takeOverAt ) {
			return; // WordPress does small changes well enough.
		}
		event.preventDefault();
		start( kind, ids, this, submitter );
	} );

	/**
	 * Send the list form to the server as a background job (the ticked ids, or the whole list),
	 * then close Bulk edit, clear the ticks and open the job's progress panel.
	 *
	 * @param {string}      kind      The action from kindOf().
	 * @param {string[]}    ids       Ticked product ids (ignored when the whole list is selected).
	 * @param {HTMLElement} form      The list's form.
	 * @param {HTMLElement} submitter The button that submitted it.
	 */
	function start( kind, ids, form, submitter ) {
		const fields = $( form ).serializeArray().filter( ( field ) => 'post[]' !== field.name );
		if ( submitter.name ) {
			fields.push( { name: submitter.name, value: submitter.value } );
		}
		const $submitter = $( submitter ).prop( 'disabled', true );
		const $spinner = $( '<span class="spinner is-active mmiwc-bulk-spinner"></span>' ).insertAfter( $submitter );
		$( '.mmiwc-bulk-error' ).remove();

		$.post( config.ajaxUrl, {
			action: 'mmiwc_bulk_start',
			nonce: config.nonce,
			screen: config.screen,
			kind,
			form: $.param( fields ),
			scope: allMatching ? 'all' : 'page',
			ids: allMatching ? [] : ids,
			list: window.location.search,
			found: config.found,
		}, null, 'json' )
			.done( ( response ) => {
				if ( ! response || ! response.success ) {
					showError( response && response.data && response.data.message );
					return;
				}
				if ( window.inlineEditPost && $( '#bulk-edit' ).is( ':visible' ) ) {
					window.inlineEditPost.revert();
				}
				$( SELECTORS.checkBoxes ).prop( 'checked', false );
				allMatching = false;
				refreshSelection();
				new Panel( response.data ).run();
			} )
			.fail( ( xhr ) => showError( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) )
			.always( () => {
				$submitter.prop( 'disabled', false );
				$spinner.remove();
			} );
	}

	/**
	 * Show an error notice under the page title and read it out. With no message, says the server
	 * didn't answer and nothing changed.
	 *
	 * @param {string} [message] The server's message.
	 */
	function showError( message ) {
		const $notice = $( '<div class="notice notice-error mmiwc-bulk-error"><p></p></div>' );
		$notice.find( 'p' ).text( message || __( 'The server didn\'t answer. Nothing was changed. Try again.', 'mmi-tools-for-woocommerce' ) );
		$( SELECTORS.headerEnd ).first().after( $notice );
		wp.a11y.speak( $notice.text(), 'assertive' );
	}

	/* ── One job's panel ───────────────────────────────────────────────── */

	/**
	 * A job panel's heading, such as "Moving 1,200 products to the Trash".
	 *
	 * @param {Object} job The job from the server (kind, total, publish, status).
	 * @return {string} The heading.
	 */
	function titleOf( job ) {
		const n = number( job.total );
		switch ( job.kind ) {
			case 'trash':
				/* translators: %s: number of products */
				return sprintf( _n( 'Moving %s product to the Trash', 'Moving %s products to the Trash', job.total, 'mmi-tools-for-woocommerce' ), n );
			case 'untrash':
				/* translators: %s: number of products */
				return sprintf( _n( 'Restoring %s product', 'Restoring %s products', job.total, 'mmi-tools-for-woocommerce' ), n );
			case 'delete':
				/* translators: %s: number of products */
				return sprintf( _n( 'Deleting %s product permanently', 'Deleting %s products permanently', job.total, 'mmi-tools-for-woocommerce' ), n );
		}
		if ( job.publish ) {
			/* translators: %s: number of products */
			return sprintf( _n( 'Publishing %s product', 'Publishing %s products', job.total, 'mmi-tools-for-woocommerce' ), n );
		}
		return job.status
			/* translators: 1: number of products, 2: a status such as Draft */
			? sprintf( _n( 'Bulk editing %1$s product (status: %2$s)', 'Bulk editing %1$s products (status: %2$s)', job.total, 'mmi-tools-for-woocommerce' ), n, job.status )
			/* translators: %s: number of products */
			: sprintf( _n( 'Bulk editing %s product', 'Bulk editing %s products', job.total, 'mmi-tools-for-woocommerce' ), n );
	}

	/** "About N minutes left.", rounded, never under one minute. */
	function minutes( ms ) {
		const m = Math.max( 1, Math.round( ms / 60000 ) );
		/* translators: %s: number of minutes */
		return sprintf( _n( 'About %s minute left.', 'About %s minutes left.', m, 'mmi-tools-for-woocommerce' ), number( m ) );
	}

	class Panel {
		constructor( job ) {
			this.job = job;
			this.paused = 'running' === job.state; // a job found on page load waits for Continue
			this.busy = false; // a step is on its way
			this.timer = 0;
			this.misses = 0;
			this.since = null; // { time, done } when this page started running it, for the time left

			this.$el = $( '<div class="notice mmiwc-bulk-panel" role="region"></div>' ).attr( 'aria-label', titleOf( job ) );
			this.$title = $( '<p class="mmiwc-bulk-title"></p>' ).append( $( '<strong></strong>' ).text( titleOf( job ) ) );
			this.$progress = $( '<progress class="mmiwc-bulk-progress"></progress>' ).attr( 'max', job.total );
			this.$status = $( '<p class="mmiwc-bulk-status" aria-live="polite"></p>' );
			this.$wait = $( '<p class="mmiwc-bulk-wait description"></p>' );
			this.$pause = $( '<button type="button" class="button"></button>' ).text( __( 'Pause', 'mmi-tools-for-woocommerce' ) );
			this.$continue = $( '<button type="button" class="button button-primary"></button>' ).text( __( 'Continue', 'mmi-tools-for-woocommerce' ) );
			this.$stop = $( '<button type="button" class="button"></button>' ).text( __( 'Stop', 'mmi-tools-for-woocommerce' ) );
			this.$reload = $( '<button type="button" class="button button-primary"></button>' ).text( __( 'Show the updated list', 'mmi-tools-for-woocommerce' ) );
			this.$dismiss = $( '<button type="button" class="button"></button>' ).text( __( 'Dismiss', 'mmi-tools-for-woocommerce' ) );
			this.$notes = $( '<details class="mmiwc-bulk-notes"><summary></summary><ul></ul></details>' );
			this.$el.append(
				this.$title,
				this.$progress,
				this.$status,
				this.$wait,
				$( '<p class="mmiwc-bulk-actions"></p>' ).append( this.$continue, this.$pause, this.$stop, this.$reload, this.$dismiss ),
				this.$notes
			);

			this.$pause.on( 'click', () => this.pause() );
			this.$continue.on( 'click', () => this.resume() );
			this.$stop.on( 'click', () => this.stop() );
			this.$reload.on( 'click', () => window.location.reload() );
			this.$dismiss.on( 'click', () => this.dismiss() );

			$( SELECTORS.headerEnd ).first().after( this.$el );
			panels.push( this );
			this.render();
		}

		running() {
			return 'running' === this.job.state && ! this.paused;
		}

		run() {
			this.paused = false;
			this.since = null;
			this.render();
			this.step();
		}

		resume() {
			this.misses = 0;
			this.run();
		}

		pause() {
			this.paused = true;
			window.clearTimeout( this.timer );
			this.$wait.text( this.busy ? __( 'Pausing after the products being saved now…', 'mmi-tools-for-woocommerce' ) : '' );
			this.render();
		}

		later( ms, why ) {
			this.$wait.text( why || '' );
			window.clearTimeout( this.timer );
			this.timer = window.setTimeout( () => this.step(), ms );
		}

		step() {
			if ( ! this.running() || this.busy ) {
				return;
			}
			this.busy = true;
			this.request( 'mmiwc_bulk_step' )
				.done( ( response ) => {
					this.misses = 0;
					if ( ! response || ! response.success ) {
						this.paused = true;
						this.$wait.text( ( response && response.data && response.data.message ) || '' );
						this.render();
						return;
					}
					const data = response.data;
					if ( data.waiting ) {
						this.later( data.wait, data.waiting );
						return;
					}
					this.update( data );
					if ( this.running() ) {
						this.later( data.wait, data.busy ? __( 'The server is busy, so this is going one product at a time.', 'mmi-tools-for-woocommerce' ) : '' );
					} else if ( this.paused ) {
						this.$wait.text( '' );
					}
				} )
				.fail( ( xhr ) => {
					const message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
					if ( message ) {
						this.paused = true; // the server refused: retrying won't help
						this.$wait.text( message );
						this.render();
						return;
					}
					// A time-out or a server error: the next step reports the product it stopped on and goes on.
					this.misses++;
					if ( this.misses >= THRESHOLDS.maxMisses ) {
						this.paused = true;
						this.$wait.text( sprintf( /* translators: %s: number of tries */ __( 'The server didn\'t answer %s times in a row, so this is paused. Press Continue to try again.', 'mmi-tools-for-woocommerce' ), number( this.misses ) ) );
						this.render();
						return;
					}
					const wait = THRESHOLDS.retryMs * this.misses;
					this.later( wait, sprintf( /* translators: %s: seconds */ __( 'The server didn\'t answer. Trying again in %s seconds.', 'mmi-tools-for-woocommerce' ), number( wait / 1000 ) ) );
				} )
				.always( () => {
					this.busy = false;
				} );
		}

		request( action ) {
			// 'json': a reply that isn't JSON (PHP stopped mid-step) counts as no answer, and is retried.
			return $.post( config.ajaxUrl, { action, nonce: config.nonce, job: this.job.id }, null, 'json' );
		}

		update( job ) {
			const ended = 'running' === this.job.state && 'running' !== job.state;
			this.job = job;
			if ( ! this.since ) {
				this.since = { time: Date.now(), done: job.done };
			}
			this.render();
			if ( ended ) {
				wp.a11y.speak( this.$status.text() );
			}
		}

		stop() {
			this.paused = true;
			window.clearTimeout( this.timer );
			this.$stop.prop( 'disabled', true );
			this.request( 'mmiwc_bulk_stop' )
				.done( ( response ) => {
					if ( response && response.success ) {
						this.update( response.data );
						this.$wait.text( '' );
					}
				} )
				.fail( ( xhr ) => this.$wait.text( ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || __( 'The server didn\'t answer. Try again.', 'mmi-tools-for-woocommerce' ) ) )
				.always( () => this.$stop.prop( 'disabled', false ) );
		}

		dismiss() {
			this.$dismiss.prop( 'disabled', true );
			this.request( 'mmiwc_bulk_dismiss' )
				.done( () => {
					this.$el.remove();
					panels.splice( panels.indexOf( this ), 1 );
				} )
				.fail( ( xhr ) => {
					this.$dismiss.prop( 'disabled', false );
					this.$wait.text( ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || __( 'The server didn\'t answer. Try again.', 'mmi-tools-for-woocommerce' ) );
				} );
		}

		statusText() {
			const job = this.job;
			const skipped = job.notes.length + job.more;
			const left = job.total - job.done;
			const notChanged = skipped
				/* translators: %s: number of products */
				? ' ' + sprintf( _n( '%s wasn\'t changed.', '%s weren\'t changed.', skipped, 'mmi-tools-for-woocommerce' ), number( skipped ) )
				: '';
			/* translators: %s: number of products */
			const untouched = ' ' + sprintf( _n( '%s product wasn\'t reached and is unchanged.', '%s products weren\'t reached and are unchanged.', left, 'mmi-tools-for-woocommerce' ), number( left ) );

			switch ( job.state ) {
				case 'done':
					/* translators: %s: number of products */
					return sprintf( _n( 'Done. %s product changed.', 'Done. %s products changed.', job.changed, 'mmi-tools-for-woocommerce' ), number( job.changed ) ) + notChanged;
				case 'stopped':
					/* translators: 1: products done, 2: products in all */
					return sprintf( __( 'Stopped after %1$s of %2$s.', 'mmi-tools-for-woocommerce' ), number( job.done ), number( job.total ) ) + notChanged + untouched;
				case 'expired':
					return __( 'This bulk change was started more than 12 hours ago, so it can\'t go on.', 'mmi-tools-for-woocommerce' ) + untouched + ' ' + __( 'Select them on the list and run the change again.', 'mmi-tools-for-woocommerce' );
			}
			/* translators: 1: products done, 2: products in all */
			let text = sprintf( __( '%1$s of %2$s done.', 'mmi-tools-for-woocommerce' ), number( job.done ), number( job.total ) ) + notChanged;
			if ( this.paused ) {
				text += ' ' + __( 'Paused.', 'mmi-tools-for-woocommerce' );
			} else if ( this.since && job.done > this.since.done ) {
				text += ' ' + minutes( ( ( Date.now() - this.since.time ) / ( job.done - this.since.done ) ) * left );
			}
			return text;
		}

		render() {
			const job = this.job;
			const ended = 'running' !== job.state;
			this.$el.toggleClass( 'notice-info', ! ended ).toggleClass( 'notice-success', ended && ! job.notes.length && ! job.more && 'done' === job.state ).toggleClass( 'notice-warning', ended && ( job.notes.length > 0 || job.more > 0 || 'done' !== job.state ) );
			this.$progress.val( job.done ).text( job.done + ' / ' + job.total );
			this.$status.text( this.statusText() );
			if ( ! ended && this.paused && ! this.$wait.text() ) {
				this.$wait.text( __( 'It runs while this page is open, and pauses if you leave. It slows down while the tab is in the background.', 'mmi-tools-for-woocommerce' ) );
			}
			this.$continue.toggle( ! ended && this.paused );
			this.$pause.toggle( ! ended && ! this.paused );
			this.$stop.toggle( ! ended );
			this.$reload.toggle( ended );
			this.$dismiss.toggle( ended );
			if ( ended ) {
				this.$wait.text( '' );
			}

			const skipped = job.notes.length + job.more;
			this.$notes.toggle( skipped > 0 );
			/* translators: %s: number of products */
			this.$notes.find( 'summary' ).text( sprintf( _n( '%s product wasn\'t changed', '%s products weren\'t changed', skipped, 'mmi-tools-for-woocommerce' ), number( skipped ) ) );
			const $list = this.$notes.find( 'ul' ).empty();
			job.notes.forEach( ( note ) => {
				$list.append(
					$( '<li></li>' ).append(
						$( '<a></a>' ).attr( 'href', config.editUrl + note.id ).text( note.title || '#' + note.id ),
						': ',
						$( '<span></span>' ).text( note.reason )
					)
				);
			} );
			if ( job.more ) {
				/* translators: %s: number of products */
				$list.append( $( '<li></li>' ).text( sprintf( _n( 'and %s more', 'and %s more', job.more, 'mmi-tools-for-woocommerce' ), number( job.more ) ) ) );
			}
		}
	}

	window.addEventListener( 'beforeunload', ( event ) => {
		if ( panels.some( ( panel ) => panel.running() ) ) {
			event.preventDefault();
			event.returnValue = ''; // the browser asks; the job pauses if they leave
		}
	} );

	config.jobs.forEach( ( job ) => new Panel( job ) );
}( jQuery, window.wp ) );
