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

		report( state );
	}

	function add( parent, tag, text, className ) {
		var node = document.createElement( tag );

		if ( text ) {
			node.textContent = text;
		}

		if ( className ) {
			node.className = className;
		}

		parent.appendChild( node );

		return node;
	}

	function link( parent, url, text, newTab ) {
		var node = add( parent, 'a', text );

		node.href = url;

		if ( newTab ) {
			node.target = '_blank';
			node.rel = 'noopener';
		}

		return node;
	}

	// What the last run did, page by page. The same data draws it on load.
	function report( state ) {
		var pages = state.skipped_pages || [];
		var skipped = state.skipped || 0;
		var box = el( 'dotance-chat-skips' );
		var body = box.querySelector( 'tbody' );

		el( 'dotance-chat-summary' ).textContent = state.summary || '';
		el( 'dotance-chat-nothing' ).hidden = ! state.nothing_searchable;
		el( 'dotance-chat-nothing-why' ).textContent = state.total ? ( skipped >= state.total ? i18n.whyShort : i18n.whyOther ) : i18n.whyNone;

		box.hidden = 0 === pages.length;
		box.querySelector( 'summary' ).textContent = i18n.skipped.replace( '%s', skipped );
		el( 'dotance-chat-skips-more' ).textContent = skipped > pages.length ? i18n.skipMore.replace( '%s', skipped - pages.length ) : '';
		body.textContent = '';

		pages.forEach( function ( page ) {
			var row = add( body, 'tr' );
			var actions;

			add( add( row, 'td' ), 'strong', page.title );
			add( row, 'td', page.why );
			actions = add( add( row, 'td' ), 'span', '', 'dotance-chat-actions-row' );

			if ( page.edit_url ) {
				link( actions, page.edit_url, i18n.edit );
			}

			link( actions, page.pin_url, i18n.pin );
		} );

		if ( state.nothing_searchable ) {
			box.open = true;
		}
	}

	// The visitor's answer on one side, the owner's explanation on the other.
	function explain( out, data ) {
		var preview = data.preview;
		var links = data.sources.length ? data.sources : data.related;
		var left = add( out, 'div' );
		var right = add( out, 'div' );
		var why = 'cited';

		add( left, 'h3', i18n.visitor );
		add( left, 'p', data.answer, 'dotance-chat-preview-answer' );
		add( left, 'p', data.sources.length ? i18n.source : ( links.length ? i18n.related : i18n.noLinks ), 'dotance-chat-meta' );
		links.forEach( function ( source ) {
			link( add( left, 'p' ), source.url, source.title || source.url, true );
		} );

		if ( data.contact ) {
			add( left, 'p', i18n.contact, 'dotance-chat-meta' );
		}

		if ( 'pin' === preview.match ) {
			why = 'byPin';
		} else if ( 'none' === preview.match ) {
			why = 'byNone';
		} else if ( preview.withheld ) {
			why = 'withheld';
		} else if ( preview.declined ) {
			why = 'declined';
		} else if ( ! preview.passages.some( function ( passage ) {
			return passage.cited;
		} ) ) {
			why = 'uncited';
		}

		add( right, 'h3', i18n.why );
		add( right, 'p', i18n[ why ] );

		preview.passages.forEach( function ( passage ) {
			var item = add( right, 'div', '', 'dotance-chat-passage' );
			var head = add( item, 'p' );

			add( head, 'strong', passage.title );
			head.appendChild( document.createTextNode( ' ' ) );
			add( head, 'span', passage.cited ? i18n.used : i18n.unused, 'dotance-chat-pill dotance-chat-pill--' + ( passage.cited ? 'ok' : 'idle' ) );
			add( item, 'p', passage.excerpt, 'dotance-chat-passage-text' );
			head = add( item, 'p', i18n.match.replace( '%s', passage.score ) + ' ', 'dotance-chat-meta' );

			if ( passage.edit_url ) {
				link( head, passage.edit_url, i18n.edit, true );
			}
		} );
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
		if ( el( 'dotance-chat-report' ) ) {
			report( JSON.parse( el( 'dotance-chat-report' ).dataset.status ) );
		}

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

			post( '/chat/preview', { question: question } ).then( function ( data ) {
				out.textContent = '';
				explain( out, data );
			} ).catch( function ( error ) {
				out.textContent = error.message;
			} );
		} );

		on( 'dotance-chat-test', function () {
			var out = el( 'dotance-chat-test-result' );
			out.textContent = i18n.testing;

			post( '/provider/test' ).then( function ( data ) {
				out.textContent = '';

				Object.keys( data ).forEach( function ( role ) {
					var message = data[ role ].ok ? data[ role ].message : i18n.testBad.replace( '%s', data[ role ].message );

					// One line per job: a key can be fine for one and useless for the other.
					add( out, 'span', i18n[ role ] + ': ' + message, 'dotance-chat-test-' + ( data[ role ].ok ? 'ok' : 'bad' ) );
				} );
			} ).catch( function ( error ) {
				out.textContent = error.message;
			} );
		} );
	} );
}() );
