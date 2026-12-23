/**
 * Forms to CRM: the screen's action buttons (SPEC §9). Each button with `data-perfcrm-action` sends its
 * route's request with wp.apiFetch (whose middleware adds the REST nonce), shows the route's message in our
 * own notice and reloads the tab. Without JavaScript the screen still renders; the buttons do nothing.
 */
( function () {
	'use strict';

	var apiFetch = window.wp && window.wp.apiFetch;
	var KEY = 'perfcrm-notice';

	function show( type, message ) {
		var notice = document.querySelector( '[data-perfcrm-notice]' );
		if ( ! notice || ! message ) {
			return;
		}
		var p = document.createElement( 'p' );
		p.textContent = message;
		notice.className = 'notice notice-' + type;
		notice.setAttribute( 'role', 'error' === type ? 'alert' : 'status' );
		notice.textContent = '';
		notice.appendChild( p );
		notice.hidden = false;
	}

	function body( button ) {
		var data = JSON.parse( button.getAttribute( 'data-perfcrm-body' ) || '{}' );
		( button.getAttribute( 'data-perfcrm-inputs' ) || '' ).split( ' ' ).forEach( function ( id ) {
			var input = id && document.getElementById( id );
			if ( input ) {
				data[ input.name ] = input.value;
			}
		} );
		return data;
	}

	function run( button, data ) {
		button.disabled = true;
		return apiFetch( {
			path: '/performant-crm/v1' + button.getAttribute( 'data-perfcrm-action' ),
			method: button.getAttribute( 'data-perfcrm-method' ) || 'POST',
			data: data,
		} ).then(
			function ( response ) {
				try {
					window.sessionStorage.setItem( KEY, ( response && response.message ) || '' );
				} catch ( e ) {}
				window.location.reload();
			},
			function ( error ) {
				button.disabled = false;
				if ( error && 'perfcrm_switch_needs_confirm' === error.code && ! data.confirm_switch ) {
					if ( window.confirm( error.message ) ) {
						data.confirm_switch = true;
						return run( button, data );
					}
					return;
				}
				show( 'error', ( error && error.message ) || 'Error' );
			}
		);
	}

	try {
		show( 'success', window.sessionStorage.getItem( KEY ) );
		window.sessionStorage.removeItem( KEY );
	} catch ( e ) {}

	if ( ! apiFetch ) {
		return;
	}
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest && event.target.closest( '[data-perfcrm-action]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var question = button.getAttribute( 'data-perfcrm-confirm' );
		if ( question && ! window.confirm( question ) ) {
			return;
		}
		run( button, body( button ) );
	} );
} )();
