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

	// Which button goes under an answer. The server names the situation.
	var CONTACT = { quote: 'ctaQuote', person: 'ctaPerson', question: 'ctaQuestion', reply: 'ctaReply' };

	var state = {
		open: false,
		busy: false,
		session: '',
		nonce: '',
		turns: 0,
		sending: false,
		dismissed: false,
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
			state.dismissed = !! saved.dismissed;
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
				dismissed: state.dismissed,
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
			// Only the nonce expires. Keeping the session keeps the conversation,
			// and a contact form filled in slowly is not mistaken for a bot.
			state.session = state.session || data.session_id;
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

	function links( row, label, items ) {
		if ( items && items.length ) {
			var list = make( 'div', 'ask-sources' );

			list.appendChild( make( 'span', 'ask-sources-label', label ) );

			items.forEach( function ( source ) {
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
	}

	// `data` is a chat response, or a transcript entry with the same fields.
	function bubble( role, text, data ) {
		var row = make( 'div', 'ask-msg ask-msg--new ask-msg--' + role );

		// Once only: coming back from the contact form must not replay them all.
		row.addEventListener( 'animationend', function () {
			row.classList.remove( 'ask-msg--new' );
		} );

		data = data || {};
		row.appendChild( make( 'p', 'ask-bubble', text ) );
		links( row, t.sources, data.sources );
		links( row, t.related, data.related );

		ui.log.appendChild( row );
		reveal( row );

		return row;
	}

	// Scroll to the end, but never so far that the start of the message is lost:
	// a price above the fold is a price nobody reads.
	function reveal( row ) {
		ui.log.scrollTop = Math.min( ui.log.scrollHeight, Math.max( 0, row.offsetTop - 10 ) );
	}

	function remember( role, text, data ) {
		data = data || {};
		state.transcript.push( {
			role: role,
			text: text,
			sources: data.sources || [],
			related: data.related || [],
			contact: data.contact || ''
		} );
		save();
	}

	function restore() {
		if ( state.transcript.length ) {
			state.transcript.forEach( function ( item, index ) {
				var row = bubble( item.role, item.text, item );

				if ( index === state.transcript.length - 1 ) {
					offerContact( row, item.contact );
				}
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

		clearOffer();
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

			var row = bubble( 'bot', data.answer, data );

			state.turns += 1;
			remember( 'bot', data.answer, data );
			offerContact( row, data.contact );
		} ).catch( function ( error ) {
			pending.remove();
			bubble( 'bot', error.message || t.error );
		} ).then( function () {
			state.busy = false;
			ui.send.disabled = false;
			ui.input.focus();
		} );
	}

	/* ---------------------------------------------------------------
	 * Contact
	 * ------------------------------------------------------------ */

	function clearOffer() {
		if ( ui.offer ) {
			ui.offer.remove();
			ui.offer = null;
		}
	}

	// A button under the answer, never a form on top of it. "No thanks" holds for
	// the whole session; only a visitor who then asks for a person sees it again.
	function offerContact( row, kind ) {
		if ( ! cfg.leads || state.leadDone || ! CONTACT[ kind ] || ( state.dismissed && 'person' !== kind ) ) {
			return;
		}

		clearOffer();

		var label = t[ CONTACT[ kind ] ];
		var go = make( 'button', 'ask-button', label );
		var no = make( 'button', 'ask-link', t.dismiss );

		ui.offer = make( 'div', 'ask-offer' );
		go.type = 'button';
		no.type = 'button';
		go.addEventListener( 'click', function () {
			openContact( label );
		} );
		no.addEventListener( 'click', function () {
			state.dismissed = true;
			save();
			clearOffer();
			ui.input.focus();
		} );
		ui.offer.appendChild( go );
		ui.offer.appendChild( no );
		row.appendChild( ui.offer );
		reveal( row );
	}

	function openContact( label ) {
		ui.scroll = ui.log.scrollTop;
		ui.leadTitle.textContent = label;
		ui.log.hidden = true;
		ui.form.hidden = true;
		ui.lead.hidden = false;
		ui.leadTitle.focus();
	}

	// Back to the same message. Whatever was typed stays in the fields.
	function closeContact( focus ) {
		ui.lead.hidden = true;
		ui.log.hidden = false;
		ui.form.hidden = false;
		ui.log.scrollTop = ui.scroll || 0;

		if ( focus ) {
			( ui.offer ? ui.offer.firstChild : ui.input ).focus( { preventScroll: true } );
		}
	}

	function sending( on ) {
		state.sending = on;
		ui.leadSubmit.disabled = on;
		ui.leadSubmit.textContent = on ? t.sending : t.submit;
		ui.lead.setAttribute( 'aria-busy', on ? 'true' : 'false' );
	}

	function submitLead( event ) {
		event.preventDefault();

		if ( state.sending ) {
			return;
		}

		sending( true );
		ui.leadError.textContent = '';
		ui.leadName.removeAttribute( 'aria-invalid' );
		ui.leadEmail.removeAttribute( 'aria-invalid' );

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
			clearOffer();
			closeContact();

			var row = bubble( 'bot', data.message || t.leadThanks );

			row.classList.add( 'ask-msg--done' );
			row.tabIndex = -1;
			remember( 'bot', data.message || t.leadThanks );
			// The message, not the composer: on a phone that would raise the
			// keyboard over the confirmation.
			row.focus();
		} ).catch( function ( error ) {
			var wrong = { dotance_chat_lead_name: ui.leadName, dotance_chat_lead_email: ui.leadEmail }[ error.code ];

			ui.leadError.textContent = ( error.code && error.message ) || t.error;

			if ( wrong ) {
				wrong.setAttribute( 'aria-invalid', 'true' );
				wrong.focus();
			}
		} ).then( function () {
			sending( false );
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
			( ui.lead.hidden ? ui.input : ui.leadTitle ).focus();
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

	// For a cookie banner, or anything else that needs the corner for a moment.
	// Nothing is closed or lost: it is only out of sight until resumed.
	function pause( on ) {
		ui.root.hidden = on;
	}

	// iOS and Android lay the keyboard over the page instead of shrinking it, so
	// the panel has to be told how much of the bottom is covered. Pinch zoom also
	// shrinks the visual viewport and must not count.
	function watchKeyboard() {
		var view = window.visualViewport;

		if ( ! view ) {
			return;
		}

		function fit() {
			var covered = 1 === view.scale ? Math.max( 0, window.innerHeight - view.height - view.offsetTop ) : 0;

			ui.root.style.setProperty( '--ask-keyboard', ( covered > 80 ? Math.round( covered ) : 0 ) + 'px' );
		}

		view.addEventListener( 'resize', fit );
		view.addEventListener( 'scroll', fit );
	}

	/* ---------------------------------------------------------------
	 * Build
	 * ------------------------------------------------------------ */

	function field( form, type, label, required, autocomplete ) {
		var wrap = make( 'label', 'ask-field' );
		var input = document.createElement( 'textarea' === type ? 'textarea' : 'input' );

		wrap.appendChild( make( 'span', null, label ) );

		if ( 'textarea' !== type ) {
			input.type = type;
		} else {
			input.rows = 2;
		}

		if ( autocomplete ) {
			input.autocomplete = autocomplete;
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

		// Clear of a sticky bar or a back-to-top button; both default to 0.
		ui.root.style.setProperty( '--ask-offset-bottom', ( parseInt( cfg.offsetBottom, 10 ) || 0 ) + 'px' );
		ui.root.style.setProperty( '--ask-offset-side', ( parseInt( cfg.offsetSide, 10 ) || 0 ) + 'px' );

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
		// The corner is physical, so the root stays left to right; the text is not.
		ui.panel.dir = window.getComputedStyle( host ).direction;

		var header = make( 'div', 'ask-header' );
		header.appendChild( make( 'span', 'ask-dot' ) );

		var heading = make( 'div', 'ask-heading' );
		heading.appendChild( make( 'h2', 'ask-title', t.title ) );

		if ( t.disclosure ) {
			heading.appendChild( make( 'p', 'ask-disclosure', t.disclosure ) );
		}

		header.appendChild( heading );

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

		// Contact view: takes the place of the conversation, never sits on it.
		ui.lead = make( 'form', 'ask-lead' );
		ui.lead.hidden = true;

		var back = make( 'button', 'ask-back' );
		back.type = 'button';
		back.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20 11H7.8l5.6-5.6L12 4l-8 8 8 8 1.4-1.4L7.8 13H20v-2Z"/></svg>';
		back.appendChild( make( 'span', null, t.back ) );
		ui.lead.appendChild( back );

		ui.leadTitle = make( 'h3', 'ask-lead-title' );
		ui.leadTitle.tabIndex = -1;
		ui.lead.appendChild( ui.leadTitle );
		ui.lead.appendChild( make( 'p', 'ask-lead-intro', t.leadIntro ) );
		ui.leadEmail = field( ui.lead, 'email', t.email, true, 'email' );
		ui.leadName = field( ui.lead, 'text', t.name, true, 'name' );

		var more = make( 'details', 'ask-more' );
		more.appendChild( make( 'summary', null, t.more ) );
		ui.leadPhone = field( more, 'tel', t.phone, false, 'tel' );
		ui.leadMessage = field( more, 'textarea', t.message, false );
		ui.lead.appendChild( more );

		// Honeypot: not visible, never announced, never focusable.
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

		ui.lead.appendChild( leadActions );

		var use = make( 'p', 'ask-lead-use', t.leadUse );

		if ( cfg.privacy ) {
			var policy = make( 'a', null, t.privacy );

			policy.href = cfg.privacy;
			policy.target = '_blank';
			policy.rel = 'noopener';
			use.appendChild( document.createTextNode( ' ' ) );
			use.appendChild( policy );
		}

		ui.lead.appendChild( use );
		ui.panel.appendChild( ui.lead );

		// Composer.
		var form = make( 'form', 'ask-form' );
		ui.form = form;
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

		back.addEventListener( 'click', function () {
			closeContact( true );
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
			if ( 'Escape' !== event.key || ! state.open ) {
				return;
			}

			// One step at a time: out of the form first, then out of the chat.
			if ( ui.lead.hidden ) {
				close();
			} else {
				closeContact( true );
			}
		} );

		window.addEventListener( 'dotance-chat:pause', function () {
			pause( true );
		} );
		window.addEventListener( 'dotance-chat:resume', function () {
			pause( false );
		} );

		// Set before this script ran, when nobody was listening for the event yet.
		if ( window.dotanceChatPaused ) {
			pause( true );
		}

		watchKeyboard();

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
