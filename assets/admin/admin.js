/**
 * Dotance Chat admin — drives the indexing loop.
 */
( function () {
	'use strict';

	var cfg = window.dotanceChatAdmin || {};
	var i18n = cfg.i18n || {};
	var looping = false;
	var stopped = false;

	function el( id ) {
		return document.getElementById( id );
	}

	function post( path, body ) {
		return request( 'POST', path, body );
	}

	function request( method, path, body ) {
		return fetch( cfg.root + path, {
			method: method,
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					throw new Error( ( data && data.message ) || i18n.failed );
				}

				return data;
			} );
		} );
	}

	function log( message ) {
		var box = el( 'dotance-chat-log' );

		if ( ! box || ! message ) {
			return;
		}

		var line = document.createElement( 'p' );
		line.textContent = message;
		box.appendChild( line );
		box.hidden = false;
		box.scrollTop = box.scrollHeight;
	}

	function sprintf( template, done, total ) {
		return String( template )
			.replace( '%1$d', done )
			.replace( '%2$d', total );
	}

	function paint( state, note ) {
		var wrap = el( 'dotance-chat-progress' );
		var fill = el( 'dotance-chat-progress-fill' );
		var text = el( 'dotance-chat-progress-text' );
		var total = state.total || 0;
		var done = state.processed || 0;
		var percent = total > 0 ? Math.round( ( done / total ) * 100 ) : 0;

		wrap.hidden = false;
		fill.style.width = percent + '%';
		text.textContent = sprintf( i18n.progress, done, total ) + ( note ? ' — ' + note : '' );

		el( 'dotance-chat-cancel' ).hidden = ! state.running;
		el( 'dotance-chat-start' ).disabled = !! state.running;
		el( 'dotance-chat-rebuild' ).disabled = !! state.running;

		if ( state.stats ) {
			el( 'dotance-chat-stat-chunks' ).textContent = state.stats.chunks;
			el( 'dotance-chat-stat-posts' ).textContent = state.stats.posts;
		}
	}

	function loop() {
		if ( stopped ) {
			looping = false;
			return;
		}

		post( '/index/step' ).then( function ( state ) {
			var waiting = state.retry_after > 0;

			paint( state, waiting ? i18n.waiting : i18n.working );

			if ( state.errors && state.errors.length ) {
				var box = el( 'dotance-chat-log' );
				box.textContent = '';
				box.hidden = false;
				state.errors.forEach( function ( message ) {
					var line = document.createElement( 'p' );
					line.textContent = message;
					box.appendChild( line );
				} );
			}

			if ( ! state.running ) {
				looping = false;
				paint( state, state.message || '' );
				return;
			}

			window.setTimeout( loop, waiting ? state.retry_after * 1000 : 250 );
		} ).catch( function ( error ) {
			looping = false;
			log( error.message );
			post( '/index/state' ).then( function ( state ) {
				paint( state, error.message );
			} );
		} );
	}

	function start( rebuild ) {
		if ( looping ) {
			return;
		}

		if ( rebuild && ! window.confirm( el( 'dotance-chat-rebuild' ).dataset.confirm ) ) {
			return;
		}

		looping = true;
		stopped = false;

		post( '/index/start', { rebuild: !! rebuild } ).then( function ( state ) {
			paint( state, i18n.starting );
			loop();
		} ).catch( function ( error ) {
			looping = false;
			log( error.message );
		} );
	}

	function on( id, handler ) {
		var node = el( id );

		if ( node ) {
			node.addEventListener( 'click', handler );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		on( 'dotance-chat-start', function () {
			start( false );
		} );

		on( 'dotance-chat-rebuild', function () {
			start( true );
		} );

		on( 'dotance-chat-cancel', function () {
			stopped = true;
			post( '/index/cancel' ).then( function ( state ) {
				looping = false;
				paint( state, i18n.cancelled );
			} );
		} );

		on( 'dotance-chat-ask', function () {
			var input = el( 'dotance-chat-question' );
			var out = el( 'dotance-chat-answer' );
			var question = input.value.trim();

			if ( ! question ) {
				return;
			}

			out.hidden = false;
			out.textContent = i18n.asking;

			request( 'GET', '/chat/session' ).then( function ( session ) {
				return post( '/chat', {
					question: question,
					session_id: session.session_id,
					nonce: session.nonce,
					page_url: window.location.href
				} );
			} ).then( function ( data ) {
				out.textContent = '';

				var answer = document.createElement( 'p' );
				answer.textContent = data.answer;
				out.appendChild( answer );

				var meta = document.createElement( 'p' );
				meta.className = 'dotance-chat-answer-meta';
				meta.textContent = 'intent: ' + data.intent + ( data.lang ? '  |  lang: ' + data.lang : '' );
				out.appendChild( meta );

				( data.sources || [] ).forEach( function ( source ) {
					var line = document.createElement( 'p' );
					var link = document.createElement( 'a' );
					link.href = source.url;
					link.textContent = source.title || source.url;
					link.target = '_blank';
					link.rel = 'noopener';
					line.appendChild( link );
					out.appendChild( line );
				} );
			} ).catch( function ( error ) {
				out.textContent = error.message;
			} );
		} );

		on( 'dotance-chat-test', function () {
			var out = el( 'dotance-chat-test-result' );
			out.textContent = i18n.testing;

			post( '/provider/test' ).then( function ( data ) {
				var parts = [];

				Object.keys( data ).forEach( function ( role ) {
					// The provider's own message already says what happened; a failure
					// is named in words rather than marked with a symbol.
					parts.push( role + ': ' + ( data[ role ].ok ? '' : 'failed. ' ) + data[ role ].message );
				} );

				out.textContent = parts.join( '  |  ' );
			} ).catch( function ( error ) {
				out.textContent = error.message;
			} );
		} );
	} );
}() );
