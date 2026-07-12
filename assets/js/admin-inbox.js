( function () {
	function ensureMenuId( menu ) {
		if ( ! menu.dataset.notesyncMenuId ) {
			menu.dataset.notesyncMenuId =
				'notesync-menu-' + Math.random().toString( 36 ).slice( 2 );
		}

		return menu.dataset.notesyncMenuId;
	}

	function portalPanel( menu, panel ) {
		if ( panel.parentElement === document.body ) {
			return;
		}

		ensureMenuId( menu );

		const placeholder = document.createComment( 'notesync-menu-panel' );
		panel.parentNode.insertBefore( placeholder, panel );
		menu._panelPlaceholder = placeholder;
		document.body.appendChild( panel );
		menu._portaledPanel = panel;
	}

	function restorePanel( menu ) {
		const panel = menu._portaledPanel;

		if ( ! panel || ! menu._panelPlaceholder || ! menu._panelPlaceholder.parentNode ) {
			return;
		}

		menu._panelPlaceholder.parentNode.insertBefore( panel, menu._panelPlaceholder );
		menu._panelPlaceholder.remove();
		menu._panelPlaceholder = null;
		menu._portaledPanel = null;
	}

	function getMenuPanel( menu, panelSelector ) {
		return menu._portaledPanel || menu.querySelector( panelSelector );
	}

	function positionDropdownPanel( menu, panel, trigger, options ) {
		const placement = options && options.placement ? options.placement : 'above';

		portalPanel( menu, panel );

		panel.style.position = 'fixed';
		panel.style.visibility = 'hidden';
		panel.style.top = '0';
		panel.style.left = '0';
		panel.style.right = 'auto';
		panel.style.bottom = 'auto';
		panel.style.zIndex = '100002';

		const panelHeight = panel.offsetHeight;
		const panelWidth = panel.offsetWidth;
		const triggerRect = trigger.getBoundingClientRect();
		const gap = 8;
		const viewportPadding = 8;

		let top =
			placement === 'below'
				? triggerRect.bottom + gap
				: triggerRect.top - panelHeight - gap;
		let left = triggerRect.right - panelWidth;

		top = Math.max(
			viewportPadding,
			Math.min( top, window.innerHeight - panelHeight - viewportPadding )
		);
		left = Math.max(
			viewportPadding,
			Math.min( left, window.innerWidth - panelWidth - viewportPadding )
		);

		panel.style.top = `${ top }px`;
		panel.style.left = `${ left }px`;
		panel.style.visibility = '';
	}

	function resetDropdownMenu( menu, panelSelector ) {
		const panel = getMenuPanel( menu, panelSelector );

		if ( panel ) {
			panel.removeAttribute( 'style' );
		}

		restorePanel( menu );
	}

	function resetMenuPanel( menu ) {
		resetDropdownMenu( menu, '.notesync-card-menu__panel' );
	}

	function positionMenuPanel( menu ) {
		const panel = getMenuPanel( menu, '.notesync-card-menu__panel' );
		const trigger = menu.querySelector( '.notesync-card-menu__trigger' );

		if ( ! panel || ! trigger ) {
			return;
		}

		positionDropdownPanel( menu, panel, trigger, { placement: 'above' } );
	}

	function positionColumnMenuPanel( menu ) {
		const panel = getMenuPanel( menu, '.notesync-column-menu__panel' );
		const trigger = menu.querySelector( '.notesync-column-menu__trigger' );

		if ( ! panel || ! trigger ) {
			return;
		}

		const columnEl = menu.closest( '.notesync-board-column[data-column-id]' );

		if ( columnEl ) {
			panel.dataset.notesyncColumnId = columnEl.dataset.columnId || '';
		}

		positionDropdownPanel( menu, panel, trigger, { placement: 'below' } );
	}

	function resetColumnMenuPanel( menu ) {
		resetDropdownMenu( menu, '.notesync-column-menu__panel' );
	}

	function getMenuCard( menu ) {
		return menu.closest(
			'.notesync-ticket-card, .notesync-archive-card, .notesync-board-card'
		);
	}

	function closeCardMenus( exceptMenu ) {
		document.querySelectorAll( '.notesync-card-menu[open]' ).forEach( function ( menu ) {
			if ( menu === exceptMenu ) {
				return;
			}

			menu.removeAttribute( 'open' );
			resetMenuPanel( menu );

			const card = getMenuCard( menu );

			if ( card ) {
				card.classList.remove( 'is-menu-open' );
			}
		} );
	}

	function closeColumnMenus( exceptMenu ) {
		document.querySelectorAll( '.notesync-column-menu[open]' ).forEach( function ( menu ) {
			if ( menu === exceptMenu ) {
				return;
			}

			menu.removeAttribute( 'open' );
			resetColumnMenuPanel( menu );
		} );
	}

	function isClickInsideMenu( menu, panel, target ) {
		return menu.contains( target ) || ( panel && panel.contains( target ) );
	}

	function syncOpenMenus() {
		document.querySelectorAll( '.notesync-card-menu[open]' ).forEach( positionMenuPanel );
		document
			.querySelectorAll( '.notesync-column-menu[open]' )
			.forEach( positionColumnMenuPanel );
	}

	document.addEventListener( 'click', function ( event ) {
		document.querySelectorAll( '.notesync-card-menu[open]' ).forEach( function ( menu ) {
			const panel = getMenuPanel( menu, '.notesync-card-menu__panel' );

			if ( isClickInsideMenu( menu, panel, event.target ) ) {
				return;
			}

			menu.removeAttribute( 'open' );
			resetMenuPanel( menu );

			const card = getMenuCard( menu );

			if ( card ) {
				card.classList.remove( 'is-menu-open' );
			}
		} );

		document.querySelectorAll( '.notesync-column-menu[open]' ).forEach( function ( menu ) {
			const panel = getMenuPanel( menu, '.notesync-column-menu__panel' );

			if ( isClickInsideMenu( menu, panel, event.target ) ) {
				return;
			}

			menu.removeAttribute( 'open' );
			resetColumnMenuPanel( menu );
		} );
	} );

	document.querySelectorAll( '.notesync-card-menu' ).forEach( function ( menu ) {
		menu.addEventListener( 'toggle', function () {
			const card = getMenuCard( menu );

			if ( card ) {
				card.classList.toggle( 'is-menu-open', menu.open );
			}

			if ( menu.open ) {
				closeColumnMenus();
				positionMenuPanel( menu );
				closeCardMenus( menu );
				return;
			}

			resetMenuPanel( menu );
		} );
	} );

	document.querySelectorAll( '.notesync-column-menu' ).forEach( function ( menu ) {
		menu.addEventListener( 'toggle', function () {
			if ( menu.open ) {
				closeCardMenus();
				positionColumnMenuPanel( menu );
				closeColumnMenus( menu );
				return;
			}

			resetColumnMenuPanel( menu );
		} );
	} );

	document
		.querySelectorAll( '.notesync-card-menu__trigger, .notesync-column-menu__trigger' )
		.forEach( function ( trigger ) {
			trigger.addEventListener( 'mousedown', function ( event ) {
				event.stopPropagation();
			} );

			trigger.addEventListener( 'click', function ( event ) {
				event.stopPropagation();
			} );
		} );

	window.addEventListener( 'resize', syncOpenMenus );
	window.addEventListener( 'scroll', syncOpenMenus, true );
	window.addEventListener( 'resize', syncOpenTargetPicker );
	window.addEventListener( 'scroll', syncOpenTargetPicker, true );

	document.querySelectorAll( '.notesync-task-list-toggle' ).forEach( function ( toggle ) {
		toggle.addEventListener( 'click', function () {
			const listId = toggle.getAttribute( 'aria-controls' );
			const list = listId ? document.getElementById( listId ) : null;

			if ( ! list ) {
				return;
			}

			const isOpen = toggle.getAttribute( 'aria-expanded' ) === 'true';
			const labelOpen = toggle.getAttribute( 'data-label-open' ) || 'Open Task List';
			const labelClose = toggle.getAttribute( 'data-label-close' ) || 'Close Task List';

			if ( isOpen ) {
				list.setAttribute( 'hidden', '' );
				toggle.setAttribute( 'aria-expanded', 'false' );
				toggle.textContent = labelOpen;
				return;
			}

			list.removeAttribute( 'hidden' );
			toggle.setAttribute( 'aria-expanded', 'true' );
			toggle.textContent = labelClose;
		} );
	} );

	const inboxConfig = window.notesyncInbox || {};
	const inboxStrings = inboxConfig.strings || {};
	let activePicker = null;
	let activePickerTrigger = null;
	let searchTimer = 0;
	let activeTicketDetailPayload = null;

	function mergeTicketDetailPayload( previous, incoming ) {
		if ( ! incoming ) {
			return previous;
		}

		if ( ! previous ) {
			return incoming;
		}

		const merged = { ...incoming };
		const fields = [
			'target_title',
			'action_url',
			'action_label',
			'error_message',
			'description',
			'is_archived',
			'can_assign_target',
			'can_toggle_tasks',
			'can_edit_tasks',
			'progress_percent',
		];

		fields.forEach( function ( field ) {
			const incomingValue = merged[ field ];
			const previousValue = previous[ field ];
			const incomingMissing = incomingValue === undefined || incomingValue === null || incomingValue === '';

			if ( incomingMissing && previousValue !== undefined && previousValue !== null && previousValue !== '' ) {
				merged[ field ] = previousValue;
			}
		} );

		if ( ( ! merged.target_title || merged.target_title === '' ) && previous.target_title ) {
			merged.target_title = previous.target_title;
		}

		return merged;
	}

	function portalTargetPicker( picker ) {
		if ( ! picker || picker.parentElement === document.body ) {
			return;
		}

		const placeholder = document.createComment( 'notesync-target-picker' );
		picker.parentNode.insertBefore( placeholder, picker );
		picker._placeholder = placeholder;
		document.body.appendChild( picker );
	}

	function restoreTargetPicker( picker ) {
		if ( ! picker || ! picker._placeholder || ! picker._placeholder.parentNode ) {
			return;
		}

		picker._placeholder.parentNode.insertBefore( picker, picker._placeholder );
		picker._placeholder.remove();
		picker._placeholder = null;
		picker.removeAttribute( 'style' );
	}

	function positionTargetPicker( picker, trigger ) {
		if ( ! picker || ! trigger ) {
			return;
		}

		portalTargetPicker( picker );

		picker.style.position = 'fixed';
		picker.style.zIndex = '100003';
		picker.style.marginTop = '0';
		picker.style.visibility = 'hidden';
		picker.style.top = '0';
		picker.style.left = '0';

		const panelWidth = picker.offsetWidth;
		const panelHeight = picker.offsetHeight;
		const triggerRect = trigger.getBoundingClientRect();
		const gap = 6;
		const viewportPadding = 8;

		let top = triggerRect.bottom + gap;
		let left = triggerRect.left;

		if ( top + panelHeight > window.innerHeight - viewportPadding ) {
			const above = triggerRect.top - panelHeight - gap;

			if ( above >= viewportPadding ) {
				top = above;
			}
		}

		top = Math.max(
			viewportPadding,
			Math.min( top, window.innerHeight - panelHeight - viewportPadding )
		);
		left = Math.max(
			viewportPadding,
			Math.min( left, window.innerWidth - panelWidth - viewportPadding )
		);

		picker.style.top = `${ top }px`;
		picker.style.left = `${ left }px`;
		picker.style.visibility = '';
	}

	function syncOpenTargetPicker() {
		if ( ! activePicker || ! activePickerTrigger || activePicker.hasAttribute( 'hidden' ) ) {
			return;
		}

		positionTargetPicker( activePicker, activePickerTrigger );
	}

	function getTargetPickerTrigger( picker ) {
		if ( activePicker === picker && activePickerTrigger ) {
			return activePickerTrigger;
		}

		const card = document.querySelector(
			`.notesync-ticket-card[data-ticket-id="${ picker.dataset.ticketId || '' }"]`
		);

		return card ? card.querySelector( '.notesync-target-assign-trigger' ) : null;
	}

	function inboxRestUrl( path ) {
		const base = String( inboxConfig.restUrl || '' ).replace( /\/?$/, '/' );
		const cleanPath = String( path || '' ).replace( /^\//, '' ).replace( /\/$/, '' );

		return cleanPath ? `${ base }${ cleanPath }/` : base;
	}

	async function parseRestError( response ) {
		try {
			const payload = await response.json();

			if ( payload && payload.message ) {
				return String( payload.message );
			}
		} catch ( parseError ) {
			// Ignore invalid JSON error bodies.
		}

		return '';
	}

	async function saveBoardColumns( columns, options = {} ) {
		if ( ! inboxConfig.restUrl || ! inboxConfig.canManage ) {
			return false;
		}

		const response = await fetch( inboxRestUrl( 'board/columns' ), {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': inboxConfig.nonce || '',
			},
			body: JSON.stringify( { columns } ),
		} );

		if ( ! response.ok ) {
			if ( ! options.silent ) {
				const message = await parseRestError( response );
				window.alert( message || inboxStrings.columnSaveError || 'Could not save board columns.' );
			}

			return false;
		}

		if ( options.reload ) {
			window.location.reload();
		}

		return true;
	}

	function getBoardColumnsFromDom() {
		const board = document.getElementById( 'notesync-board' );

		if ( ! board ) {
			return Array.isArray( inboxConfig.columns ) ? inboxConfig.columns.slice() : [];
		}

		return Array.from( board.querySelectorAll( '.notesync-board-column[data-column-id]' ) ).map( function ( columnEl, index ) {
			const titleEl = columnEl.querySelector( '[data-column-title]' );

			return {
				id: columnEl.dataset.columnId || `col_${ index }`,
				title: titleEl ? titleEl.textContent.trim() : '',
				order: index,
			};
		} );
	}

	function updateBoardColumnCounts() {
		document.querySelectorAll( '.notesync-board-column[data-column-id]' ).forEach( function ( boardColumn ) {
			const countEl = boardColumn.querySelector( '.notesync-board-column__count' );
			const cards = boardColumn.querySelectorAll( '.notesync-board-card' );

			if ( countEl ) {
				countEl.textContent = String( cards.length );
			}
		} );
	}

	function closeTargetPicker( picker ) {
		if ( ! picker ) {
			return;
		}

		picker.setAttribute( 'hidden', '' );

		const trigger = getTargetPickerTrigger( picker );

		if ( trigger ) {
			trigger.setAttribute( 'aria-expanded', 'false' );
		}

		restoreTargetPicker( picker );

		if ( activePicker === picker ) {
			activePicker = null;
			activePickerTrigger = null;
		}
	}

	function closeAllTargetPickers( except ) {
		document.querySelectorAll( '.notesync-target-picker:not([hidden])' ).forEach( function ( picker ) {
			if ( picker !== except ) {
				closeTargetPicker( picker );
			}
		} );
	}

	function renderTargetGroups( container, groups, selectedId ) {
		container.textContent = '';

		if ( ! groups.length ) {
			const empty = document.createElement( 'p' );
			empty.className = 'notesync-target-picker__message';
			empty.textContent = inboxStrings.empty || 'No matching posts.';
			container.appendChild( empty );
			return;
		}

		groups.forEach( function ( group ) {
			if ( ! group.items || ! group.items.length ) {
				return;
			}

			const wrap = document.createElement( 'div' );
			wrap.className = 'notesync-target-picker__group';

			const label = document.createElement( 'p' );
			label.className = 'notesync-target-picker__group-label';
			label.textContent = group.label || group.post_type || '';
			wrap.appendChild( label );

			const list = document.createElement( 'ul' );
			list.className = 'notesync-target-picker__list';

			group.items.forEach( function ( item ) {
				const li = document.createElement( 'li' );
				const button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'notesync-target-picker__option';
				button.dataset.targetId = String( item.id );

				if ( Number( selectedId ) === Number( item.id ) ) {
					button.classList.add( 'is-selected' );
				}

				const title = document.createElement( 'span' );
				title.className = 'notesync-target-picker__option-title';
				title.textContent = item.title || '';

				const status = document.createElement( 'span' );
				status.className = 'notesync-target-picker__option-status';
				status.textContent = item.status || '';

				button.appendChild( title );
				button.appendChild( status );
				li.appendChild( button );
				list.appendChild( li );
			} );

			wrap.appendChild( list );
			container.appendChild( wrap );
		} );
	}

	async function loadTargetGroups( picker, search ) {
		const isPreview = picker.dataset.previewMode === '1';
		const ticketId = picker.dataset.ticketId;
		const results = picker.querySelector( '.notesync-target-picker__results' );
		const trigger = getTargetPickerTrigger( picker );
		const selectedId = trigger ? trigger.dataset.targetId : '0';

		if ( ! results || ! inboxConfig.restUrl ) {
			return;
		}

		if ( ! isPreview && ! ticketId ) {
			return;
		}

		results.textContent = '';
		const loading = document.createElement( 'p' );
		loading.className = 'notesync-target-picker__message';
		loading.textContent = inboxStrings.loading || 'Loading…';
		results.appendChild( loading );

		const url = isPreview
			? new URL( inboxRestUrl( 'board/targets' ), window.location.origin )
			: new URL( inboxRestUrl( `tickets/${ ticketId }/targets` ), window.location.origin );

		if ( search ) {
			url.searchParams.set( 'search', search );
		}

		try {
			const response = await fetch( url.toString(), {
				headers: {
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
			} );

			if ( ! response.ok ) {
				throw new Error( 'load_failed' );
			}

			const payload = await response.json();
			renderTargetGroups( results, payload.groups || [], selectedId );

			if ( Number( selectedId ) > 0 && ! search ) {
				const clear = document.createElement( 'button' );
				clear.type = 'button';
				clear.className = 'notesync-target-picker__clear';
				clear.textContent = inboxStrings.clearTarget || 'Clear assignment';
				clear.addEventListener( 'click', function () {
					if ( isPreview ) {
						assignPreviewTarget( picker, 0, '' );
						return;
					}

					assignTicketTarget( picker, 0 );
				} );
				results.appendChild( clear );
			}
		} catch ( error ) {
			results.textContent = '';
			const message = document.createElement( 'p' );
			message.className = 'notesync-target-picker__message';
			message.textContent = inboxStrings.loadError || 'Could not load posts.';
			results.appendChild( message );
		}
	}

	function getBoardCardByTicketId( ticketId ) {
		if ( ! ticketId ) {
			return null;
		}

		return document.querySelector( `.notesync-board-card[data-ticket-id="${ ticketId }"]` );
	}

	function updateBoardTargetPill( card, payload ) {
		const pill = card.querySelector( '.notesync-board-card__page-pill' );

		if ( ! pill ) {
			return;
		}

		const targetId = Number( payload.target_id || 0 );
		const unassignedLabel = inboxStrings.pageUnassigned || inboxStrings.unassigned || 'Unassigned';

		pill.textContent = targetId > 0 ? ( payload.target_title || '' ) : unassignedLabel;
		pill.classList.toggle( 'is-muted', targetId <= 0 );

		if ( pill.classList.contains( 'notesync-target-assign-trigger' ) ) {
			pill.dataset.targetId = String( targetId );
		}
	}

	function updateModalTargetPill( payload ) {
		const pill = document.getElementById( 'notesync-ticket-detail-page-pill' );

		if ( ! pill || pill.hidden ) {
			return;
		}

		const targetId = Number( payload.target_id || 0 );
		const unassignedLabel = inboxStrings.pageUnassigned || inboxStrings.unassigned || 'Unassigned';

		pill.textContent = targetId > 0 ? ( payload.target_title || '' ) : unassignedLabel;
		pill.classList.toggle( 'is-muted', targetId <= 0 );
		pill.dataset.targetId = String( targetId );
	}

	function updateTicketDetailModalChrome( payload ) {
		updateModalTargetPill( payload );

		const completed = Number( payload.completed || 0 );
		const total = Number( payload.total || ( payload.tasks || [] ).length );
		const tasksCount = document.getElementById( 'notesync-ticket-detail-tasks-count' );
		const actionEl = document.getElementById( 'notesync-ticket-detail-action' );
		const errorEl = document.getElementById( 'notesync-ticket-detail-error' );
		const detailCard = document.getElementById( 'notesync-ticket-detail-card' );

		if ( tasksCount ) {
			tasksCount.textContent = total > 0 ? `${ completed } / ${ total }` : ( inboxStrings.noTasksYet || 'No tasks yet' );
		}

		if ( actionEl ) {
			const targetId = Number( payload.target_id || 0 );

			if ( targetId > 0 && payload.action_url && payload.action_label ) {
				actionEl.hidden = false;
				actionEl.href = payload.action_url;
				actionEl.textContent = payload.action_label;
			} else {
				actionEl.hidden = true;
				actionEl.removeAttribute( 'href' );
				actionEl.textContent = '';
			}
		}

		if ( errorEl ) {
			const errorMessage = String( payload.error_message || '' ).trim();

			if ( errorMessage ) {
				errorEl.hidden = false;
				errorEl.textContent = errorMessage;
			} else {
				errorEl.hidden = true;
				errorEl.textContent = '';
			}
		}

		if ( detailCard ) {
			const allDone = total > 0 && completed >= total;

			detailCard.classList.toggle( 'is-complete', allDone );
			detailCard.classList.toggle( 'is-incomplete', ! allDone );
			detailCard.classList.toggle( 'is-archived', !! payload.is_archived );
		}
	}

	function updateTicketTargetUi( card, payload ) {
		const ticketId = card.dataset.ticketId || card.querySelector( '[data-ticket-id]' )?.dataset.ticketId;
		const boardCard = card.classList.contains( 'notesync-board-card' )
			? card
			: getBoardCardByTicketId( ticketId );

		if ( boardCard ) {
			updateBoardTargetPill( boardCard, payload );
		}

		const detailCard = document.getElementById( 'notesync-ticket-detail-card' );

		if ( detailCard && ticketId && detailCard.dataset.ticketId === String( ticketId ) ) {
			updateTicketDetailModalChrome( payload );
		}

		const targetWrap = card.querySelector( '.notesync-ticket-card__target' );
		const targetValue = card.querySelector( '.notesync-ticket-card__target-value' );
		const trigger = card.querySelector( '.notesync-target-assign-trigger' );
		const actions = card.querySelector( '.notesync-ticket-card__actions' );
		const targetId = Number( payload.target_id || 0 );

		if ( targetWrap && targetValue ) {
			if ( targetId > 0 ) {
				targetWrap.classList.remove( 'is-muted' );
				targetValue.textContent = payload.target_title || '';
			} else {
				targetWrap.classList.add( 'is-muted' );
				targetValue.innerHTML = `<em>${ inboxStrings.unassigned || 'Unassigned' }</em>`;
			}
		}

		if ( trigger && ! trigger.classList.contains( 'notesync-board-card__page-pill' ) ) {
			trigger.dataset.targetId = String( targetId );
			trigger.textContent = targetId > 0
				? ( inboxStrings.reassign || 'Reassign' )
				: ( inboxStrings.assign || 'Assign' );
		}

		if ( ! actions ) {
			return;
		}

		const existingPrimary = actions.querySelector( '.notesync-inbox-btn--primary[href]' );

		if ( targetId > 0 && payload.action_url && payload.action_label ) {
			if ( existingPrimary ) {
				existingPrimary.href = payload.action_url;
				existingPrimary.textContent = payload.action_label;
				return;
			}

			const link = document.createElement( 'a' );
			link.className = 'notesync-inbox-btn notesync-inbox-btn--primary';
			link.href = payload.action_url;
			link.textContent = payload.action_label;
			actions.prepend( link );
			return;
		}

		if ( existingPrimary ) {
			existingPrimary.remove();
		}
	}

	async function assignTicketTarget( picker, targetId ) {
		const ticketId = picker.dataset.ticketId;
		const card =
			getBoardCardByTicketId( ticketId ) ||
			document.querySelector( `.notesync-ticket-card[data-ticket-id="${ ticketId }"]` );

		if ( ! ticketId || ! card || ! inboxConfig.restUrl ) {
			return;
		}

		try {
			const response = await fetch( inboxRestUrl( `tickets/${ ticketId }/target` ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( { target_id: targetId } ),
			} );

			if ( ! response.ok ) {
				throw new Error( 'save_failed' );
			}

			const payload = await response.json();
			updateTicketTargetUi( card, payload );
			closeTargetPicker( picker );
		} catch ( error ) {
			window.alert( inboxStrings.saveError || 'Could not assign that post.' );
		}
	}

	function updatePreviewTargetPill( pill, targetId, targetTitle ) {
		if ( ! pill ) {
			return;
		}

		const unassignedLabel = inboxStrings.pageUnassigned || inboxStrings.unassigned || 'Unassigned';

		pill.textContent = targetId > 0 ? targetTitle : unassignedLabel;
		pill.classList.toggle( 'is-muted', targetId <= 0 );
		pill.dataset.targetId = String( targetId );
	}

	function syncPreviewTicketTarget( previewId, targetId, targetTitle ) {
		if ( ! autoTicketsPreview || ! Array.isArray( autoTicketsPreview.tickets ) ) {
			return;
		}

		autoTicketsPreview.tickets.forEach( function ( ticket ) {
			if ( ticket.preview_id !== previewId ) {
				return;
			}

			ticket.target_id = targetId > 0 ? targetId : null;
			ticket.target_title = targetId > 0 ? targetTitle : '';
			ticket.target_label = targetId > 0 ? targetTitle : ticket.target_label || '';

			if ( ticket.resolution && typeof ticket.resolution === 'object' ) {
				ticket.resolution.target_id = targetId > 0 ? targetId : null;

				if ( targetId > 0 && targetTitle ) {
					ticket.resolution.target_label = targetTitle;
				}
			}
		} );
	}

	function assignPreviewTarget( picker, targetId, targetTitle ) {
		const previewId = picker.dataset.previewId || '';

		if ( previewId === 'add-ticket' ) {
			const pill = document.getElementById( 'notesync-add-ticket-target-pill' );

			addTicketTargetId = targetId;
			addTicketTargetTitle = targetId > 0 ? targetTitle : '';
			updatePreviewTargetPill( pill, targetId, targetTitle );
			closeTargetPicker( picker );
			return;
		}

		if ( ! previewId ) {
			return;
		}

		const pill = document.querySelector(
			`.notesync-preview-assign-trigger[data-preview-id="${ previewId }"]`
		);

		updatePreviewTargetPill( pill, targetId, targetTitle );
		syncPreviewTicketTarget( previewId, targetId, targetTitle );
		closeTargetPicker( picker );
	}

	function openTargetPicker( trigger, picker ) {
		if ( ! trigger || ! picker ) {
			return;
		}

		const isOpen = trigger.getAttribute( 'aria-expanded' ) === 'true';

		if ( isOpen ) {
			closeTargetPicker( picker );
			return;
		}

		closeAllTargetPickers( picker );
		picker.removeAttribute( 'hidden' );
		activePicker = picker;
		activePickerTrigger = trigger;
		trigger.setAttribute( 'aria-expanded', 'true' );
		positionTargetPicker( picker, trigger );

		const search = picker.querySelector( '.notesync-target-picker__search' );

		if ( search ) {
			search.value = '';
			search.focus();
		}

		loadTargetGroups( picker, '' );
	}

	document.querySelectorAll( '.notesync-target-assign-trigger' ).forEach( function ( trigger ) {
		trigger.addEventListener( 'click', function ( event ) {
			event.stopPropagation();

			const pickerId = trigger.getAttribute( 'aria-controls' );
			const picker = pickerId ? document.getElementById( pickerId ) : null;

			if ( ! picker ) {
				return;
			}

			openTargetPicker( trigger, picker );
		} );
	} );

	document.querySelectorAll( '.notesync-target-picker' ).forEach( function ( picker ) {
		const search = picker.querySelector( '.notesync-target-picker__search' );
		const results = picker.querySelector( '.notesync-target-picker__results' );

		if ( search ) {
			search.addEventListener( 'input', function () {
				window.clearTimeout( searchTimer );
				searchTimer = window.setTimeout( function () {
					loadTargetGroups( picker, search.value.trim() );
				}, 250 );
			} );
		}

		if ( results ) {
			results.addEventListener( 'click', function ( event ) {
				const option = event.target.closest( '.notesync-target-picker__option' );

				if ( ! option ) {
					return;
				}

				if ( picker.dataset.previewMode === '1' ) {
					const titleEl = option.querySelector( '.notesync-target-picker__option-title' );
					const targetTitle = titleEl ? titleEl.textContent.trim() : '';

					assignPreviewTarget( picker, Number( option.dataset.targetId || 0 ), targetTitle );
					return;
				}

				assignTicketTarget( picker, Number( option.dataset.targetId || 0 ) );
			} );
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		if ( event.target.closest( '.notesync-target-picker, .notesync-target-assign-trigger' ) ) {
			return;
		}

		closeAllTargetPickers();
	} );

	function setTaskMark( mark, completed ) {
		if ( ! mark ) {
			return;
		}

		mark.textContent = completed ? '\u2713' : '\u25CB';
	}

	function escapeHtml( text ) {
		const div = document.createElement( 'div' );
		div.textContent = text;
		return div.innerHTML;
	}

	function updateBoardCardTaskMeta( card, completed, total ) {
		const percent = total > 0 ? Math.round( ( completed / total ) * 100 ) : 0;
		const metaTasks = card.querySelector( '.notesync-board-card__tasks' );

		if ( metaTasks ) {
			if ( total > 0 ) {
				metaTasks.textContent = `${ completed }/${ total }`;
				metaTasks.hidden = false;
			} else {
				metaTasks.textContent = '';
				metaTasks.hidden = true;
			}
		}

		let bar = card.querySelector( '.notesync-board-card__bar' );
		const body = card.querySelector( '.notesync-board-card__body' );
		let footer = card.querySelector( '.notesync-board-card__footer' );

		if ( total > 0 ) {
			if ( ! footer && body ) {
				footer = document.createElement( 'div' );
				footer.className = 'notesync-board-card__footer';
				body.appendChild( footer );
			}

			if ( footer && ! metaTasks ) {
				const tasksSpan = document.createElement( 'span' );
				tasksSpan.className = 'notesync-board-card__tasks';
				tasksSpan.textContent = `${ completed }/${ total }`;
				footer.prepend( tasksSpan );
			}

			if ( ! bar ) {
				bar = document.createElement( 'div' );
				bar.className = 'notesync-board-card__bar';
				bar.setAttribute( 'role', 'progressbar' );
				bar.setAttribute( 'aria-valuemin', '0' );
				bar.setAttribute( 'aria-valuemax', '100' );
				bar.setAttribute( 'aria-label', inboxStrings.tasksLabel || 'Task progress' );
				bar.innerHTML = '<span></span>';

				if ( footer ) {
					footer.appendChild( bar );
				} else if ( body ) {
					body.appendChild( bar );
				}
			}

			const fill = bar.querySelector( 'span' );

			if ( fill ) {
				fill.style.width = `${ percent }%`;
			}

			bar.setAttribute( 'aria-valuenow', String( percent ) );
		} else {
			if ( bar ) {
				bar.remove();
			}

			if ( footer ) {
				footer.remove();
			}
		}

		const hint = card.querySelector( '.notesync-board-card__hint' );

		if ( hint && hint.textContent === ( inboxStrings.noTasksYet || 'No tasks yet' ) && total > 0 ) {
			hint.remove();
		}
	}

	function buildTaskChecklistItem( task, loopIndex, canEdit, canToggle ) {
		const intent = String( task.intent || '' );
		const value = String( task.value || '' );
		const isCompleted = !! task.completed;
		const showValue = value && value !== intent;
		const taskIndex = task.index !== undefined ? task.index : loopIndex;
		const item = document.createElement( 'li' );

		item.className = 'notesync-task-checklist__item' + ( isCompleted ? ' is-completed' : '' );
		item.dataset.taskIndex = String( taskIndex );

		if ( canToggle && intent ) {
			const toggle = document.createElement( 'button' );
			toggle.type = 'button';
			toggle.className = 'notesync-task-checklist__toggle';
			toggle.setAttribute( 'aria-pressed', isCompleted ? 'true' : 'false' );
			toggle.setAttribute( 'aria-label', intent );
			toggle.innerHTML = `<span class="notesync-task-checklist__mark" aria-hidden="true">${ isCompleted ? '\u2713' : '\u25CB' }</span>`;
			item.appendChild( toggle );
		} else {
			const mark = document.createElement( 'span' );
			mark.className = 'notesync-task-checklist__mark';
			mark.setAttribute( 'aria-hidden', 'true' );
			mark.textContent = isCompleted ? '\u2713' : '\u25CB';
			item.appendChild( mark );
		}

		const text = document.createElement( 'span' );
		text.className = 'notesync-task-checklist__text';
		text.innerHTML =
			`<span class="notesync-task-checklist__intent">${ escapeHtml( intent ) }</span>` +
			( showValue ? `<span class="notesync-task-checklist__value">${ escapeHtml( value ) }</span>` : '' );
		item.appendChild( text );

		if ( canEdit ) {
			const editBtn = document.createElement( 'button' );
			editBtn.type = 'button';
			editBtn.className = 'notesync-task-checklist__edit';
			editBtn.dataset.notesyncEditTask = '';
			editBtn.setAttribute( 'aria-label', inboxStrings.editTask || 'Edit task' );
			editBtn.innerHTML = '&#9998;';
			item.appendChild( editBtn );

			const removeBtn = document.createElement( 'button' );
			removeBtn.type = 'button';
			removeBtn.className = 'notesync-task-checklist__remove';
			removeBtn.dataset.notesyncRemoveTask = '';
			removeBtn.setAttribute( 'aria-label', inboxStrings.removeTask || 'Remove task' );
			removeBtn.innerHTML = '&times;';
			item.appendChild( removeBtn );
		}

		return item;
	}

	function rebuildTaskChecklist( card, payload ) {
		const isDetailModal = card.id === 'notesync-ticket-detail-card';

		if ( isDetailModal ) {
			payload = mergeTicketDetailPayload( activeTicketDetailPayload, payload );
			activeTicketDetailPayload = payload;
		}

		const checklist = card.querySelector( '.notesync-ticket-card__checklist' );
		const list = checklist ? checklist.querySelector( '.notesync-task-checklist' ) : null;

		if ( ! checklist || ! list ) {
			updateTicketTaskUi( card, payload );
			return;
		}

		const tasks = payload.tasks || [];
		const completed = Number( payload.completed || 0 );
		const total = Number( payload.total || tasks.length );
		const canEdit = !! checklist.querySelector( '.notesync-task-checklist__editor' );
		const canToggle = list.classList.contains( 'is-interactive' );

		list.innerHTML = '';

		tasks.forEach( function ( task, loopIndex ) {
			list.appendChild( buildTaskChecklistItem( task, loopIndex, canEdit, canToggle ) );
		} );

		const ticketId = checklist.dataset.ticketId;
		const boardCard = card.classList.contains( 'notesync-board-card' )
			? card
			: getBoardCardByTicketId( ticketId );

		if ( boardCard ) {
			updateBoardCardTaskMeta( boardCard, completed, total );
		}

		const allDone = total > 0 && completed >= total;

		card.classList.toggle( 'is-complete', allDone );
		card.classList.toggle( 'is-incomplete', ! allDone );

		if ( boardCard && boardCard !== card ) {
			boardCard.classList.toggle( 'is-complete', allDone );
			boardCard.classList.toggle( 'is-incomplete', ! allDone );
		}

		const progressHeader = card.querySelector( '.notesync-task-progress__header strong' );
		const progressFill = card.querySelector( '.notesync-task-progress__fill' );

		if ( progressHeader ) {
			progressHeader.textContent = `${ completed } / ${ total }`;
		}

		if ( progressFill ) {
			progressFill.style.width = `${ total > 0 ? Math.round( ( completed / total ) * 100 ) : 0 }%`;
		}

		const main = card.querySelector( '.notesync-ticket-card__main' );
		let successNote = card.querySelector( '.notesync-ticket-card__note.is-success' );

		if ( allDone && ! isDetailModal ) {
			if ( ! successNote && main ) {
				successNote = document.createElement( 'p' );
				successNote.className = 'notesync-ticket-card__note is-success';
				const anchor =
					card.querySelector( '.notesync-target-picker' ) ||
					card.querySelector( '.notesync-ticket-card__aside' );
				main.insertBefore( successNote, anchor );
			}

			if ( successNote ) {
				successNote.textContent = inboxStrings.allTasksDone || 'All tasks completed';
			}
		} else if ( successNote ) {
			successNote.remove();
		}

		if ( isDetailModal ) {
			updateTicketDetailModalChrome( payload );
		}
	}

	function updateTicketTaskUi( card, payload ) {
		rebuildTaskChecklist( card, payload );
	}

	async function toggleInboxTask( button ) {
		const item = button.closest( '.notesync-task-checklist__item' );
		const checklist = button.closest( '.notesync-ticket-card__checklist' );
		const card = button.closest( '.notesync-ticket-card' );

		if ( ! item || ! checklist || ! card || ! inboxConfig.restUrl ) {
			return;
		}

		const ticketId = checklist.dataset.ticketId;
		const taskIndex = item.dataset.taskIndex;
		const completed = button.getAttribute( 'aria-pressed' ) !== 'true';

		if ( ! ticketId || taskIndex === undefined ) {
			return;
		}

		button.disabled = true;

		try {
			const response = await fetch( inboxRestUrl( `tickets/${ ticketId }/tasks/${ taskIndex }` ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( { completed } ),
			} );

			if ( ! response.ok ) {
				throw new Error( 'toggle_failed' );
			}

			const payload = await response.json();
			rebuildTaskChecklist( card, payload );
		} catch ( error ) {
			window.alert( inboxStrings.taskToggleError || 'Could not update that task.' );
		} finally {
			button.disabled = false;
		}
	}

	async function addTicketTask( form ) {
		const checklist = form.closest( '.notesync-ticket-card__checklist' );
		const card = form.closest( '.notesync-ticket-card' );
		const input = form.querySelector( '.notesync-task-checklist__add-input' );

		if ( ! checklist || ! card || ! input || ! inboxConfig.restUrl ) {
			return;
		}

		const intent = input.value.trim();

		if ( ! intent ) {
			return;
		}

		const ticketId = checklist.dataset.ticketId;

		try {
			const response = await fetch( inboxRestUrl( `tickets/${ ticketId }/tasks` ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( { intent } ),
			} );

			if ( ! response.ok ) {
				throw new Error( 'add_failed' );
			}

			const payload = await response.json();
			input.value = '';
			rebuildTaskChecklist( card, payload );
		} catch ( error ) {
			window.alert( inboxStrings.taskToggleError || 'Could not update that task.' );
		}
	}

	async function removeTicketTask( button ) {
		const item = button.closest( '.notesync-task-checklist__item' );
		const checklist = button.closest( '.notesync-ticket-card__checklist' );
		const card = button.closest( '.notesync-ticket-card' );

		if ( ! item || ! checklist || ! card || ! inboxConfig.restUrl ) {
			return;
		}

		const confirmMessage = inboxStrings.removeTaskConfirm || 'Remove this task?';

		if ( ! window.confirm( confirmMessage ) ) {
			return;
		}

		const ticketId = checklist.dataset.ticketId;
		const taskIndex = item.dataset.taskIndex;

		try {
			const response = await fetch( inboxRestUrl( `tickets/${ ticketId }/tasks/${ taskIndex }` ), {
				method: 'DELETE',
				headers: {
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
			} );

			if ( ! response.ok ) {
				throw new Error( 'remove_failed' );
			}

			const payload = await response.json();
			rebuildTaskChecklist( card, payload );
		} catch ( error ) {
			window.alert( inboxStrings.taskToggleError || 'Could not update that task.' );
		}
	}

	function startTaskEdit( button ) {
		const item = button.closest( '.notesync-task-checklist__item' );

		if ( ! item || item.classList.contains( 'is-editing' ) ) {
			return;
		}

		const intentEl = item.querySelector( '.notesync-task-checklist__intent' );
		const valueEl = item.querySelector( '.notesync-task-checklist__value' );
		const textWrap = item.querySelector( '.notesync-task-checklist__text' );

		if ( ! intentEl || ! textWrap ) {
			return;
		}

		const intent = intentEl.textContent || '';
		const value = valueEl ? valueEl.textContent || '' : '';
		const showValue = value && value !== intent;

		item.classList.add( 'is-editing' );
		item.dataset.taskIntent = intent;
		item.dataset.taskValue = value;
		textWrap.innerHTML = '';

		const form = document.createElement( 'form' );
		form.className = 'notesync-task-checklist__edit-form';
		form.dataset.notesyncSaveTask = '';

		const intentInput = document.createElement( 'input' );
		intentInput.type = 'text';
		intentInput.className = 'notesync-task-checklist__edit-input';
		intentInput.value = intent;
		intentInput.required = true;
		intentInput.setAttribute( 'aria-label', inboxStrings.newTaskPlaceholder || 'Task description' );
		form.appendChild( intentInput );

		if ( showValue ) {
			const valueInput = document.createElement( 'input' );
			valueInput.type = 'text';
			valueInput.className = 'notesync-task-checklist__edit-input notesync-task-checklist__edit-input--value';
			valueInput.value = value;
			valueInput.setAttribute( 'aria-label', inboxStrings.proposedValue || 'Proposed value' );
			form.appendChild( valueInput );
		}

		const actions = document.createElement( 'div' );
		actions.className = 'notesync-task-checklist__edit-actions';

		const saveBtn = document.createElement( 'button' );
		saveBtn.type = 'submit';
		saveBtn.className = 'notesync-inbox-btn notesync-inbox-btn--secondary notesync-inbox-btn--compact';
		saveBtn.textContent = inboxStrings.saveTask || 'Save';
		actions.appendChild( saveBtn );

		const cancelBtn = document.createElement( 'button' );
		cancelBtn.type = 'button';
		cancelBtn.className = 'notesync-inbox-btn notesync-inbox-btn--compact';
		cancelBtn.dataset.notesyncCancelTaskEdit = '';
		cancelBtn.textContent = inboxStrings.cancelTaskEdit || 'Cancel';
		actions.appendChild( cancelBtn );

		form.appendChild( actions );
		textWrap.appendChild( form );
		intentInput.focus();
		intentInput.select();
	}

	function cancelTaskEdit( button ) {
		const item = button.closest( '.notesync-task-checklist__item' );
		const checklist = button.closest( '.notesync-ticket-card__checklist' );

		if ( ! item || ! checklist ) {
			return;
		}

		const list = checklist.querySelector( '.notesync-task-checklist' );
		const canEdit = !! checklist.querySelector( '.notesync-task-checklist__editor' );
		const canToggle = list ? list.classList.contains( 'is-interactive' ) : false;
		const toggle = item.querySelector( '.notesync-task-checklist__toggle' );
		const task = {
			index: Number( item.dataset.taskIndex || 0 ),
			intent: item.dataset.taskIntent || '',
			value: item.dataset.taskValue || '',
			completed: toggle
				? toggle.getAttribute( 'aria-pressed' ) === 'true'
				: item.classList.contains( 'is-completed' ),
		};

		const replacement = buildTaskChecklistItem( task, task.index, canEdit, canToggle );
		item.replaceWith( replacement );
	}

	async function saveTicketTask( form ) {
		const item = form.closest( '.notesync-task-checklist__item' );
		const checklist = form.closest( '.notesync-ticket-card__checklist' );
		const card = form.closest( '.notesync-ticket-card' );
		const intentInput = form.querySelector( '.notesync-task-checklist__edit-input:not(.notesync-task-checklist__edit-input--value)' );
		const valueInput = form.querySelector( '.notesync-task-checklist__edit-input--value' );

		if ( ! item || ! checklist || ! card || ! intentInput || ! inboxConfig.restUrl ) {
			return;
		}

		const intent = intentInput.value.trim();

		if ( ! intent ) {
			intentInput.focus();
			return;
		}

		const ticketId = checklist.dataset.ticketId;
		const taskIndex = item.dataset.taskIndex;
		const body = { intent };

		if ( valueInput ) {
			body.value = valueInput.value.trim();
		}

		const saveButton = form.querySelector( 'button[type="submit"]' );

		if ( saveButton ) {
			saveButton.disabled = true;
		}

		try {
			const response = await fetch( inboxRestUrl( `tickets/${ ticketId }/tasks/${ taskIndex }` ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( body ),
			} );

			if ( ! response.ok ) {
				throw new Error( 'save_failed' );
			}

			const payload = await response.json();
			rebuildTaskChecklist( card, payload );
		} catch ( error ) {
			window.alert( inboxStrings.taskToggleError || 'Could not update that task.' );
		} finally {
			if ( saveButton ) {
				saveButton.disabled = false;
			}
		}
	}

	async function organizeTicketTasks( button ) {
		const checklist = button.closest( '.notesync-ticket-card__checklist' );
		const card = button.closest( '.notesync-ticket-card' );
		const textarea = checklist ? checklist.querySelector( '.notesync-task-checklist__organize-input' ) : null;

		if ( ! checklist || ! card || ! textarea || ! inboxConfig.restUrl ) {
			return;
		}

		if ( button.classList.contains( 'is-loading' ) ) {
			return;
		}

		const taskText = textarea.value.trim();

		if ( ! taskText ) {
			return;
		}

		const ticketId = checklist.dataset.ticketId;
		const defaultLabel = button.dataset.defaultLabel || inboxStrings.extractTasks || 'Extract tasks with AI';
		const isDetailModal = card.id === 'notesync-ticket-detail-card';

		button.disabled = true;
		button.classList.add( 'is-loading' );
		button.setAttribute( 'aria-busy', 'true' );
		textarea.disabled = true;

		try {
			const response = await fetch( inboxRestUrl( `board/tickets/${ ticketId }/organize` ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( { task_text: taskText } ),
			} );

			if ( ! response.ok ) {
				throw new Error( 'extract_failed' );
			}

			const payload = await response.json();
			textarea.value = '';

			if ( isDetailModal && Array.isArray( payload.tasks ) ) {
				showTicketExtractPreview( ticketId, payload.tasks );
				return;
			}

			if ( Array.isArray( payload.tasks ) && payload.tasks.length ) {
				const applyResponse = await fetch( inboxRestUrl( `board/tickets/${ ticketId }/organize` ), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': inboxConfig.nonce || '',
					},
					body: JSON.stringify( {
						apply: true,
						tasks: payload.tasks,
					} ),
				} );

				if ( ! applyResponse.ok ) {
					throw new Error( 'apply_failed' );
				}

				rebuildTaskChecklist( card, await applyResponse.json() );
				return;
			}

			rebuildTaskChecklist( card, payload );
		} catch ( error ) {
			window.alert( inboxStrings.extractTasksError || inboxStrings.organizeError || 'Could not extract tasks from those notes.' );
		} finally {
			button.disabled = false;
			button.classList.remove( 'is-loading' );
			button.removeAttribute( 'aria-busy' );
			textarea.disabled = false;
			button.textContent = defaultLabel;
		}
	}

	async function confirmTicketExtractPreview() {
		const rows = document.getElementById( 'notesync-ticket-detail-extract-rows' );
		const card = document.getElementById( 'notesync-ticket-detail-card' );
		const confirmButton = document.getElementById( 'notesync-ticket-detail-extract-confirm' );
		const tasks = collectTaskPreviewRows( rows );
		const ticketId = pendingExtractTicketId;

		if ( ! card || ! ticketId || ! tasks.length || ! inboxConfig.restUrl ) {
			return;
		}

		if ( confirmButton ) {
			confirmButton.disabled = true;
		}

		try {
			const response = await fetch( inboxRestUrl( `board/tickets/${ ticketId }/organize` ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( {
					apply: true,
					tasks,
				} ),
			} );

			if ( ! response.ok ) {
				throw new Error( 'apply_failed' );
			}

			const payload = await response.json();
			hideTicketExtractPreview();
			rebuildTaskChecklist( card, payload );
		} catch ( error ) {
			window.alert( inboxStrings.extractTasksError || inboxStrings.organizeError || 'Could not extract tasks from those notes.' );
		} finally {
			if ( confirmButton ) {
				confirmButton.disabled = false;
			}
		}
	}

	document.addEventListener( 'click', function ( event ) {
		const toggle = event.target.closest( '.notesync-task-checklist__toggle' );

		if ( ! toggle || toggle.disabled ) {
			return;
		}

		event.preventDefault();
		toggleInboxTask( toggle );
	} );

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target.closest( '[data-notesync-add-task]' );

		if ( ! form ) {
			return;
		}

		event.preventDefault();
		addTicketTask( form );
	} );

	document.addEventListener( 'click', function ( event ) {
		const removeButton = event.target.closest( '[data-notesync-remove-task]' );

		if ( ! removeButton ) {
			return;
		}

		event.preventDefault();
		removeTicketTask( removeButton );
	} );

	document.addEventListener( 'click', function ( event ) {
		const editButton = event.target.closest( '[data-notesync-edit-task]' );

		if ( ! editButton ) {
			return;
		}

		event.preventDefault();
		startTaskEdit( editButton );
	} );

	document.addEventListener( 'click', function ( event ) {
		const cancelButton = event.target.closest( '[data-notesync-cancel-task-edit]' );

		if ( ! cancelButton ) {
			return;
		}

		event.preventDefault();
		cancelTaskEdit( cancelButton );
	} );

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target.closest( '[data-notesync-save-task]' );

		if ( ! form ) {
			return;
		}

		event.preventDefault();
		saveTicketTask( form );
	} );

	document.addEventListener( 'click', function ( event ) {
		const organizeButton = event.target.closest( '[data-notesync-organize-tasks]' );

		if ( ! organizeButton || ! inboxStrings.aiReady ) {
			return;
		}

		event.preventDefault();
		organizeTicketTasks( organizeButton );
	} );

	document.getElementById( 'notesync-ticket-detail-extract-cancel' )?.addEventListener( 'click', function () {
		hideTicketExtractPreview();
	} );

	document.getElementById( 'notesync-ticket-detail-extract-confirm' )?.addEventListener( 'click', function () {
		confirmTicketExtractPreview();
	} );

	document.getElementById( 'notesync-ticket-detail-extract-rows' )?.addEventListener( 'click', function ( event ) {
		const removeBtn = event.target.closest( '.notesync-task-preview-row__remove' );

		if ( ! removeBtn ) {
			return;
		}

		event.preventDefault();
		removeBtn.closest( '.notesync-task-preview-row' )?.remove();
	} );

	const addNotesToggle = document.getElementById( 'notesync-add-notes-toggle' );
	const addNotesPanel = document.getElementById( 'notesync-add-notes-panel' );

	if ( addNotesToggle && addNotesPanel ) {
		function setAddNotesOpen( isOpen ) {
			addNotesPanel.hidden = ! isOpen;
			addNotesToggle.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );

			if ( isOpen ) {
				const textarea = addNotesPanel.querySelector( 'textarea' );

				if ( textarea ) {
					textarea.focus();
				}
			}
		}

		addNotesToggle.addEventListener( 'click', function () {
			setAddNotesOpen( addNotesPanel.hidden );
		} );

		if ( ! addNotesPanel.hidden ) {
			const textarea = addNotesPanel.querySelector( 'textarea' );

			if ( textarea ) {
				textarea.focus();
			}
		}
	}

	const modalMap = {
		'auto-tickets': document.getElementById( 'notesync-modal-auto-tickets' ),
		'paste-notes': document.getElementById( 'notesync-modal-auto-tickets' ),
		'add-ticket': document.getElementById( 'notesync-modal-add-ticket' ),
		'ticket-detail': document.getElementById( 'notesync-modal-ticket-detail' ),
	};
	const modalBackdrop = document.getElementById( 'notesync-modal-backdrop' );
	const ticketDetailDescription = document.getElementById( 'notesync-ticket-detail-description' );
	let autoTicketsPreview = null;
	let autoTicketsLoadingTimer = 0;
	let descriptionSaveTimer = 0;
	let activeDescriptionTicketId = 0;
	let suppressBoardCardClick = false;
	let addTicketTargetId = 0;
	let addTicketTargetTitle = '';
	let addTicketPendingTasks = null;
	let pendingExtractTasks = null;
	let pendingExtractTicketId = 0;

	function stopAutoTicketsLoadingStatus() {
		window.clearInterval( autoTicketsLoadingTimer );
		autoTicketsLoadingTimer = 0;
	}

	function startAutoTicketsLoadingStatus() {
		const statusEl = document.getElementById( 'notesync-auto-tickets-loading-text' );
		const messages = [
			inboxStrings.autoTicketsLoadingAnalyze || 'Analysing note…',
			inboxStrings.autoTicketsLoadingIdentify || 'Identifying pages and tasks…',
			inboxStrings.autoTicketsLoadingMatch || 'Matching pages and posts…',
		];
		let index = 0;

		stopAutoTicketsLoadingStatus();

		if ( statusEl ) {
			statusEl.textContent = messages[ 0 ];
		}

		autoTicketsLoadingTimer = window.setInterval( function () {
			index = Math.min( index + 1, messages.length - 1 );

			if ( statusEl ) {
				statusEl.textContent = messages[ index ];
			}
		}, 2200 );
	}

	function resetAutoTicketsModal() {
		const modal = modalMap[ 'auto-tickets' ];

		if ( ! modal ) {
			return;
		}

		stopAutoTicketsLoadingStatus();
		autoTicketsPreview = null;

		modal.querySelectorAll( '[data-auto-tickets-step]' ).forEach( function ( step ) {
			const isInput = step.getAttribute( 'data-auto-tickets-step' ) === 'input';
			step.hidden = ! isInput;
		} );

		const preview = modal.querySelector( '#notesync-auto-tickets-preview' );
		const previewPicker = document.getElementById( 'notesync-auto-tickets-target-picker' );

		if ( preview ) {
			preview.innerHTML = '';
		}

		if ( previewPicker ) {
			previewPicker.dataset.previewId = '';
			previewPicker.setAttribute( 'hidden', '' );
			restoreTargetPicker( previewPicker );
		}

		const generateBtn = document.getElementById( 'notesync-auto-tickets-generate' );
		const confirmBtn = document.getElementById( 'notesync-auto-tickets-confirm' );

		if ( generateBtn ) {
			generateBtn.disabled = false;
			generateBtn.classList.remove( 'is-loading' );
		}

		if ( confirmBtn ) {
			confirmBtn.disabled = false;
			confirmBtn.classList.remove( 'is-loading' );
		}
	}

	function closeModals() {
		Object.values( modalMap ).forEach( function ( modal ) {
			if ( modal ) {
				modal.hidden = true;
			}
		} );

		if ( modalBackdrop ) {
			modalBackdrop.hidden = true;
		}

		window.clearTimeout( descriptionSaveTimer );
		activeDescriptionTicketId = 0;
		closeAllTargetPickers();
		resetAutoTicketsModal();
		hideTicketExtractPreview();
		hideAddTicketExtractPreview();
		addTicketPendingTasks = null;
	}

	async function saveTicketDescription( ticketId, description ) {
		if ( ! ticketId || ! inboxConfig.restUrl ) {
			return;
		}

		try {
			const response = await fetch( inboxRestUrl( `tickets/${ ticketId }/description` ), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( { description } ),
			} );

			if ( ! response.ok ) {
				throw new Error( 'description_failed' );
			}
		} catch ( error ) {
			window.alert( inboxStrings.descriptionSaveError || 'Could not save that description.' );
		}
	}

	function appendOriginColumnToActionUrl( url, originColumnId ) {
		if ( ! url || ! originColumnId ) {
			return url;
		}

		try {
			const nextUrl = new URL( url, window.location.origin );
			nextUrl.searchParams.set( 'notesync_origin_column', originColumnId );
			return nextUrl.toString();
		} catch ( error ) {
			return url;
		}
	}

	function syncBoardCardOriginColumnLinks( card, columnId ) {
		if ( ! card || ! columnId ) {
			return;
		}

		card.dataset.columnId = columnId;

		card.querySelectorAll( 'a[href]' ).forEach( function ( link ) {
			const href = link.getAttribute( 'href' );

			if ( ! href || href.startsWith( '#' ) ) {
				return;
			}

			try {
				const url = new URL( href, window.location.origin );

				if ( ! url.searchParams.has( 'notesync_ticket' ) && ! url.searchParams.has( 'notesync_origin_column' ) ) {
					return;
				}

				link.href = appendOriginColumnToActionUrl( href, columnId );
			} catch ( error ) {
				// Ignore malformed URLs.
			}
		} );

		const ticketId = card.dataset.ticketId;

		if ( ! ticketId || ! activeTicketDetailPayload || String( activeTicketDetailPayload.id ) !== String( ticketId ) ) {
			return;
		}

		if ( activeTicketDetailPayload.action_url ) {
			activeTicketDetailPayload.action_url = appendOriginColumnToActionUrl(
				activeTicketDetailPayload.action_url,
				columnId
			);
		}

		const detailAction = document.getElementById( 'notesync-ticket-detail-action' );

		if ( detailAction && detailAction.href && detailAction.href !== '#' ) {
			detailAction.href = appendOriginColumnToActionUrl( detailAction.href, columnId );
		}
	}

	async function openTicketDetailModal( ticketId, originColumnId = '' ) {
		const modal = modalMap[ 'ticket-detail' ];
		const detailCard = document.getElementById( 'notesync-ticket-detail-card' );
		const checklist = document.getElementById( 'notesync-ticket-detail-checklist' );
		const titleEl = document.getElementById( 'notesync-modal-ticket-detail-title' );
		const modalPill = document.getElementById( 'notesync-ticket-detail-page-pill' );
		const modalPicker = document.getElementById( 'notesync-ticket-detail-target-picker' );

		if ( ! modal || ! detailCard || ! checklist || ! titleEl || ! inboxConfig.restUrl ) {
			return;
		}

		hideTicketExtractPreview();

		try {
			const response = await fetch( inboxRestUrl( `tickets/${ ticketId }` ), {
				headers: {
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
			} );

			if ( ! response.ok ) {
				throw new Error( 'load_failed' );
			}

			const payload = await response.json();
			const ticketIdString = String( ticketId );
			const boardCard = getBoardCardByTicketId( ticketIdString );
			const resolvedOrigin = originColumnId
				|| boardCard?.dataset?.columnId
				|| payload.column_id
				|| '';

			if ( payload.action_url && resolvedOrigin ) {
				payload.action_url = appendOriginColumnToActionUrl( payload.action_url, resolvedOrigin );
			}

			activeTicketDetailPayload = payload;
			titleEl.textContent = payload.title || '';
			detailCard.dataset.ticketId = ticketIdString;
			checklist.dataset.ticketId = ticketIdString;

			if ( ticketDetailDescription ) {
				ticketDetailDescription.value = payload.description || '';
				ticketDetailDescription.disabled = !! payload.is_archived;
			}

			if ( modalPicker ) {
				modalPicker.dataset.ticketId = ticketIdString;
				modalPicker.setAttribute( 'hidden', '' );
			}

			if ( modalPill ) {
				if ( payload.can_assign_target ) {
					modalPill.hidden = false;
					modalPill.dataset.ticketId = ticketIdString;
					updateModalTargetPill( payload );
				} else {
					modalPill.hidden = true;
				}
			}

			const editor = checklist.querySelector( '.notesync-task-checklist__editor' );

			if ( editor ) {
				editor.hidden = ! payload.can_edit_tasks;
			}

			rebuildTaskChecklist( detailCard, payload );
			updateTicketDetailModalChrome( payload );
			openModal( 'ticket-detail' );
			activeDescriptionTicketId = Number( ticketId );
		} catch ( error ) {
			window.alert( inboxStrings.ticketDetailError || 'Could not load that ticket.' );
		}
	}

	function requiresAiFeature( trigger ) {
		if ( inboxStrings.aiReady ) {
			return false;
		}

		if ( trigger && trigger.getAttribute( 'data-requires-ai' ) === '1' ) {
			return true;
		}

		const modalKey = trigger ? trigger.getAttribute( 'data-notesync-open-modal' ) : '';

		return modalKey === 'auto-tickets' || modalKey === 'paste-notes';
	}

	function openModal( key ) {
		const modal = modalMap[ key ];

		if ( ! modal ) {
			return;
		}

		closeModals();
		modal.hidden = false;

		if ( modalBackdrop ) {
			modalBackdrop.hidden = false;
		}

		if ( key === 'auto-tickets' || key === 'paste-notes' ) {
			resetAutoTicketsModal();
		}

		if ( key === 'auto-tickets' || key === 'paste-notes' ) {
			const notesInput = document.getElementById( 'notesync-auto-tickets-content-input' );

			if ( notesInput ) {
				notesInput.focus();
				return;
			}
		}

		const focusable = modal.querySelector( 'input, textarea, button' );

		if ( focusable ) {
			focusable.focus();
		}
	}

	function buildTaskPreviewField( labelText, className, value, placeholder ) {
		const field = document.createElement( 'label' );
		field.className = 'notesync-task-preview-row__field';

		const label = document.createElement( 'span' );
		label.className = 'notesync-task-preview-row__label';
		label.textContent = labelText;

		const input = document.createElement( 'input' );
		input.type = 'text';
		input.className = `notesync-task-preview-row__input ${ className }`;
		input.value = value || '';
		input.placeholder = placeholder || '';

		field.appendChild( label );
		field.appendChild( input );

		return field;
	}

	function createTaskPreviewRow( container, task ) {
		task = task && typeof task === 'object' ? task : {};

		const row = document.createElement( 'div' );
		row.className = 'notesync-task-preview-row';

		if ( task.type ) {
			row.dataset.taskType = String( task.type );
		}

		if ( task.selector ) {
			row.dataset.taskSelector = String( task.selector );
		}

		const fields = document.createElement( 'div' );
		fields.className = 'notesync-task-preview-row__fields';
		fields.appendChild(
			buildTaskPreviewField(
				inboxStrings.taskIntentLabel || 'Task description',
				'notesync-task-preview-row__input--intent',
				task.intent || '',
				inboxStrings.newTaskPlaceholder || 'Task description'
			)
		);
		fields.appendChild(
			buildTaskPreviewField(
				inboxStrings.taskValueLabel || 'Value',
				'notesync-task-preview-row__input--value',
				task.value || '',
				inboxStrings.proposedValue || 'Proposed value'
			)
		);

		const removeBtn = document.createElement( 'button' );
		removeBtn.type = 'button';
		removeBtn.className = 'notesync-task-preview-row__remove notesync-auto-tickets__remove-row';
		removeBtn.setAttribute( 'aria-label', inboxStrings.removeTask || 'Remove task' );
		removeBtn.innerHTML = '&times;';

		row.appendChild( fields );
		row.appendChild( removeBtn );

		if ( container ) {
			container.appendChild( row );
		}

		return row;
	}

	function populateTaskPreviewRows( container, tasks ) {
		if ( ! container ) {
			return;
		}

		container.innerHTML = '';

		if ( ! tasks || ! tasks.length ) {
			createTaskPreviewRow( container, {} );
			return;
		}

		tasks.forEach( function ( task ) {
			createTaskPreviewRow( container, task );
		} );
	}

	function collectTaskPreviewRows( container ) {
		if ( ! container ) {
			return [];
		}

		const tasks = [];

		container.querySelectorAll( '.notesync-task-preview-row' ).forEach( function ( row ) {
			const intentInput = row.querySelector( '.notesync-task-preview-row__input--intent' );
			const valueInput = row.querySelector( '.notesync-task-preview-row__input--value' );
			const intent = intentInput ? intentInput.value.trim() : '';

			if ( ! intent ) {
				return;
			}

			tasks.push( {
				intent,
				value: valueInput ? valueInput.value.trim() : '',
				selector: row.dataset.taskSelector || '',
				type: row.dataset.taskType || 'text',
				completed: false,
			} );
		} );

		return tasks;
	}

	function hideTicketExtractPreview() {
		pendingExtractTasks = null;
		pendingExtractTicketId = 0;

		const preview = document.getElementById( 'notesync-ticket-detail-extract-preview' );
		const rows = document.getElementById( 'notesync-ticket-detail-extract-rows' );

		if ( preview ) {
			preview.hidden = true;
		}

		if ( rows ) {
			rows.innerHTML = '';
		}
	}

	function showTicketExtractPreview( ticketId, tasks ) {
		const preview = document.getElementById( 'notesync-ticket-detail-extract-preview' );
		const rows = document.getElementById( 'notesync-ticket-detail-extract-rows' );

		if ( ! preview || ! rows || ! Array.isArray( tasks ) || ! tasks.length ) {
			hideTicketExtractPreview();
			return;
		}

		pendingExtractTicketId = Number( ticketId || 0 );
		pendingExtractTasks = tasks.slice();
		populateTaskPreviewRows( rows, pendingExtractTasks );
		preview.hidden = false;
	}

	function hideAddTicketExtractPreview() {
		const preview = document.getElementById( 'notesync-add-ticket-extract-preview' );
		const rows = document.getElementById( 'notesync-add-ticket-extract-rows' );

		if ( preview ) {
			preview.hidden = true;
		}

		if ( rows ) {
			rows.innerHTML = '';
		}
	}

	function showAddTicketExtractPreview( tasks ) {
		const preview = document.getElementById( 'notesync-add-ticket-extract-preview' );
		const rows = document.getElementById( 'notesync-add-ticket-extract-rows' );

		if ( ! preview || ! rows || ! Array.isArray( tasks ) || ! tasks.length ) {
			hideAddTicketExtractPreview();
			return;
		}

		populateTaskPreviewRows( rows, tasks );
		preview.hidden = false;
	}

	function confirmAddTicketExtractPreview() {
		const rows = document.getElementById( 'notesync-add-ticket-extract-rows' );
		const tasks = collectTaskPreviewRows( rows );

		if ( ! tasks.length ) {
			return;
		}

		addTicketPendingTasks = ( Array.isArray( addTicketPendingTasks ) ? addTicketPendingTasks : [] ).concat( tasks );
		setAddTicketTaskValues( tasks );
		hideAddTicketExtractPreview();
	}

	function getAddTicketTasksForSubmit() {
		const intentLines = getAddTicketTaskValues();

		if ( ! intentLines.length ) {
			return [];
		}

		if ( Array.isArray( addTicketPendingTasks ) && addTicketPendingTasks.length ) {
			return intentLines.map( function ( intent, index ) {
				const base = addTicketPendingTasks[ index ];

				if ( base && typeof base === 'object' ) {
					return Object.assign( {}, base, {
						intent,
						completed: false,
					} );
				}

				return intent;
			} );
		}

		return intentLines;
	}

	function openAddTicketModal( columnId ) {
		const modal = modalMap[ 'add-ticket' ];
		const columnInput = document.getElementById( 'notesync-add-ticket-column-id' );
		const titleInput = document.getElementById( 'notesync-add-ticket-title-input' );
		const rows = document.getElementById( 'notesync-add-ticket-task-rows' );
		const extractInput = document.getElementById( 'notesync-add-ticket-extract-input' );

		if ( ! modal || ! columnInput || ! rows ) {
			return;
		}

		columnInput.value = columnId || '';
		addTicketTargetId = 0;
		addTicketTargetTitle = '';
		addTicketPendingTasks = null;
		hideAddTicketExtractPreview();

		const targetPill = document.getElementById( 'notesync-add-ticket-target-pill' );

		updatePreviewTargetPill( targetPill, 0, '' );

		if ( titleInput ) {
			titleInput.value = '';
		}
		if ( extractInput ) {
			extractInput.value = '';
		}

		rows.innerHTML = '';
		addAddTicketTaskRow( '' );

		openModal( 'add-ticket' );

		if ( titleInput ) {
			titleInput.focus();
		}
	}

	function addAddTicketTaskRow( value ) {
		const rows = document.getElementById( 'notesync-add-ticket-task-rows' );

		if ( ! rows ) {
			return;
		}

		const row = document.createElement( 'div' );
		row.className = 'notesync-add-ticket__task-row';

		const input = document.createElement( 'input' );
		input.type = 'text';
		input.className = 'notesync-add-ticket__task-input';
		input.value = value || '';
		input.placeholder = inboxStrings.newTaskPlaceholder || 'Task description';

		const removeBtn = document.createElement( 'button' );
		removeBtn.type = 'button';
		removeBtn.className = 'notesync-add-ticket__remove-row';
		removeBtn.setAttribute( 'aria-label', inboxStrings.removeTask || 'Remove task' );
		removeBtn.innerHTML = '&times;';

		row.appendChild( input );
		row.appendChild( removeBtn );
		rows.appendChild( row );
	}

	function getAddTicketTaskValues() {
		const rows = document.querySelectorAll( '#notesync-add-ticket-task-rows .notesync-add-ticket__task-input' );
		const tasks = [];

		rows.forEach( function ( input ) {
			const value = input.value.trim();

			if ( value ) {
				tasks.push( value );
			}
		} );

		return tasks;
	}

	function setAddTicketTaskValues( tasks ) {
		const rows = document.getElementById( 'notesync-add-ticket-task-rows' );

		if ( ! rows ) {
			return;
		}

		const existingLines = getAddTicketTaskValues();
		const newLines = [];

		tasks.forEach( function ( task ) {
			const line = typeof task === 'string' ? task : String( task.intent || '' );

			if ( line ) {
				newLines.push( line );
			}
		} );

		const combined = existingLines.concat( newLines );

		rows.innerHTML = '';

		if ( ! combined.length ) {
			addAddTicketTaskRow( '' );
			return;
		}

		combined.forEach( function ( line ) {
			addAddTicketTaskRow( line );
		} );
	}

	function addPreviewTaskRow( rowsContainer, task ) {
		createTaskPreviewRow( rowsContainer, task && typeof task === 'object' ? task : { intent: task || '' } );
	}

	function collectAutoTicketsResolutions() {
		const preview = document.getElementById( 'notesync-auto-tickets-preview' );

		if ( ! preview || ! autoTicketsPreview ) {
			return [];
		}

		return Array.from( preview.querySelectorAll( '[data-preview-card]' ) )
			.filter( function ( card ) {
				const include = card.querySelector( '.notesync-auto-tickets__include' );

				return include && include.checked;
			} )
			.map( function ( card ) {
				const previewId = card.getAttribute( 'data-preview-card' ) || '';
				const ticket = ( autoTicketsPreview.tickets || [] ).find( function ( item ) {
					return item.preview_id === previewId;
				} );

				if ( ! ticket ) {
					return null;
				}

				const resolution = JSON.parse( JSON.stringify( ticket.resolution || {} ) );
				const titleInput = card.querySelector( '.notesync-auto-tickets__title-input' );
				const pill = card.querySelector( '.notesync-preview-assign-trigger' );
				const taskRows = card.querySelector( '.notesync-auto-tickets__task-rows' );
				const baseTasks = Array.isArray( resolution.tasks ) ? resolution.tasks : [];
				const targetId = Number( pill ? pill.dataset.targetId : 0 );
				const targetTitle = pill && targetId > 0 ? pill.textContent.trim() : '';
				const collectedTasks = collectTaskPreviewRows( taskRows );

				resolution.target_id = targetId > 0 ? targetId : null;

				if ( targetId > 0 && targetTitle ) {
					resolution.target_label = targetTitle;
				}

				resolution.tasks = collectedTasks.map( function ( task, index ) {
					const base = baseTasks[ index ] && typeof baseTasks[ index ] === 'object'
						? baseTasks[ index ]
						: {};

					return Object.assign( {}, base, task, {
						completed: false,
					} );
				} );

				return {
					title: titleInput ? titleInput.value.trim() : ticket.title,
					resolution,
				};
			} )
			.filter( Boolean );
	}

	function renderAutoTicketsPreview( tickets ) {
		const preview = document.getElementById( 'notesync-auto-tickets-preview' );

		if ( ! preview ) {
			return;
		}

		preview.innerHTML = '';

		tickets.forEach( function ( ticket ) {
			const card = document.createElement( 'article' );
			card.className = 'notesync-auto-tickets__card';
			card.setAttribute( 'data-preview-card', ticket.preview_id );

			const include = document.createElement( 'input' );
			include.type = 'checkbox';
			include.checked = true;
			include.className = 'notesync-auto-tickets__include';
			include.setAttribute( 'data-preview-id', ticket.preview_id );
			include.setAttribute( 'aria-label', inboxStrings.autoTicketsInclude || 'Include this ticket' );

			const body = document.createElement( 'div' );
			body.className = 'notesync-auto-tickets__card-body';

			const titleLabel = document.createElement( 'label' );
			titleLabel.className = 'notesync-auto-tickets__field-label';
			titleLabel.textContent = inboxStrings.autoTicketsTicketTitle || 'Ticket title';

			const titleInput = document.createElement( 'input' );
			titleInput.type = 'text';
			titleInput.className = 'notesync-auto-tickets__title-input';
			titleInput.value = ticket.title || '';
			titleInput.setAttribute( 'data-preview-id', ticket.preview_id );

			const pageLabel = document.createElement( 'span' );
			pageLabel.className = 'notesync-auto-tickets__field-label';
			pageLabel.textContent = inboxStrings.autoTicketsPageLabel || 'Page or post';

			const pill = document.createElement( 'button' );
			pill.type = 'button';
			pill.className = 'notesync-auto-tickets__page-pill notesync-preview-assign-trigger';
			pill.setAttribute( 'data-preview-id', ticket.preview_id );
			pill.setAttribute(
				'title',
				inboxStrings.autoTicketsAssignPage || 'Click to assign page or post'
			);
			updatePreviewTargetPill(
				pill,
				Number( ticket.target_id || 0 ),
				ticket.target_title || ticket.target_label || ''
			);

			const tasksHeader = document.createElement( 'div' );
			tasksHeader.className = 'notesync-auto-tickets__tasks-header';
			tasksHeader.textContent = inboxStrings.tasksLabel || 'Tasks';

			const tasksHint = document.createElement( 'p' );
			tasksHint.className = 'notesync-task-preview__hint';
			tasksHint.textContent = inboxStrings.taskPreviewIntro || 'Review each task before confirming. Edit the description or value as needed.';

			const taskRows = document.createElement( 'div' );
			taskRows.className = 'notesync-auto-tickets__task-rows';
			taskRows.setAttribute( 'data-preview-id', ticket.preview_id );

			populateTaskPreviewRows( taskRows, ticket.tasks || [] );

			const addTaskBtn = document.createElement( 'button' );
			addTaskBtn.type = 'button';
			addTaskBtn.className = 'notesync-auto-tickets__add-task';
			addTaskBtn.setAttribute( 'data-preview-id', ticket.preview_id );
			addTaskBtn.textContent = inboxStrings.addTaskRow || '+ Add task';

			titleLabel.appendChild( titleInput );
			body.appendChild( titleLabel );
			body.appendChild( pageLabel );
			body.appendChild( pill );
			body.appendChild( tasksHeader );
			body.appendChild( tasksHint );
			body.appendChild( taskRows );
			body.appendChild( addTaskBtn );

			card.appendChild( include );
			card.appendChild( body );
			preview.appendChild( card );
		} );
	}

	function showAutoTicketsStep( stepName ) {
		const modal = modalMap[ 'auto-tickets' ];

		if ( ! modal ) {
			return;
		}

		modal.querySelectorAll( '[data-auto-tickets-step]' ).forEach( function ( step ) {
			step.hidden = step.getAttribute( 'data-auto-tickets-step' ) !== stepName;
		} );
	}

	document.querySelectorAll( '[data-notesync-open-modal]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function ( event ) {
			if ( requiresAiFeature( button ) ) {
				event.preventDefault();
				return;
			}

			openModal( button.getAttribute( 'data-notesync-open-modal' ) || '' );
		} );
	} );

	document.querySelectorAll( '[data-notesync-close-modal]' ).forEach( function ( button ) {
		button.addEventListener( 'click', closeModals );
	} );

	if ( modalBackdrop ) {
		modalBackdrop.addEventListener( 'click', closeModals );
	}

	document.addEventListener( 'keydown', function ( event ) {
		if ( event.key !== 'Escape' ) {
			return;
		}

		const hasOpenModal = Object.values( modalMap ).some( function ( modal ) {
			return modal && ! modal.hidden;
		} );

		if ( hasOpenModal ) {
			closeModals();
		}
	} );

	const params = new URLSearchParams( window.location.search );
	const modalParam = params.get( 'notesync_modal' );

	if ( modalParam && modalMap[ modalParam ] ) {
		const modalKey = modalParam === 'paste-notes' ? 'auto-tickets' : modalParam;

		if ( modalKey !== 'auto-tickets' && modalKey !== 'paste-notes' ) {
			openModal( modalKey );
		} else if ( inboxStrings.aiReady ) {
			openModal( 'auto-tickets' );
		}
	}

	const autoTicketsGenerate = document.getElementById( 'notesync-auto-tickets-generate' );

	if ( autoTicketsGenerate ) {
		autoTicketsGenerate.addEventListener( 'click', async function () {
			const contentInput = document.getElementById( 'notesync-auto-tickets-content-input' );
			const content = contentInput ? contentInput.value.trim() : '';

			if ( ! content || ! inboxConfig.restUrl ) {
				return;
			}

			autoTicketsGenerate.disabled = true;
			autoTicketsGenerate.classList.add( 'is-loading' );
			showAutoTicketsStep( 'loading' );
			startAutoTicketsLoadingStatus();

			try {
				const response = await fetch( inboxRestUrl( 'board/auto-tickets/preview' ), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': inboxConfig.nonce || '',
					},
					body: JSON.stringify( { content } ),
				} );

				const payload = await response.json();

				if ( ! response.ok ) {
					throw new Error( payload.message || 'preview_failed' );
				}

				if ( ! payload.tickets || ! payload.tickets.length ) {
					window.alert( inboxStrings.autoTicketsEmpty || 'No tickets were generated from that note.' );
					showAutoTicketsStep( 'input' );
					return;
				}

				autoTicketsPreview = payload;
				renderAutoTicketsPreview( payload.tickets );
				showAutoTicketsStep( 'preview' );
			} catch ( error ) {
				window.alert(
					error && error.message
						? error.message
						: ( inboxStrings.autoTicketsError || 'Could not generate tickets from that note.' )
				);
				showAutoTicketsStep( 'input' );
			} finally {
				stopAutoTicketsLoadingStatus();
				autoTicketsGenerate.disabled = false;
				autoTicketsGenerate.classList.remove( 'is-loading' );
			}
		} );
	}

	const autoTicketsPreviewEl = document.getElementById( 'notesync-auto-tickets-preview' );

	if ( autoTicketsPreviewEl ) {
		autoTicketsPreviewEl.addEventListener( 'click', function ( event ) {
			const pill = event.target.closest( '.notesync-preview-assign-trigger' );

			if ( pill ) {
				event.preventDefault();
				event.stopPropagation();

				const picker = document.getElementById( 'notesync-auto-tickets-target-picker' );

				if ( ! picker ) {
					return;
				}

				picker.dataset.previewId = pill.getAttribute( 'data-preview-id' ) || '';
				openTargetPicker( pill, picker );
				return;
			}

			const addBtn = event.target.closest( '.notesync-auto-tickets__add-task' );

			if ( addBtn ) {
				event.preventDefault();

				const previewId = addBtn.getAttribute( 'data-preview-id' ) || '';
				const rows = autoTicketsPreviewEl.querySelector(
					`.notesync-auto-tickets__task-rows[data-preview-id="${ previewId }"]`
				);

				addPreviewTaskRow( rows, {} );
				return;
			}

			const removeBtn = event.target.closest( '.notesync-task-preview-row__remove, .notesync-auto-tickets__remove-row' );

			if ( removeBtn ) {
				event.preventDefault();
				const row = removeBtn.closest( '.notesync-task-preview-row' );

				if ( row ) {
					row.remove();
				}
			}
		} );
	}

	const autoTicketsBack = document.getElementById( 'notesync-auto-tickets-back' );

	if ( autoTicketsBack ) {
		autoTicketsBack.addEventListener( 'click', function () {
			showAutoTicketsStep( 'input' );
		} );
	}

	const autoTicketsConfirm = document.getElementById( 'notesync-auto-tickets-confirm' );

	if ( autoTicketsConfirm ) {
		autoTicketsConfirm.addEventListener( 'click', async function () {
			if ( ! autoTicketsPreview || ! inboxConfig.restUrl ) {
				return;
			}

			const collected = collectAutoTicketsResolutions();
			const resolutions = collected
				.map( function ( item ) {
					return Object.assign( {}, item.resolution, {
						title: item.title,
					} );
				} )
				.filter( function ( resolution ) {
					return Array.isArray( resolution.tasks ) && resolution.tasks.length > 0;
				} );

			if ( ! resolutions.length ) {
				window.alert( inboxStrings.autoTicketsEmpty || 'No tickets were generated from that note.' );
				return;
			}

			autoTicketsConfirm.disabled = true;
			autoTicketsConfirm.classList.add( 'is-loading' );

			try {
				const response = await fetch( inboxRestUrl( 'board/auto-tickets/confirm' ), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': inboxConfig.nonce || '',
					},
					body: JSON.stringify( {
						note_content: autoTicketsPreview.note_content,
						resolutions,
					} ),
				} );

				if ( ! response.ok ) {
					const payload = await response.json().catch( function () {
						return {};
					} );

					throw new Error( payload.message || 'confirm_failed' );
				}

				const result = await response.json();
				const count = Number( result.count || 0 );
				const url = new URL( window.location.href );

				url.searchParams.delete( 'notesync_modal' );
				url.searchParams.set( 'notesync_imported', String( count ) );
				window.location.href = url.toString();
			} catch ( error ) {
				window.alert(
					error && error.message
						? error.message
						: ( inboxStrings.autoTicketsConfirmError || 'Could not add tickets to the board.' )
				);
			} finally {
				autoTicketsConfirm.disabled = false;
				autoTicketsConfirm.classList.remove( 'is-loading' );
			}
		} );
	}

	document.querySelectorAll( '[data-notesync-add-ticket]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			openAddTicketModal( button.getAttribute( 'data-column-id' ) || '' );
		} );
	} );

	const addTicketAddRow = document.getElementById( 'notesync-add-ticket-add-row' );

	if ( addTicketAddRow ) {
		addTicketAddRow.addEventListener( 'click', function () {
			addAddTicketTaskRow( '' );
		} );
	}

	const addTicketModal = modalMap[ 'add-ticket' ];

	if ( addTicketModal ) {
		addTicketModal.addEventListener( 'click', function ( event ) {
			const pill = event.target.closest( '.notesync-preview-assign-trigger' );

			if ( pill && pill.closest( '#notesync-modal-add-ticket' ) ) {
				event.preventDefault();
				event.stopPropagation();

				const picker = document.getElementById( 'notesync-add-ticket-target-picker' );

				if ( ! picker ) {
					return;
				}

				picker.dataset.previewId = 'add-ticket';
				openTargetPicker( pill, picker );
				return;
			}

			const removeBtn = event.target.closest( '.notesync-add-ticket__remove-row' );

			if ( removeBtn && removeBtn.closest( '#notesync-modal-add-ticket' ) ) {
				event.preventDefault();
				const row = removeBtn.closest( '.notesync-add-ticket__task-row' );
				const rows = document.getElementById( 'notesync-add-ticket-task-rows' );

				if ( row ) {
					row.remove();
				}

				if ( rows && ! rows.children.length ) {
					addAddTicketTaskRow( '' );
				}
			}
		} );
	}

	const addTicketExtract = document.getElementById( 'notesync-add-ticket-extract' );

	if ( addTicketExtract ) {
		addTicketExtract.addEventListener( 'click', async function () {
			if ( ! inboxStrings.aiReady ) {
				return;
			}

			const extractInput = document.getElementById( 'notesync-add-ticket-extract-input' );
			const titleInput = document.getElementById( 'notesync-add-ticket-title-input' );
			const taskText = extractInput ? extractInput.value.trim() : '';
			const defaultLabel = addTicketExtract.dataset.defaultLabel || inboxStrings.extractTasks || 'Extract tasks with AI';

			if ( ! taskText || ! inboxConfig.restUrl ) {
				return;
			}

			addTicketExtract.disabled = true;
			addTicketExtract.classList.add( 'is-loading' );
			addTicketExtract.setAttribute( 'aria-busy', 'true' );

			if ( extractInput ) {
				extractInput.disabled = true;
			}

			try {
				const response = await fetch( inboxRestUrl( 'board/extract-tasks' ), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': inboxConfig.nonce || '',
					},
					body: JSON.stringify( {
						task_text: taskText,
						ticket_title: titleInput ? titleInput.value.trim() : '',
						target_id: addTicketTargetId > 0 ? addTicketTargetId : undefined,
					} ),
				} );

				if ( ! response.ok ) {
					throw new Error( 'extract_failed' );
				}

				const payload = await response.json();

				if ( extractInput ) {
					extractInput.value = '';
				}

				showAddTicketExtractPreview( payload.tasks || [] );
			} catch ( error ) {
				window.alert( inboxStrings.extractTasksError || inboxStrings.organizeError || 'Could not extract tasks from those notes.' );
			} finally {
				addTicketExtract.disabled = false;
				addTicketExtract.classList.remove( 'is-loading' );
				addTicketExtract.removeAttribute( 'aria-busy' );
				addTicketExtract.textContent = defaultLabel;

				if ( extractInput ) {
					extractInput.disabled = false;
				}
			}
		} );
	}

	document.getElementById( 'notesync-add-ticket-extract-cancel' )?.addEventListener( 'click', function () {
		hideAddTicketExtractPreview();
	} );

	document.getElementById( 'notesync-add-ticket-extract-confirm' )?.addEventListener( 'click', function () {
		confirmAddTicketExtractPreview();
	} );

	document.getElementById( 'notesync-add-ticket-extract-rows' )?.addEventListener( 'click', function ( event ) {
		const removeBtn = event.target.closest( '.notesync-task-preview-row__remove' );

		if ( ! removeBtn ) {
			return;
		}

		event.preventDefault();
		removeBtn.closest( '.notesync-task-preview-row' )?.remove();
	} );

	const addTicketSubmit = document.getElementById( 'notesync-add-ticket-submit' );

	if ( addTicketSubmit ) {
		addTicketSubmit.addEventListener( 'click', async function () {
			const titleInput = document.getElementById( 'notesync-add-ticket-title-input' );
			const columnInput = document.getElementById( 'notesync-add-ticket-column-id' );
			const title = titleInput ? titleInput.value.trim() : '';
			const columnId = columnInput ? columnInput.value : '';
			const tasks = getAddTicketTasksForSubmit();
			const body = {
				title,
				column_id: columnId,
				tasks,
			};

			if ( addTicketTargetId > 0 ) {
				body.target_id = addTicketTargetId;
			}

			if ( ! title ) {
				window.alert( inboxStrings.ticketTitleRequired || 'Ticket title is required.' );
				return;
			}

			if ( ! inboxConfig.restUrl ) {
				return;
			}

			addTicketSubmit.disabled = true;

			try {
				const response = await fetch( inboxRestUrl( 'board/tickets' ), {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': inboxConfig.nonce || '',
					},
					body: JSON.stringify( body ),
				} );

				if ( ! response.ok ) {
					throw new Error( 'create_failed' );
				}

				window.location.reload();
			} catch ( error ) {
				window.alert( inboxStrings.createTicketError || 'Could not create that ticket.' );
			} finally {
				addTicketSubmit.disabled = false;
			}
		} );
	}

	function updateColumnEmptyStates() {
		document.querySelectorAll( '[data-column-dropzone]' ).forEach( function ( zone ) {
			const cards = zone.querySelectorAll( '.notesync-board-card' );
			let empty = zone.querySelector( '.notesync-board-column__empty' );

			if ( cards.length === 0 ) {
				if ( ! empty ) {
					empty = document.createElement( 'p' );
					empty.className = 'notesync-board-column__empty';
					empty.textContent = inboxStrings.dropTicketsHere || 'Drop tickets here';
					zone.appendChild( empty );
				}
			} else if ( empty ) {
				empty.remove();
			}
		} );
	}

	function getBoardCardsInZone( zone, excludeCard ) {
		return Array.from( zone.querySelectorAll( '.notesync-board-card' ) ).filter( function ( card ) {
			return card !== excludeCard;
		} );
	}

	function getDropInsertBefore( zone, clientY, draggedCard ) {
		const cards = getBoardCardsInZone( zone, draggedCard );

		for ( let index = 0; index < cards.length; index += 1 ) {
			const card = cards[ index ];
			const rect = card.getBoundingClientRect();
			const midpoint = rect.top + ( rect.height / 2 );

			if ( clientY < midpoint ) {
				return card;
			}
		}

		return null;
	}

	function clearBoardDropIndicators() {
		document.querySelectorAll( '.notesync-board-column__body.is-drag-over' ).forEach( function ( zone ) {
			zone.classList.remove( 'is-drag-over' );
		} );

		document.querySelectorAll( '.notesync-board-drop-indicator' ).forEach( function ( indicator ) {
			indicator.remove();
		} );
	}

	function getBoardDropIndicator() {
		const indicator = document.createElement( 'div' );
		indicator.className = 'notesync-board-drop-indicator';
		indicator.setAttribute( 'aria-hidden', 'true' );
		return indicator;
	}

	function markBoardDropIndicator( zone, insertBefore ) {
		clearBoardDropIndicators();
		zone.classList.add( 'is-drag-over' );

		const indicator = getBoardDropIndicator();

		if ( insertBefore ) {
			zone.insertBefore( indicator, insertBefore );
			return;
		}

		const empty = zone.querySelector( '.notesync-board-column__empty' );

		if ( empty ) {
			zone.insertBefore( indicator, empty );
			return;
		}

		zone.appendChild( indicator );
	}

	function getColumnTicketIds( zone ) {
		return Array.from( zone.querySelectorAll( '.notesync-board-card' ) ).map( function ( card ) {
			return parseInt( card.dataset.ticketId || '0', 10 );
		} ).filter( function ( ticketId ) {
			return ticketId > 0;
		} );
	}

	function applyColumnSortOrders( zone ) {
		const cards = Array.from( zone.querySelectorAll( '.notesync-board-card' ) );
		const count = cards.length;

		cards.forEach( function ( card, index ) {
			card.dataset.sortOrder = String( ( count - index ) * 1000 );
		} );
	}

	async function reorderBoardColumn( columnId, ticketIds ) {
		const response = await fetch( inboxRestUrl( `board/columns/${ encodeURIComponent( columnId ) }/reorder` ), {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': inboxConfig.nonce || '',
			},
			body: JSON.stringify( {
				ticket_ids: ticketIds,
			} ),
		} );

		if ( ! response.ok ) {
			const message = await parseRestError( response );
			throw new Error( message || 'reorder_failed' );
		}

		return response.json();
	}

	let draggedCard = null;
	const movingTicketIds = new Set();

	document.querySelectorAll( '.notesync-board-card[draggable="true"]' ).forEach( function ( card ) {
		card.addEventListener( 'dragstart', function ( event ) {
			suppressBoardCardClick = true;
			draggedCard = card;
			card.classList.add( 'is-dragging' );

			if ( event.dataTransfer ) {
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData( 'text/plain', card.dataset.ticketId || '' );
			}
		} );

		card.addEventListener( 'dragend', function () {
			card.classList.remove( 'is-dragging' );
			draggedCard = null;
			clearBoardDropIndicators();
			window.setTimeout( function () {
				suppressBoardCardClick = false;
			}, 0 );
		} );
	} );

	document.querySelectorAll( '[data-column-dropzone]' ).forEach( function ( zone ) {
		zone.addEventListener(
			'dragover',
			function ( event ) {
				if ( ! draggedCard ) {
					return;
				}

				event.preventDefault();

				if ( event.dataTransfer ) {
					event.dataTransfer.dropEffect = 'move';
				}

				markBoardDropIndicator( zone, getDropInsertBefore( zone, event.clientY, draggedCard ) );
			},
			true
		);

		zone.addEventListener( 'dragleave', function ( event ) {
			if ( event.currentTarget.contains( event.relatedTarget ) ) {
				return;
			}

			clearBoardDropIndicators();
		} );

		zone.addEventListener( 'drop', async function ( event ) {
			event.preventDefault();
			event.stopPropagation();
			clearBoardDropIndicators();

			let card = draggedCard;

			if ( ! card && event.dataTransfer ) {
				const droppedTicketId = event.dataTransfer.getData( 'text/plain' );

				if ( droppedTicketId ) {
					card = document.querySelector( `.notesync-board-card[data-ticket-id="${ droppedTicketId }"]` );
				}
			}

			if ( ! card || ! inboxConfig.restUrl ) {
				return;
			}

			const column = zone.closest( '.notesync-board-column' );
			const columnId = column ? column.dataset.columnId : '';
			const ticketId = card.dataset.ticketId;
			const sourceZone = card.closest( '[data-column-dropzone]' );
			const sourceColumnId = card.dataset.columnId || '';
			const insertBefore = getDropInsertBefore( zone, event.clientY, card );
			const originalNextSibling = card.nextElementSibling;

			if ( ! columnId || ! ticketId ) {
				return;
			}

			if ( movingTicketIds.has( ticketId ) ) {
				return;
			}

			const nextTicketIds = getColumnTicketIds( zone ).filter( function ( id ) {
				return String( id ) !== String( ticketId );
			} );
			const insertIndex = insertBefore
				? nextTicketIds.indexOf( parseInt( insertBefore.dataset.ticketId || '0', 10 ) )
				: nextTicketIds.length;

			if ( insertIndex >= 0 ) {
				nextTicketIds.splice( insertIndex, 0, parseInt( ticketId, 10 ) );
			} else {
				nextTicketIds.push( parseInt( ticketId, 10 ) );
			}

			const currentTicketIds = sourceZone ? getColumnTicketIds( sourceZone ) : [];
			const orderUnchanged = sourceZone === zone
				&& sourceColumnId === columnId
				&& currentTicketIds.join( ',' ) === nextTicketIds.join( ',' );

			if ( orderUnchanged ) {
				return;
			}

			movingTicketIds.add( ticketId );

			if ( insertBefore ) {
				zone.insertBefore( card, insertBefore );
			} else {
				zone.appendChild( card );
			}

			card.dataset.columnId = columnId;
			updateColumnEmptyStates();

			if ( sourceZone && sourceZone !== zone ) {
				updateColumnEmptyStates();
			}

			try {
				await reorderBoardColumn( columnId, nextTicketIds );
				applyColumnSortOrders( zone );
				updateBoardColumnCounts();

				if ( sourceColumnId !== columnId ) {
					syncBoardCardOriginColumnLinks( card, columnId );
				}
			} catch ( error ) {
				if ( sourceZone ) {
					if ( originalNextSibling && originalNextSibling.parentElement === sourceZone ) {
						sourceZone.insertBefore( card, originalNextSibling );
					} else {
						sourceZone.appendChild( card );
					}

					card.dataset.columnId = sourceColumnId;
				}

				updateColumnEmptyStates();
				updateBoardColumnCounts();

				const fallback = inboxStrings.moveError || 'Could not move that ticket.';
				window.alert( error && error.message && error.message !== 'reorder_failed' ? error.message : fallback );
			} finally {
				movingTicketIds.delete( ticketId );
			}
		} );
	} );

	const addColumnButton = document.getElementById( 'notesync-add-column' );

	if ( addColumnButton && inboxConfig.canManage ) {
		addColumnButton.addEventListener( 'click', async function () {
			const columns = getBoardColumnsFromDom();

			if ( columns.length >= ( inboxConfig.maxColumns || 8 ) ) {
				window.alert( inboxStrings.maxColumns || 'Maximum columns reached.' );
				return;
			}

			const title = window.prompt( inboxStrings.columnTitlePrompt || 'Column name', '' );

			if ( ! title || ! title.trim() ) {
				return;
			}

			columns.push( {
				id: `col_${ Date.now() }`,
				title: title.trim(),
				order: columns.length,
			} );

			await saveBoardColumns( columns, { reload: true } );
		} );
	}

	function closeColumnMenuForPanel( panel ) {
		if ( ! panel ) {
			return;
		}

		document.querySelectorAll( '.notesync-column-menu' ).forEach( function ( menu ) {
			if ( getMenuPanel( menu, '.notesync-column-menu__panel' ) !== panel ) {
				return;
			}

			menu.removeAttribute( 'open' );
			resetColumnMenuPanel( menu );
		} );
	}

	async function handleColumnMenuAction( event ) {
		const renameButton = event.target.closest( '[data-notesync-column-rename]' );
		const moveButton = event.target.closest( '[data-notesync-column-move]' );
		const deleteButton = event.target.closest( '[data-notesync-column-delete]' );

		if ( ! renameButton && ! moveButton && ! deleteButton ) {
			return;
		}

		if ( ! inboxConfig.canManage ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		const panel = ( renameButton || moveButton || deleteButton ).closest( '.notesync-column-menu__panel' );
		const columnId = panel?.dataset?.notesyncColumnId || '';

		closeColumnMenuForPanel( panel );

		const columns = getBoardColumnsFromDom();
		const index = columns.findIndex( function ( column ) {
			return column.id === columnId;
		} );

		if ( index < 0 ) {
			return;
		}

		if ( renameButton ) {
			const nextTitle = window.prompt(
				inboxStrings.columnRenamePrompt || 'Rename column',
				columns[ index ].title
			);

			if ( ! nextTitle || ! nextTitle.trim() || nextTitle.trim() === columns[ index ].title ) {
				return;
			}

			columns[ index ].title = nextTitle.trim();
			await saveBoardColumns( columns, { reload: true } );
			return;
		}

		if ( moveButton ) {
			const direction = moveButton.getAttribute( 'data-notesync-column-move' );
			const targetIndex = direction === 'left' ? index - 1 : index + 1;

			if ( targetIndex < 0 || targetIndex >= columns.length ) {
				window.alert( inboxStrings.columnMoveBlocked || 'This column cannot move further in that direction.' );
				return;
			}

			const reordered = columns.slice();
			const [ moved ] = reordered.splice( index, 1 );
			reordered.splice( targetIndex, 0, moved );

			await saveBoardColumns(
				reordered.map( function ( column, order ) {
					return {
						id: column.id,
						title: column.title,
						order,
					};
				} ),
				{ reload: true }
			);
			return;
		}

		if ( deleteButton ) {
			const minColumns = inboxConfig.minColumns || 4;

			if ( columns.length <= minColumns ) {
				window.alert( inboxStrings.columnDeleteBlocked || 'The board must keep at least one column.' );
				return;
			}

			const confirmed = window.confirm(
				inboxStrings.columnDeleteConfirm || 'Delete this column? Tickets in it will move to the first column.'
			);

			if ( ! confirmed ) {
				return;
			}

			const remaining = columns.filter( function ( column ) {
				return column.id !== columnId;
			} );

			await saveBoardColumns(
				remaining.map( function ( column, order ) {
					return {
						id: column.id,
						title: column.title,
						order,
					};
				} ),
				{ reload: true }
			);
		}
	}

	if ( inboxConfig.canManage ) {
		document.addEventListener( 'click', handleColumnMenuAction );
	}

	if ( inboxConfig.canManage ) {
		document.querySelectorAll( '.notesync-board-column[data-column-id]' ).forEach( function ( columnEl ) {
			const titleEl = columnEl.querySelector( '[data-column-title]' );

			if ( titleEl ) {
				titleEl.addEventListener( 'dblclick', async function () {
					const columns = getBoardColumnsFromDom();
					const columnId = columnEl.dataset.columnId || '';
					const current = columns.find( function ( column ) {
						return column.id === columnId;
					} );

					if ( ! current ) {
						return;
					}

					const nextTitle = window.prompt(
						inboxStrings.columnRenamePrompt || 'Rename column',
						current.title
					);

					if ( ! nextTitle || ! nextTitle.trim() || nextTitle.trim() === current.title ) {
						return;
					}

					current.title = nextTitle.trim();
					await saveBoardColumns( columns, { reload: true } );
				} );
			}
		} );
	}

	if ( ticketDetailDescription ) {
		ticketDetailDescription.addEventListener( 'input', function () {
			if ( ! activeDescriptionTicketId ) {
				return;
			}

			window.clearTimeout( descriptionSaveTimer );
			descriptionSaveTimer = window.setTimeout( function () {
				saveTicketDescription( activeDescriptionTicketId, ticketDetailDescription.value );
			}, 600 );
		} );
	}

	const notesyncBoard = document.getElementById( 'notesync-board' );

	if ( notesyncBoard ) {
		notesyncBoard.addEventListener( 'click', function ( event ) {
			if ( suppressBoardCardClick ) {
				return;
			}

			if ( event.target.closest( '.notesync-target-assign-trigger, .notesync-card-menu, .notesync-target-picker' ) ) {
				return;
			}

			const openArea = event.target.closest( '[data-notesync-open-ticket]' );

			if ( ! openArea ) {
				return;
			}

			const card = openArea.closest( '.notesync-board-card' );

			if ( card && card.dataset.ticketId ) {
				openTicketDetailModal( card.dataset.ticketId, card.dataset.columnId || '' );
			}
		} );
	}
}() );
