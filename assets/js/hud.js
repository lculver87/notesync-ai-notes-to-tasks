/**
 * NoteSync toolbar button with dropdown panel.
 */
( function () {
	const config = window.notesyncHud;
	const EXPANDED_STORAGE_KEY = 'notesync_hud_dropdown_open';
	const COLUMN_STORAGE_KEY = 'notesync_hud_advance_column';
	const ORIGIN_STORAGE_KEY = 'notesync_hud_origin_column';
	const ORIGIN_QUERY_ARG = 'notesync_origin_column';

	if ( ! config || ! config.postId ) {
		return;
	}

	const strings = config.strings || {};
	const fieldMap = config.fieldMap || {};
	const executor = window.NoteSyncTaskExecutor;

	function request( path, options = {} ) {
		return window.wp.apiFetch( {
			path,
			method: options.method || 'GET',
			data: options.data,
		} );
	}

	function readOriginColumnId() {
		const params = new URLSearchParams( window.location.search );
		const fromUrl = params.get( ORIGIN_QUERY_ARG ) || '';

		if ( fromUrl ) {
			return fromUrl;
		}

		try {
			return window.sessionStorage.getItem( ORIGIN_STORAGE_KEY ) || '';
		} catch ( error ) {
			return '';
		}
	}

	function persistOriginColumnId( originColumnId ) {
		if ( ! originColumnId ) {
			return;
		}

		config.originColumnId = originColumnId;

		try {
			window.sessionStorage.setItem( ORIGIN_STORAGE_KEY, originColumnId );
		} catch ( error ) {
			// Ignore storage failures.
		}
	}

	function appendOriginColumnToUrl( url, originColumnId ) {
		if ( ! url || ! originColumnId ) {
			return url;
		}

		try {
			const nextUrl = new URL( url, window.location.origin );

			nextUrl.searchParams.set( ORIGIN_QUERY_ARG, originColumnId );

			return nextUrl.toString();
		} catch ( error ) {
			return url;
		}
	}

	function loadHudContext() {
		const params = new URLSearchParams( {
			post_id: String( config.postId ),
		} );

		if ( config.ticketId ) {
			params.set( 'ticket_id', String( config.ticketId ) );
		}

		if ( config.originColumnId ) {
			params.set( 'origin_column_id', String( config.originColumnId ) );
		}

		return request( `/notesync/v1/hud?${ params.toString() }` );
	}

	function resolvePinnedOriginColumnId( ticket ) {
		return readOriginColumnId()
			|| config.originColumnId
			|| ticket?.origin_column_id
			|| ticket?.column_id
			|| '';
	}

	function hudOriginPayload() {
		return config.originColumnId ? { origin_column_id: config.originColumnId } : {};
	}

	function updateTaskCompletion( ticketId, taskIndex, completed ) {
		return request( `/notesync/v1/tickets/${ ticketId }/tasks/${ taskIndex }`, {
			method: 'POST',
			data: {
				completed: !! completed,
				post_id: Number( config.postId ) || 0,
				...hudOriginPayload(),
			},
		} );
	}

	function moveTicketColumn( ticketId, columnId ) {
		return request( `/notesync/v1/board/tickets/${ ticketId }/move`, {
			method: 'POST',
			data: {
				column_id: columnId,
			},
		} );
	}

	function fetchNextTicket( ticketId, originColumnId ) {
		const params = new URLSearchParams();
		const origin = originColumnId || config.originColumnId || '';

		if ( origin ) {
			params.set( 'column_id', String( origin ) );
		}

		const query = params.toString();

		return request(
			`/notesync/v1/hud/tickets/${ ticketId }/next-in-column${ query ? `?${ query }` : '' }`
		);
	}

	function navigateToAdvanceUrl( url ) {
		if ( ! url ) {
			return;
		}

		const current = window.location.href.split( '#' )[ 0 ];
		const target = String( url ).split( '#' )[ 0 ];

		if ( current === target ) {
			window.location.reload();
			return;
		}

		window.location.replace( url );
	}

	function isBlockEditor() {
		return Boolean( window.wp?.data?.select?.( 'core/editor' ) );
	}

	function sleep( ms ) {
		return new Promise( ( resolve ) => {
			window.setTimeout( resolve, ms );
		} );
	}

	async function saveBlockEditorPost() {
		const { dispatch, select } = window.wp.data;

		await dispatch( 'core/editor' ).savePost();

		for ( let attempt = 0; attempt < 300; attempt += 1 ) {
			if ( select( 'core/editor' ).isSavingPost() || select( 'core/editor' ).isAutosavingPost() ) {
				await sleep( 100 );
				continue;
			}

			if ( select( 'core/editor' ).didPostSaveRequestSucceed() ) {
				return;
			}

			throw new Error( 'save_failed' );
		}

		throw new Error( 'save_timeout' );
	}

	async function saveElementorDocument() {
		if ( ! window.$e ) {
			throw new Error( 'elementor_unavailable' );
		}

		await window.$e.run( 'document/save/update', { force: true } );
	}

	function triggerClassicEditorSave() {
		if ( typeof window.tinymce !== 'undefined' ) {
			window.tinymce.triggerSave();
		}

		const form = document.getElementById( 'post' );

		if ( ! form ) {
			throw new Error( 'no_form' );
		}

		const submitButton = form.querySelector( '#publish, #save-post' );

		if ( submitButton instanceof HTMLInputElement || submitButton instanceof HTMLButtonElement ) {
			submitButton.click();
			return;
		}

		if ( typeof form.requestSubmit === 'function' ) {
			form.requestSubmit();
			return;
		}

		form.submit();
	}

	function setAdvanceRedirectField( advanceUrl ) {
		const form = document.getElementById( 'post' );

		if ( ! form ) {
			return;
		}

		let field = form.querySelector( 'input[name="notesync_advance_to"]' );

		if ( ! field ) {
			field = document.createElement( 'input' );
			field.type = 'hidden';
			field.name = 'notesync_advance_to';
			form.appendChild( field );
		}

		field.value = advanceUrl;
	}

	function clearAdvanceRedirectField() {
		const form = document.getElementById( 'post' );

		if ( ! form ) {
			return;
		}

		const field = form.querySelector( 'input[name="notesync_advance_to"]' );

		if ( field ) {
			field.value = '';
		}
	}

	function readPersistedColumnId( columns ) {
		const stored = window.localStorage.getItem( COLUMN_STORAGE_KEY );

		if ( ! stored ) {
			return '';
		}

		const isValid = ( columns || [] ).some( ( column ) => column.id === stored );

		return isValid ? stored : '';
	}

	function persistColumnId( columnId ) {
		if ( columnId ) {
			window.localStorage.setItem( COLUMN_STORAGE_KEY, columnId );
		}
	}

	function resolveAdvanceColumnId( ticket ) {
		const columns = Array.isArray( ticket?.columns ) ? ticket.columns : [];
		const persisted = readPersistedColumnId( columns );

		if ( persisted ) {
			return persisted;
		}

		return ticket?.column_id || '';
	}

	function mergeHudTicket( previous, incoming ) {
		if ( ! incoming ) {
			return previous;
		}

		if ( ! previous ) {
			return incoming;
		}

		return {
			...incoming,
			columns: Array.isArray( incoming.columns ) && incoming.columns.length
				? incoming.columns
				: previous.columns,
			column_id: incoming.column_id || previous.column_id,
			origin_column_id: previous.origin_column_id || incoming.origin_column_id || previous.column_id || incoming.column_id,
			next_ticket: Object.prototype.hasOwnProperty.call( incoming, 'next_ticket' )
				? incoming.next_ticket
				: previous.next_ticket,
		};
	}

	function el( tag, props, ...children ) {
		const node = document.createElement( tag );

		if ( props ) {
			Object.entries( props ).forEach( ( [ key, value ] ) => {
				if ( key === 'className' ) {
					node.className = value;
					return;
				}

				if ( key === 'text' ) {
					node.textContent = value;
					return;
				}

				if ( key.startsWith( 'on' ) && typeof value === 'function' ) {
					node.addEventListener( key.slice( 2 ).toLowerCase(), value );
					return;
				}

				if ( value !== undefined && value !== null && value !== false ) {
					node.setAttribute( key, String( value ) );
				}
			} );
		}

		children.flat().forEach( ( child ) => {
			if ( child === null || child === undefined || child === false ) {
				return;
			}

			node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );

		return node;
	}

	function truncateText( text, maxLength = 52 ) {
		const value = String( text || '' ).trim();

		if ( value.length <= maxLength ) {
			return value;
		}

		return `${ value.slice( 0, maxLength - 1 ).trim() }…`;
	}

	class HudController {
		constructor( root ) {
			this.root = root;
			this.ticket = null;
			this.isExpanded = window.localStorage.getItem( EXPANDED_STORAGE_KEY ) === 'true';
			this.expandedTasks = new Set();
			this.dropdown = null;
			this.list = null;
			this.triggerWrap = null;
			this.triggerButton = null;
			this.saveWatcherBound = false;
			this.isVerifyingSave = false;
			this.isApplyingIndex = null;
			this.taskErrorMessage = '';
			this.selectedColumnId = '';
			this.originColumnId = '';
			this.isAdvanceBusy = false;
			this.advanceMessage = '';
			this.columnSelect = null;
			this.saveNextButton = null;

			this.outsideHandler = this.handleOutsideClick.bind( this );
			this.repositionHandler = this.positionDropdown.bind( this );
		}

		async applyTicketUpdate( payload ) {
			this.ticket = mergeHudTicket( this.ticket, payload );
		}

		async init() {
			try {
				this.ticket = await loadHudContext();
				this.originColumnId = resolvePinnedOriginColumnId( this.ticket );
				persistOriginColumnId( this.originColumnId );
				this.ticket.origin_column_id = this.originColumnId;
				this.selectedColumnId = resolveAdvanceColumnId( this.ticket );
				this.mountFloatingTrigger();
				this.render();
				this.bindLayoutListeners();
				this.bindSaveWatcher();
			} catch ( error ) {
				this.root.remove();
			}
		}

		mountFloatingTrigger() {
			if ( this.triggerWrap ) {
				return;
			}

			this.triggerWrap = el( 'div', { className: 'notesync-hud__admin-slot' } );
			this.triggerButton = this.createTriggerButton();
			this.triggerWrap.appendChild( this.triggerButton );
			document.body.appendChild( this.triggerWrap );
		}

		createTriggerButton() {
			const children = [];

			if ( config.logoUrl ) {
				children.push(
					el( 'img', {
						className: 'notesync-hud__toolbar-logo',
						src: config.logoUrl,
						alt: '',
						decoding: 'async',
					} )
				);
			} else {
				children.push(
					el( 'span', { className: 'notesync-hud__toolbar-label', text: strings.tasksLabel || 'Tasks' } )
				);
			}

			return el(
				'button',
				{
					type: 'button',
					className: 'notesync-hud__toolbar-button',
					'aria-expanded': this.isExpanded ? 'true' : 'false',
					'aria-label': `${ strings.title || 'NoteSync Assistant' }: ${ this.ticket.title }`,
					title: this.ticket.title,
					onClick: ( event ) => {
						event.stopPropagation();
						this.toggleDropdown();
					},
				},
				...children
			);
		}

		bindSaveWatcher() {
			if ( this.saveWatcherBound || ! config.isProduct || ! executor ) {
				return;
			}

			const form = document.getElementById( 'post' );

			if ( ! form ) {
				return;
			}

			form.addEventListener( 'submit', async ( event ) => {
				if ( this.isVerifyingSave ) {
					return;
				}

				const matchingIndexes = executor.getMatchingTaskIndexes( this.ticket, fieldMap );

				if ( ! matchingIndexes.length ) {
					return;
				}

				event.preventDefault();
				this.isVerifyingSave = true;

				try {
					for ( const index of matchingIndexes ) {
						await this.applyTicketUpdate( await updateTaskCompletion( this.ticket.id, index, true ) );
					}

					this.render();
				} catch ( error ) {
					// Allow save even if auto-complete fails.
				} finally {
					this.isVerifyingSave = false;
					form.submit();
				}
			} );

			this.saveWatcherBound = true;
		}

		async autoCompleteMatchingTasksBeforeSave() {
			if ( ! config.isProduct || ! executor || ! this.ticket ) {
				return;
			}

			const matchingIndexes = executor.getMatchingTaskIndexes( this.ticket, fieldMap );

			for ( const index of matchingIndexes ) {
				await this.applyTicketUpdate( await updateTaskCompletion( this.ticket.id, index, true ) );
			}
		}

		async saveAndNext() {
			if ( this.isAdvanceBusy || ! this.ticket ) {
				return;
			}

			this.isAdvanceBusy = true;
			this.advanceMessage = '';
			this.render();

			try {
				await this.autoCompleteMatchingTasksBeforeSave();

				const freshContext = await loadHudContext();
				this.ticket = mergeHudTicket( this.ticket, freshContext );
				this.originColumnId = resolvePinnedOriginColumnId( this.ticket );
				persistOriginColumnId( this.originColumnId );
				this.ticket.origin_column_id = this.originColumnId;

				const currentColumnId = this.ticket.column_id || '';
				const targetColumnId = this.selectedColumnId || currentColumnId;

				const resolveAdvance = () => fetchNextTicket( this.ticket.id, this.originColumnId );

				const getRedirectUrl = ( statusPayload ) => {
					const boardUrl = statusPayload?.board_url || config.boardUrl || '';
					const nextUrl = statusPayload?.next?.action_url || '';
					const othersRemaining = Number( statusPayload?.remaining_in_column ?? 0 );

					if ( nextUrl ) {
						return appendOriginColumnToUrl( nextUrl, this.originColumnId );
					}

					if ( othersRemaining > 0 ) {
						return '';
					}

					if ( statusPayload?.all_complete && boardUrl ) {
						return boardUrl;
					}

					return '';
				};

				const moveTicketIfNeeded = async () => {
					if ( targetColumnId && targetColumnId !== currentColumnId ) {
						await moveTicketColumn( this.ticket.id, targetColumnId );
						this.ticket.column_id = targetColumnId;
					}
				};

				if ( config.context === 'elementor' || isBlockEditor() ) {
					await this.saveEditorWithoutRedirect();

					const redirectUrl = getRedirectUrl( await resolveAdvance() );
					await moveTicketIfNeeded();

					if ( redirectUrl ) {
						navigateToAdvanceUrl( redirectUrl );
						return;
					}

					this.advanceMessage = strings.noNextTicket || 'No other tickets with assigned pages in this column. Your changes were saved.';
					this.isAdvanceBusy = false;
					this.render();
					return;
				}

				const redirectUrl = getRedirectUrl( await resolveAdvance() );
				await moveTicketIfNeeded();

				if ( redirectUrl ) {
					setAdvanceRedirectField( redirectUrl );
				} else {
					clearAdvanceRedirectField();
				}

				triggerClassicEditorSave();
			} catch ( error ) {
				this.advanceMessage = strings.saveAndNextError || 'Could not save and open the next ticket.';
				this.isAdvanceBusy = false;
				this.render();
			}
		}

		async saveEditorWithoutRedirect() {
			if ( config.context === 'elementor' ) {
				await saveElementorDocument();
				return;
			}

			if ( isBlockEditor() ) {
				await saveBlockEditorPost();
			}
		}

		renderAdvanceFooter() {
			const columns = Array.isArray( this.ticket.columns ) ? this.ticket.columns : [];
			const footer = el( 'div', { className: 'notesync-hud__advance' } );

			if ( columns.length ) {
				const label = el( 'label', { className: 'notesync-hud__advance-field', for: 'notesync-hud-column-select' } );
				label.appendChild(
					el( 'span', { className: 'notesync-hud__advance-label', text: strings.moveToColumn || 'Move ticket to column' } )
				);

				this.columnSelect = el(
					'select',
					{
						id: 'notesync-hud-column-select',
						className: 'notesync-hud__advance-select',
						disabled: this.isAdvanceBusy,
						onChange: ( event ) => {
							this.selectedColumnId = event.target.value;
							persistColumnId( this.selectedColumnId );
						},
					},
					...columns.map( ( column ) => {
						const option = el( 'option', {
							value: column.id,
							text: column.title || column.id,
						} );

						if ( column.id === this.selectedColumnId ) {
							option.selected = true;
						}

						return option;
					} )
				);

				label.appendChild( this.columnSelect );
				footer.appendChild( label );
			}

			this.saveNextButton = el(
				'button',
				{
					type: 'button',
					className: 'notesync-hud__advance-button' + ( this.isAdvanceBusy ? ' is-loading' : '' ),
					text: this.isAdvanceBusy
						? ( strings.savingAndNext || 'Saving…' )
						: ( strings.saveAndNext || 'Save and next ticket' ),
					disabled: this.isAdvanceBusy,
					onClick: () => this.saveAndNext(),
				}
			);

			footer.appendChild( this.saveNextButton );

			if ( this.ticket.next_ticket && this.ticket.next_ticket.title && ! this.isAdvanceBusy ) {
				footer.appendChild(
					el( 'p', {
						className: 'notesync-hud__advance-next',
						text: `${ strings.nextTicketLabel || 'Next ticket' }: ${ this.ticket.next_ticket.title }`,
					} )
				);
			}

			if ( this.advanceMessage ) {
				footer.appendChild(
					el( 'p', {
						className: 'notesync-hud__advance-message',
						text: this.advanceMessage,
					} )
				);
			}

			return footer;
		}

		canAutoApplyTask( task ) {
			return Boolean(
				executor
				&& task
				&& ! task.completed
				&& executor.canApply( task, fieldMap )
			);
		}

		async autoApplyTask( index ) {
			if ( ! executor || null !== this.isApplyingIndex ) {
				return;
			}

			const task = this.ticket.tasks[ index ];

			if ( ! task || task.completed || ! this.canAutoApplyTask( task ) ) {
				return;
			}

			this.isApplyingIndex = index;
			this.renderTasks();

			const result = executor.execute( task, fieldMap );

			if ( ! result.ok ) {
				this.isApplyingIndex = null;
				this.renderTasks();
				return;
			}

			const snapshot = JSON.parse( JSON.stringify( this.ticket ) );

			try {
				await this.applyTicketUpdate( await updateTaskCompletion( this.ticket.id, index, true ) );
				this.taskErrorMessage = '';
			} catch ( error ) {
				this.ticket = snapshot;
				this.taskErrorMessage = strings.taskSaveError || 'Could not save task. Please try again.';
			} finally {
				this.isApplyingIndex = null;
				this.render();
			}
		}

		bindLayoutListeners() {
			window.addEventListener( 'resize', this.repositionHandler );
			window.addEventListener( 'scroll', this.repositionHandler, true );

			if ( this.isExpanded ) {
				document.addEventListener( 'mousedown', this.outsideHandler );
			}
		}

		unbindLayoutListeners() {
			window.removeEventListener( 'resize', this.repositionHandler );
			window.removeEventListener( 'scroll', this.repositionHandler, true );
			document.removeEventListener( 'mousedown', this.outsideHandler );
		}

		positionDropdown() {
			if ( ! this.dropdown || ! this.isExpanded || ! this.triggerButton ) {
				return;
			}

			const rect = this.triggerButton.getBoundingClientRect();
			const width = Math.min( 380, window.innerWidth - 24 );
			const left = Math.min(
				Math.max( 12, rect.right - width ),
				window.innerWidth - width - 12
			);
			const maxHeight = Math.max( 220, rect.top - 24 );

			this.dropdown.style.left = `${ left }px`;
			this.dropdown.style.top = 'auto';
			this.dropdown.style.bottom = `${ window.innerHeight - rect.top + 8 }px`;
			this.dropdown.style.width = `${ width }px`;
			this.dropdown.style.maxHeight = `${ maxHeight }px`;
		}

		toggleDropdown( forceOpen ) {
			this.isExpanded = typeof forceOpen === 'boolean' ? forceOpen : ! this.isExpanded;
			window.localStorage.setItem( EXPANDED_STORAGE_KEY, this.isExpanded ? 'true' : 'false' );

			if ( this.isExpanded ) {
				document.addEventListener( 'mousedown', this.outsideHandler );
			} else {
				document.removeEventListener( 'mousedown', this.outsideHandler );
			}

			this.render();
		}

		handleOutsideClick( event ) {
			const target = event.target;

			if (
				( this.dropdown && this.dropdown.contains( target ) ) ||
				( this.triggerWrap && this.triggerWrap.contains( target ) )
			) {
				return;
			}

			this.toggleDropdown( false );
		}

		toggleTaskExpanded( index ) {
			if ( this.expandedTasks.has( index ) ) {
				this.expandedTasks.delete( index );
			} else {
				this.expandedTasks.add( index );
			}

			this.renderTasks();
			this.positionDropdown();
		}

		renderLoading() {
			this.root.innerHTML = '';
			this.root.appendChild(
				el( 'div', {
					className: 'notesync-hud notesync-hud--loading',
					text: strings.loading || 'Loading tasks…',
				} )
			);
		}

		updateTriggerButton() {
			if ( ! this.triggerButton ) {
				return;
			}

			this.triggerButton.setAttribute( 'aria-expanded', this.isExpanded ? 'true' : 'false' );
			this.triggerButton.setAttribute(
				'aria-label',
				`${ strings.title || 'NoteSync Assistant' }: ${ this.ticket.title }`
			);
			this.triggerButton.title = this.ticket.title;
		}

		render() {
			const loading = this.root.querySelector( '.notesync-hud--loading' );
			if ( loading ) {
				loading.remove();
			}

			if ( this.dropdown ) {
				this.dropdown.remove();
				this.dropdown = null;
				this.list = null;
			}

			this.updateTriggerButton();

			if ( ! this.isExpanded ) {
				return;
			}

			const progress = Math.round(
				this.ticket.total > 0 ? ( this.ticket.completed / this.ticket.total ) * 100 : 0
			);

			this.dropdown = el( 'div', {
				className: 'notesync-hud__dropdown',
				role: 'dialog',
				'aria-label': strings.title || 'NoteSync Assistant',
			} );

			this.dropdown.appendChild(
				el(
					'div',
					{ className: 'notesync-hud__dropdown-header' },
					el( 'h2', { className: 'notesync-hud__title', text: strings.title || 'NoteSync Assistant' } ),
					el( 'p', { className: 'notesync-hud__subtitle', text: this.ticket.title } ),
					el(
						'button',
						{
							type: 'button',
							className: 'notesync-hud__close',
							text: strings.hideTasks || 'Hide tasks',
							onClick: () => this.toggleDropdown( false ),
						}
					)
				)
			);

			const body = el( 'div', { className: 'notesync-hud__body' } );

			body.appendChild(
				el(
					'div',
					{ className: 'notesync-hud__progress' },
					el(
						'div',
						{ className: 'notesync-hud__progress-meta' },
						el( 'span', { text: strings.progress || 'Progress' } ),
						el( 'span', { text: `${ this.ticket.completed }/${ this.ticket.total } (${ progress }%)` } )
					),
					el(
						'div',
						{ className: 'notesync-hud__progress-track' },
						el( 'div', {
							className: 'notesync-hud__progress-fill',
							style: `width:${ progress }%`,
						} )
					)
				)
			);

			this.list = el( 'ul', { className: 'notesync-hud__tasks' } );
			this.renderTasks();
			body.appendChild( this.list );

			if ( this.taskErrorMessage ) {
				body.appendChild(
					el( 'p', {
						className: 'notesync-hud__task-error',
						text: this.taskErrorMessage,
					} )
				);
			}

			body.appendChild(
				el( 'p', {
					className: 'notesync-hud__hint',
					text: strings.headerHint || 'Open from the editor toolbar when you need your task checklist.',
				} )
			);

			body.appendChild( this.renderAdvanceFooter() );

			this.dropdown.appendChild( body );
			this.root.appendChild( this.dropdown );
			this.positionDropdown();
		}

		renderTasks() {
			if ( ! this.list ) {
				return;
			}

			this.list.innerHTML = '';

			if ( ! this.ticket.tasks.length ) {
				this.list.appendChild(
					el( 'li', { className: 'notesync-hud__empty', text: strings.empty || 'No tasks found for this ticket.' } )
				);
				return;
			}

			this.ticket.tasks.forEach( ( task, index ) => {
				const isExpanded = this.expandedTasks.has( index );

				const item = el( 'li', { className: 'notesync-hud__task-item' } );
				const card = el(
					'div',
					{
						className: [
							'notesync-hud__task',
							task.completed ? 'is-complete' : '',
							isExpanded ? 'is-expanded' : '',
						].filter( Boolean ).join( ' ' ),
					}
				);

				const checkbox = el(
					'button',
					{
						type: 'button',
						className: 'notesync-hud__check',
						text: task.completed ? '✓' : '',
						'aria-label': task.completed ? ( strings.completed || 'Completed' ) : ( strings.pending || 'Pending' ),
						onClick: async ( event ) => {
							event.stopPropagation();
							await this.toggleTask( index, ! task.completed );
						},
					}
				);

				const summary = el(
					'button',
					{
						type: 'button',
						className: 'notesync-hud__task-summary',
						'aria-expanded': isExpanded ? 'true' : 'false',
						onClick: ( event ) => {
							if ( event.target.closest( '.notesync-hud__chevron' ) ) {
								this.toggleTaskExpanded( index );
								return;
							}

							this.toggleTaskExpanded( index );
						},
					},
					el(
						'span',
						{
							className: `notesync-hud__chevron${ isExpanded ? ' is-open' : '' }`,
							text: '▸',
							'aria-hidden': 'true',
						}
					),
					el( 'span', {
						className: 'notesync-hud__intent',
						text: truncateText( task.intent ),
						title: task.intent,
					} )
				);

				card.appendChild( checkbox );
				card.appendChild( summary );

				if ( isExpanded ) {
					const contextRows = [
						el( 'p', { className: 'notesync-hud__task-detail-text', text: task.intent } ),
					];

					if ( task.value ) {
						contextRows.push(
							el( 'p', { className: 'notesync-hud__task-detail-value', text: task.value } )
						);
					}

					if ( this.canAutoApplyTask( task ) ) {
						contextRows.push(
							el(
								'button',
								{
									type: 'button',
									className: 'notesync-hud__apply',
									text: this.isApplyingIndex === index
										? ( strings.applying || 'Applying…' )
										: ( strings.autoApply || 'Auto Apply' ),
									disabled: this.isApplyingIndex === index,
									onClick: ( event ) => {
										event.stopPropagation();
										this.autoApplyTask( index );
									},
								}
							)
						);
					}

					card.appendChild( el( 'div', { className: 'notesync-hud__task-context' }, ...contextRows ) );
				}

				item.appendChild( card );
				this.list.appendChild( item );
			} );
		}

		async toggleTask( index, completed ) {
			const snapshot = JSON.parse( JSON.stringify( this.ticket ) );

			if ( this.ticket.tasks[ index ] ) {
				this.ticket.tasks[ index ].completed = completed;
				this.ticket.completed = this.ticket.tasks.filter( ( task ) => task.completed ).length;
				this.taskErrorMessage = '';
				this.render();
			}

			try {
				await this.applyTicketUpdate( await updateTaskCompletion( this.ticket.id, index, completed ) );
				this.taskErrorMessage = '';
				this.render();
			} catch ( error ) {
				this.ticket = snapshot;
				this.taskErrorMessage = strings.taskSaveError || 'Could not save task. Please try again.';
				this.render();
			}
		}
	}

	function mountHud() {
		if ( document.getElementById( 'notesync-hud-root' ) ) {
			return;
		}

		if ( ! window.wp || ! window.wp.apiFetch ) {
			return;
		}

		if ( config.nonce ) {
			window.wp.apiFetch.use( window.wp.apiFetch.createNonceMiddleware( config.nonce ) );
		}

		const root = document.createElement( 'div' );
		root.id = 'notesync-hud-root';
		document.body.appendChild( root );

		const controller = new HudController( root );
		controller.init();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', mountHud );
	} else {
		mountHud();
	}
}() );
