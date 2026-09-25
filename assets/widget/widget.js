/**
 * Dotance Chat chat widget. Vanilla JS, rendered inside a shadow root so the theme
 * and the widget cannot style each other by accident.
 */
( function () {
	'use strict';

	var cfg = window.dotanceChatWidget;

	if ( ! cfg || ! cfg.root ) {
		return;
	}

	var t = cfg.i18n || {};
	var STORE = 'dotance-chat-session';

	var state = {
		open: false,
		busy: false,
		session: '',
		nonce: '',
		turns: 0,
		leadOffered: false,
		leadDone: false,
		transcript: []
	};

	var ui = {};

	/* ---------------------------------------------------------------
	 * Storage
	 * ------------------------------------------------------------ */

	function load() {
		try {
			var saved = JSON.parse( window.sessionStorage.getItem( STORE ) || '{}' );

			state.session = saved.session || '';
			state.nonce = saved.nonce || '';
			state.turns = saved.turns || 0;
			state.leadDone = !! saved.leadDone;
			state.transcript = Array.isArray( saved.transcript ) ? saved.transcript : [];
		} catch ( e ) {
			// A private window with storage blocked: carry on without memory.
		}
	}

	function save() {
		try {
			window.sessionStorage.setItem( STORE, JSON.stringify( {
				session: state.session,
				nonce: state.nonce,
				turns: state.turns,
				leadDone: state.leadDone,
				transcript: state.transcript.slice( -20 )
			} ) );
		} catch ( e ) {
			// Not fatal.
		}
	}

	/* ---------------------------------------------------------------
	 * Requests
	 * ------------------------------------------------------------ */

	function call( path, body ) {
		return fetch( cfg.root + path, {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json' },
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					var error = new Error( ( data && data.message ) || t.error );
					error.code = data && data.code;
					throw error;
				}

				return data;
			} );
		} );
	}

	function session() {
		if ( state.session && state.nonce ) {
			return Promise.resolve();
		}

		return call( '/chat/session' ).then( function ( data ) {
			state.session = data.session_id;
			state.nonce = data.nonce;
			save();
		} );
	}

	// A nonce from a long-open tab can expire; fetch a fresh one and try once more.
	function withSession( send ) {
		return session().then( send ).catch( function ( error ) {
			if ( 'dotance_chat_stale_nonce' !== error.code ) {
				throw error;
			}

			state.session = '';
			state.nonce = '';

			return session().then( send );
		} );
	}

	/* ---------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------ */

	function make( tag, className, text ) {
		var node = document.createElement( tag );

		if ( className ) {
			node.className = className;
		}

		if ( text ) {
			node.textContent = text;
		}

		return node;
	}

	function bubble( role, text, sources ) {
		var row = make( 'div', 'ask-msg ask-msg--' + role );

		row.appendChild( make( 'p', 'ask-bubble', text ) );

		if ( sources && sources.length ) {
			var list = make( 'div', 'ask-sources' );

			list.appendChild( make( 'span', 'ask-sources-label', t.sources ) );

			sources.forEach( function ( source ) {
				var link = make( 'a', 'ask-chip' );
				link.href = source.url;
				link.target = '_blank';
				link.rel = 'noopener nofollow';
				link.innerHTML = '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path fill="currentColor" d="M9 2h5v5h-1.5V4.56L7.3 9.76 6.24 8.7l5.2-5.2H9V2ZM3 4h4v1.5H4.5v6h6V9H12v4H3V4Z"/></svg>';
				link.appendChild( make( 'span', null, source.title || source.url ) );
				list.appendChild( link );
			} );

			row.appendChild( list );
		}

		ui.log.appendChild( row );
		ui.log.scrollTop = ui.log.scrollHeight;

		return row;
	}

	function remember( role, text, sources ) {
		state.transcript.push( { role: role, text: text, sources: sources || [] } );
		save();
	}

	function restore() {
		if ( state.transcript.length ) {
			state.transcript.forEach( function ( item ) {
				bubble( item.role, item.text, item.sources );
			} );

			return;
		}

		if ( t.welcome ) {
			bubble( 'bot', t.welcome );
		}
	}

	/* ---------------------------------------------------------------
	 * Conversation
	 * ------------------------------------------------------------ */

	function ask( question ) {
		if ( state.busy || ! question ) {
			return;
		}

		state.busy = true;
		ui.send.disabled = true;

		bubble( 'user', question );
		remember( 'user', question );

		var pending = bubble( 'bot', '' );
		pending.classList.add( 'ask-msg--pending' );
		pending.querySelector( '.ask-bubble' ).setAttribute( 'aria-label', t.thinking );
		pending.querySelector( '.ask-bubble' ).innerHTML = '<span></span><span></span><span></span>';

		withSession( function () {
			return call( '/chat', {
				question: question,
				session_id: state.session,
				nonce: state.nonce,
				page_url: window.location.href,
				website: ''
			} );
		} ).then( function ( data ) {
			pending.remove();
			bubble( 'bot', data.answer, data.sources );
			remember( 'bot', data.answer, data.sources );

			state.turns += 1;
			save();

			if ( cfg.leads && ! state.leadDone && ! state.leadOffered && isLeadIntent( data.intent ) ) {
				offerLead();
			}
		} ).catch( function ( error ) {
			pending.remove();
			bubble( 'bot', error.message || t.error );
		} ).then( function () {
			state.busy = false;
			ui.send.disabled = false;
			ui.input.focus();
		} );
	}

	function isLeadIntent( intent ) {
		return 'lead' === intent || 'handoff' === intent;
	}

	/* ---------------------------------------------------------------
	 * Lead form
	 * ------------------------------------------------------------ */

	function offerLead() {
		state.leadOffered = true;
		ui.lead.hidden = false;
		ui.log.scrollTop = ui.log.scrollHeight;
	}

	function submitLead( event ) {
		event.preventDefault();

		if ( state.busy ) {
			return;
		}

		state.busy = true;
		ui.leadSubmit.disabled = true;
		ui.leadError.textContent = '';

		withSession( function () {
			return call( '/lead', {
				name: ui.leadName.value,
				email: ui.leadEmail.value,
				phone: ui.leadPhone.value,
				message: ui.leadMessage.value,
				session_id: state.session,
				nonce: state.nonce,
				page_url: window.location.href,
				website: ui.leadTrap.value
			} );
		} ).then( function ( data ) {
			state.leadDone = true;
			save();

			ui.lead.hidden = true;
			bubble( 'bot', data.message || t.leadThanks );
			remember( 'bot', data.message || t.leadThanks );
		} ).catch( function ( error ) {
			ui.leadError.textContent = error.message || t.error;
		} ).then( function () {
			state.busy = false;
			ui.leadSubmit.disabled = false;
		} );
	}

	/* ---------------------------------------------------------------
	 * Panel
	 * ------------------------------------------------------------ */

	function open() {
		state.open = true;
		ui.panel.hidden = false;
		ui.launcher.setAttribute( 'aria-expanded', 'true' );
		ui.launcher.setAttribute( 'aria-label', t.close );
		ui.root.classList.add( 'is-open' );

		session().catch( function ( error ) {
			bubble( 'bot', error.message || t.error );
		} );

		window.setTimeout( function () {
			ui.input.focus();
		}, 50 );
	}

	function close() {
		state.open = false;
		ui.panel.hidden = true;
		ui.launcher.setAttribute( 'aria-expanded', 'false' );
		ui.launcher.setAttribute( 'aria-label', t.open );
		ui.root.classList.remove( 'is-open' );
		ui.launcher.focus();
	}

	/* ---------------------------------------------------------------
	 * Build
	 * ------------------------------------------------------------ */

	function field( form, type, label, required ) {
		var wrap = make( 'label', 'ask-field' );
		var input = document.createElement( 'textarea' === type ? 'textarea' : 'input' );

		wrap.appendChild( make( 'span', null, label ) );

		if ( 'textarea' !== type ) {
			input.type = type;
		} else {
			input.rows = 2;
		}

		if ( required ) {
			input.required = true;
		}

		wrap.appendChild( input );
		form.appendChild( wrap );

		return input;
	}

	function build() {
		var host = document.getElementById( 'dotance-chat-widget-root' );

		if ( ! host || ! host.attachShadow ) {
			return false;
		}

		var shadow = host.attachShadow( { mode: 'open' } );
		var link = document.createElement( 'link' );

		link.rel = 'stylesheet';
		link.href = cfg.css;
		shadow.appendChild( link );

		ui.root = make( 'div', 'ask-root' );
		ui.root.setAttribute( 'data-position', cfg.position || 'bottom-right' );
		ui.root.setAttribute( 'data-theme', cfg.theme || 'light' );

		// Every design choice arrives as a CSS custom property, so the stylesheet
		// stays one file and the Design screen can preview it without a rebuild.
		if ( cfg.color ) {
			ui.root.style.setProperty( '--ask-accent', cfg.color );
		}

		Object.keys( cfg.style || {} ).forEach( function ( name ) {
			var value = cfg.style[ name ];

			if ( '' !== value && null !== value ) {
				ui.root.style.setProperty( '--ask-' + name, value );
			}
		} );

		// Launcher.
		ui.launcher = make( 'button', 'ask-launcher' );
		ui.launcher.type = 'button';
		ui.launcher.setAttribute( 'aria-label', t.open );
		ui.launcher.setAttribute( 'aria-expanded', 'false' );
		ui.launcher.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3c5 0 9 3.4 9 7.6 0 4.2-4 7.6-9 7.6-.9 0-1.7-.1-2.5-.3L5 20l1-3.2C4.2 15.4 3 13.2 3 10.6 3 6.4 7 3 12 3Z"/></svg>';

		// Panel.
		ui.panel = make( 'div', 'ask-panel' );
		ui.panel.hidden = true;
		ui.panel.setAttribute( 'role', 'dialog' );
		ui.panel.setAttribute( 'aria-label', t.title );

		var header = make( 'div', 'ask-header' );
		header.appendChild( make( 'span', 'ask-dot' ) );
		header.appendChild( make( 'h2', 'ask-title', t.title ) );

		var closeButton = make( 'button', 'ask-close' );
		closeButton.type = 'button';
		closeButton.setAttribute( 'aria-label', t.close );
		closeButton.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="m12 10.6 5-5 1.4 1.4-5 5 5 5-1.4 1.4-5-5-5 5-1.4-1.4 5-5-5-5L7 5.6l5 5Z"/></svg>';
		header.appendChild( closeButton );
		ui.panel.appendChild( header );

		ui.log = make( 'div', 'ask-log' );
		ui.log.setAttribute( 'role', 'log' );
		ui.log.setAttribute( 'aria-live', 'polite' );
		ui.panel.appendChild( ui.log );

		// Lead form.
		ui.lead = make( 'form', 'ask-lead' );
		ui.lead.hidden = true;
		ui.lead.appendChild( make( 'p', 'ask-lead-intro', t.leadIntro ) );
		ui.leadName = field( ui.lead, 'text', t.name, true );
		ui.leadEmail = field( ui.lead, 'email', t.email, true );
		ui.leadPhone = field( ui.lead, 'tel', t.phone, false );
		ui.leadMessage = field( ui.lead, 'textarea', t.message, false );

		// Honeypot: off-screen, never announced, never focusable.
		var trap = make( 'div', 'ask-trap' );
		trap.setAttribute( 'aria-hidden', 'true' );
		ui.leadTrap = document.createElement( 'input' );
		ui.leadTrap.type = 'text';
		ui.leadTrap.tabIndex = -1;
		ui.leadTrap.autocomplete = 'off';
		trap.appendChild( ui.leadTrap );
		ui.lead.appendChild( trap );

		ui.leadError = make( 'p', 'ask-error' );
		ui.leadError.setAttribute( 'role', 'alert' );
		ui.lead.appendChild( ui.leadError );

		var leadActions = make( 'div', 'ask-lead-actions' );
		ui.leadSubmit = make( 'button', 'ask-button', t.submit );
		ui.leadSubmit.type = 'submit';
		leadActions.appendChild( ui.leadSubmit );

		var dismiss = make( 'button', 'ask-link', t.dismiss );
		dismiss.type = 'button';
		leadActions.appendChild( dismiss );
		ui.lead.appendChild( leadActions );
		ui.panel.appendChild( ui.lead );

		// Composer.
		var form = make( 'form', 'ask-form' );
		ui.input = document.createElement( 'input' );
		ui.input.type = 'text';
		ui.input.className = 'ask-input';
		ui.input.placeholder = t.placeholder;
		ui.input.setAttribute( 'aria-label', t.placeholder );
		ui.input.autocomplete = 'off';
		ui.input.maxLength = 500;
		form.appendChild( ui.input );

		ui.send = make( 'button', 'ask-send', t.send );
		ui.send.type = 'submit';
		form.appendChild( ui.send );
		ui.panel.appendChild( form );

		if ( t.poweredBy ) {
			var foot = make( 'p', 'ask-foot' );

			if ( t.poweredByUrl ) {
				var credit = make( 'a', '', t.poweredBy );

				credit.href = t.poweredByUrl;
				credit.target = '_blank';
				// nofollow because this link would otherwise appear on every page of
				// every site running the plugin, which search engines treat as a link
				// scheme; noopener because it opens in a new tab.
				credit.rel = 'nofollow noopener';
				foot.appendChild( credit );
			} else {
				foot.textContent = t.poweredBy;
			}

			ui.panel.appendChild( foot );
		}

		ui.root.appendChild( ui.panel );
		ui.root.appendChild( ui.launcher );
		shadow.appendChild( ui.root );

		// Events.
		ui.launcher.addEventListener( 'click', function () {
			if ( state.open ) {
				close();
			} else {
				open();
			}
		} );

		closeButton.addEventListener( 'click', close );

		dismiss.addEventListener( 'click', function () {
			ui.lead.hidden = true;
		} );

		function sendFromInput() {
			var question = ui.input.value.trim();

			if ( ! question ) {
				return;
			}

			ui.input.value = '';
			ask( question );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			sendFromInput();
		} );

		// Enter is how people send a chat message, and implicit form submission
		// cannot be relied on here -- verified failing in a real browser inside
		// the shadow root, 2026-09-10. isComposing keeps IME users safe: while
		// composing Japanese or Chinese, Enter confirms the word, it never sends.
		ui.input.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key && ! event.shiftKey && ! event.isComposing ) {
				event.preventDefault();
				sendFromInput();
			}
		} );

		ui.lead.addEventListener( 'submit', submitLead );

		ui.root.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && state.open ) {
				close();
			}
		} );

		return true;
	}

	function boot() {
		load();

		if ( ! build() ) {
			return;
		}

		restore();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
