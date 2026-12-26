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

	// The mapping editor (F2): add and remove rows, save the whole mapping, show a 400 beside its input.
	function editor( form ) {
		if ( ! form ) {
			return;
		}
		var rows = form.querySelector( '[data-perfcrm-pairs]' );
		var add = form.querySelector( '[data-perfcrm-add]' );
		var max = parseInt( form.getAttribute( 'data-max' ), 10 ) || 30;

		function limit() {
			var full = rows.querySelectorAll( '[data-perfcrm-pair]' ).length >= max;
			add.disabled = full;
			form.querySelector( '[data-perfcrm-max]' ).hidden = ! full;
		}

		// The rule rows (F10): at most five, each value hidden for "is empty" and "is not empty".
		var rules = form.querySelector( '[data-perfcrm-rules]' );
		var ruleAdd = form.querySelector( '[data-perfcrm-rule-add]' );
		var ruleMax = parseInt( rules.getAttribute( 'data-max-rules' ), 10 ) || 5;

		function ruleLimit() {
			var full = rules.querySelectorAll( '[data-perfcrm-rule]' ).length >= ruleMax;
			ruleAdd.disabled = full;
			form.querySelector( '[data-perfcrm-rule-max]' ).hidden = ! full;
		}

		function ruleValue( row ) {
			var op = row.querySelector( '[name="rule_op"]' ).value;
			row.querySelector( '[data-perfcrm-rule-value]' ).hidden = 'empty' === op || 'not_empty' === op;
		}

		function clear() {
			form.querySelectorAll( '[data-perfcrm-error]' ).forEach( function ( slot ) {
				slot.hidden = true;
				slot.textContent = '';
			} );
		}

		// A rule's error: the server names it as rules.<n>.<key>, or rules for the count.
		function ruleSlot( field ) {
			var match = /^rules\.(\d+)\./.exec( field || '' );
			var row = match ? rules.querySelectorAll( '[data-perfcrm-rule]' )[ parseInt( match[ 1 ], 10 ) ] : null;
			return row ? row.querySelector( '[data-perfcrm-error]' ) : null;
		}

		function slot( field ) {
			if ( ruleSlot( field ) ) {
				return ruleSlot( field );
			}
			var pairs = rows.querySelectorAll( '[data-perfcrm-pair]' );
			var match = /^pairs\[(\d+)\]/.exec( field || '' );
			var row = match ? pairs[ parseInt( match[ 1 ], 10 ) ] : null;
			pairs.forEach( function ( pair ) {
				if ( ! row && field && pair.querySelector( '[name="crm_field"]' ).value === field ) {
					row = pair;
				}
			} );
			return row
				? row.querySelector( '[data-perfcrm-error]' )
				: form.querySelector( '[data-perfcrm-error="' + ( field || '' ).replace( /[^a-z_]/g, '' ) + '"]' );
		}

		// Under a chosen date, dropdown or multiple-choice field, say what the CRM accepts.
		function note( pair ) {
			var option = pair.querySelector( '[name="crm_field"] option:checked' );
			var kind = option ? option.getAttribute( 'data-kind' ) : '';
			var text = 'date' === kind ? 'data-note-date' : 'choice' === kind || 'multi' === kind ? 'data-note-options' : '';
			pair.querySelector( '[data-perfcrm-note]' ).textContent = text ? form.getAttribute( text ) : '';
		}

		rows.addEventListener( 'change', function ( event ) {
			var pair = event.target.closest( '[data-perfcrm-pair]' );
			if ( pair ) {
				note( pair );
			}
		} );
		rows.querySelectorAll( '[data-perfcrm-pair]' ).forEach( note );

		function data() {
			var pairs = [];
			rows.querySelectorAll( '[data-perfcrm-pair]' ).forEach( function ( pair ) {
				pairs.push( {
					crm_field: pair.querySelector( '[name="crm_field"]' ).value,
					form_field: pair.querySelector( '[name="form_field"]' ).value,
				} );
			} );
			var chosen = [];
			rules.querySelectorAll( '[data-perfcrm-rule]' ).forEach( function ( row ) {
				var op = row.querySelector( '[name="rule_op"]' ).value;
				var rule = { form_field: row.querySelector( '[name="rule_field"]' ).value, op: op };
				if ( 'empty' !== op && 'not_empty' !== op ) {
					rule.value = row.querySelector( '[name="rule_value"]' ).value;
				}
				chosen.push( rule );
			} );
			var existing = form.querySelector( '[name="existing"]:checked' );
			return {
				source: form.getAttribute( 'data-source' ),
				form_id: parseInt( form.getAttribute( 'data-form-id' ), 10 ),
				email_field: form.elements.email_field.value,
				consent_field: form.elements.consent_field.value,
				existing: existing ? existing.value : 'keep',
				on: form.elements.on.checked,
				pairs: pairs,
				rules: chosen,
			};
		}

		add.addEventListener( 'click', function () {
			rows.appendChild( document.getElementById( 'perfcrm-pair-template' ).content.cloneNode( true ) );
			limit();
		} );
		ruleAdd.addEventListener( 'click', function () {
			var row = document.getElementById( 'perfcrm-rule-template' ).content.firstElementChild.cloneNode( true );
			rules.appendChild( row );
			ruleValue( row );
			ruleLimit();
		} );
		rules.addEventListener( 'change', function ( event ) {
			var row = event.target.closest( '[data-perfcrm-rule]' );
			if ( row && event.target.name === 'rule_op' ) {
				ruleValue( row );
			}
		} );
		rules.addEventListener( 'click', function ( event ) {
			var remove = event.target.closest( '[data-perfcrm-rule-remove]' );
			if ( remove ) {
				remove.closest( '[data-perfcrm-rule]' ).remove();
				ruleLimit();
			}
		} );
		rules.querySelectorAll( '[data-perfcrm-rule]' ).forEach( ruleValue );
		rows.addEventListener( 'click', function ( event ) {
			var remove = event.target.closest( '[data-perfcrm-remove]' );
			if ( remove ) {
				remove.closest( '[data-perfcrm-pair]' ).remove();
				limit();
			}
		} );
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			clear();
			var save = form.querySelector( '[type="submit"]' );
			save.disabled = true;
			apiFetch( { path: '/performant-crm/v1/mappings', method: 'POST', data: data() } ).then(
				function () {
					try {
						window.sessionStorage.setItem( KEY, form.getAttribute( 'data-saved' ) );
					} catch ( e ) {}
					// Back to the list on this same screen, built here rather than read from the page.
					var url = new URL( window.location.href );
					url.searchParams.delete( 'edit' );
					window.location.assign( url.toString() );
				},
				function ( error ) {
					var message = ( error && error.message ) || 'Error';
					var where = slot( error && error.data && error.data.field );
					save.disabled = false;
					if ( where ) {
						where.textContent = message;
						where.hidden = false;
					}
					show( 'error', message );
				}
			);
		} );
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
	editor( document.getElementById( 'perfcrm-mapping' ) );

	// The foot (keep settings, retention) and the alert box, saved through POST /settings.
	settings( document.querySelector( '[data-perfcrm-settings]' ), function ( form ) {
		return {
			keep_data: form.elements.keep_data.checked,
			retention_days: parseInt( form.elements.retention_days.value, 10 ),
		};
	} );
	settings( document.querySelector( '[data-perfcrm-alert]' ), function ( form ) {
		return {
			alert_on: form.elements.alert_on.checked,
			alert_email: form.elements.alert_email.value,
		};
	} );

	function settings( form, data ) {
		if ( ! form ) {
			return;
		}
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var save = form.querySelector( '[type="submit"]' );
			save.disabled = true;
			apiFetch( {
				path: '/performant-crm/v1/settings',
				method: 'POST',
				data: data( form ),
			} ).then(
				function ( response ) {
					try {
						window.sessionStorage.setItem( KEY, ( response && response.message ) || '' );
					} catch ( e ) {}
					window.location.reload();
				},
				function ( error ) {
					save.disabled = false;
					show( 'error', ( error && error.message ) || 'Error' );
				}
			);
		} );
	}

	// The Entries tab's bulk actions: the ticked rows go to the chosen action's route.
	document.addEventListener( 'click', function ( event ) {
		var apply = event.target.closest && event.target.closest( '.perfcrm-entries .bulkactions .button.action' );
		if ( ! apply ) {
			return;
		}
		event.preventDefault();
		var action = apply.parentNode.querySelector( 'select' ).value;
		var ids = [];
		document.querySelectorAll( '.perfcrm-entries tbody input[name="ids[]"]:checked' ).forEach( function ( box ) {
			ids.push( parseInt( box.value, 10 ) );
		} );
		if ( ( 'resend' !== action && 'delete' !== action ) || ! ids.length ) {
			return;
		}
		var detached = document.createElement( 'button' );
		detached.setAttribute( 'data-perfcrm-action', '/entries/' + action );
		run( detached, { ids: ids } );
	} );

	// Copy diagnostics: the block is in a read-only box; select it, and copy when the browser allows.
	document.addEventListener( 'click', function ( event ) {
		var copy = event.target.closest && event.target.closest( '[data-perfcrm-copy]' );
		if ( ! copy ) {
			return;
		}
		var box = document.getElementById( copy.getAttribute( 'data-perfcrm-copy' ) );
		box.select();
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( box.value ).then( function () {
				show( 'success', copy.getAttribute( 'data-perfcrm-copied' ) );
			} );
		}
	} );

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
