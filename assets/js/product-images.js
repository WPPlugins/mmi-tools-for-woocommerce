/**
 * MMI Tools for WooCommerce: product picture tools on the product edit screen.
 *
 * Works only on the fields WordPress and WooCommerce already save on Update:
 * #_thumbnail_id (Product image) and #product_image_gallery (Product gallery).
 * WooCommerce's gallery sortable is left as it is: the Product image box is made a
 * drop target for its items, and the product image a draggable connected to it, so a
 * picture moves either way.
 */
( function ( $ ) {
	'use strict';

	const config = window.mmiwcProductImages;
	if ( ! config ) {
		return;
	}

	const SELECTORS = {
		featuredBox: '#postimagediv',
		featuredInside: '#postimagediv .inside',
		featuredInput: '#_thumbnail_id',
		featuredLink: '#postimagediv #set-post-thumbnail',
		galleryBox: '#woocommerce-product-images',
		gallery: '#product_images_container',
		galleryList: '#product_images_container ul.product_images',
		galleryInput: '#product_image_gallery',
		addLink: '.add_product_images a',
	};
	const CLASSES = {
		decorated: 'mmiwc-decorated',
		info: 'mmiwc-info',
		listView: 'mmiwc-view-list',
		dropActive: 'mmiwc-drop-active',
		dropHover: 'mmiwc-drop-hover',
		dragHelper: 'mmiwc-drag-helper',
		fromProductImage: 'mmiwc-from-product-image',
	};
	const DRAG = {
		distance: 5, // px before a press on the product image becomes a drag, so a click still opens the media window
		tileHalf: 40, // half of the 80px gallery tile the dragged copy is drawn as (--mmiwc-drag-size)
		revertMs: 150,
		zIndex: 100000,
	};
	const VIEW_KEY = 'mmiwc.galleryView';
	const i18n = config.i18n;
	const pictures = {};

	Object.keys( config.images || {} ).forEach( function ( id ) {
		pictures[ id ] = config.images[ id ];
	} );

	/** A positive attachment id from a field or attribute value, or 0. */
	function toId( value ) {
		const id = parseInt( value, 10 );
		return id > 0 ? id : 0;
	}

	/** Read a message to screen readers, when wp.a11y is loaded. */
	function speak( message ) {
		if ( window.wp && wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak( message );
		}
	}

	/* ── Picture data ───────────────────────────────────────────────── */

	/**
	 * A picture's details, in the shape the page's own data uses, from a wp.media attachment model.
	 *
	 * @param {Object} model wp.media attachment model.
	 * @return {Object} id, file, width, height, size, alt, thumb, edit.
	 */
	function fromModel( model ) {
		const sizes = model.get( 'sizes' ) || {};
		return {
			id: model.get( 'id' ),
			file: model.get( 'filename' ) || '',
			width: model.get( 'width' ) || 0,
			height: model.get( 'height' ) || 0,
			size: model.get( 'filesizeHumanReadable' ) || '',
			alt: model.get( 'alt' ) || '',
			thumb: sizes.thumbnail ? sizes.thumbnail.url : model.get( 'url' ) || '',
			edit: model.get( 'editLink' ) || '',
		};
	}

	/**
	 * Calls back with a picture's details. Pictures on screen at load come with the
	 * page; ones added from the media window are already loaded in wp.media.
	 */
	function withPicture( id, callback ) {
		if ( pictures[ id ] ) {
			callback( pictures[ id ] );
			return;
		}
		if ( ! window.wp || ! wp.media || ! wp.media.attachment ) {
			return;
		}
		const model = wp.media.attachment( id );
		const done = function () {
			pictures[ id ] = fromModel( model );
			callback( pictures[ id ] );
		};
		if ( model.get( 'filename' ) ) {
			done();
		} else {
			model.fetch().done( done );
		}
	}

	/* ── Details ───────────────────────────────────────────────────── */

	/** "1200 × 800", or '' when the size isn't known. */
	function dimensions( picture ) {
		return picture.width && picture.height ? `${ picture.width } × ${ picture.height }` : '';
	}

	/**
	 * The details line shown under a picture: the file name (click to copy), size, id, whether it
	 * has alt text, and a link to open it in the media library.
	 *
	 * @param {Object} picture Picture details.
	 * @return {jQuery} The element.
	 */
	function infoElement( picture ) {
		const $info = $( '<div />', { class: CLASSES.info, 'data-id': picture.id } );
		const facts = [];
		if ( dimensions( picture ) ) {
			facts.push( dimensions( picture ) );
		}
		if ( picture.size ) {
			facts.push( picture.size );
		}
		facts.push( i18n.id.replace( '%s', picture.id ) );

		$( '<button />', {
			type: 'button',
			class: 'button-link mmiwc-file',
			title: i18n.copyName,
			text: picture.file,
		} ).appendTo( $info );
		$( '<span />', { class: 'mmiwc-facts', text: facts.join( ' · ' ) } ).appendTo( $info );
		$( '<span />', {
			class: picture.alt ? 'mmiwc-alt' : 'mmiwc-alt mmiwc-alt-missing',
			text: picture.alt ? i18n.altYes : i18n.altNo,
			title: picture.alt,
		} ).appendTo( $info );
		if ( picture.edit ) {
			$( '<a />', {
				class: 'mmiwc-open',
				href: picture.edit,
				target: '_blank',
				rel: 'noopener',
				text: i18n.open,
			} ).appendTo( $info );
		}
		return $info;
	}

	/**
	 * Copy a picture's file name to the clipboard and flash the button. Uses the old execCommand
	 * copy where the Clipboard API isn't allowed (admin over plain HTTP).
	 */
	function copyFileName( button ) {
		const name = $( button ).text();
		const confirm = function () {
			const $button = $( button ).addClass( 'mmiwc-copied' );
			speak( i18n.copied );
			window.setTimeout( function () {
				$button.removeClass( 'mmiwc-copied' );
			}, 1500 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( name ).then( confirm );
			return;
		}
		const $field = $( '<textarea />', { class: 'mmiwc-offscreen' } ).val( name ).appendTo( 'body' );
		$field[ 0 ].select();
		document.execCommand( 'copy' ); // Fallback for admin screens served over plain HTTP.
		$field.remove();
		confirm();
	}

	/** Shows the current product image's details under it; re-run when core redraws the box. */
	function showFeaturedDetails() {
		const $inside = $( SELECTORS.featuredInside );
		const id = toId( $( SELECTORS.featuredInput ).val() );
		const $current = $inside.children( `.${ CLASSES.info }` );

		if ( ! id ) {
			$current.remove();
			return;
		}
		if ( toId( $current.attr( 'data-id' ) ) === id ) {
			return;
		}
		withPicture( id, function ( picture ) {
			if ( toId( $( SELECTORS.featuredInput ).val() ) !== id ) {
				return; // Changed again while this one loaded.
			}
			$inside.children( `.${ CLASSES.info }` ).remove();
			$inside.append( infoElement( picture ) );
		} );
	}

	/* ── Gallery items ─────────────────────────────────────────────── */

	/**
	 * Add our tools to one gallery item, once: the "make product image" action (not on videos)
	 * and, when details are on, the details line and a hover title.
	 *
	 * @param {Node} item A node added to the gallery list; anything but li.image is skipped.
	 */
	function decorate( item ) {
		const $item = $( item );
		if ( ! $item.is( 'li.image' ) || $item.hasClass( CLASSES.decorated ) ) {
			return;
		}
		$item.addClass( CLASSES.decorated );
		const id = toId( $item.attr( 'data-attachment_id' ) );

		if ( config.tools.makeProductImage && 'video' !== $item.attr( 'data-media_type' ) ) {
			$item.find( 'ul.actions' ).prepend(
				$( '<li />' ).append(
					$( '<a />', {
						href: '#',
						role: 'button',
						class: 'mmiwc-make-product-image',
						title: i18n.makeProductImage,
						'aria-label': i18n.makeProductImage,
						text: i18n.makeProductImage,
					} )
				)
			);
		}
		if ( config.tools.details && id ) {
			withPicture( id, function ( picture ) {
				$item.attr( 'title', [ picture.file, dimensions( picture ) ].filter( Boolean ).join( ' — ' ) );
				$item.children( `.${ CLASSES.info }` ).remove();
				$item.append( infoElement( picture ) );
			} );
		}
	}

	/** A gallery item built the way WooCommerce builds one, for a picture moving into the gallery. */
	function galleryItem( picture ) {
		const $add = $( SELECTORS.addLink );
		return $( '<li />', { class: 'image' } )
			.attr( 'data-attachment_id', picture.id )
			.attr( 'data-media_type', 'image' )
			.attr( 'data-source_type', 'attachment' )
			.append( $( '<img />', { src: picture.thumb, alt: '' } ) )
			.append(
				$( '<ul />', { class: 'actions' } ).append(
					$( '<li />' ).append(
						$( '<a />', {
							href: '#',
							class: 'delete tips',
							title: $add.data( 'delete' ),
							'data-tip': $add.data( 'delete' ),
							text: $add.data( 'text' ),
						} )
					)
				)
			);
	}

	/** Rewrites #product_image_gallery with WooCommerce's own updater, so its video field stays right too. */
	function saveGalleryOrder( $list ) {
		const update = $list.sortable( 'option', 'update' );
		if ( typeof update === 'function' ) {
			update();
			return;
		}
		$( SELECTORS.galleryInput ).val(
			$list.children( 'li.image' ).map( function () {
				return 'video' === $( this ).attr( 'data-media_type' ) ? null : $( this ).attr( 'data-attachment_id' );
			} ).get().join( ',' )
		);
	}

	/* ── Make product image ─────────────────────────────────────────── */

	let lastChange = null;

	/** Set Product image through WordPress's own control; 0 or less empties it. */
	function setProductImage( id ) {
		wp.media.featuredImage.set( id > 0 ? id : -1 );
	}

	/**
	 * Make a gallery picture the product image. The old product image takes its place in the
	 * gallery, and the change can be undone from the note.
	 *
	 * @param {jQuery} $item The gallery item.
	 */
	function makeProductImage( $item ) {
		const $list = $( SELECTORS.galleryList );
		const newId = toId( $item.attr( 'data-attachment_id' ) );
		const oldId = toId( $( SELECTORS.featuredInput ).val() );
		if ( ! newId || newId === oldId ) {
			return;
		}
		const index = $list.children( 'li.image' ).index( $item );

		const finish = function ( $replacement ) {
			if ( $replacement ) {
				$item.replaceWith( $replacement );
			} else {
				$item.remove();
			}
			saveGalleryOrder( $list );
			setProductImage( newId );
			lastChange = { kind: 'swap', newId: newId, oldId: oldId, index: index };
			showNote( i18n.changed );
		};

		if ( oldId ) {
			withPicture( oldId, function ( picture ) {
				finish( galleryItem( picture ) );
			} );
		} else {
			finish( null );
		}
	}

	/**
	 * Undo the last change: put a moved product image back, or reverse a swap so each picture
	 * returns to where it was.
	 */
	function undo() {
		if ( ! lastChange ) {
			return;
		}
		const change = lastChange;
		const $list = $( SELECTORS.galleryList );
		lastChange = null;

		if ( 'toGallery' === change.kind ) {
			change.$item.remove();
			saveGalleryOrder( $list );
			setProductImage( change.id );
			$( SELECTORS.featuredBox ).children( '.mmiwc-note' ).remove();
			speak( i18n.undone );
			return;
		}

		withPicture( change.newId, function ( picture ) {
			const $back = galleryItem( picture );
			const $moved = change.oldId
				? $list.children( 'li.image' ).filter( function () {
					return toId( $( this ).attr( 'data-attachment_id' ) ) === change.oldId;
				} ).first()
				: $();
			if ( $moved.length ) {
				$moved.replaceWith( $back );
			} else {
				const $items = $list.children( 'li.image' );
				if ( change.index >= 0 && change.index < $items.length ) {
					$back.insertBefore( $items.eq( change.index ) );
				} else {
					$list.append( $back );
				}
			}
			saveGalleryOrder( $list );
			setProductImage( change.oldId );
			$( SELECTORS.featuredBox ).children( '.mmiwc-note' ).remove();
			speak( i18n.undone );
		} );
	}

	/** Show a note with an Undo button under Product image, replacing any earlier note, and read it out. */
	function showNote( message ) {
		const $box = $( SELECTORS.featuredBox );
		$box.children( '.mmiwc-note' ).remove();
		$( '<div />', { class: 'mmiwc-note notice notice-info inline' } )
			.append( $( '<p />' ).text( `${ message } ` ).append(
				$( '<button />', { type: 'button', class: 'button-link mmiwc-undo', text: i18n.undo } )
			) )
			.appendTo( $box );
		speak( message );
	}

	/* ── Product image into the gallery ─────────────────────────────── */

	/**
	 * Makes the product image draggable into the gallery. Called again whenever WordPress
	 * redraws the Product image box, which replaces the image.
	 */
	function enableProductImageDrag() {
		const $link = $( SELECTORS.featuredLink );
		if ( ! toId( $( SELECTORS.featuredInput ).val() ) || ! $link.find( 'img' ).length || $link.draggable( 'instance' ) ) {
			return;
		}
		$link.draggable( {
			appendTo: document.body,
			connectToSortable: SELECTORS.galleryList,
			distance: DRAG.distance,
			revert: 'invalid',
			revertDuration: DRAG.revertMs,
			zIndex: DRAG.zIndex,
			// The tile sits under the pointer. Left at the grab point on the large product image it trailed
			// far behind, and the gallery only takes an item once half of it is over the gallery.
			cursorAt: { left: DRAG.tileHalf, top: DRAG.tileHalf },
			/** The copy that lands in the gallery: a gallery item, like WooCommerce's own. */
			helper: function () {
				const id = toId( $( SELECTORS.featuredInput ).val() );
				const known = pictures[ id ];
				return galleryItem( { id: id, thumb: known && known.thumb ? known.thumb : $link.find( 'img' ).attr( 'src' ) } )
					.addClass( [ CLASSES.dragHelper, CLASSES.fromProductImage ] );
			},
		} );
	}

	/**
	 * Let the gallery take the product image: highlight the gallery while it is dragged, and when
	 * it lands, keep it there, empty Product image and offer Undo.
	 *
	 * @param {jQuery} $list The gallery list.
	 */
	function enableGalleryDrop( $list ) {
		const $box = $( SELECTORS.galleryBox );
		const fromProductImage = ( ui ) => $( ui.item ).is( SELECTORS.featuredLink );

		// A highlight only: anything that took up room would move the gallery out from under the pointer.
		$list.on( 'sortactivate.mmiwc', function ( event, ui ) {
			if ( fromProductImage( ui ) ) {
				$box.addClass( CLASSES.dropActive );
			}
		} );
		$list.on( 'sortdeactivate.mmiwc', function () {
			$box.removeClass( CLASSES.dropActive );
		} );

		// The product image's copy is now an item in the gallery: empty Product image.
		$list.on( 'sortreceive.mmiwc', function ( event, ui ) {
			if ( ! fromProductImage( ui ) ) {
				return;
			}
			const $item = $list.children( `li.${ CLASSES.fromProductImage }` ).first();
			const id = toId( $item.attr( 'data-attachment_id' ) );
			$item.removeClass( [ CLASSES.dragHelper, CLASSES.fromProductImage ] ).removeAttr( 'style' );
			saveGalleryOrder( $list );
			setProductImage( -1 );
			lastChange = { kind: 'toGallery', id: id, $item: $item };
			showNote( i18n.movedToGallery );
		} );
	}

	/**
	 * Make the Product image box a drop target for gallery pictures (not videos). Dropping one
	 * makes it the product image once the gallery's sortable has finished.
	 *
	 * @param {jQuery} $list The gallery list.
	 */
	function enableDrop( $list ) {
		const $box = $( SELECTORS.featuredBox );
		let dropped = null;

		$( '<div />', { class: 'mmiwc-drop-hint', 'aria-hidden': 'true', text: i18n.dropHint } )
			.insertAfter( $box.children( '.postbox-header' ) );

		$box.droppable( {
			tolerance: 'pointer',
			/** Only pictures dragged out of this product's gallery; videos can't be the product image. */
			accept: function ( $dragged ) {
				return $dragged.is( 'li.image' )
					&& 'video' !== $dragged.attr( 'data-media_type' )
					&& $dragged.closest( SELECTORS.gallery ).length > 0;
			},
			/** Highlight the box while a picture it accepts is being dragged. */
			activate: function () {
				$box.addClass( CLASSES.dropActive );
			},
			/** Drop both highlights when the drag ends. */
			deactivate: function () {
				$box.removeClass( [ CLASSES.dropActive, CLASSES.dropHover ] );
			},
			/** Stronger highlight while the picture is over the box. */
			over: function () {
				$box.addClass( CLASSES.dropHover );
			},
			/** Back to the plain highlight when the picture leaves the box. */
			out: function () {
				$box.removeClass( CLASSES.dropHover );
			},
			/** Remember the dropped item; the swap waits for the sortable's stop (below). */
			drop: function ( event, ui ) {
				dropped = ui.draggable;
			},
		} );

		// The gallery box clips its contents (overflow: hidden), so WooCommerce's dragged copy vanished
		// on its way to Product image. Draw it on the page instead, as a picture tile.
		$list.sortable( 'option', {
			appendTo: document.body,
			/** The dragged copy: a tile with the item's picture, drawn on the page so the box can't clip it. */
			helper: function ( event, $item ) {
				const $helper = $( '<div />', { class: CLASSES.dragHelper } );
				$item.children( 'img, video' ).first().clone().appendTo( $helper );
				return $helper;
			},
		} );

		// The sortable is still finishing when the drop fires; swap once it has put the item back.
		$list.on( 'sortstop.mmiwc', function () {
			if ( dropped ) {
				const $item = dropped;
				dropped = null;
				makeProductImage( $item );
			}
		} );
	}

	/* ── Gallery view switch ────────────────────────────────────────── */

	/** The remembered gallery view, 'list' or 'thumbnails' (the default, also when storage is blocked). */
	function readView() {
		try {
			return window.localStorage.getItem( VIEW_KEY ) === 'list' ? 'list' : 'thumbnails';
		} catch ( e ) {
			return 'thumbnails';
		}
	}

	/**
	 * Show the gallery as thumbnails or a list, mark the pressed button, and remember the choice
	 * in this browser.
	 *
	 * @param {string} view 'list' or 'thumbnails'.
	 */
	function applyView( view ) {
		$( SELECTORS.gallery ).toggleClass( CLASSES.listView, 'list' === view );
		$( '.mmiwc-view button' ).each( function () {
			$( this ).attr( 'aria-pressed', $( this ).data( 'view' ) === view ? 'true' : 'false' );
		} );
		try {
			window.localStorage.setItem( VIEW_KEY, view );
		} catch ( e ) {
			// Storage blocked: the choice just isn't remembered.
		}
	}

	/** Add the Thumbnails / List buttons above the gallery and apply the remembered view. */
	function addViewSwitch() {
		const $switch = $( '<div />', { class: 'mmiwc-view', role: 'group', 'aria-label': i18n.view } );
		[ [ 'thumbnails', i18n.thumbnails ], [ 'list', i18n.list ] ].forEach( function ( option ) {
			$( '<button />', { type: 'button', class: 'button button-small', 'data-view': option[ 0 ], text: option[ 1 ] } ).appendTo( $switch );
		} );
		$switch.insertBefore( SELECTORS.gallery );
		applyView( readView() );
	}

	/* ── Start ──────────────────────────────────────────────────────── */

	$( function () {
		const $list = $( SELECTORS.galleryList );
		const $inside = $( SELECTORS.featuredInside );
		if ( ! $list.length || ! $inside.length || ! window.wp || ! wp.media || ! wp.media.featuredImage ) {
			return;
		}

		$list.children( 'li.image' ).each( function () {
			decorate( this );
		} );
		// New items: from the media window, a swap or an undo. The sortable's helper clone
		// arrives already decorated, so it is skipped.
		new MutationObserver( function ( mutations ) {
			mutations.forEach( function ( mutation ) {
				mutation.addedNodes.forEach( decorate );
			} );
		} ).observe( $list[ 0 ], { childList: true } );

		$list.on( 'click', 'a.mmiwc-make-product-image', function ( event ) {
			event.preventDefault();
			makeProductImage( $( this ).closest( 'li.image' ) );
		} );
		$( document ).on( 'click', `.${ CLASSES.info } .mmiwc-file`, function () {
			copyFileName( this );
		} );
		$( SELECTORS.featuredBox ).on( 'click', '.mmiwc-undo', undo );

		if ( config.tools.makeProductImage ) {
			enableDrop( $list );
			enableGalleryDrop( $list );
			enableProductImageDrag();
		}
		if ( config.tools.details ) {
			addViewSwitch();
			$( SELECTORS.galleryBox ).on( 'click', '.mmiwc-view button', function () {
				applyView( $( this ).data( 'view' ) );
			} );
			showFeaturedDetails();
		}
		// WordPress replaces the Product image box's contents whenever the product image changes.
		new MutationObserver( function () {
			if ( config.tools.makeProductImage ) {
				enableProductImageDrag();
			}
			if ( config.tools.details ) {
				showFeaturedDetails();
			}
		} ).observe( $inside[ 0 ], { childList: true } );
	} );
}( jQuery ) );
