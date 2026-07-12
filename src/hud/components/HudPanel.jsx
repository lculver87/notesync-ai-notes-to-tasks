import { useEffect, useRef, useState } from '@wordpress/element';
import TaskList from './TaskList';

const TYPE_LABELS = {
	text: 'Text',
	layout: 'Layout',
	price: 'Price',
	acf: 'ACF',
};

function clamp( value, min, max ) {
	return Math.min( Math.max( value, min ), max );
}

export default function HudPanel( { ticket, strings, onTicketChange } ) {
	const panelRef = useRef( null );
	const dragOffset = useRef( { x: 0, y: 0 } );
	const [ collapsed, setCollapsed ] = useState( false );
	const [ selectedIndex, setSelectedIndex ] = useState( null );
	const [ position, setPosition ] = useState( { x: 24, y: 24 } );
	const [ isDragging, setIsDragging ] = useState( false );

	useEffect( () => {
		const panel = panelRef.current;
		if ( ! panel ) {
			return undefined;
		}

		const maxX = Math.max( 16, window.innerWidth - panel.offsetWidth - 16 );
		const maxY = Math.max( 16, window.innerHeight - panel.offsetHeight - 16 );

		setPosition( ( current ) => ( {
			x: clamp( current.x, 16, maxX ),
			y: clamp( current.y, 16, maxY ),
		} ) );
	}, [ collapsed, ticket.total ] );

	useEffect( () => {
		if ( ! isDragging ) {
			return undefined;
		}

		function onMouseMove( event ) {
			const panel = panelRef.current;
			if ( ! panel ) {
				return;
			}

			const maxX = Math.max( 16, window.innerWidth - panel.offsetWidth - 16 );
			const maxY = Math.max( 16, window.innerHeight - panel.offsetHeight - 16 );

			setPosition( {
				x: clamp( event.clientX - dragOffset.current.x, 16, maxX ),
				y: clamp( event.clientY - dragOffset.current.y, 16, maxY ),
			} );
		}

		function onMouseUp() {
			setIsDragging( false );
		}

		window.addEventListener( 'mousemove', onMouseMove );
		window.addEventListener( 'mouseup', onMouseUp );

		return () => {
			window.removeEventListener( 'mousemove', onMouseMove );
			window.removeEventListener( 'mouseup', onMouseUp );
		};
	}, [ isDragging ] );

	function onDragStart( event ) {
		if ( event.button !== 0 ) {
			return;
		}

		dragOffset.current = {
			x: event.clientX - position.x,
			y: event.clientY - position.y,
		};
		setIsDragging( true );
	}

	const progress = ticket.total > 0 ? Math.round( ( ticket.completed / ticket.total ) * 100 ) : 0;
	const selectedTask = selectedIndex === null ? null : ticket.tasks[ selectedIndex ];

	return (
		<div
			ref={ panelRef }
			className="notesync-hud-shell fixed z-[99999] w-[min(380px,calc(100vw-32px))] overflow-hidden rounded-2xl border border-slate-200/80 bg-white/95 text-slate-900 shadow-hud backdrop-blur"
			style={ {
				left: `${ position.x }px`,
				top: `${ position.y }px`,
			} }
		>
			<div
				className="flex cursor-grab items-start justify-between gap-3 border-b border-slate-200 bg-gradient-to-r from-lime-50 to-emerald-50 px-4 py-3 active:cursor-grabbing"
				onMouseDown={ onDragStart }
				role="presentation"
			>
				<div className="min-w-0">
					<p className="text-[11px] font-semibold uppercase tracking-[0.18em] text-emerald-700">
						NoteSync
					</p>
					<h2 className="truncate text-sm font-semibold text-slate-900">{ strings.title }</h2>
					<p className="truncate text-xs text-slate-500">{ ticket.title }</p>
				</div>
				<div className="flex shrink-0 items-center gap-1">
					<button
						type="button"
						className="rounded-md px-2 py-1 text-xs font-medium text-slate-600 transition hover:bg-white/80"
						onClick={ () => setCollapsed( ( value ) => ! value ) }
						aria-expanded={ ! collapsed }
					>
						{ collapsed ? strings.expand : strings.collapse }
					</button>
				</div>
			</div>

			{ ! collapsed && (
				<div className="px-4 py-3">
					<div className="mb-4">
						<div className="mb-2 flex items-center justify-between text-xs font-medium text-slate-600">
							<span>{ strings.progress }</span>
							<span>
								{ ticket.completed }/{ ticket.total } ({ progress }%)
							</span>
						</div>
						<div className="h-2 overflow-hidden rounded-full bg-slate-100">
							<div
								className="h-full rounded-full bg-gradient-to-r from-lime-400 to-emerald-500 transition-all"
								style={ { width: `${ progress }%` } }
							/>
						</div>
					</div>

					<TaskList
						tasks={ ticket.tasks }
						strings={ strings }
						selectedIndex={ selectedIndex }
						onSelect={ setSelectedIndex }
						onToggleComplete={ async ( taskIndex, completed ) => {
							const updated = await onTicketChange( taskIndex, completed );
							if ( updated ) {
								setSelectedIndex( taskIndex );
							}
						} }
					/>

					{ selectedTask && (
						<div className="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-3 text-xs text-amber-950">
							<p className="mb-1 font-semibold">{ strings.selectedTask }</p>
							<p className="mb-2 leading-relaxed">{ selectedTask.intent }</p>
							<p className="mb-1 font-medium">
								{ TYPE_LABELS[ selectedTask.type ] || selectedTask.type }
								{ selectedTask.value ? `: ${ selectedTask.value }` : '' }
							</p>
							<p className="leading-relaxed text-amber-900/80">{ strings.executionSoon }</p>
						</div>
					) }

					<p className="mt-4 text-[11px] text-slate-400">{ strings.dragHint }</p>
				</div>
			) }
		</div>
	);
}
