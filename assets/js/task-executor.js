/**
 * NoteSync visible task execution for WooCommerce product screens.
 */
( function () {
	const HIGHLIGHT_CLASS = 'notesync-field-highlight';

	function normalizePrice( value ) {
		const parsed = parseFloat( String( value ).replace( /[^0-9.]/g, '' ) );

		return Number.isFinite( parsed ) ? parsed : null;
	}

	function valuesMatch( task, currentValue ) {
		if ( ! task || task.value === undefined || task.value === null ) {
			return false;
		}

		if ( task.type === 'price' ) {
			const expected = normalizePrice( task.value );
			const actual = normalizePrice( currentValue );

			return null !== expected && null !== actual && expected === actual;
		}

		return String( task.value ).trim() === String( currentValue ).trim();
	}

	function getFieldValue( element ) {
		if ( ! element ) {
			return '';
		}

		if ( window.tinymce && element.id ) {
			const editor = window.tinymce.get( element.id );

			if ( editor && ! editor.isHidden() ) {
				return editor.getContent( { format: 'text' } ).trim();
			}
		}

		if ( 'value' in element ) {
			return String( element.value ).trim();
		}

		return String( element.textContent || '' ).trim();
	}

	function setFieldValue( element, value ) {
		if ( ! element ) {
			return false;
		}

		if ( window.tinymce && element.id ) {
			const editor = window.tinymce.get( element.id );

			if ( editor && ! editor.isHidden() ) {
				editor.setContent( value );
				editor.fire( 'change' );
				return true;
			}
		}

		if ( 'value' in element ) {
			element.value = value;
			element.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			element.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			return true;
		}

		return false;
	}

	function activateWooTab( tabKey ) {
		if ( ! tabKey ) {
			return;
		}

		const tabId = `${ tabKey }_product_data`;
		const tabLink =
			document.querySelector( `.woocommerce-product-data ul.wc-tabs li a[href="#${ tabId }"]` ) ||
			document.querySelector( `a[href="#${ tabId }"]` );

		if ( tabLink ) {
			tabLink.click();
			return;
		}

		if ( window.jQuery ) {
			window.jQuery( `a[href="#${ tabId }"]` ).trigger( 'click' );
		}
	}

	function clearHighlights() {
		document.querySelectorAll( `.${ HIGHLIGHT_CLASS }` ).forEach( ( node ) => {
			node.classList.remove( HIGHLIGHT_CLASS );
		} );
	}

	function highlightField( element ) {
		clearHighlights();
		element.classList.add( HIGHLIGHT_CLASS );
		element.focus( { preventScroll: true } );
		element.scrollIntoView( { behavior: 'smooth', block: 'center' } );
	}

	function resolveTaskTarget( task, fieldMap ) {
		if ( task.selector ) {
			return {
				selector: task.selector,
				tab: task.woo_tab || null,
			};
		}

		if ( task.field && fieldMap && fieldMap[ task.field ] ) {
			return {
				selector: fieldMap[ task.field ].selector,
				tab: fieldMap[ task.field ].tab || null,
			};
		}

		return null;
	}

	function findFieldElement( selector ) {
		if ( ! selector ) {
			return null;
		}

		try {
			return document.querySelector( selector );
		} catch ( error ) {
			return null;
		}
	}

	window.NoteSyncTaskExecutor = {
		HIGHLIGHT_CLASS,

		resolveTaskTarget,

		activateWooTab,

		clearHighlights,

		findFieldElement,

		getFieldValue,

		setFieldValue,

		valuesMatch,

		canExecute( task, fieldMap ) {
			const target = resolveTaskTarget( task, fieldMap );

			return Boolean( target && target.selector );
		},

		canApply( task, fieldMap ) {
			const target = resolveTaskTarget( task, fieldMap );

			if ( ! target || ! target.selector ) {
				return false;
			}

			if ( findFieldElement( target.selector ) ) {
				return true;
			}

			return Boolean( target.tab );
		},

		execute( task, fieldMap ) {
			const target = resolveTaskTarget( task, fieldMap );

			if ( ! target || ! target.selector ) {
				return { ok: false, reason: 'missing_selector' };
			}

			if ( target.tab ) {
				activateWooTab( target.tab );
			}

			const field = findFieldElement( target.selector );

			if ( ! field ) {
				return { ok: false, reason: 'field_not_found', selector: target.selector };
			}

			if ( task.value !== undefined && task.value !== null && String( task.value ) !== '' ) {
				setFieldValue( field, String( task.value ) );
			}

			window.setTimeout( () => {
				highlightField( field );
			}, target.tab ? 180 : 0 );

			return { ok: true, selector: target.selector };
		},

		getMatchingTaskIndexes( ticket, fieldMap ) {
			if ( ! ticket || ! Array.isArray( ticket.tasks ) ) {
				return [];
			}

			const matches = [];

			ticket.tasks.forEach( ( task, index ) => {
				if ( task.completed ) {
					return;
				}

				const target = resolveTaskTarget( task, fieldMap );

				if ( ! target || ! target.selector ) {
					return;
				}

				const field = findFieldElement( target.selector );

				if ( ! field ) {
					return;
				}

				if ( valuesMatch( task, getFieldValue( field ) ) ) {
					matches.push( index );
				}
			} );

			return matches;
		},
	};
}() );
