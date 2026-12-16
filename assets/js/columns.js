/**
 * MMI Tools for WooCommerce: column layout for admin lists.
 *
 * Two jobs. On a list with a layout, it wraps the table in a box that scrolls sideways when the
 * columns' widths don't fit, and keeps the table's width (--mmiwc-table-width) equal to the shown
 * columns' widths when someone hides or shows a column in Screen Options. For people who may change the layout, it runs the editor in the Screen Options panel:
 * reorder (drag, or the arrow buttons), rename, size, show or hide, add and remove columns, then save
 * for everyone. Saving reloads the list, which WordPress then draws with the new columns.
 */
( function ( $ ) {
	'use strict';

	const config = window.mmiwcColumns;
	if ( ! config ) {
		return;
	}

	const SELECTORS = {
		table: 'table.wp-list-table',
		headerCells: 'thead tr:first-child > *',
		columnToggle: '#adv-settings .hide-column-tog',
		root: '#mmiwc-columns',
		rows: '.mmiwc-columns-rows',
		row: '.mmiwc-col-row',
		handle: '.mmiwc-col-handle',
		label: '.mmiwc-col-label',
		width: '.mmiwc-col-width',
		show: '.mmiwc-col-show',
		format: '.mmiwc-col-format',
		remove: '.mmiwc-col-remove',
		move: '.mmiwc-col-move button',
		addType: '.mmiwc-add-type',
		addMeta: '.mmiwc-add-meta',
		addKey: '.mmiwc-add-key',
		addFormat: '.mmiwc-add-format',
		addButton: '.mmiwc-add-button',
		keyList: '#mmiwc-meta-keys',
		fit: 'input[name="mmiwc-columns-fit"]',
		save: '.mmiwc-columns-save',
		reset: '.mmiwc-columns-reset',
		spinner: '.mmiwc-columns-actions .spinner',
		status: '.mmiwc-columns-status',
	};
	const CLASSES = {
		scroll: 'mmiwc-table-scroll',
		row: 'mmiwc-col-row',
		placeholder: 'mmiwc-col-placeholder',
		hiddenColumn: 'hidden',
		statusError: 'mmiwc-is-error',
		spinnerOn: 'is-active',
		added: 'mmiwc-col-added',
		off: 'mmiwc-col-off',
	};
	const ADDED_PREFIX = 'mmiwc_';
	const ADDED_KEY_CHARS = 8;
	const CUSTOM_FIELD = 'meta:';
	const KEY_PATTERN = /^[A-Za-z0-9_\-.:]{1,191}$/;
	const SENSITIVE_KEY = /pass|token|secret|session|nonce|hash|auth|licen[cs]e|private|capabilit|user_level|(^|[_\-.])key($|[_\-.])/i; // Same as MMIWC_Columns::SENSITIVE_KEY.
	const WIDTH_STEP = 10;

	/* ── The table: every column keeps its width ─────────────────────── */

	const table = document.querySelector( SELECTORS.table );

	/**
	 * Sets --mmiwc-table-width to the shown columns' widths.
	 */
	function fitTableWidth() {
		if ( ! table ) {
			return;
		}
		let total = 0;
		table.querySelectorAll( SELECTORS.headerCells ).forEach( function ( cell ) {
			if ( ! cell.classList.contains( CLASSES.hiddenColumn ) ) {
				total += config.widths[ cell.id ] || 0;
			}
		} );
		table.style.setProperty( '--mmiwc-table-width', `calc(${ config.checkboxWidth } + ${ total }px)` );
	}

	if ( config.managed && table ) {
		$( table ).wrap( `<div class="${ CLASSES.scroll }"></div>` );
		// WordPress toggles the column's cells on click; change comes after.
		$( document ).on( 'change', SELECTORS.columnToggle, fitTableWidth );
	}

	/* ── The editor ─────────────────────────────────────────────────── */

	const editor = config.editor;
	const $root = $( SELECTORS.root );
	if ( ! editor || ! $root.length ) {
		return;
	}
	const i18n = editor.i18n;
	const limits = editor.limits;
	const $rows = $root.find( SELECTORS.rows );
	const $status = $root.find( SELECTORS.status );
	let keysLoaded = false;

	/**
	 * Fill a translated template's %s, %d and numbered (%1$s) placeholders, like PHP's sprintf().
	 *
	 * @param {string} template  Template.
	 * @param {...*}   values    Values, in placeholder order.
	 * @return {string} The filled text.
	 */
	function format( template, ...values ) {
		let i = 0;
		return template.replace( /%(\d\$)?[sd]/g, function ( match, position ) {
			const index = position ? parseInt( position, 10 ) - 1 : i++;
			return String( values[ index ] );
		} );
	}

	/** Read a message to screen readers, when wp.a11y is loaded. */
	function speak( message ) {
		if ( window.wp && wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak( message );
		}
	}

	/**
	 * Show a message in the editor's status line (red when it is an error) and read it out.
	 * An empty message clears the line.
	 */
	function setStatus( message, isError ) {
		$status.text( message ).toggleClass( CLASSES.statusError, !! isError );
		if ( message ) {
			speak( message );
		}
	}

	/** A fresh key for an added column (mmiwc_ and 8 characters), not yet used by any row. */
	function newKey() {
		let key;
		do {
			key = ADDED_PREFIX + Math.random().toString( 36 ).slice( 2, 2 + ADDED_KEY_CHARS ).padEnd( ADDED_KEY_CHARS, '0' );
		} while ( $rows.find( `${ SELECTORS.row }[data-key="${ key }"]` ).length );
		return key;
	}

	/**
	 * A link-style button showing one dashicon, labelled for screen readers and on hover.
	 *
	 * @param {string} icon         Dashicon name without the dashicons- prefix.
	 * @param {string} label        Accessible label and tooltip.
	 * @param {string} [extraClass] Class to add.
	 * @return {jQuery} The button.
	 */
	function iconButton( icon, label, extraClass ) {
		return $( '<button type="button" class="button-link"></button>' )
			.addClass( extraClass || '' )
			.attr( 'aria-label', label )
			.attr( 'title', label )
			.append( $( '<span class="dashicons" aria-hidden="true"></span>' ).addClass( `dashicons-${ icon }` ) );
	}

	/**
	 * One editor row. The column's settings live on the row's own fields; saving reads them back in row order.
	 *
	 * @param {Object} column Column as the editor data or the add control gives it.
	 * @return {jQuery} Row.
	 */
	function buildRow( column ) {
		const name = column.name || column.key;
		const isAdded = !! column.type;
		const isPrimary = column.key === editor.primary;
		const $row = $( '<tr></tr>' ).addClass( CLASSES.row ).attr( 'data-key', column.key ).data( 'column', column );

		$row.append(
			$( '<td class="mmiwc-col-handle"></td>' ).append(
				$( '<span class="dashicons dashicons-menu" aria-hidden="true"></span>' ).attr( 'title', format( i18n.drag, name ) )
			)
		);

		const $name = $( '<td class="mmiwc-col-name"></td>' ).append( $( '<strong></strong>' ).text( name ) );
		if ( isAdded ) {
			$row.addClass( CLASSES.added );
			$name.append( ' ', $( '<span class="mmiwc-col-tag"></span>' ).text( i18n.added ) );
			if ( 'meta' === column.type ) {
				const $select = $( '<select class="mmiwc-col-format"></select>' ).attr( 'aria-label', format( i18n.formatFor, name ) );
				Object.keys( editor.formats ).forEach( function ( id ) {
					$select.append( $( '<option></option>' ).val( id ).text( editor.formats[ id ] ) );
				} );
				$select.val( column.format || 'text' );
				$name.append( $( '<code class="mmiwc-col-source"></code>' ).text( column.source ), $select );
			}
		}
		$row.append( $name );

		$row.append(
			$( '<td></td>' ).append(
				$( '<input type="text" class="mmiwc-col-label">' )
					.attr( { placeholder: name, maxlength: limits.maxLabel, 'aria-label': format( i18n.labelFor, name ) } )
					.val( column.label || '' )
			)
		);
		$row.append(
			$( '<td></td>' ).append(
				$( '<input type="number" class="mmiwc-col-width">' )
					.attr( {
						min: limits.minWidth,
						max: limits.maxWidth,
						step: WIDTH_STEP,
						placeholder: i18n.auto,
						'aria-label': format( i18n.widthFor, name ),
					} )
					.val( column.width ? column.width : '' )
			)
		);

		const $show = $( '<td class="mmiwc-col-shown"></td>' );
		if ( isAdded ) {
			$show.append( iconButton( 'trash', format( i18n.removeFor, name ), 'mmiwc-col-remove' ).append( $( '<span></span>' ).text( i18n.remove ) ) );
		} else {
			const $box = $( '<input type="checkbox" class="mmiwc-col-show">' )
				.attr( 'aria-label', format( i18n.showFor, name ) )
				.prop( 'checked', isPrimary || false !== column.show )
				.prop( 'disabled', isPrimary );
			const $label = $( '<label></label>' ).append( $box, ' ', $( '<span></span>' ).text( i18n.shown ) );
			if ( isPrimary ) {
				$label.attr( 'title', i18n.alwaysShown );
			}
			$show.append( $label );
			$row.toggleClass( CLASSES.off, ! $box.prop( 'checked' ) );
		}
		$row.append( $show );

		$row.append(
			$( '<td class="mmiwc-col-move"></td>' ).append(
				iconButton( 'arrow-up-alt2', format( i18n.moveUp, name ) ).attr( 'data-move', '-1' ),
				iconButton( 'arrow-down-alt2', format( i18n.moveDown, name ) ).attr( 'data-move', '1' )
			)
		);
		return $row;
	}

	/** Redraw every editor row from a column list, then the Add list's choices. */
	function render( columns ) {
		$rows.empty();
		columns.forEach( function ( column ) {
			$rows.append( buildRow( column ) );
		} );
		refreshAddOptions();
	}

	/**
	 * The editor's layout, read from the rows in their order.
	 *
	 * @return {Object} Layout.
	 */
	function collect() {
		const columns = $rows.find( SELECTORS.row ).map( function () {
			const $row = $( this );
			const column = $row.data( 'column' );
			const width = parseInt( $row.find( SELECTORS.width ).val(), 10 );
			const out = {
				key: column.key,
				label: String( $row.find( SELECTORS.label ).val() || '' ).trim(),
				width: width > 0 ? width : 0,
				show: column.type ? true : $row.find( SELECTORS.show ).prop( 'checked' ),
			};
			if ( column.type ) {
				out.type = column.type;
				out.source = column.source;
				if ( 'meta' === column.type ) {
					out.format = $row.find( SELECTORS.format ).val();
				}
			}
			return out;
		} ).get();
		return {
			columns,
			fit: $root.find( `${ SELECTORS.fit }:checked` ).val() === 'scroll' ? 'scroll' : 'screen',
		};
	}

	/**
	 * Whether the layout is the list's own: nothing added, renamed, sized, hidden or moved. Saving that
	 * forgets the layout, so columns other plugins add later show in their usual places again.
	 *
	 * @param {Object} layout Layout.
	 * @return {boolean} Whether it is the list's own.
	 */
	function isListOwn( layout ) {
		if ( 'screen' !== layout.fit || layout.columns.length !== editor.natural.length ) {
			return false;
		}
		return layout.columns.every( function ( column, index ) {
			return ! column.type && column.show && ! column.label && ! column.width && column.key === editor.natural[ index ];
		} );
	}

	/**
	 * The first width field outside the allowed range, so save() can refuse and focus it.
	 * Empty fields mean automatic width and pass.
	 *
	 * @return {HTMLInputElement|null} The field, or null when every width is fine.
	 */
	function invalidWidth() {
		let bad = null;
		$rows.find( SELECTORS.width ).each( function () {
			const raw = this.value.trim();
			const width = parseInt( raw, 10 );
			if ( raw && ( ! ( width >= limits.minWidth ) || width > limits.maxWidth ) ) {
				bad = this;
				return false;
			}
		} );
		return bad;
	}

	/* ── Adding columns ─────────────────────────────────────────────── */

	/** An Add list choice's value: "type:source". */
	function optionValue( option ) {
		return `${ option.type }:${ option.source }`;
	}

	/** Whether the editor already has an added column with this type and source. */
	function inEditor( type, source ) {
		return $rows.find( SELECTORS.row ).filter( function () {
			const column = $( this ).data( 'column' );
			return column.type === type && column.source === source;
		} ).length > 0;
	}

	/**
	 * Rebuild the Add list from the catalog, greying out columns already in the editor, and keep
	 * the current choice when it is still available.
	 */
	function refreshAddOptions() {
		const $select = $root.find( SELECTORS.addType );
		const current = $select.val();
		$select.empty().append( $( '<option value=""></option>' ).text( '—' ) );
		editor.catalog.forEach( function ( group ) {
			const $group = $( '<optgroup></optgroup>' ).attr( 'label', group.label );
			group.options.forEach( function ( option ) {
				$group.append(
					$( '<option></option>' )
						.val( optionValue( option ) )
						.text( option.label )
						.prop( 'disabled', inEditor( option.type, option.source ) )
				);
			} );
			$select.append( $group );
		} );
		$select.append(
			$( '<optgroup></optgroup>' ).attr( 'label', i18n.customGroup ).append( $( '<option></option>' ).val( CUSTOM_FIELD ).text( i18n.customField ) )
		);
		if ( current && ! $select.find( `option[value="${ current }"]:disabled` ).length ) {
			$select.val( current );
		}
	}

	/**
	 * Fetch the custom field names to suggest, once per page. A failed fetch can be retried by
	 * choosing Custom field again.
	 */
	function loadKeys() {
		if ( keysLoaded ) {
			return;
		}
		keysLoaded = true;
		$.post( editor.ajaxUrl, { action: 'mmiwc_columns_keys', nonce: editor.nonce, screen: editor.screen } ).done( function ( response ) {
			if ( ! response || ! response.success ) {
				keysLoaded = false;
				return;
			}
			const $list = $root.find( SELECTORS.keyList ).empty();
			response.data.keys.forEach( function ( key ) {
				$list.append( $( '<option></option>' ).val( key ) );
			} );
		} ).fail( function () {
			keysLoaded = false;
		} );
	}

	/** Show the custom field inputs only when Custom field is chosen, and fetch suggestions then. */
	function onTypeChange() {
		const isCustom = CUSTOM_FIELD === $root.find( SELECTORS.addType ).val();
		$root.find( SELECTORS.addMeta ).prop( 'hidden', ! isCustom );
		if ( isCustom ) {
			loadKeys();
			$root.find( SELECTORS.addKey ).trigger( 'focus' );
		}
	}

	/**
	 * Add the chosen column as a new editor row, after checking the limit, duplicates and (for a
	 * custom field) that the name is valid and not private. Nothing is saved until Save.
	 */
	function addColumn() {
		const value = $root.find( SELECTORS.addType ).val();
		if ( ! value ) {
			setStatus( i18n.chooseColumn, true );
			return;
		}
		if ( $rows.find( `${ SELECTORS.row }.${ CLASSES.added }` ).length >= limits.maxAdded ) {
			setStatus( format( i18n.tooMany, limits.maxAdded ), true );
			return;
		}

		let column;
		if ( CUSTOM_FIELD === value ) {
			const key = String( $root.find( SELECTORS.addKey ).val() || '' ).trim();
			const problem = ! key ? i18n.keyNeeded : ! KEY_PATTERN.test( key ) ? i18n.keyInvalid : SENSITIVE_KEY.test( key ) ? i18n.keyPrivate : '';
			if ( problem ) {
				setStatus( problem, true );
				$root.find( SELECTORS.addKey ).trigger( 'focus' );
				return;
			}
			column = { key: newKey(), type: 'meta', source: key, format: $root.find( SELECTORS.addFormat ).val(), name: key };
		} else {
			const separator = value.indexOf( ':' );
			const type = value.slice( 0, separator );
			const source = value.slice( separator + 1 );
			if ( inEditor( type, source ) ) {
				setStatus( i18n.alreadyThere, true );
				return;
			}
			const label = $root.find( SELECTORS.addType ).find( 'option:selected' ).text();
			column = { key: 'taxonomy' === type ? `taxonomy-${ source }` : newKey(), type, source, name: label };
		}

		column.label = '';
		column.width = 0;
		column.show = true;
		$rows.append( buildRow( column ) );
		$root.find( SELECTORS.addType ).val( '' );
		$root.find( SELECTORS.addKey ).val( '' );
		onTypeChange();
		refreshAddOptions();
		setStatus( format( i18n.addedColumn, column.name ) );
	}

	/* ── Saving ─────────────────────────────────────────────────────── */

	/** Disable Save and Start over and show the spinner while a save is on its way. */
	function busy( isBusy ) {
		$root.find( `${ SELECTORS.save }, ${ SELECTORS.reset }` ).prop( 'disabled', isBusy );
		$root.find( SELECTORS.spinner ).toggleClass( CLASSES.spinnerOn, isBusy );
	}

	/**
	 * Save the layout for everyone and reload the list. A layout that is the list's own is sent
	 * as a reset, so the saved layout is forgotten.
	 */
	function save() {
		const badWidth = invalidWidth();
		if ( badWidth ) {
			setStatus( format( i18n.widthRange, limits.minWidth, limits.maxWidth ), true );
			badWidth.focus();
			return;
		}
		const layout = collect();
		const data = { action: 'mmiwc_columns_save', nonce: editor.nonce, screen: editor.screen };
		if ( isListOwn( layout ) ) {
			data.reset = 1;
		} else {
			data.layout = JSON.stringify( layout );
		}
		busy( true );
		setStatus( i18n.saving );
		$.post( editor.ajaxUrl, data )
			.done( function ( response ) {
				if ( response && response.success ) {
					setStatus( i18n.saved );
					window.location.reload();
					return;
				}
				busy( false );
				setStatus( ( response && response.data && response.data.message ) || i18n.failed, true );
			} )
			.fail( function ( xhr ) {
				busy( false );
				const message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
				setStatus( message || i18n.failed, true );
			} );
	}

	/**
	 * Put the editor back to the list's own columns, order and fit. Nothing changes until Save.
	 */
	function startOver() {
		const byKey = {};
		editor.columns.forEach( function ( column ) {
			byKey[ column.key ] = column;
		} );
		render(
			editor.natural.map( function ( key ) {
				return { key, name: byKey[ key ] ? byKey[ key ].name : key, label: '', width: 0, show: true };
			} )
		);
		$root.find( `${ SELECTORS.fit }[value="screen"]` ).prop( 'checked', true );
		setStatus( i18n.startedOver );
	}

	/* ── Wiring ─────────────────────────────────────────────────────── */

	render( editor.columns );
	$root.find( `${ SELECTORS.fit }[value="${ editor.fit }"]` ).prop( 'checked', true );
	Object.keys( editor.formats ).forEach( function ( id ) {
		$root.find( SELECTORS.addFormat ).append( $( '<option></option>' ).val( id ).text( editor.formats[ id ] ) );
	} );
	$root.prop( 'hidden', false );

	$rows.sortable( {
		handle: SELECTORS.handle,
		axis: 'y',
		placeholder: CLASSES.placeholder,
		forcePlaceholderSize: true,
		helper( event, $item ) {
			// Keep each cell's width while the row is lifted out of the table.
			$item.children().each( function () {
				$( this ).width( $( this ).width() );
			} );
			return $item;
		},
		stop( event, ui ) {
			ui.item.children().css( 'width', '' );
		},
	} );

	$root.on( 'click', SELECTORS.move, function () {
		const $row = $( this ).closest( SELECTORS.row );
		const step = parseInt( $( this ).attr( 'data-move' ), 10 );
		if ( step < 0 && $row.prev().length ) {
			$row.insertBefore( $row.prev() );
		} else if ( step > 0 && $row.next().length ) {
			$row.insertAfter( $row.next() );
		}
		$( this ).trigger( 'focus' );
	} );
	$root.on( 'click', SELECTORS.remove, function () {
		const $row = $( this ).closest( SELECTORS.row );
		const column = $row.data( 'column' );
		const $focus = $row.next().length ? $row.next() : $row.prev();
		$row.remove();
		refreshAddOptions();
		setStatus( format( i18n.removedColumn, column.name || column.source ) );
		$focus.find( SELECTORS.label ).trigger( 'focus' );
	} );
	$root.on( 'change', SELECTORS.show, function () {
		$( this ).closest( SELECTORS.row ).toggleClass( CLASSES.off, ! this.checked );
	} );
	$root.on( 'change', SELECTORS.addType, onTypeChange );
	$root.on( 'click', SELECTORS.addButton, addColumn );
	$root.on( 'click', SELECTORS.save, save );
	$root.on( 'click', SELECTORS.reset, startOver );
	// The editor sits inside Screen Options' form: Enter would submit that form and lose the edits.
	$root.on( 'keydown', 'input, select', function ( event ) {
		if ( 'Enter' !== event.key ) {
			return;
		}
		event.preventDefault();
		if ( $( this ).is( SELECTORS.addKey ) ) {
			addColumn();
		}
	} );
}( jQuery ) );
