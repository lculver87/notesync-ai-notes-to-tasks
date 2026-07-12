import { createRoot, useEffect, useState } from '@wordpress/element';
import { loadHudContext, updateTaskCompletion } from './api';
import HudPanel from './components/HudPanel';
import './style.css';

const config = window.notesyncHud || {};
const strings = config.strings || {};

function App() {
	const [ ticket, setTicket ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ loading, setLoading ] = useState( true );

	useEffect( () => {
		let mounted = true;

		loadHudContext( config )
			.then( ( response ) => {
				if ( mounted ) {
					setTicket( response );
					setLoading( false );
				}
			} )
			.catch( () => {
				if ( mounted ) {
					setError( strings.error || 'Unable to load NoteSync tasks.' );
					setLoading( false );
				}
			} );

		return () => {
			mounted = false;
		};
	}, [] );

	async function handleTaskChange( taskIndex, completed ) {
		if ( ! ticket ) {
			return false;
		}

		try {
			const updated = await updateTaskCompletion( ticket.id, taskIndex, completed );
			setTicket( updated );
			return true;
		} catch ( err ) {
			setError( strings.error || 'Unable to load NoteSync tasks.' );
			return false;
		}
	}

	if ( loading ) {
		return (
			<div className="notesync-hud-shell fixed bottom-6 right-6 z-[99999] rounded-2xl border border-slate-200 bg-white/95 px-4 py-3 text-sm text-slate-600 shadow-hud backdrop-blur">
				{ strings.loading || 'Loading tasks…' }
			</div>
		);
	}

	if ( error || ! ticket ) {
		return null;
	}

	return <HudPanel ticket={ ticket } strings={ strings } onTicketChange={ handleTaskChange } />;
}

function mountHud() {
	const existing = document.getElementById( 'notesync-hud-root' );
	if ( existing ) {
		return;
	}

	const root = document.createElement( 'div' );
	root.id = 'notesync-hud-root';
	document.body.appendChild( root );
	createRoot( root ).render( <App /> );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mountHud );
} else {
	mountHud();
}
