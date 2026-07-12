( function () {
	const boardWrap = document.querySelector( '.notesync-wrap--board' );

	if ( ! boardWrap ) {
		return;
	}

	const inboxConfig = window.notesyncInbox || {};
	const inboxStrings = inboxConfig.strings || {};
	const flee = [
		{ x: -280, y: -240 },
		{ x: 220, y: 200 },
		{ x: -200, y: -280 },
		{ x: 260, y: -220 },
		{ x: -240, y: 280 },
		{ x: 200, y: 240 },
		{ x: -260, y: -200 },
	];

	const blobLayers = boardWrap.querySelectorAll( '[data-aurora-blob]' );
	const mouse = { x: 0, y: 0 };
	const lerped = flee.map( () => ( { x: 0, y: 0 } ) );

	function inboxRestUrl( path ) {
		const base = String( inboxConfig.restUrl || '' ).replace( /\/?$/, '/' );
		const cleanPath = String( path || '' ).replace( /^\//, '' ).replace( /\/$/, '' );

		return cleanPath ? `${ base }${ cleanPath }/` : base;
	}

	function isAuroraEnabled() {
		return ! boardWrap.classList.contains( 'notesync-board--plain' );
	}

	function setAuroraEnabled( enabled ) {
		const isPlain = ! enabled;

		boardWrap.classList.toggle( 'notesync-board--plain', isPlain );
		document.body.classList.toggle( 'notesync-board--plain', isPlain );
	}

	function tick() {
		if ( isAuroraEnabled() ) {
			flee.forEach( ( mul, index ) => {
				lerped[ index ].x += ( mouse.x * mul.x - lerped[ index ].x ) * 0.08;
				lerped[ index ].y += ( mouse.y * mul.y - lerped[ index ].y ) * 0.08;

				const layer = blobLayers[ index ];

				if ( layer ) {
					layer.style.transform = `translate(${ lerped[ index ].x }px, ${ lerped[ index ].y }px)`;
				}
			} );
		}

		window.requestAnimationFrame( tick );
	}

	window.addEventListener(
		'mousemove',
		function ( event ) {
			mouse.x = event.clientX / window.innerWidth - 0.5;
			mouse.y = event.clientY / window.innerHeight - 0.5;
		},
		{ passive: true }
	);

	window.requestAnimationFrame( tick );

	function effectiveGlass( theme ) {
		const glass = parseFloat( theme.glass );

		if ( Number.isNaN( glass ) ) {
			return theme.aurora_enabled === false ? 0.72 : 0.58;
		}

		if ( theme.aurora_enabled === false ) {
			return Math.min( glass, 0.85 );
		}

		return glass;
	}

	function contrastingTextColor( hexColor ) {
		const hex = String( hexColor || '#059669' ).replace( '#', '' );
		const normalized = hex.length === 3
			? hex.split( '' ).map( ( ch ) => ch + ch ).join( '' )
			: hex;

		if ( normalized.length !== 6 ) {
			return '#ffffff';
		}

		const r = parseInt( normalized.slice( 0, 2 ), 16 );
		const g = parseInt( normalized.slice( 2, 4 ), 16 );
		const b = parseInt( normalized.slice( 4, 6 ), 16 );
		const yiq = ( ( r * 299 ) + ( g * 587 ) + ( b * 114 ) ) / 1000;

		return yiq >= 150 ? '#0f172a' : '#ffffff';
	}

	function applyThemeToBoard( theme ) {
		if ( ! theme || typeof theme !== 'object' ) {
			return;
		}

		const glass = effectiveGlass( theme );
		const targets = [ boardWrap, document.body ];

		targets.forEach( function ( target ) {
			if ( ! target ) {
				return;
			}

			if ( theme.base ) {
				target.style.setProperty( '--notesync-board-base', theme.base );
			}

			if ( theme.accent ) {
				target.style.setProperty( '--notesync-board-accent', theme.accent );
				target.style.setProperty( '--notesync-board-accent-on', contrastingTextColor( theme.accent ) );
			}

			target.style.setProperty( '--notesync-glass-opacity', String( glass ) );

			if ( Array.isArray( theme.aurora ) ) {
				theme.aurora.forEach( function ( color, index ) {
					target.style.setProperty( `--notesync-aurora-${ index + 1 }`, color );
				} );
			}
		} );

		setAuroraEnabled( theme.aurora_enabled !== false );
	}

	function readThemeFromPanel( panel ) {
		const aurora = [];

		panel.querySelectorAll( '[data-theme-aurora]' ).forEach( function ( input ) {
			aurora.push( input.value );
		} );

		return {
			base: panel.querySelector( '[data-theme-base]' )?.value || '',
			accent: panel.querySelector( '[data-theme-accent]' )?.value || '',
			glass: parseFloat( panel.querySelector( '[data-theme-glass]' )?.value || '0.58' ),
			aurora,
		};
	}

	function syncPanelInputs( panel, theme ) {
		if ( ! panel || ! theme ) {
			return;
		}

		const base = panel.querySelector( '[data-theme-base]' );
		const accent = panel.querySelector( '[data-theme-accent]' );
		const glass = panel.querySelector( '[data-theme-glass]' );

		if ( base && theme.base ) {
			base.value = theme.base;
		}

		if ( accent && theme.accent ) {
			accent.value = theme.accent;
		}

		if ( glass && theme.glass !== undefined ) {
			glass.value = String( theme.glass );
		}

		if ( Array.isArray( theme.aurora ) ) {
			panel.querySelectorAll( '[data-theme-aurora]' ).forEach( function ( input, index ) {
				if ( theme.aurora[ index ] ) {
					input.value = theme.aurora[ index ];
				}
			} );
		}
	}

	const themeDropdown = document.getElementById( 'notesync-board-theme-dropdown' );
	const themePanel = document.getElementById( 'notesync-board-theme-panel' );
	const presetSelect = themePanel ? themePanel.querySelector( '[data-theme-preset-select]' ) : null;
	let panelPlaceholder = null;

	function portalThemePanel() {
		if ( ! themePanel || themePanel.parentElement === document.body ) {
			return;
		}

		panelPlaceholder = document.createComment( 'notesync-theme-panel' );
		themePanel.parentNode.insertBefore( panelPlaceholder, themePanel );
		document.body.appendChild( themePanel );
	}

	function restoreThemePanel() {
		if ( ! themePanel || ! panelPlaceholder || ! panelPlaceholder.parentNode ) {
			return;
		}

		panelPlaceholder.parentNode.insertBefore( themePanel, panelPlaceholder );
		panelPlaceholder.remove();
		panelPlaceholder = null;
		themePanel.removeAttribute( 'style' );
	}

	function positionThemePanel() {
		const trigger = themeDropdown ? themeDropdown.querySelector( 'summary' ) : null;

		if ( ! themePanel || ! trigger ) {
			return;
		}

		themePanel.style.visibility = 'hidden';
		themePanel.style.top = '0';
		themePanel.style.left = '0';

		const panelHeight = themePanel.offsetHeight;
		const panelWidth = themePanel.offsetWidth;
		const triggerRect = trigger.getBoundingClientRect();
		const gap = 6;
		const viewportPadding = 8;

		let top = triggerRect.bottom + gap;
		let left = triggerRect.right - panelWidth;

		top = Math.max(
			viewportPadding,
			Math.min( top, window.innerHeight - panelHeight - viewportPadding )
		);
		left = Math.max(
			viewportPadding,
			Math.min( left, window.innerWidth - panelWidth - viewportPadding )
		);

		themePanel.style.top = `${ top }px`;
		themePanel.style.left = `${ left }px`;
		themePanel.style.visibility = '';
	}

	function isThemeInteractionTarget( target ) {
		if ( ! target ) {
			return false;
		}

		if ( themeDropdown && themeDropdown.contains( target ) ) {
			return true;
		}

		return !! ( themePanel && themePanel.contains( target ) );
	}

	if ( themeDropdown && themePanel ) {
		themePanel.addEventListener( 'input', function ( event ) {
			if ( event.target.closest( '[data-theme-preset-select]' ) ) {
				return;
			}

			if ( presetSelect ) {
				presetSelect.value = '';
			}

			applyThemeToBoard( readThemeFromPanel( themePanel ) );
		} );

		themePanel.addEventListener( 'click', async function ( event ) {
			const saveButton = event.target.closest( '[data-theme-save]' );

			if ( ! saveButton || ! inboxConfig.canManage ) {
				return;
			}

			const theme = readThemeFromPanel( themePanel );
			const response = await fetch( inboxRestUrl( 'board/theme' ), {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': inboxConfig.nonce || '',
				},
				body: JSON.stringify( theme ),
			} );

			if ( ! response.ok ) {
				window.alert( inboxStrings.themeSaveError || 'Could not save board colours.' );
				return;
			}

			saveButton.textContent = inboxStrings.themeSaved || 'Saved';
			window.setTimeout( function () {
				saveButton.textContent = inboxStrings.themeSave || 'Save colours';
			}, 1400 );
		} );

		if ( presetSelect ) {
			presetSelect.addEventListener( 'change', async function () {
				const preset = presetSelect.value;

				if ( ! preset || ! inboxConfig.canManage ) {
					return;
				}

				presetSelect.disabled = true;

				try {
					const response = await fetch( inboxRestUrl( 'board/theme' ), {
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': inboxConfig.nonce || '',
						},
						body: JSON.stringify( { preset } ),
					} );

					if ( ! response.ok ) {
						throw new Error( 'preset_failed' );
					}

					const payload = await response.json();
					applyThemeToBoard( payload.theme );
					syncPanelInputs( themePanel, payload.theme );
				} catch ( error ) {
					window.alert( inboxStrings.themeSaveError || 'Could not save board colours.' );
				} finally {
					presetSelect.disabled = false;
				}
			} );
		}

		themeDropdown.addEventListener( 'toggle', function () {
			const trigger = themeDropdown.querySelector( 'summary' );

			if ( trigger ) {
				trigger.setAttribute( 'aria-expanded', themeDropdown.open ? 'true' : 'false' );
			}

			if ( themeDropdown.open ) {
				portalThemePanel();
				positionThemePanel();
				return;
			}

			restoreThemePanel();
		} );

		window.addEventListener( 'resize', function () {
			if ( themeDropdown.open ) {
				positionThemePanel();
			}
		} );

		window.addEventListener(
			'scroll',
			function () {
				if ( themeDropdown.open ) {
					positionThemePanel();
				}
			},
			true
		);
	}

	document.addEventListener( 'click', function ( event ) {
		if ( ! themeDropdown || ! themeDropdown.open ) {
			return;
		}

		if ( isThemeInteractionTarget( event.target ) ) {
			return;
		}

		themeDropdown.removeAttribute( 'open' );
		restoreThemePanel();

		const trigger = themeDropdown.querySelector( 'summary' );

		if ( trigger ) {
			trigger.setAttribute( 'aria-expanded', 'false' );
		}
	} );
}() );
