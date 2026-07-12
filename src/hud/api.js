import apiFetch from '@wordpress/api-fetch';

const config = window.notesyncHud || {};

if ( config.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
}

export function loadHudContext( hudConfig ) {
	const params = new URLSearchParams( {
		post_id: String( config.postId ),
	} );

	if ( config.ticketId ) {
		params.set( 'ticket_id', String( config.ticketId ) );
	}

	return apiFetch( {
		path: `/notesync/v1/hud?${ params.toString() }`,
	} );
}

export function updateTaskCompletion( ticketId, taskIndex, completed ) {
	return apiFetch( {
		path: `/notesync/v1/tickets/${ ticketId }/tasks/${ taskIndex }`,
		method: 'POST',
		data: {
			completed,
		},
	} );
}
