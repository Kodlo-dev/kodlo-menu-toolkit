/* global ajaxurl, jQuery, kodloMenuToolkit, wp, wpNavMenu */
( function ( $, wpObject, config ) {
	'use strict';

	const { __, sprintf, _n } = wpObject.i18n;
	const $document = $( document );
	const toolkitScreenOption = 'kodlo-menu-toolkit-actions';
	const state = {
		$menu: null,
		$marker: null,
		coreAddRequests: 0,
		coreAddButtonStates: [],
		dialog: null,
	};

	$( initialize );

	function initialize() {
		state.$menu = $( '#menu-to-edit' );
		if ( hasStaleMenuContext() ) {
			return;
		}

		installPublishingActions();
		bindMenuTools();
		if ( ! state.$menu.length ) {
			return;
		}

		moveToolkitActionsIntoNativeRows( realItems() );
		bindToolkitScreenOption();
		bindCoreAddRequestLock();
		bindItemActions();
		installBulkActions();

		if ( currentMenuId() > 0 ) {
			bindMarkerEvents();
			bindAddedItemPlacement();
			if ( toolkitActionsEnabled() ) {
				installMarker();
			}
		}
	}

	function currentMenuId() {
		const fieldValue = parseInt( $( '#menu' ).val(), 10 );
		return Number.isFinite( fieldValue ) && fieldValue > 0
			? fieldValue
			: parseInt( config.menuId, 10 ) || 0;
	}

	function hasCurrentMenu() {
		return currentMenuId() > 0 && ( config.hasMenu === true || config.hasMenu === '1' );
	}

	function hasStaleMenuContext() {
		return currentMenuId() > 0 && ! hasCurrentMenu();
	}

	function installPublishingActions() {
		const $publishingRow = $( '#nav-menu-footer .major-publishing-actions' ).first();
		if ( ! $publishingRow.length || $publishingRow.children( '.kodlo-menu-toolkit-header-actions' ).length ) {
			return;
		}

		const hasMenu = hasCurrentMenu();
		const $actions = $( '<div>', {
			class: 'kodlo-menu-toolkit-header-actions',
			role: 'group',
			'aria-label': __( 'Menu actions', 'kodlo-menu-toolkit' ),
		} );

		if ( hasMenu && config.exportUrl ) {
			$actions.append( $( '<a>', {
				class: 'button button-secondary',
				href: String( config.exportUrl ),
				title: __( 'Export', 'kodlo-menu-toolkit' ),
			} ).append(
				$( '<span>', { class: 'dashicons dashicons-download kodlo-menu-toolkit-mobile-icon', 'aria-hidden': 'true' } ),
				$( '<span>', { class: 'kodlo-menu-toolkit-action-label', text: __( 'Export', 'kodlo-menu-toolkit' ) } )
			) );
		}

		$actions.append( $( '<button>', {
			type: 'button',
			class: 'button button-secondary kodlo-menu-toolkit-open-import',
			title: __( 'Import', 'kodlo-menu-toolkit' ),
		} ).append(
			$( '<span>', { class: 'dashicons dashicons-upload kodlo-menu-toolkit-mobile-icon', 'aria-hidden': 'true' } ),
			$( '<span>', { class: 'kodlo-menu-toolkit-action-label', text: __( 'Import', 'kodlo-menu-toolkit' ) } )
		) );

		if ( hasMenu ) {
			$actions.append( $( '<button>', {
				type: 'button',
				class: 'button button-secondary kodlo-menu-toolkit-duplicate-menu',
				title: __( 'Duplicate', 'kodlo-menu-toolkit' ),
			} ).append(
				$( '<span>', { class: 'dashicons dashicons-admin-page kodlo-menu-toolkit-mobile-icon', 'aria-hidden': 'true' } ),
				$( '<span>', { class: 'kodlo-menu-toolkit-action-label', text: __( 'Duplicate', 'kodlo-menu-toolkit' ) } )
			) );
		}

		$publishingRow.append( $actions );
	}

	function realItems() {
		return state.$menu.children( '.menu-item' );
	}

	function toolkitActionsEnabled() {
		const $toggle = $( '.hide-column-tog[value="' + toolkitScreenOption + '"]' ).first();
		return ! $toggle.length || $toggle.prop( 'checked' );
	}

	function bindToolkitScreenOption() {
		$document.on( 'change.kodloMenuToolkit', '.hide-column-tog[value="' + toolkitScreenOption + '"]', function () {
			window.setTimeout( syncToolkitScreenOption, 0 );
		} );
		syncToolkitScreenOption();
	}

	function syncToolkitScreenOption() {
		const enabled = toolkitActionsEnabled();
		const $actions = realItems().find( '.field-' + toolkitScreenOption );

		if ( enabled ) {
			moveToolkitActionsIntoNativeRows( realItems() );
			$actions.removeClass( 'hidden-field' );
			if ( currentMenuId() > 0 ) {
				installMarker();
			}
			return;
		}

		$actions.addClass( 'hidden-field' );
		removeMarker();
	}

	function moveToolkitActionsIntoNativeRows( $items ) {
		$items.each( function () {
			const $item = $( this );
			const $toolkitActions = $item.find( '.kodlo-menu-toolkit-item-actions' ).first();
			const $nativeActions = $item.find( '.menu-item-actions.description-wide.submitbox' ).first();

			if ( ! $toolkitActions.length || ! $nativeActions.length ) {
				return;
			}

			$nativeActions.addClass( 'kodlo-menu-toolkit-native-action-row' );
			$toolkitActions.detach().appendTo( $nativeActions ).prop( 'hidden', false );
			updateDuplicateActionDescription( $toolkitActions.find( '.kodlo-menu-toolkit-duplicate-item' ).first() );
		} );
	}

	function installMarker() {
		if ( ! toolkitActionsEnabled() ) {
			return;
		}

		const $existingMarkers = state.$menu.children( '.kodlo-menu-toolkit-marker' );
		if ( $existingMarkers.length ) {
			state.$marker = $existingMarkers.first();
			$existingMarkers.slice( 1 ).remove();
			normalizeMarker( false );
			refreshSortable();
			return;
		}

		const $marker = $( '<li>', {
			id: 'kodlo-menu-toolkit-marker',
			class: 'kodlo-menu-toolkit-marker menu-item-depth-0',
		} );
		const $bar = $( '<div>', { class: 'menu-item-bar' } );
		const $handle = $( '<div>', { class: 'menu-item-handle' } );
		const $title = $( '<span>', { class: 'item-title' } );
		$title.append( $( '<span>', {
			class: 'dashicons dashicons-move',
			'aria-hidden': 'true',
		} ) );
		$title.append( $( '<span>', {
			class: 'menu-item-title',
			text: __( 'Insert here', 'kodlo-menu-toolkit' ),
		} ) );

		const markerHelpTooltipId = 'kodlo-menu-toolkit-marker-help-tooltip';
		const $markerHelp = $( '<span>', { class: 'kodlo-menu-toolkit-marker-help' } );
		$markerHelp.append(
			$( '<button>', {
				type: 'button',
				class: 'button-link kodlo-menu-toolkit-marker-help-button',
				'aria-label': __( 'How Insert here works', 'kodlo-menu-toolkit' ),
				'aria-controls': markerHelpTooltipId,
				'aria-expanded': 'false',
			} ).append( $( '<span>', {
				class: 'dashicons dashicons-editor-help',
				'aria-hidden': 'true',
			} ) ),
			$( '<span>', {
				id: markerHelpTooltipId,
				class: 'kodlo-menu-toolkit-marker-tooltip',
				role: 'tooltip',
				text: __( "New menu items are added immediately before this marker. Use an existing item's Insert here action, drag the marker, or use the arrow buttons to choose the position. If the marker is a sub item, new items are added at that submenu level.", 'kodlo-menu-toolkit' ),
				hidden: true,
			} )
		);
		$title.append( $markerHelp );
		$title.append( $( '<span>', {
			class: 'is-submenu',
			text: __( 'sub item', 'kodlo-menu-toolkit' ),
		} ).hide() );

		const $controls = $( '<span>', {
			class: 'item-controls kodlo-menu-toolkit-marker-controls',
			role: 'group',
			'aria-label': __( 'Move insertion point', 'kodlo-menu-toolkit' ),
		} );
		[
			[ 'up', 'arrow-up-alt2', __( 'Move insertion point up', 'kodlo-menu-toolkit' ) ],
			[ 'down', 'arrow-down-alt2', __( 'Move insertion point down', 'kodlo-menu-toolkit' ) ],
			[ 'left', 'arrow-left-alt2', __( 'Move insertion point out one level', 'kodlo-menu-toolkit' ) ],
			[ 'right', 'arrow-right-alt2', __( 'Move insertion point in one level', 'kodlo-menu-toolkit' ) ],
		].forEach( ( control ) => {
			const $button = $( '<button>', {
				type: 'button',
				class: 'button-link kodlo-menu-toolkit-marker-move',
				'data-direction': control[ 0 ],
				'aria-label': control[ 2 ],
				title: control[ 2 ],
			} );
			$button.append( $( '<span>', {
				class: 'dashicons dashicons-' + control[ 1 ],
				'aria-hidden': 'true',
			} ) );
			$controls.append( $button );
		} );

		$handle.append( $title, $controls );
		$bar.append( $handle );
		$marker.append(
			$bar,
			$( '<input>', {
				type: 'hidden',
				disabled: true,
				class: 'menu-item-data-parent-id kodlo-menu-toolkit-marker-parent-id',
				value: 0,
			} ),
			$( '<div>', { class: 'menu-item-transport' } ),
			$( '<span>', {
				class: 'screen-reader-text kodlo-menu-toolkit-marker-position',
				role: 'status',
				'aria-live': 'polite',
			} )
		);

		state.$menu.append( $marker );
		state.$marker = $marker;
		normalizeMarker( false );
		refreshSortable();
	}

	function removeMarker() {
		if ( state.$marker && state.$marker.length ) {
			state.$marker.remove();
		}
		state.$marker = null;
		refreshSortable();
	}

	function bindMarkerEvents() {
		state.$menu.on( 'sortstart.kodloMenuToolkit', function ( event, ui ) {
			if ( ui.item.is( state.$marker ) ) {
				state.$marker.addClass( 'is-dragging' );
			}
		} );

		state.$menu.on( 'sortstop.kodloMenuToolkit', function ( event, ui ) {
			if ( ! state.$marker || ! state.$marker.length ) {
				updateAllRealParentIds();
				return;
			}
			state.$marker.removeClass( 'is-dragging' );
			normalizeMarker( ui.item.is( state.$marker ) );
			updateAllRealParentIds();
		} );

		state.$menu.on( 'click.kodloMenuToolkit', '.kodlo-menu-toolkit-marker-move', function () {
			moveMarkerWithKeyboard( $( this ).data( 'direction' ) );
		} );

		state.$menu
			.on( 'mouseenter.kodloMenuToolkit focusin.kodloMenuToolkit', '.kodlo-menu-toolkit-marker-help', function () {
				setMarkerHelpVisibility( $( this ), true );
			} )
			.on( 'mouseleave.kodloMenuToolkit focusout.kodloMenuToolkit', '.kodlo-menu-toolkit-marker-help', function ( event ) {
				if ( event.relatedTarget && this.contains( event.relatedTarget ) ) {
					return;
				}

				setMarkerHelpVisibility( $( this ), false );
			} )
			.on( 'click.kodloMenuToolkit', '.kodlo-menu-toolkit-marker-help-button', function ( event ) {
				setMarkerHelpVisibility( $( this ).closest( '.kodlo-menu-toolkit-marker-help' ), true );
				event.stopPropagation();
			} )
			.on( 'keydown.kodloMenuToolkit', '.kodlo-menu-toolkit-marker-help-button', function ( event ) {
				if ( 'Escape' !== event.key ) {
					return;
				}

				setMarkerHelpVisibility( $( this ).closest( '.kodlo-menu-toolkit-marker-help' ), false );
				event.preventDefault();
				event.stopPropagation();
			} );
	}

	function setMarkerHelpVisibility( $help, isVisible ) {
		$help.find( '.kodlo-menu-toolkit-marker-tooltip' ).prop( 'hidden', ! isVisible );
		$help.find( '.kodlo-menu-toolkit-marker-help-button' ).attr( 'aria-expanded', isVisible ? 'true' : 'false' );
		state.$marker.toggleClass( 'is-help-visible', isVisible );
	}

	function getDepth( $item ) {
		const className = $item.attr( 'class' ) || '';
		const match = className.match( /(?:^|\s)menu-item-depth-(\d+)(?:\s|$)/ );
		return match ? parseInt( match[ 1 ], 10 ) : 0;
	}

	function setDepth( $item, depth ) {
		const className = ( $item.attr( 'class' ) || '' )
			.replace( /(?:^|\s)menu-item-depth-\d+(?=\s|$)/g, ' ' )
			.replace( /\s+/g, ' ' )
			.trim();
		$item.attr( 'class', ( className + ' menu-item-depth-' + depth ).trim() );
		$item.find( '.is-submenu' ).first().toggle( depth > 0 );
	}

	function maximumDepth() {
		if ( window.wpNavMenu && wpNavMenu.options ) {
			return parseInt( wpNavMenu.options.globalMaxDepth, 10 ) || 11;
		}
		return 11;
	}

	function normalizeMarker( announce ) {
		if ( ! state.$marker || ! state.$marker.length ) {
			return;
		}

		let depth = Math.max( 0, Math.min( getDepth( state.$marker ), maximumDepth() ) );
		let $previous = state.$marker.prevAll( '.menu-item' ).first();
		const previousDepth = $previous.length ? getDepth( $previous ) : -1;
		depth = Math.min( depth, previousDepth + 1 );

		while ( depth > 0 && ! state.$marker.prevAll( '.menu-item-depth-' + ( depth - 1 ) ).filter( '.menu-item' ).length ) {
			depth -= 1;
		}

		let $cursor = state.$marker.next();
		let $lastDescendant = $();
		while ( $cursor.length && $cursor.hasClass( 'menu-item' ) && getDepth( $cursor ) > depth ) {
			$lastDescendant = $cursor;
			$cursor = $cursor.next();
		}
		if ( $lastDescendant.length ) {
			state.$marker.detach().insertAfter( $lastDescendant );
		}

		$previous = state.$marker.prevAll( '.menu-item' ).first();
		const parentId = depth === 0
			? 0
			: itemId( state.$marker.prevAll( '.menu-item-depth-' + ( depth - 1 ) ).filter( '.menu-item' ).first() );

		setDepth( state.$marker, depth );
		state.$marker.find( '.kodlo-menu-toolkit-marker-parent-id' ).val( parentId );
		state.$marker.attr( 'data-parent-id', parentId ).attr( 'data-depth', depth );

		const positionText = depth === 0
			? __( 'Insertion point at the top level.', 'kodlo-menu-toolkit' )
			: sprintf( __( 'Insertion point at level %d.', 'kodlo-menu-toolkit' ), depth + 1 );
		state.$marker.find( '.kodlo-menu-toolkit-marker-position' ).text( positionText );

		if ( announce ) {
			highlight( state.$marker );
			speak( positionText );
		}
	}

	function moveMarkerWithKeyboard( direction ) {
		const depth = getDepth( state.$marker );
		let moved = false;

		if ( direction === 'up' ) {
			const $target = previousSiblingAtDepth( depth );
			if ( $target.length ) {
				state.$marker.detach().insertBefore( $target );
				moved = true;
			}
		} else if ( direction === 'down' ) {
			const $target = nextSiblingAtDepth( depth );
			if ( $target.length ) {
				const $subtree = subtreeFor( $target );
				state.$marker.detach().insertAfter( $subtree.last() );
				moved = true;
			}
		} else if ( direction === 'left' && depth > 0 ) {
			setDepth( state.$marker, depth - 1 );
			moved = true;
		} else if ( direction === 'right' && depth < maximumDepth() ) {
			const $previousSibling = previousSiblingAtDepth( depth );
			if ( $previousSibling.length ) {
				setDepth( state.$marker, depth + 1 );
				moved = true;
			}
		}

		if ( moved ) {
			normalizeMarker( true );
			refreshSortable();
			focusWithoutScroll( state.$marker.find( '.kodlo-menu-toolkit-marker-move[data-direction="' + direction + '"]' )[ 0 ] );
		}
	}

	function previousSiblingAtDepth( depth ) {
		let $result = $();
		state.$marker.prevAll( '.menu-item' ).each( function () {
			const $candidate = $( this );
			const candidateDepth = getDepth( $candidate );
			if ( candidateDepth < depth ) {
				return false;
			}
			if ( candidateDepth === depth ) {
				$result = $candidate;
				return false;
			}
			return true;
		} );
		return $result;
	}

	function nextSiblingAtDepth( depth ) {
		let $result = $();
		state.$marker.nextAll( '.menu-item' ).each( function () {
			const $candidate = $( this );
			const candidateDepth = getDepth( $candidate );
			if ( candidateDepth < depth ) {
				return false;
			}
			if ( candidateDepth === depth ) {
				$result = $candidate;
				return false;
			}
			return true;
		} );
		return $result;
	}

	function itemId( $item ) {
		if ( ! $item || ! $item.length ) {
			return 0;
		}
		const inputValue = parseInt( $item.find( '.menu-item-data-db-id' ).first().val(), 10 );
		if ( Number.isFinite( inputValue ) && inputValue > 0 ) {
			return inputValue;
		}
		const idMatch = ( $item.attr( 'id' ) || '' ).match( /menu-item-(\d+)/ );
		return idMatch ? parseInt( idMatch[ 1 ], 10 ) : 0;
	}

	function subtreeFor( $root ) {
		const rootDepth = getDepth( $root );
		let $subtree = $root;
		$root.nextAll( '.menu-item' ).each( function () {
			const $candidate = $( this );
			if ( getDepth( $candidate ) <= rootDepth ) {
				return false;
			}
			$subtree = $subtree.add( $candidate );
			return true;
		} );
		return $subtree;
	}

	function bindItemActions() {
		state.$menu.on( 'mouseenter.kodloMenuToolkit focusin.kodloMenuToolkit', '.kodlo-menu-toolkit-duplicate-item', function () {
			updateDuplicateActionDescription( $( this ) );
		} );

		state.$menu.on( 'click.kodloMenuToolkit', '.kodlo-menu-toolkit-insert-here', function () {
			const $button = $( this );
			const $item = $( '#menu-item-' + parseInt( $button.data( 'item-id' ), 10 ) );
			if ( ! $item.length || ! state.$marker ) {
				return;
			}

			const scrollTop = window.scrollY;
			const $subtree = subtreeFor( $item );
			state.$marker.detach().insertAfter( $subtree.last() );
			setDepth( state.$marker, getDepth( $item ) );
			normalizeMarker( false );
			refreshSortable();
			highlight( state.$marker );
			window.requestAnimationFrame( function () {
				window.scrollTo( window.scrollX, scrollTop );
				focusWithoutScroll( $button[ 0 ] );
			} );

			const itemTitle = $.trim( $item.find( '.menu-item-title' ).first().text() );
			speak( sprintf( __( 'Insertion point moved after “%s”.', 'kodlo-menu-toolkit' ), itemTitle ) );
		} );

		state.$menu.on( 'click.kodloMenuToolkit', '.kodlo-menu-toolkit-duplicate-item', function () {
			duplicateSubtree( $( this ) );
		} );
	}

	function updateDuplicateActionDescription( $button ) {
		if ( ! $button || ! $button.length ) {
			return;
		}
		const $item = $button.closest( '.menu-item' );
		const description = subtreeFor( $item ).length > 1
			? __( 'Duplicate this item and all of its child items.', 'kodlo-menu-toolkit' )
			: __( 'Duplicate this item.', 'kodlo-menu-toolkit' );
		$button.attr( {
			'aria-label': description,
			title: description,
		} );
	}

	function duplicateSubtree( $button ) {
		if ( $button.prop( 'disabled' ) || ! state.$marker ) {
			return;
		}

		const sourceId = parseInt( $button.data( 'item-id' ), 10 );
		const $root = $( '#menu-item-' + sourceId );
		if ( ! $root.length ) {
			return;
		}

		const $sourceItems = subtreeFor( $root );
		clearItemError( $root );
		const thirdPartyFields = captureThirdPartyFields( $sourceItems );
		const items = [];
		$sourceItems.each( function () {
			items.push( collectEditorItem( $( this ) ) );
		} );

		$button.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		$.ajax( {
			url: config.ajaxUrl || window.ajaxurl,
			method: 'POST',
			dataType: 'json',
			data: {
				action: 'kodlo_menu_toolkit_duplicate_items',
				nonce: config.nonce,
				menu_id: currentMenuId(),
				items: JSON.stringify( items ),
			},
		} ).done( function ( response ) {
			if ( ! response || response.success !== true || ! response.data.markup ) {
				showItemStatus( $root, responseMessage( response, __( 'The duplicate could not be created.', 'kodlo-menu-toolkit' ) ) );
				return;
			}

			const scrollTop = window.scrollY;
			const parsedNodes = $.parseHTML( response.data.markup, document, true ) || [];
			const $parsedNodes = $( parsedNodes );
			const $newItems = $parsedNodes.filter( '.menu-item' ).add( $parsedNodes.find( '.menu-item' ) );
			if ( ! $newItems.length ) {
				showItemStatus( $root, __( 'The duplicate response did not contain menu items.', 'kodlo-menu-toolkit' ) );
				return;
			}

			placeItemsBeforeMarker( $newItems );
			restoreThirdPartyFields( $newItems, thirdPartyFields );
			const $newRoot = $newItems.first();
			highlight( $newRoot );
			window.requestAnimationFrame( function () {
				window.scrollTo( window.scrollX, scrollTop );
				focusWithoutScroll( $newRoot.find( '.item-edit' ).first()[ 0 ] );
			} );

			const count = parseInt( response.data.count, 10 ) || $newItems.length;
			speak( sprintf(
				_n( '%d item duplicated at the insertion point.', '%d items duplicated at the insertion point.', count, 'kodlo-menu-toolkit' ),
				count
			) );
		} ).fail( function ( xhr ) {
			showItemStatus( $root, ajaxErrorMessage( xhr, __( 'The duplicate could not be created.', 'kodlo-menu-toolkit' ) ) );
		} ).always( function () {
			$button.prop( 'disabled', false ).removeAttr( 'aria-busy' );
		} );
	}

	function collectEditorItem( $item ) {
		const value = function ( selector ) {
			const $field = $item.find( selector ).first();
			return $field.length ? String( $field.val() || '' ) : '';
		};
		const sourceId = itemId( $item );
		const $toolkitData = $item.find( '.kodlo-menu-toolkit-item-actions' ).first();
		const itemType = String( $toolkitData.data( 'item-type' ) || value( '.menu-item-data-type' ) );
		const itemObject = String( $toolkitData.data( 'item-object' ) || value( '.menu-item-data-object' ) );
		const itemObjectId = parseInt( $toolkitData.data( 'item-object-id' ), 10 )
			|| parseInt( value( '.menu-item-data-object-id' ), 10 )
			|| 0;

		return {
			source_id: sourceId,
			source_parent_id: parseInt( value( '.menu-item-data-parent-id' ), 10 ) || 0,
			type: itemType,
			object: itemObject,
			object_id: itemObjectId,
			title: value( '.edit-menu-item-title' ),
			url: value( '.edit-menu-item-url, .menu-item-data-url' ),
			description: value( '.edit-menu-item-description' ),
			attr_title: value( '.edit-menu-item-attr-title' ),
			target: $item.find( '.edit-menu-item-target' ).first().prop( 'checked' ) ? '_blank' : '',
			classes: value( '.edit-menu-item-classes' ),
			xfn: value( '.edit-menu-item-xfn' ),
		};
	}

	function captureThirdPartyFields( $items ) {
		return $items.map( function () {
			const $item = $( this );
			const currentItemId = itemId( $item );
			const fields = [];

			$item.find( 'input[name], select[name], textarea[name]' ).each( function () {
				const $field = $( this );
				if ( ! isThirdPartyField( $field ) ) {
					return;
				}

				const type = String( $field.attr( 'type' ) || '' ).toLowerCase();
				const value = $field.val();
				fields.push( {
					signature: fieldSignature( $field, currentItemId ),
					value: Array.isArray( value ) ? value.slice() : value,
					checked: type === 'checkbox' || type === 'radio' ? $field.prop( 'checked' ) : null,
				} );
			} );

			return [ fields ];
		} ).get();
	}

	function restoreThirdPartyFields( $items, capturedItems ) {
		$items.each( function ( itemIndex ) {
			const capturedFields = capturedItems[ itemIndex ] || [];
			if ( ! capturedFields.length ) {
				return;
			}

			const $item = $( this );
			const currentItemId = itemId( $item );
			const targets = {};
			$item.find( 'input[name], select[name], textarea[name]' ).each( function () {
				const $field = $( this );
				if ( ! isThirdPartyField( $field ) ) {
					return;
				}

				const signature = fieldSignature( $field, currentItemId );
				targets[ signature ] = targets[ signature ] || [];
				targets[ signature ].push( $field );
			} );

			capturedFields.forEach( function ( fieldState ) {
				const matches = targets[ fieldState.signature ] || [];
				const $target = matches.shift();
				if ( ! $target || ! $target.length ) {
					return;
				}

				if ( fieldState.checked !== null ) {
					$target.prop( 'checked', fieldState.checked );
				} else {
					$target.val( fieldState.value );
				}
			} );
		} );
	}

	function isThirdPartyField( $field ) {
		const type = String( $field.attr( 'type' ) || '' ).toLowerCase();
		if ( [ 'button', 'submit', 'reset', 'file', 'image' ].indexOf( type ) !== -1 ) {
			return false;
		}

		if ( $field.closest( '.kodlo-menu-toolkit-item-actions, .field-move' ).length ) {
			return false;
		}

		const fieldName = String( $field.attr( 'name' ) || '' );
		const baseName = fieldName.split( '[' )[ 0 ];
		const coreNames = [
			'menu-item-db-id',
			'menu-item-object-id',
			'menu-item-object',
			'menu-item-parent-id',
			'menu-item-position',
			'menu-item-type',
			'menu-item-title',
			'menu-item-url',
			'menu-item-description',
			'menu-item-attr-title',
			'menu-item-target',
			'menu-item-classes',
			'menu-item-xfn',
		];

		return fieldName !== '' && coreNames.indexOf( baseName ) === -1 && baseName.indexOf( 'kodlo_menu_toolkit' ) !== 0;
	}

	function fieldSignature( $field, currentItemId ) {
		let fieldName = String( $field.attr( 'name' ) || '' );
		if ( currentItemId > 0 ) {
			const escapedItemId = String( currentItemId ).replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
			fieldName = fieldName
				.replace( new RegExp( '\\[' + escapedItemId + '\\]', 'g' ), '[{item}]' )
				.replace( new RegExp( '([_-])' + escapedItemId + '(?=[_\\-\\[]|$)', 'g' ), '$1{item}' );
		}

		return [
			String( $field.prop( 'tagName' ) || '' ).toLowerCase(),
			String( $field.attr( 'type' ) || '' ).toLowerCase(),
			fieldName,
		].join( ':' );
	}

	function placeItemsBeforeMarker( $items ) {
		if ( ! $items.length || ! state.$marker ) {
			return;
		}

		const originalDepths = [];
		$items.each( function () {
			originalDepths.push( getDepth( $( this ) ) );
		} );
		const minimumDepth = Math.min.apply( Math, originalDepths );
		const depthShift = getDepth( state.$marker ) - minimumDepth;

		$items.detach().insertBefore( state.$marker );
		moveToolkitActionsIntoNativeRows( $items );
		$items.each( function ( index ) {
			setDepth( $( this ), Math.max( 0, originalDepths[ index ] + depthShift ) );
		} );

		if ( typeof $items.hideAdvancedMenuItemFields === 'function' ) {
			$items.hideAdvancedMenuItemFields();
		}

		normalizeMarker( false );
		updateAllRealParentIds();
		registerNativeChange();
		refreshEditorAccessibility( $items );
		refreshSortable();
		updateBulkButtons();
	}

	function bindAddedItemPlacement() {
		$document.on( 'menu-item-added.kodloMenuToolkit', function ( event, menuMarkup ) {
			const $markup = $( menuMarkup );
			const $addedItems = $markup.filter( '.menu-item' ).add( $markup.find( '.menu-item' ) );
			if ( ! $addedItems.length || ! state.$marker ) {
				return;
			}

			placeItemsBeforeMarker( $addedItems );
			highlight( $addedItems.first() );
			const count = $addedItems.length;
			speak( sprintf(
				_n( '%d item placed at the insertion point.', '%d items placed at the insertion point.', count, 'kodlo-menu-toolkit' ),
				count
			) );
		} );
	}

	function bindCoreAddRequestLock() {
		$document.ajaxSend( function ( event, xhr, settings ) {
			if ( isCoreAddRequest( settings ) ) {
				state.coreAddRequests += 1;
				setCoreAddButtonsDisabled( true );
			}
		} );

		$document.ajaxComplete( function ( event, xhr, settings ) {
			if ( isCoreAddRequest( settings ) ) {
				state.coreAddRequests = Math.max( 0, state.coreAddRequests - 1 );
				if ( state.coreAddRequests === 0 ) {
					setCoreAddButtonsDisabled( false );
				}
			}
		} );
	}

	function isCoreAddRequest( settings ) {
		if ( ! settings || ! settings.data ) {
			return false;
		}
		if ( typeof settings.data === 'string' ) {
			return /(?:^|&)action=add-menu-item(?:&|$)/.test( settings.data );
		}
		return settings.data.action === 'add-menu-item';
	}

	function setCoreAddButtonsDisabled( disabled ) {
		if ( disabled ) {
			if ( state.coreAddButtonStates.length ) {
				return;
			}

			$( '#menu-settings-column' ).find( '.submit-add-to-menu, #submit-customlinkdiv' ).each( function () {
				const $button = $( this );
				state.coreAddButtonStates.push( {
					element: this,
					disabled: $button.prop( 'disabled' ),
					ariaBusy: $button.attr( 'aria-busy' ),
				} );
				$button.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
			} );
			return;
		}

		state.coreAddButtonStates.forEach( function ( buttonState ) {
			if ( ! document.documentElement.contains( buttonState.element ) ) {
				return;
			}

			const $button = $( buttonState.element ).prop( 'disabled', buttonState.disabled );
			if ( typeof buttonState.ariaBusy === 'undefined' ) {
				$button.removeAttr( 'aria-busy' );
			} else {
				$button.attr( 'aria-busy', buttonState.ariaBusy );
			}
		} );
		state.coreAddButtonStates = [];
	}

	function installBulkActions() {
		const $container = $( '#nav-menu-bulk-actions-bottom' );
		const $removeAction = $container.find( '.menu-items-delete' ).first();
		if ( ! $container.length || ! $removeAction.length || $container.find( '.kodlo-menu-toolkit-bulk-actions' ).length ) {
			return;
		}

		$( '#pending-menu-items-to-delete > p' ).text( __( 'Menu items selected for this action:', 'kodlo-menu-toolkit' ) );

		const $actions = $( '<span>', {
			class: 'kodlo-menu-toolkit-bulk-actions',
			role: 'group',
			'aria-label': __( 'Actions for selected menu items', 'kodlo-menu-toolkit' ),
			hidden: true,
		} );
		[
			[ 'resolve', __( 'Resolve Selected Items', 'kodlo-menu-toolkit' ), __( 'Convert eligible selected Custom Links to matching WordPress objects.', 'kodlo-menu-toolkit' ) ],
			[ 'detach', __( 'Detach Selected Items', 'kodlo-menu-toolkit' ), __( 'Convert eligible selected WordPress objects to independent Custom Links.', 'kodlo-menu-toolkit' ) ],
		].forEach( function ( action ) {
			$actions.append( $( '<button>', {
				type: 'button',
				class: 'button-link kodlo-menu-toolkit-convert',
				'data-operation': action[ 0 ],
				'data-scope': 'bulk',
				disabled: true,
				title: action[ 2 ],
			} ).append( $( '<span>', { class: 'kodlo-menu-toolkit-action-label', text: action[ 1 ] } ) ) );
		} );
		const $actionRow = $( '<span>', { class: 'kodlo-menu-toolkit-bulk-action-row' } );
		$actionRow.insertBefore( $removeAction ).append( $removeAction.detach(), $actions );

		state.$menu.on( 'change.kodloMenuToolkit', '.menu-item-checkbox', updateBulkButtons );
		$document.on( 'change.kodloMenuToolkit', '.bulk-select-switcher', function () {
			window.setTimeout( updateBulkButtons, 0 );
		} );
		$document.on( 'click.kodloMenuToolkit', '.menu-items-delete', function () {
			window.setTimeout( updateBulkButtons, 0 );
		} );
		updateBulkButtons();
	}

	function selectedBulkItems() {
		return state.$menu.find( '.menu-item-checkbox:checked' ).closest( '.menu-item' );
	}

	function updateBulkButtons() {
		const $selectedItems = selectedBulkItems();
		const selectedCount = $selectedItems.length;
		const available = {
			resolve: false,
			detach: false,
		};
		$selectedItems.each( function () {
			const $item = $( this );
			available.resolve = available.resolve || bulkItemSupportsOperation( $item, 'resolve' );
			available.detach = available.detach || bulkItemSupportsOperation( $item, 'detach' );
		} );

		const hasToolkitAction = available.resolve || available.detach;
		const $actions = $( '.kodlo-menu-toolkit-bulk-actions' ).prop( 'hidden', ! hasToolkitAction );
		$( '.bulk-actions .menu-items-delete' ).toggleClass( 'disabled', selectedCount === 0 );
		$actions.find( '.kodlo-menu-toolkit-convert' ).each( function () {
			const $button = $( this );
			const operation = String( $button.data( 'operation' ) || '' );
			const enabled = Boolean( available[ operation ] );
			$button
				.prop( 'hidden', ! enabled )
				.prop( 'disabled', ! enabled )
				.attr( 'aria-describedby', enabled ? 'pending-menu-items-to-delete' : null );
		} );
	}

	function bulkItemSupportsOperation( $item, operation ) {
		const type = collectEditorItem( $item ).type;
		if ( operation === 'resolve' ) {
			return type === 'custom';
		}
		return operation === 'detach' && [ 'post_type', 'taxonomy', 'post_type_archive' ].indexOf( type ) !== -1;
	}

	function bindMenuTools() {
		$document.on( 'click.kodloMenuToolkit', '.kodlo-menu-toolkit-duplicate-menu', function () {
			duplicateMenu( $( this ) );
		} );

		$document.on( 'click.kodloMenuToolkit', '.kodlo-menu-toolkit-convert', function () {
			const $button = $( this );
			if ( ! $button.prop( 'disabled' ) ) {
				requestConversion( $button );
			}
		} );

		$document.on( 'click.kodloMenuToolkit', '.kodlo-menu-toolkit-open-import', function () {
			openImportOptions( this );
		} );
	}

	function duplicateMenu( $button ) {
		$button.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		$.ajax( {
			url: config.ajaxUrl || window.ajaxurl,
			method: 'POST',
			dataType: 'json',
			data: {
				action: 'kodlo_menu_toolkit_duplicate_menu',
				nonce: config.nonce,
				menu_id: currentMenuId(),
			},
		} ).done( function ( response ) {
			if ( response && response.success === true && response.data.redirect_url ) {
				window.location.assign( response.data.redirect_url );
				return;
			}
			speak( responseMessage( response, __( 'The menu could not be duplicated.', 'kodlo-menu-toolkit' ) ), 'assertive' );
		} ).fail( function ( xhr ) {
			speak( ajaxErrorMessage( xhr, __( 'The menu could not be duplicated.', 'kodlo-menu-toolkit' ) ), 'assertive' );
		} ).always( function () {
			$button.prop( 'disabled', false ).removeAttr( 'aria-busy' );
		} );
	}

	function requestConversion( $button ) {
		const operation = String( $button.data( 'operation' ) || '' );
		const scope = String( $button.data( 'scope' ) || '' );
		const $scopeItems = conversionScopeItems( $button, scope, operation );

		if ( ! $scopeItems.length ) {
			speak( __( 'Select at least one real menu item first.', 'kodlo-menu-toolkit' ), 'assertive' );
			return;
		}
		if ( scope === 'single' && restorePreviousConversion( $scopeItems.first(), operation ) ) {
			return;
		}

		const items = [];
		$scopeItems.each( function () {
			clearItemError( $( this ) );
			const item = collectEditorItem( $( this ) );
			items.push( {
				id: item.source_id,
				type: item.type,
				object: item.object,
				object_id: item.object_id,
				url: item.url,
			} );
		} );

		$button.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		let bulkRedirectScan = false;
		$.ajax( {
			url: config.ajaxUrl || window.ajaxurl,
			method: 'POST',
			dataType: 'json',
			data: {
				action: 'kodlo_menu_toolkit_conversion_preview',
				nonce: config.nonce,
				menu_id: currentMenuId(),
				operation: operation,
				follow_redirects: scope === 'single' ? '1' : '0',
				items: JSON.stringify( items ),
			},
		} ).done( function ( response ) {
			if ( ! response || response.success !== true ) {
				showItemsError( $scopeItems, responseMessage( response, __( 'The conversion could not be prepared.', 'kodlo-menu-toolkit' ) ) );
				return;
			}

			response.data.expectedItems = {};
			items.forEach( function ( item ) {
				response.data.expectedItems[ String( item.id ) ] = item;
			} );

			if ( scope === 'single' ) {
				applySingleConversionResult( response.data, $scopeItems.first(), $button[ 0 ] );
			} else {
				const directOutcome = applyConversionResults( response.data );
				if ( operation === 'resolve' ) {
					bulkRedirectScan = true;
					scanBulkRedirects( response.data, items, $button[ 0 ] ).done( function ( result ) {
						handleBulkConversionResult( result, directOutcome, $button[ 0 ] );
					} ).always( function () {
						finishConversionRequest( $button, scope );
					} );
				} else {
					handleBulkConversionResult( response.data, directOutcome, $button[ 0 ] );
				}
			}
		} ).fail( function ( xhr ) {
			showItemsError( $scopeItems, ajaxErrorMessage( xhr, __( 'The conversion could not be prepared.', 'kodlo-menu-toolkit' ) ) );
		} ).always( function () {
			if ( ! bulkRedirectScan ) {
				finishConversionRequest( $button, scope );
			}
		} );
	}

	function finishConversionRequest( $button, scope ) {
		$button.removeAttr( 'aria-busy' );
		if ( scope !== 'bulk' || selectedBulkItems().length > 0 ) {
			$button.prop( 'disabled', false );
		}
		updateBulkButtons();
	}

	function scanBulkRedirects( preview, sourceItems, trigger ) {
		const deferred = $.Deferred();
		const unresolved = ( preview.items || [] ).filter( function ( result ) {
			return result.status === 'unresolved';
		} );
		if ( ! unresolved.length ) {
			deferred.resolve( preview );
			return deferred.promise();
		}

		const sourceById = {};
		sourceItems.forEach( function ( item ) {
			sourceById[ String( item.id ) ] = item;
		} );
		const progressDialog = showBulkRedirectProgress( unresolved.length, trigger );

		let cursor = 0;
		const checkNext = function () {
			const unresolvedResult = unresolved[ cursor ];
			const sourceItem = sourceById[ String( unresolvedResult.id ) ];
			if ( ! sourceItem ) {
				replacePreviewResult( preview, failedRedirectResult( unresolvedResult.id ) );
				completeCurrentCheck();
				return;
			}

			$.ajax( {
				url: config.ajaxUrl || window.ajaxurl,
				method: 'POST',
				dataType: 'json',
				data: {
					action: 'kodlo_menu_toolkit_conversion_preview',
					nonce: config.nonce,
					menu_id: currentMenuId(),
					operation: 'resolve',
					follow_redirects: '1',
					items: JSON.stringify( [ sourceItem ] ),
				},
			} ).done( function ( response ) {
				const result = response && response.success === true && response.data.items
					? response.data.items[ 0 ]
					: null;
				replacePreviewResult( preview, result || failedRedirectResult( unresolvedResult.id ) );
			} ).fail( function () {
				const failed = failedRedirectResult( unresolvedResult.id );
				replacePreviewResult( preview, failed );
				setItemError( $( '#menu-item-' + parseInt( unresolvedResult.id, 10 ) ), conversionStatusMessage( failed ) );
			} ).always( completeCurrentCheck );
		};

		const completeCurrentCheck = function () {
			cursor += 1;
			if ( cursor < unresolved.length ) {
				checkNext();
				return;
			}
			hideBulkRedirectProgress( progressDialog );
			recalculatePreviewCounts( preview );
			deferred.resolve( preview );
		};

		checkNext();
		return deferred.promise();
	}

	function failedRedirectResult( itemId ) {
		return {
			id: itemId,
			status: 'failed',
			eligible: true,
			reason: 'redirect_request_failed',
		};
	}

	function replacePreviewResult( preview, replacement ) {
		preview.items = ( preview.items || [] ).map( function ( result ) {
			return String( result.id ) === String( replacement.id ) ? replacement : result;
		} );
	}

	function recalculatePreviewCounts( preview ) {
		Object.keys( preview.counts || {} ).forEach( function ( key ) {
			preview.counts[ key ] = 0;
		} );
		preview.counts.selected = ( preview.items || [] ).length;
		( preview.items || [] ).forEach( function ( result ) {
			if ( Object.prototype.hasOwnProperty.call( preview.counts, result.status ) ) {
				preview.counts[ result.status ] += 1;
			}
			if ( result.eligible ) {
				preview.counts.eligible += 1;
			}
		} );
	}

	function showBulkRedirectProgress( count, trigger ) {
		const message = sprintf(
			_n( 'Checking redirects for %d unresolved link…', 'Checking redirects for %d unresolved links…', count, 'kodlo-menu-toolkit' ),
			count
		);
		const $content = $( '<div>', {
			class: 'kodlo-menu-toolkit-bulk-progress-dialog-content',
			role: 'status',
			'aria-live': 'polite',
		} ).append(
			$( '<span>', { class: 'spinner is-active', 'aria-hidden': 'true' } ),
			$( '<span>', { text: message } )
		);

		return openDialog( {
			title: __( 'Resolve Selected Items', 'kodlo-menu-toolkit' ),
			dialogClass: 'kodlo-menu-toolkit-bulk-progress-dialog',
			$content: $content,
			trigger: trigger,
			locked: true,
		} );
	}

	function hideBulkRedirectProgress( dialogApi ) {
		if ( dialogApi ) {
			dialogApi.close();
		}
	}

	function conversionScopeItems( $button, scope, operation ) {
		if ( scope === 'single' ) {
			return $( '#menu-item-' + parseInt( $button.data( 'item-id' ), 10 ) );
		}
		if ( scope === 'bulk' ) {
			return selectedBulkItems().filter( function () {
				return bulkItemSupportsOperation( $( this ), operation );
			} );
		}
		return realItems();
	}

	function applySingleConversionResult( preview, $item, trigger ) {
		const result = preview.items && preview.items.length ? preview.items[ 0 ] : null;
		if ( result && result.status === 'will_change' ) {
			const outcome = applyConversionResults( preview );
			if ( outcome.changed > 0 ) {
				showItemStatus( $item, preview.operation === 'resolve'
					? __( 'Converted to a WordPress object. Save the menu to keep this change.', 'kodlo-menu-toolkit' )
					: __( 'Converted to a Custom Link. Save the menu to keep this change.', 'kodlo-menu-toolkit' ), 'success' );
			}
			return;
		}
		if ( result && result.status === 'redirected' && result.update && result.redirect ) {
			openRedirectConfirmation( preview, result, $item, trigger );
			return;
		}

		const message = conversionStatusMessage( result );
		showItemStatus( $item, message );
	}

	function openRedirectConfirmation( preview, result, $item, trigger ) {
		const redirect = result.redirect || {};
		const hops = Array.isArray( redirect.hops ) ? redirect.hops : [];
		const statusChain = hops.map( function ( hop ) {
			return String( parseInt( hop.status, 10 ) || '' );
		} ).filter( Boolean ).join( ' → ' );
		const $content = $( '<div>', { class: 'kodlo-menu-toolkit-redirect-confirmation' } );
		$content.append(
			$( '<p>', { text: __( 'This Custom Link does not directly match a WordPress object, but its redirect destination does.', 'kodlo-menu-toolkit' ) } ),
			$( '<dl>', { class: 'kodlo-menu-toolkit-redirect-details' } ).append(
				$( '<dt>', { text: __( 'Original URL', 'kodlo-menu-toolkit' ) } ),
				redirectUrlValue( redirect.original_url, __( 'Original URL', 'kodlo-menu-toolkit' ) ),
				$( '<dt>', { text: __( 'Redirect status', 'kodlo-menu-toolkit' ) } ),
				$( '<dd>', { text: statusChain } ),
				$( '<dt>', { text: __( 'Canonical URL', 'kodlo-menu-toolkit' ) } ),
				redirectUrlValue( redirect.final_url || result.update.url, __( 'Canonical URL', 'kodlo-menu-toolkit' ) )
			),
			$( '<p>', {
				class: 'notice notice-warning inline',
				text: __( 'Resolving will replace the Custom Link URL with the canonical permalink and bind this menu item to the matching WordPress object.', 'kodlo-menu-toolkit' ),
			} )
		);

		openDialog( {
			title: __( 'Resolve redirected link?', 'kodlo-menu-toolkit' ),
			dialogClass: 'kodlo-menu-toolkit-redirect-dialog',
			$content: $content,
			trigger: trigger,
			applyLabel: __( 'Resolve link', 'kodlo-menu-toolkit' ),
			canApply: true,
			onApply: function ( dialogApi ) {
				const confirmedResult = $.extend( {}, result, { status: 'will_change' } );
				const confirmedPreview = $.extend( {}, preview, { items: [ confirmedResult ] } );
				const outcome = applyConversionResults( confirmedPreview );
				dialogApi.close();
				if ( outcome.changed > 0 ) {
					showItemStatus( $item, __( 'Converted to a WordPress object. Save the menu to keep this change.', 'kodlo-menu-toolkit' ), 'success' );
				} else {
					showItemStatus( $item, __( 'This item changed before the redirected link was confirmed.', 'kodlo-menu-toolkit' ) );
				}
			},
			onCancel: function () {
				showItemStatus( $item, __( 'Resolve was cancelled. This menu item was not changed. You can run Resolve again.', 'kodlo-menu-toolkit' ) );
			},
		} );
	}

	function handleBulkConversionResult( preview, directOutcome, trigger ) {
		const redirected = [];
		let failed = directOutcome.stale;
		( directOutcome.staleIds || [] ).forEach( function ( itemId ) {
			setItemError( $( '#menu-item-' + parseInt( itemId, 10 ) ), __( 'This item changed during the action and was not converted.', 'kodlo-menu-toolkit' ) );
		} );
		( preview.items || [] ).forEach( function ( result ) {
			if ( result.status === 'redirected' ) {
				redirected.push( result );
				return;
			}
			if ( result.status === 'will_change' ) {
				return;
			}
			failed += 1;
			setItemError( $( '#menu-item-' + parseInt( result.id, 10 ) ), conversionStatusMessage( result ) );
		} );

		showBulkConversionSummary( directOutcome.changed, failed );
		if ( redirected.length ) {
			openBulkRedirectConfirmation( preview, redirected, trigger );
		}
	}

	function openBulkRedirectConfirmation( preview, redirected, trigger ) {
		const $content = $( '<div>', { class: 'kodlo-menu-toolkit-bulk-redirect-confirmation' } );
		$content.append(
			$( '<p>', { text: __( 'The following links do not match directly, but their internal redirect destinations match WordPress objects. Confirm once to resolve all listed items.', 'kodlo-menu-toolkit' ) } ),
			$( '<p>', {
				class: 'notice notice-warning inline',
				text: __( 'All listed Custom Link URLs will be replaced with canonical permalinks and bound to the matching WordPress objects.', 'kodlo-menu-toolkit' ),
			} )
		);
		const $list = $( '<ul>', { class: 'kodlo-menu-toolkit-bulk-redirect-items' } );
		redirected.forEach( function ( result ) {
			const redirect = result.redirect || {};
			const itemTitle = conversionItemTitle( result.id );
			const statusChain = redirectStatusChain( redirect );
			const $status = $( '<span>', {
				class: 'kodlo-menu-toolkit-bulk-redirect-status',
				title: statusChain,
			} ).append(
				$( '<span>', { class: 'screen-reader-text', text: __( 'Redirect status', 'kodlo-menu-toolkit' ) + ': ' } ),
				$( '<span>', { text: statusChain } )
			);
			const $flow = $( '<div>', { class: 'kodlo-menu-toolkit-bulk-redirect-flow' } ).append(
				$( '<div>', { class: 'kodlo-menu-toolkit-bulk-redirect-url-row' } ).append(
					$( '<span>', { class: 'kodlo-menu-toolkit-bulk-redirect-url-label', text: __( 'Original URL', 'kodlo-menu-toolkit' ) } ),
					redirectUrlValue( redirect.original_url, __( 'Original URL', 'kodlo-menu-toolkit' ) )
				),
				$( '<div>', { class: 'kodlo-menu-toolkit-bulk-redirect-url-row' } ).append(
					$( '<span>', { class: 'kodlo-menu-toolkit-bulk-redirect-url-label', text: __( 'Canonical URL', 'kodlo-menu-toolkit' ) } ),
					redirectUrlValue( redirect.final_url || result.update.url, __( 'Canonical URL', 'kodlo-menu-toolkit' ) )
				)
			);
			$list.append( $( '<li>' ).append(
				$( '<div>', { class: 'kodlo-menu-toolkit-bulk-redirect-item-header' } ).append(
					$( '<strong>', {
						class: 'kodlo-menu-toolkit-bulk-redirect-item-title',
						text: itemTitle,
						title: itemTitle,
					} ),
					$status
				),
				$flow
			) );
		} );
		$content.append( $list );

		openDialog( {
			title: __( 'Resolve redirected links?', 'kodlo-menu-toolkit' ),
			dialogClass: 'kodlo-menu-toolkit-bulk-redirect-dialog',
			width: 820,
			$content: $content,
			trigger: trigger,
			applyLabel: __( 'Resolve redirected links', 'kodlo-menu-toolkit' ),
			canApply: true,
			onApply: function ( dialogApi ) {
				const confirmedPreview = $.extend( {}, preview, {
					items: redirected.map( function ( result ) {
						return $.extend( {}, result, { status: 'will_change' } );
					} ),
				} );
				const outcome = applyConversionResults( confirmedPreview );
				const staleItems = {};
				( outcome.staleIds || [] ).forEach( function ( itemId ) {
					staleItems[ String( itemId ) ] = true;
				} );
				redirected.forEach( function ( result ) {
					const $item = $( '#menu-item-' + parseInt( result.id, 10 ) );
					if ( staleItems[ String( result.id ) ] ) {
						setItemError( $item, __( 'This item changed before the redirected link was confirmed.', 'kodlo-menu-toolkit' ) );
					} else {
						clearItemError( $item );
					}
				} );
				showBulkConversionSummary( outcome.changed, outcome.stale );
				dialogApi.close();
			},
			onCancel: function () {
				let $items = $();
				redirected.forEach( function ( result ) {
					$items = $items.add( $( '#menu-item-' + parseInt( result.id, 10 ) ) );
				} );
				showItemsError( $items, sprintf(
					_n( 'Resolve was cancelled. %d menu item was not changed. You can run Resolve again.', 'Resolve was cancelled. %d menu items were not changed. You can run Resolve again.', redirected.length, 'kodlo-menu-toolkit' ),
					redirected.length
				) );
			},
		} );
	}

	function showBulkConversionSummary( changed, failed ) {
		let message = changed > 0 ? sprintf(
			_n( '%d item converted. Save the menu to keep this change.', '%d items converted. Save the menu to keep these changes.', changed, 'kodlo-menu-toolkit' ),
			changed
		) : '';
		if ( failed > 0 ) {
			message += ( message ? ' ' : '' ) + sprintf(
				_n( '%d selected item was not converted. Review the marked menu item for details.', '%d selected items were not converted. Review the marked menu items for details.', failed, 'kodlo-menu-toolkit' ),
				failed
			);
		}
		if ( message ) {
			showAdminNotice( message, failed > 0 ? 'warning' : 'success' );
		}
	}

	function conversionItemTitle( itemId ) {
		return $.trim( $( '#menu-item-' + parseInt( itemId, 10 ) ).find( '.menu-item-title' ).first().text() )
			|| sprintf( __( 'Menu item #%d', 'kodlo-menu-toolkit' ), parseInt( itemId, 10 ) || 0 );
	}

	function redirectStatusChain( redirect ) {
		return ( Array.isArray( redirect.hops ) ? redirect.hops : [] ).map( function ( hop ) {
			return String( parseInt( hop.status, 10 ) || '' );
		} ).filter( Boolean ).join( ' → ' );
	}

	function redirectUrlValue( url, label ) {
		const value = String( url || '' );
		const $value = $( '<dd>' );
		if ( ! value ) {
			return $value;
		}
		return $value.append( $( '<a>', {
			href: value,
			target: '_blank',
			rel: 'noopener noreferrer',
			text: value,
			title: value,
			'aria-label': sprintf( __( '%1$s: %2$s (opens in a new window)', 'kodlo-menu-toolkit' ), label, value ),
		} ) );
	}

	function applyConversionResults( preview ) {
		let changed = 0;
		let stale = 0;
		const staleIds = [];
		( preview.items || [] ).forEach( function ( result ) {
			if ( result.status !== 'will_change' || ! result.update ) {
				return;
			}
			const $item = $( '#menu-item-' + parseInt( result.id, 10 ) );
			if ( ! $item.length ) {
				return;
			}
			const expected = preview.expectedItems ? preview.expectedItems[ String( result.id ) ] : null;
			if ( expected && ! conversionInputMatches( $item, expected ) ) {
				stale += 1;
				staleIds.push( result.id );
				return;
			}
			rememberPreviousConversion( $item );

			setFieldValue( $item, '.menu-item-data-type', result.update.type );
			setFieldValue( $item, '.menu-item-data-object', result.update.object );
			setFieldValue( $item, '.menu-item-data-object-id', result.update.object_id );
			const $urlField = ensureUrlField( $item );
			$urlField.val( result.update.url ).attr( 'value', result.update.url );
			$urlField.closest( '.field-url' ).toggle( result.update.type === 'custom' );
			$item.find( '.item-type' ).first().text( result.update.type_label );
			updateItemTypeClasses( $item, result.update.type, result.update.object );
			updateConversionButton( $item, result.update.type );
			$item.addClass( 'kodlo-menu-toolkit-converted' );
			changed += 1;
		} );

		if ( changed > 0 ) {
			registerNativeChange();
		}

		if ( changed > 0 || stale > 0 ) {
			let message = changed > 0 ? sprintf(
				_n( '%d item converted. Save the menu to keep this change.', '%d items converted. Save the menu to keep these changes.', changed, 'kodlo-menu-toolkit' ),
				changed
			) : '';
			if ( stale > 0 ) {
				message += ( message ? ' ' : '' ) + sprintf(
					_n( '%d item was skipped because it changed during the action.', '%d items were skipped because they changed during the action.', stale, 'kodlo-menu-toolkit' ),
					stale
				);
			}
			speak( message, stale > 0 ? 'assertive' : 'polite' );
		}

		return { changed: changed, stale: stale, staleIds: staleIds };
	}

	function conversionInputMatches( $item, expected ) {
		const current = collectEditorItem( $item );
		return current.type === String( expected.type || '' )
			&& current.object === String( expected.object || '' )
			&& current.object_id === ( parseInt( expected.object_id, 10 ) || 0 )
			&& current.url === String( expected.url || '' );
	}

	function rememberPreviousConversion( $item ) {
		const current = collectEditorItem( $item );
		$item.data( 'kodlo-menu-toolkit-previous-conversion', {
			type: current.type,
			object: current.object,
			objectId: current.object_id,
			url: current.url,
			typeLabel: $.trim( $item.find( '.item-type' ).first().text() ),
			hadUrlField: $item.find( '.edit-menu-item-url' ).length > 0,
		} );
	}

	function restorePreviousConversion( $item, operation ) {
		const previous = $item.data( 'kodlo-menu-toolkit-previous-conversion' );
		if ( ! previous ) {
			return false;
		}

		const current = collectEditorItem( $item );
		const restoresObject = operation === 'resolve' && current.type === 'custom' && previous.type !== 'custom';
		const restoresCustomLink = operation === 'detach' && current.type !== 'custom' && previous.type === 'custom';
		if ( ! restoresObject && ! restoresCustomLink ) {
			return false;
		}

		setFieldValue( $item, '.menu-item-data-type', previous.type );
		setFieldValue( $item, '.menu-item-data-object', previous.object );
		setFieldValue( $item, '.menu-item-data-object-id', previous.objectId );
		if ( previous.hadUrlField ) {
			ensureUrlField( $item ).val( previous.url ).attr( 'value', previous.url )
				.closest( '.field-url' ).toggle( previous.type === 'custom' );
		} else {
			$item.find( '.kodlo-menu-toolkit-generated-url' ).remove();
		}
		$item.find( '.item-type' ).first().text( previous.typeLabel );
		updateItemTypeClasses( $item, previous.type, previous.object );
		updateConversionButton( $item, previous.type );
		$item.removeData( 'kodlo-menu-toolkit-previous-conversion' ).removeClass( 'kodlo-menu-toolkit-converted' );
		registerNativeChange();

		showAdminNotice(
			restoresObject
				? __( 'Converted to a WordPress object. Save the menu to keep this change.', 'kodlo-menu-toolkit' )
				: __( 'Converted to a Custom Link. Save the menu to keep this change.', 'kodlo-menu-toolkit' ),
			'success'
		);
		return true;
	}

	function setFieldValue( $item, selector, value ) {
		$item.find( selector ).first().val( value ).attr( 'value', value );
	}

	function ensureUrlField( $item ) {
		let $field = $item.find( '.edit-menu-item-url' ).first();
		if ( $field.length ) {
			return $field;
		}

		const id = itemId( $item );
		const inputId = 'edit-menu-item-url-' + id;
		const $paragraph = $( '<p>', {
			class: 'field-url description description-wide kodlo-menu-toolkit-generated-url',
		} );
		const $label = $( '<label>', { for: inputId } );
		$label.append( document.createTextNode( __( 'URL', 'kodlo-menu-toolkit' ) ), $( '<br>' ) );
		$field = $( '<input>', {
			type: 'text',
			id: inputId,
			class: 'widefat code edit-menu-item-url',
			name: 'menu-item-url[' + id + ']',
		} );
		$label.append( $field );
		$paragraph.append( $label );

		const $settings = $item.find( '.menu-item-settings' ).first();
		const $before = $settings.find( '.field-title-attribute' ).first();
		if ( $before.length ) {
			$paragraph.insertBefore( $before );
		} else {
			$paragraph.insertBefore( $settings.find( '.menu-item-actions' ).first() );
		}
		return $field;
	}

	function updateItemTypeClasses( $item, type, objectName ) {
		const classes = ( $item.attr( 'class' ) || '' ).split( /\s+/ ).filter( function ( className ) {
			return className && ! /^menu-item-type-/.test( className ) && ! /^menu-item-object-/.test( className );
		} );
		classes.push( 'menu-item-type-' + type, 'menu-item-object-' + objectName );
		$item.attr( 'class', classes.join( ' ' ) );
	}

	function updateConversionButton( $item, resultingType ) {
		const $actions = $item.find( '.kodlo-menu-toolkit-item-actions' ).first();
		const $button = $item.find( '.kodlo-menu-toolkit-item-actions .kodlo-menu-toolkit-convert' ).first();
		if ( ! $button.length ) {
			return;
		}

		const isCustom = resultingType === 'custom';
		const label = isCustom ? __( 'Resolve', 'kodlo-menu-toolkit' ) : __( 'Detach', 'kodlo-menu-toolkit' );
		const description = isCustom
			? __( 'Convert this Custom Link to a WordPress object.', 'kodlo-menu-toolkit' )
			: __( 'Convert this WordPress object to a Custom Link.', 'kodlo-menu-toolkit' );
		$actions.data( 'item-type', resultingType ).attr( 'data-item-type', resultingType );
		$actions.data( 'item-object', isCustom ? 'custom' : String( $item.find( '.menu-item-data-object' ).first().val() || '' ) );
		$actions.data( 'item-object-id', isCustom ? 0 : parseInt( $item.find( '.menu-item-data-object-id' ).first().val(), 10 ) || 0 );
		const nextOperation = isCustom ? 'resolve' : 'detach';
		$button.data( 'operation', nextOperation ).attr( {
			'data-operation': nextOperation,
			'aria-label': description,
			title: description,
		} );
		$button.find( '.kodlo-menu-toolkit-mobile-icon' )
			.attr( 'class', 'dashicons ' + ( isCustom ? 'dashicons-admin-links' : 'dashicons-editor-unlink' ) + ' kodlo-menu-toolkit-mobile-icon' );
		$button.find( '.kodlo-menu-toolkit-action-label' ).text( label );
	}

	function conversionStatusMessage( result ) {
		if ( ! result ) {
			return __( 'No conversion result was returned.', 'kodlo-menu-toolkit' );
		}
		if ( result.message ) {
			return String( result.message );
		}
		const reasonMessages = {
			redirect_left_site: __( 'The redirect leaves this WordPress site and was not followed.', 'kodlo-menu-toolkit' ),
			redirect_loop: __( 'The URL contains a redirect loop.', 'kodlo-menu-toolkit' ),
			redirect_limit_exceeded: __( 'The URL redirects too many times.', 'kodlo-menu-toolkit' ),
			redirect_request_failed: __( 'The redirect destination could not be checked.', 'kodlo-menu-toolkit' ),
			redirect_location_missing: __( 'The redirect response did not provide a destination.', 'kodlo-menu-toolkit' ),
			redirect_target_unavailable: __( 'The redirect destination is not publicly available.', 'kodlo-menu-toolkit' ),
			redirect_target_no_unique_object: __( 'The redirect destination does not match a WordPress object.', 'kodlo-menu-toolkit' ),
			redirect_target_multiple_objects: __( 'The redirect destination matches more than one WordPress object.', 'kodlo-menu-toolkit' ),
		};
		if ( result.reason && reasonMessages[ result.reason ] ) {
			return reasonMessages[ result.reason ];
		}
		const messages = {
			not_applicable: __( 'This item is not applicable to that conversion.', 'kodlo-menu-toolkit' ),
			external: __( 'External URLs remain Custom Links.', 'kodlo-menu-toolkit' ),
			unresolved: __( 'No matching WordPress object was found.', 'kodlo-menu-toolkit' ),
			ambiguous: __( 'More than one matching WordPress object was found.', 'kodlo-menu-toolkit' ),
			unsafe: __( 'The URL has a meaningful query or fragment and was not converted.', 'kodlo-menu-toolkit' ),
			unsupported: __( 'This item type is not supported for conversion.', 'kodlo-menu-toolkit' ),
			failed: __( 'The conversion could not be evaluated.', 'kodlo-menu-toolkit' ),
		};
		return messages[ result.status ] || __( 'This item was left unchanged.', 'kodlo-menu-toolkit' );
	}

	function openImportOptions( trigger ) {
		const fileId = 'kodlo-menu-toolkit-import-file';
		const helpId = 'kodlo-menu-toolkit-import-help';
		const fileNameId = 'kodlo-menu-toolkit-import-file-name';
		const $content = $( '<div>', { class: 'kodlo-menu-toolkit-import-options' } );
		$content.append( $( '<p>', {
			text: __( 'Choose a portable menu JSON file and how it should be imported.', 'kodlo-menu-toolkit' ),
		} ) );

		const $fileGroup = $( '<div>', { class: 'kodlo-menu-toolkit-import-file' } );
		const $file = $( '<input>', {
			type: 'file',
			id: fileId,
			accept: '.json,.kodlo-menu.json,application/json',
			hidden: true,
		} );
		const $selectFile = $( '<button>', {
			type: 'button',
			class: 'button',
			text: __( 'Select File', 'kodlo-menu-toolkit' ),
			'aria-describedby': helpId + ' ' + fileNameId,
		} );
		const $fileName = $( '<span>', {
			id: fileNameId,
			class: 'kodlo-menu-toolkit-import-file-name',
			role: 'status',
			'aria-live': 'polite',
			text: __( 'No file selected', 'kodlo-menu-toolkit' ),
		} );
		$selectFile.on( 'click', function () {
			$file.trigger( 'click' );
		} );
		let importDialogApi = null;
		$file.on( 'change', function () {
			const selectedFile = this.files && this.files.length ? this.files[ 0 ] : null;
			$fileName.text( selectedFile ? selectedFile.name : __( 'No file selected', 'kodlo-menu-toolkit' ) );
			if ( importDialogApi ) {
				importDialogApi.setApplyEnabled( Boolean( selectedFile ) );
			}
			$selectFile.removeAttr( 'aria-invalid' ).attr( 'aria-describedby', helpId + ' ' + fileNameId );
			$file.closest( '.kodlo-menu-toolkit-dialog-content' )
				.find( '.kodlo-menu-toolkit-dialog-error' ).empty().hide().removeAttr( 'tabindex' );
		} );
		$fileGroup.append( $( '<div>', { class: 'kodlo-menu-toolkit-import-file-picker' } ).append( $selectFile, $fileName ), $file );

		const $fieldset = $( '<fieldset>', { class: 'kodlo-menu-toolkit-import-modes' } );
		$fieldset.append( $( '<legend>', { text: __( 'Import mode', 'kodlo-menu-toolkit' ) } ) );
		[
			[ 'new', __( 'Import as new menu', 'kodlo-menu-toolkit' ), false ],
			[ 'overwrite', __( 'Overwrite current menu', 'kodlo-menu-toolkit' ), ! hasCurrentMenu() ],
		].forEach( function ( mode, index ) {
			const $radio = $( '<input>', {
				type: 'radio',
				name: 'kodlo-menu-toolkit-import-mode',
				value: mode[ 0 ],
				checked: index === 0,
				disabled: mode[ 2 ],
			} );
			$fieldset.append( $( '<label>' ).append( $radio, document.createTextNode( ' ' + mode[ 1 ] ) ) );
		} );

		$content.append(
			$fileGroup,
			$fieldset,
			$( '<p>', {
				id: helpId,
				class: 'description',
				text: hasCurrentMenu()
					? __( 'Choose whether to create a new menu or replace the current menu. Replacement requires confirmation and offers a backup download.', 'kodlo-menu-toolkit' )
					: __( 'Select a saved menu to enable overwrite. Importing as a new menu is available now.', 'kodlo-menu-toolkit' ),
			} )
		);

		importDialogApi = openDialog( {
			title: __( 'Import menu', 'kodlo-menu-toolkit' ),
			dialogClass: 'kodlo-menu-toolkit-import-dialog',
			$content: $content,
			trigger: trigger,
			initialFocus: $selectFile[ 0 ],
			applyLabel: __( 'Import menu', 'kodlo-menu-toolkit' ),
			canApply: true,
			applyEnabled: false,
			onApply: function ( dialogApi ) {
				prepareImport( $content, dialogApi, trigger, $selectFile );
			},
		} );
	}

	function prepareImport( $options, dialogApi, trigger, $selectFile ) {
		const input = $options.find( '#kodlo-menu-toolkit-import-file' )[ 0 ];
		const file = input && input.files ? input.files[ 0 ] : null;
		if ( ! file ) {
			dialogApi.showError( __( 'Choose a JSON file to import.', 'kodlo-menu-toolkit' ), $selectFile[ 0 ] );
			return;
		}

		$selectFile.removeAttr( 'aria-invalid' ).attr( 'aria-describedby', 'kodlo-menu-toolkit-import-help kodlo-menu-toolkit-import-file-name' );
		dialogApi.clearError();
		const mode = $options.find( 'input[name="kodlo-menu-toolkit-import-mode"]:checked' ).val() || 'new';
		const formData = new window.FormData();
		formData.append( 'action', 'kodlo_menu_toolkit_import_preview' );
		formData.append( 'nonce', config.nonce );
		formData.append( 'menu_id', currentMenuId() );
		formData.append( 'mode', mode );
		formData.append( 'file', file, file.name );

		let handedOff = false;
		dialogApi.setBusy( true, __( 'Checking import file…', 'kodlo-menu-toolkit' ) );
		$.ajax( {
			url: config.ajaxUrl || window.ajaxurl,
			method: 'POST',
			data: formData,
			dataType: 'json',
			processData: false,
			contentType: false,
		} ).done( function ( response ) {
			if ( ! response || response.success !== true || ! response.data.preview ) {
				dialogApi.showError( responseMessage( response, __( 'The import file could not be validated.', 'kodlo-menu-toolkit' ) ) );
				return;
			}

			const preview = response.data.preview;
			const token = response.data.token;
			if ( ! preview.can_apply || ! token ) {
				const errors = Array.isArray( preview.errors ) ? preview.errors : [];
				dialogApi.showError( errors.length ? errors.join( ' ' ) : __( 'The import file could not be validated.', 'kodlo-menu-toolkit' ) );
				return;
			}

			const languageMismatch = Boolean( preview.summary && preview.summary.language_mismatch );
			handedOff = true;
			if ( mode === 'overwrite' ) {
				dialogApi.close();
				window.setTimeout( function () {
					openOverwriteConfirmation( token, languageMismatch, trigger );
				}, 0 );
				return;
			}
			applyImport( token, languageMismatch, dialogApi );
		} ).fail( function ( xhr ) {
			dialogApi.showError( ajaxErrorMessage( xhr, __( 'The import file could not be validated.', 'kodlo-menu-toolkit' ) ) );
		} ).always( function () {
			if ( ! handedOff ) {
				dialogApi.setBusy( false );
			}
		} );
	}

	function openOverwriteConfirmation( token, languageMismatch, trigger ) {
		const $content = $( '<div>', { class: 'kodlo-menu-toolkit-overwrite-confirmation' } );
		$content.append( $( '<div>', {
			class: 'notice notice-warning inline',
			role: 'alert',
		} ).append( $( '<p>', {
			text: __( 'Are you sure you want to replace the current menu? All current menu items and plugin-specific metadata absent from the import file will be replaced.', 'kodlo-menu-toolkit' ),
		} ) ) );
		$content.append( $( '<p>', {
			text: __( 'Before continuing, you can download an export of the current menu as a backup.', 'kodlo-menu-toolkit' ),
		} ) );
		if ( config.exportUrl ) {
			$content.append( $( '<p>' ).append( $( '<a>', {
				class: 'button button-secondary',
				href: String( config.exportUrl ),
				text: __( 'Download backup', 'kodlo-menu-toolkit' ),
			} ) ) );
		}
		openDialog( {
			title: __( 'Replace current menu?', 'kodlo-menu-toolkit' ),
			dialogClass: 'kodlo-menu-toolkit-import-dialog',
			$content: $content,
			trigger: trigger,
			applyLabel: __( 'Replace menu', 'kodlo-menu-toolkit' ),
			canApply: true,
			destructive: true,
			onApply: function ( dialogApi ) {
				applyImport( token, languageMismatch, dialogApi );
			},
		} );
	}

	function applyImport( token, languageMismatch, dialogApi ) {
		dialogApi.setBusy( true, __( 'Importing menu…', 'kodlo-menu-toolkit' ) );
		$.ajax( {
			url: config.ajaxUrl || window.ajaxurl,
			method: 'POST',
			dataType: 'json',
			data: {
				action: 'kodlo_menu_toolkit_import_apply',
				nonce: config.nonce,
				token: token,
				confirm_language_mismatch: languageMismatch ? '1' : '0',
			},
		} ).done( function ( response ) {
			if ( response && response.success === true && response.data.redirect_url ) {
				window.location.assign( response.data.redirect_url );
				return;
			}
			dialogApi.showError( responseMessage( response, __( 'The import could not be applied.', 'kodlo-menu-toolkit' ) ) );
			dialogApi.setBusy( false );
		} ).fail( function ( xhr ) {
			dialogApi.showError( ajaxErrorMessage( xhr, __( 'The import could not be applied.', 'kodlo-menu-toolkit' ) ) );
			dialogApi.setBusy( false );
		} );
	}

	function openDialog( options ) {
		if ( state.dialog ) {
			state.dialog.dialog( 'close' );
		}

		const trigger = options.trigger;
		const $dialog = $( '<div>', {
			class: 'kodlo-menu-toolkit-dialog-content',
			title: options.title,
		} );
		const $error = $( '<div>', {
			id: 'kodlo-menu-toolkit-dialog-error',
			class: 'notice notice-error inline kodlo-menu-toolkit-dialog-error',
			role: 'alert',
		} ).hide();
		const $progress = $( '<div>', {
			class: 'kodlo-menu-toolkit-dialog-progress',
			role: 'status',
			'aria-live': 'polite',
			hidden: true,
		} ).append(
			$( '<span>', { class: 'spinner is-active', 'aria-hidden': 'true' } ),
			$( '<span>', { class: 'kodlo-menu-toolkit-dialog-progress-label' } )
		);
		$dialog.append( $error, options.$content ).appendTo( document.body );
		state.dialog = $dialog;
		let busy = false;
		let applyEnabled = options.applyEnabled !== false;
		let $applyButton = $();
		let actionCompleted = false;
		let cancellationHandled = false;

		const closeDialog = function () {
			actionCompleted = true;
			$dialog.dialog( 'close' );
		};
		const cancelDialog = function () {
			$dialog.dialog( 'close' );
		};
		const dialogApi = {
			close: closeDialog,
			setBusy: function ( isBusy, message ) {
				busy = isBusy;
				$dialog.attr( 'aria-busy', busy ? 'true' : 'false' );
				$dialog.dialog( 'option', 'closeOnEscape', ! busy );
				$dialog.parent().find( '.ui-dialog-buttonpane button, .ui-dialog-titlebar-close' ).prop( 'disabled', busy );
				if ( ! busy ) {
					$applyButton.prop( 'disabled', ! applyEnabled );
				}
				$progress.prop( 'hidden', ! busy );
				$progress.find( '.kodlo-menu-toolkit-dialog-progress-label' ).text( busy ? String( message || '' ) : '' );
			},
			setApplyEnabled: function ( enabled ) {
				applyEnabled = Boolean( enabled );
				if ( ! busy ) {
					$applyButton.prop( 'disabled', ! applyEnabled );
				}
			},
			clearError: function () {
				$error.empty().hide().removeAttr( 'tabindex' );
			},
			showError: function ( message, field ) {
				$error.text( message ).show();
				if ( field ) {
					const $field = $( field );
					const describedBy = String( $field.attr( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( Boolean );
					if ( describedBy.indexOf( 'kodlo-menu-toolkit-dialog-error' ) === -1 ) {
						describedBy.push( 'kodlo-menu-toolkit-dialog-error' );
					}
					$field.attr( {
						'aria-describedby': describedBy.join( ' ' ),
						'aria-invalid': 'true',
					} );
					focusWithoutScroll( field );
					return;
				}
				focusWithoutScroll( $error.attr( 'tabindex', '-1' )[ 0 ] );
			},
		};

		const buttons = options.locked ? [] : [ {
			text: __( 'Cancel', 'kodlo-menu-toolkit' ),
			class: 'button',
			click: cancelDialog,
		} ];
		if ( ! options.locked && options.canApply ) {
			buttons.push( {
				text: options.applyLabel,
				class: ( options.destructive ? 'button button-primary kodlo-menu-toolkit-destructive' : 'button button-primary' ) + ' kodlo-menu-toolkit-dialog-apply',
				click: function () {
					options.onApply( dialogApi );
				},
			} );
		} else if ( ! options.locked ) {
			buttons[ 0 ].text = __( 'Close', 'kodlo-menu-toolkit' );
		}

		const dialogViewportWidth = Math.max( 0, window.innerWidth - 20 );
		$dialog.dialog( {
			autoOpen: true,
			modal: true,
			width: Math.min( options.width || 560, dialogViewportWidth ),
			maxWidth: dialogViewportWidth,
			maxHeight: Math.max( 320, Math.min( 480, window.innerHeight - 40 ) ),
			dialogClass: 'wp-dialog kodlo-menu-toolkit-dialog ' + String( options.dialogClass || '' ),
			buttons: buttons,
			closeOnEscape: ! options.locked,
			open: function () {
				const $wrapper = $dialog.parent();
				$wrapper.find( '.ui-dialog-buttonpane' ).prepend( $progress );
				if ( options.locked ) {
					$wrapper.find( '.ui-dialog-titlebar-close' ).prop( 'disabled', true );
				}
				$applyButton = $wrapper.find( '.kodlo-menu-toolkit-dialog-apply' );
				$applyButton.prop( 'disabled', ! applyEnabled );
				if ( options.initialFocus ) {
					focusWithoutScroll( options.initialFocus );
				}
			},
			close: function () {
				if ( ! actionCompleted && ! cancellationHandled ) {
					cancellationHandled = true;
					$( trigger ).prop( 'disabled', false ).removeAttr( 'aria-busy' ).removeClass( 'disabled' );
					updateBulkButtons();
					if ( typeof options.onCancel === 'function' ) {
						options.onCancel();
					}
				}
				$dialog.dialog( 'destroy' ).remove();
				state.dialog = null;
				focusWithoutScroll( trigger );
			},
		} );

		return dialogApi;
	}

	function registerNativeChange() {
		if ( window.wpNavMenu && typeof wpNavMenu.registerChange === 'function' ) {
			wpNavMenu.registerChange();
		}
	}

	function updateAllRealParentIds() {
		const ancestors = [];
		realItems().each( function () {
			const $item = $( this );
			let depth = Math.max( 0, getDepth( $item ) );
			while ( depth > 0 && ! ancestors[ depth - 1 ] ) {
				depth -= 1;
			}

			if ( depth !== getDepth( $item ) ) {
				setDepth( $item, depth );
			}

			const parentId = depth === 0 ? 0 : itemId( ancestors[ depth - 1 ] );
			$item.find( '.menu-item-data-parent-id' ).first().val( parentId );
			ancestors[ depth ] = $item;
			ancestors.length = depth + 1;
		} );
		normalizeMarker( false );
	}

	function refreshEditorAccessibility( $items ) {
		if ( ! window.wpNavMenu ) {
			return;
		}
		if ( typeof wpNavMenu.refreshKeyboardAccessibility === 'function' ) {
			wpNavMenu.refreshKeyboardAccessibility();
		}
		if ( typeof wpNavMenu.refreshAdvancedAccessibility === 'function' ) {
			wpNavMenu.refreshAdvancedAccessibility();
		}
		if ( $items && typeof $items.updateParentDropdown === 'function' ) {
			$items.updateParentDropdown();
		}
		if ( $items && typeof $items.updateOrderDropdown === 'function' ) {
			$items.updateOrderDropdown();
		}
	}

	function refreshSortable() {
		if ( state.$menu.hasClass( 'ui-sortable' ) ) {
			state.$menu.sortable( 'refresh' );
		}
	}

	function showItemStatus( $item, message, type ) {
		const statusType = type || 'error';
		if ( statusType === 'success' ) {
			clearItemError( $item );
		} else {
			setItemError( $item, message );
		}
		showAdminNotice( message, statusType );
	}

	function showItemsError( $items, message ) {
		$items.each( function () {
			setItemError( $( this ), message );
		} );
		showAdminNotice( message, 'error' );
		speak( message, 'assertive' );
	}

	function setItemError( $item ) {
		if ( ! $item || ! $item.length ) {
			return;
		}
		$item.addClass( 'kodlo-menu-toolkit-error' );
	}

	function clearItemError( $item ) {
		if ( ! $item || ! $item.length ) {
			return;
		}
		$item.removeClass( 'kodlo-menu-toolkit-error' );
	}

	function showAdminNotice( message, type ) {
		const noticeType = type === 'success' ? 'success' : type === 'warning' ? 'warning' : 'error';
		$( '.kodlo-menu-toolkit-runtime-notice' ).remove();
		const $notice = $( '<div>', {
			class: 'notice notice-' + noticeType + ' is-dismissible kodlo-menu-toolkit-runtime-notice',
			role: noticeType === 'error' ? 'alert' : 'status',
		} ).append( $( '<p>', { text: message } ) );
		const $headerEnd = $( '#wpbody-content .wrap .wp-header-end' ).first();
		if ( $headerEnd.length ) {
			$notice.insertAfter( $headerEnd );
		} else {
			$( '#wpbody-content .wrap' ).first().prepend( $notice );
		}
		$document.trigger( 'wp-notice-added' );
	}

	function highlight( $element ) {
		$element.removeClass( 'kodlo-menu-toolkit-highlight' );
		window.requestAnimationFrame( function () {
			$element.addClass( 'kodlo-menu-toolkit-highlight' );
			window.setTimeout( function () {
				$element.removeClass( 'kodlo-menu-toolkit-highlight' );
			}, 900 );
		} );
	}

	function speak( message, priority ) {
		if ( wpObject.a11y && typeof wpObject.a11y.speak === 'function' ) {
			wpObject.a11y.speak( String( message ), priority || 'polite' );
		}
	}

	function focusWithoutScroll( element ) {
		if ( ! element || typeof element.focus !== 'function' ) {
			return;
		}
		try {
			element.focus( { preventScroll: true } );
		} catch ( error ) {
			element.focus();
		}
	}

	function responseMessage( response, fallback ) {
		return response && response.data && response.data.message ? String( response.data.message ) : fallback;
	}

	function ajaxErrorMessage( xhr, fallback ) {
		if ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) {
			return String( xhr.responseJSON.data.message );
		}
		return fallback;
	}
} )( jQuery, window.wp, window.kodloMenuToolkit || {} );
