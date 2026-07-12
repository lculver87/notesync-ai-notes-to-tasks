const TYPE_BADGES = {
	text: 'bg-sky-100 text-sky-800',
	layout: 'bg-violet-100 text-violet-800',
	price: 'bg-amber-100 text-amber-800',
	acf: 'bg-rose-100 text-rose-800',
};

export default function TaskList( {
	tasks,
	strings,
	selectedIndex,
	onSelect,
	onToggleComplete,
} ) {
	if ( ! tasks.length ) {
		return <p className="text-sm text-slate-500">{ strings.empty }</p>;
	}

	return (
		<ul className="space-y-2">
			{ tasks.map( ( task, index ) => {
				const isSelected = selectedIndex === index;
				const badgeClass = TYPE_BADGES[ task.type ] || 'bg-slate-100 text-slate-700';

				return (
					<li key={ `${ task.intent }-${ index }` }>
						<div
							className={ [
								'rounded-xl border px-3 py-3 transition',
								task.completed ? 'border-emerald-200 bg-emerald-50/70' : 'border-slate-200 bg-white',
								isSelected ? 'ring-2 ring-emerald-400' : 'hover:border-emerald-200',
							].join( ' ' ) }
						>
							<div className="flex items-start gap-3">
								<button
									type="button"
									className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-slate-300 bg-white text-[11px] font-bold text-emerald-700"
									aria-label={ task.completed ? strings.completed : strings.pending }
									onClick={ ( event ) => {
										event.stopPropagation();
										onToggleComplete( index, ! task.completed );
									} }
								>
									{ task.completed ? '✓' : '' }
								</button>
								<button
									type="button"
									className="min-w-0 flex-1 text-left"
									onClick={ () => onSelect( index ) }
								>
									<div className="mb-1 flex flex-wrap items-center gap-2">
										<span className={ `rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide ${ badgeClass }` }>
											{ task.type }
										</span>
										<span className="text-[10px] font-medium uppercase tracking-wide text-slate-400">
											{ task.completed ? strings.completed : strings.pending }
										</span>
									</div>
									<p
										className={ [
											'text-sm font-medium leading-snug text-slate-800',
											task.completed ? 'line-through opacity-70' : '',
										].join( ' ' ) }
									>
										{ task.intent }
									</p>
									{ task.value && (
										<p className="mt-1 line-clamp-2 text-xs text-slate-500">{ task.value }</p>
									) }
								</button>
							</div>
						</div>
					</li>
				);
			} ) }
		</ul>
	);
}
