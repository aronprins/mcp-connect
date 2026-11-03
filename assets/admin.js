/* global mcpConnect */
( function () {
	'use strict';

	var $ = function ( sel, root ) { return ( root || document ).querySelector( sel ); };
	var $$ = function ( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); };

	function post( action, fields, done ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( '_ajax_nonce', mcpConnect.nonce );
		Object.keys( fields || {} ).forEach( function ( key ) { body.append( key, fields[ key ] ); } );
		fetch( mcpConnect.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) { done( json && json.success ? json.data : null ); } )
			.catch( function () { done( null ); } );
	}

	/* ---------- Ability presets and section toggles ---------- */
	var boxes = $$( '.mcpc input[data-mcpc-type]' );
	var allowed = { read: [ 'read' ], write: [ 'read', 'write' ], all: [ 'read', 'write', 'delete' ], none: [] };

	function syncGroups() {
		$$( '.mcpc [data-mcpc-group-toggle]' ).forEach( function ( toggle ) {
			var members = $$( '.mcpc input[data-mcpc-group="' + toggle.dataset.mcpcGroupToggle + '"]' );
			var on = members.filter( function ( m ) { return m.checked; } ).length;
			toggle.checked = on === members.length;
			toggle.indeterminate = on > 0 && on < members.length;
		} );
	}

	$$( '.mcpc [data-mcpc-preset]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var types = allowed[ button.dataset.mcpcPreset ];
			boxes.forEach( function ( box ) { box.checked = types.indexOf( box.dataset.mcpcType ) !== -1; } );
			syncGroups();
		} );
	} );

	$$( '.mcpc [data-mcpc-group-toggle]' ).forEach( function ( toggle ) {
		toggle.addEventListener( 'change', function () {
			$$( '.mcpc input[data-mcpc-group="' + toggle.dataset.mcpcGroupToggle + '"]' ).forEach( function ( box ) { box.checked = toggle.checked; } );
			syncGroups();
		} );
	} );
	boxes.forEach( function ( box ) { box.addEventListener( 'change', syncGroups ); } );
	syncGroups();

	/* ---------- Confirm before destructive forms ---------- */
	$$( 'form[data-mcpc-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.dataset.mcpcConfirm ) ) { e.preventDefault(); }
		} );
	} );

	/* ---------- Tabs ---------- */
	$$( '[data-mcpc-tabs]' ).forEach( function ( tabs ) {
		var buttons = $$( '[data-mcpc-tab]', tabs );
		buttons.forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				buttons.forEach( function ( b ) {
					var active = b === button;
					b.classList.toggle( 'is-active', active );
					b.setAttribute( 'aria-selected', active ? 'true' : 'false' );
					$( '[data-mcpc-panel="' + b.dataset.mcpcTab + '"]', tabs ).hidden = ! active;
				} );
			} );
		} );
	} );

	/* ---------- Copy buttons ---------- */
	$$( '[data-mcpc-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var el = document.getElementById( button.dataset.mcpcCopy );
			var text = el.tagName === 'INPUT' ? el.value : el.textContent;
			var done = function () {
				var label = button.textContent;
				button.textContent = mcpConnect.i18n.copied;
				button.classList.add( 'is-copied' );
				setTimeout( function () { button.textContent = label; button.classList.remove( 'is-copied' ); }, 1600 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( done );
			} else {
				var ta = document.createElement( 'textarea' );
				ta.value = text; document.body.appendChild( ta ); ta.select();
				try { document.execCommand( 'copy' ); done(); } catch ( e ) {}
				document.body.removeChild( ta );
			}
		} );
	} );

	/* ---------- Self-test ---------- */
	$$( '[data-mcpc-selftest]' ).forEach( function ( testButton ) {
		var panel = testButton.closest( '[data-mcpc-connection]' );
		var result = $( '[data-mcpc-selftest-result]', panel );
		testButton.addEventListener( 'click', function () {
			testButton.disabled = true;
			var label = testButton.textContent;
			testButton.textContent = mcpConnect.i18n.testing;
			post( 'mcp_connect_selftest', { connection: panel.dataset.mcpcConnection, login: panel.dataset.mcpcLogin }, function ( data ) {
				testButton.disabled = false;
				testButton.textContent = label;
				result.hidden = false;
				result.className = 'mcpc-test__result ' + ( data && data.ok ? 'is-ok' : 'is-fail' );
				// Message is generated and escaped server-side and may contain a <code> snippet.
				result.innerHTML = data ? data.message : mcpConnect.i18n.testFailed;
			} );
		} );
	} );

	/* ---------- Live connection status ---------- */
	$$( '[data-mcpc-watch]' ).forEach( function ( live ) {
		if ( live.classList.contains( 'is-connected' ) ) { return; }
		var panel = live.closest( '[data-mcpc-connection]' );
		var text = $( '[data-mcpc-live-text]', live );
		var inSetup = !! live.closest( '.mcpc-setup' );
		var timer = setInterval( function () {
			if ( document.hidden ) { return; }
			post( 'mcp_connect_status', { connection: panel ? panel.dataset.mcpcConnection : 'default' }, function ( data ) {
				if ( ! data ) { return; }
				text.textContent = data.text;
				if ( data.connected ) {
					clearInterval( timer );
					live.classList.add( 'is-connected' );
					if ( inSetup ) {
						// Reload so the step list shows everything as done.
						setTimeout( function () { window.location.reload(); }, 2500 );
					}
				}
			} );
		}, 4000 );
	} );

	/* ---------- Connection editor ---------- */
	var access = $( '[data-mcpc-access]' );
	if ( access ) {
		var syncAccess = function () {
			var checked = $( 'input[name=access]:checked', access );
			var mode = checked ? checked.value : '';
			$$( '[data-mcpc-access-for]', access ).forEach( function ( box ) {
				box.hidden = box.dataset.mcpcAccessFor !== mode;
			} );
		};
		$$( 'input[name=access]', access ).forEach( function ( r ) { r.addEventListener( 'change', syncAccess ); } );
		syncAccess();
	}

	function chooseCustom() {
		var custom = $( 'input[name=abilities_mode][value=custom]' );
		if ( custom ) { custom.checked = true; }
	}
	var pickKinds = { read: [ 'read' ], write: [ 'read', 'write' ], all: [ 'read', 'write', 'delete' ], none: [] };
	$$( '[data-mcpc-pick]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var kinds = pickKinds[ button.dataset.mcpcPick ];
			$$( '.mcpc-pick-list input[data-mcpc-kind]' ).forEach( function ( box ) {
				box.checked = kinds.indexOf( box.dataset.mcpcKind ) !== -1;
			} );
			chooseCustom();
		} );
	} );
	$$( '.mcpc-pick-list input' ).forEach( function ( box ) { box.addEventListener( 'change', chooseCustom ); } );
}() );
