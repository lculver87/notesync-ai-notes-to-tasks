( function () {
	const strings = window.notesyncAdmin || {};

	document.querySelectorAll( '[data-notesync-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', async function ( event ) {
			event.preventDefault();

			const targetId = button.getAttribute( 'data-notesync-copy' );
			const target = targetId ? document.getElementById( targetId ) : null;

			if ( ! target ) {
				return;
			}

			const text = target.textContent || target.innerText || '';

			try {
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					await navigator.clipboard.writeText( text );
				} else {
					const range = document.createRange();
					range.selectNodeContents( target );
					const selection = window.getSelection();

					if ( ! selection ) {
						throw new Error( 'copy_failed' );
					}

					selection.removeAllRanges();
					selection.addRange( range );
					document.execCommand( 'copy' );
					selection.removeAllRanges();
				}

				const original = button.textContent;
				button.textContent = strings.copiedLabel || 'Copied!';
				window.setTimeout( function () {
					button.textContent = original;
				}, 2000 );
			} catch ( error ) {
				window.alert( strings.copyFailedLabel || 'Could not copy to clipboard. Select the text and copy manually.' );
			}
		} );
	} );
}() );
