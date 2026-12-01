/**
 * Screens of Facilitated Routines. Everything already works without this file: it makes tabs, counts
 * what is selected, advances tasks and asks before what cannot be undone.
 */
( function ( wp ) {
	'use strict';

	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;

	function all( selector, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( selector ) );
	}

	/* Tabs: arrows, Home and End move; the address keeps the one that is open. */
	function tabs( box ) {
		var list = box.querySelector( '.fr-tablist' );
		var links = all( 'a', list ).filter( function ( link ) {
			return document.getElementById( link.getAttribute( 'href' ).slice( 1 ) );
		} );
		var panels = links.map( function ( link ) {
			return document.getElementById( link.getAttribute( 'href' ).slice( 1 ) );
		} );

		function open( index, focus ) {
			links.forEach( function ( link, i ) {
				var on = i === index;
				link.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				link.tabIndex = on ? 0 : -1;
				panels[ i ].hidden = ! on;
			} );
			if ( focus ) {
				links[ index ].focus();
			}
		}

		function choose( index, focus ) {
			var url = new URL( window.location.href );
			url.searchParams.set( 'tab', links[ index ].id.replace( 'fr-tab-', '' ) );
			url.hash = '';
			window.history.replaceState( null, '', url );
			open( index, focus );
		}

		list.setAttribute( 'role', 'tablist' );
		links.forEach( function ( link, index ) {
			link.parentNode.setAttribute( 'role', 'presentation' );
			link.setAttribute( 'role', 'tab' );
			link.setAttribute( 'aria-controls', panels[ index ].id );
			panels[ index ].setAttribute( 'role', 'tabpanel' );
			link.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				choose( index, true );
			} );
			link.addEventListener( 'keydown', function ( event ) {
				var rtl = 'rtl' === document.documentElement.dir;
				var to = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[ event.key ];
				if ( to ) {
					choose( ( index + to + links.length ) % links.length, true );
				} else if ( 'Home' === event.key || 'End' === event.key ) {
					choose( 'Home' === event.key ? 0 : links.length - 1, true );
				} else if ( ' ' === event.key ) {
					choose( index, true );
				} else {
					return;
				}
				event.preventDefault();
			} );
		} );
		var first = links.findIndex( function ( link ) {
			return link.id === 'fr-tab-' + box.getAttribute( 'data-fr-tabs' );
		} );
		var asked = links.findIndex( function ( link ) {
			return '' !== window.location.hash && link.getAttribute( 'href' ) === window.location.hash;
		} );
		open( asked > -1 ? asked : Math.max( 0, first ), false );
	}

	/* Simulation: says how many items are selected. The number is still typed by the person. */
	function count( form ) {
		var items = all( 'input[name="items[]"]', form );
		var groups = all( 'input[data-fr-group]', form );
		var field = form.querySelector( 'input[name="count"]' );
		var said = form.querySelector( '.fr-chosen' );
		var head = form.querySelector( '.fr-table thead th' );

		function total() {
			var whole = {};
			var sum = 0;
			groups.forEach( function ( group ) {
				if ( group.checked ) {
					whole[ group.getAttribute( 'data-fr-group' ) ] = true;
					sum += parseInt( group.getAttribute( 'data-fr-size' ), 10 );
				}
			} );
			items.forEach( function ( item ) {
				if ( item.checked && ! whole[ item.getAttribute( 'data-fr-of' ) ] ) {
					sum++;
				}
			} );
			return sum;
		}

		function update() {
			var sum = total();
			/* translators: %d: number of items. */
			said.textContent = sprintf( _n( '%d item selected.', '%d items selected.', sum, 'facilitated-routines' ), sum );
			said.hidden = false;
			/* translators: %d: number of items. */
			field.setCustomValidity( field.value && parseInt( field.value, 10 ) !== sum ? sprintf( __( 'The number typed is not the number of selected items (%d).', 'facilitated-routines' ), sum ) : '' );
		}

		if ( items.length > 1 && head ) {
			var label = document.createElement( 'label' );
			var box = document.createElement( 'input' );
			box.type = 'checkbox';
			label.appendChild( box );
			label.appendChild( document.createTextNode( ' ' + __( 'All but the uncertain', 'facilitated-routines' ) ) );
			head.textContent = '';
			head.appendChild( label );
			box.addEventListener( 'change', function () {
				items.forEach( function ( item ) {
					if ( ! /-unsure$/.test( item.getAttribute( 'data-fr-of' ) ) ) {
						item.checked = box.checked;
					}
				} );
			} );
		}
		form.addEventListener( 'change', update );
		field.addEventListener( 'input', update );
		update();
	}

	/* Task: advances it by the REST API until it ends, and shows the result. */
	function run( box ) {
		var bar = box.querySelector( 'progress' );
		var text = box.querySelector( '.fr-progress-text' );
		var errors = 0;
		var waits = 0;

		function say( message ) {
			text.textContent = message;
			wp.a11y.speak( message, 'assertive' );
		}

		function number( value ) {
			return Number( value ).toLocaleString( document.documentElement.lang || undefined );
		}

		function step() {
			wp.apiFetch( { path: '/facilitated-routines/v1' + box.getAttribute( 'data-fr-run' ), method: 'POST' } ).then( function ( job ) {
				var counts = job.counts;
				var done = counts ? counts.done : job.done;
				var total = counts ? counts.selected : job.total;
				errors = 0;
				// Whoever is first in the queue may take long: after some answers without starting, it is left to it.
				waits = 'pending' === job.status ? waits + 1 : 0;
				if ( waits > 20 ) {
					say( box.getAttribute( 'data-fr-wait' ) );
					return;
				}
				if ( 'pending' !== job.status && 'running' !== job.status ) {
					wp.a11y.speak( __( 'Finished.', 'facilitated-routines' ) );
					window.location.reload();
					return;
				}
				// While a plan looks for items there is no total yet.
				if ( total && done && ( ! counts || job.batch ) ) {
					bar.max = total;
					bar.value = Math.min( done, total );
					/* translators: 1: done, 2: total. */
					text.textContent = sprintf( __( '%1$s of %2$s done', 'facilitated-routines' ), number( done ), number( total ) );
				}
				window.setTimeout( step, 500 + 250 * waits );
			} ).catch( function ( error ) {
				var status = error && error.data && error.data.status;
				// Without permission, or without a login, asking again does not help: the server says why.
				if ( ( 401 === status || 403 === status ) && error.message ) {
					say( error.message );
					return;
				}
				errors++;
				if ( errors < 3 ) {
					window.setTimeout( step, 4000 );
					return;
				}
				say( __( 'The connection failed. The task goes on in the queue; use the button to continue now.', 'facilitated-routines' ) );
			} );
		}

		window.setTimeout( step, 1000 );
	}

	/* Question before sending a form. The focus goes back to the button. */
	function ask( form ) {
		form.addEventListener( 'submit', function ( event ) {
			var button = event.submitter;
			if ( form.getAttribute( 'data-fr-sure' ) ) {
				return;
			}
			event.preventDefault();
			var dialog = document.createElement( 'dialog' );
			var text = document.createElement( 'p' );
			var row = document.createElement( 'div' );
			var no = document.createElement( 'button' );
			var yes = document.createElement( 'button' );
			dialog.className = 'fr-dialog';
			row.className = 'fr-actions';
			text.id = 'fr-question';
			dialog.setAttribute( 'aria-labelledby', text.id );
			text.textContent = form.getAttribute( 'data-fr-ask' );
			no.type = 'button';
			yes.type = 'button';
			no.className = 'button';
			yes.className = 'button button-primary';
			no.textContent = __( 'Cancel', 'facilitated-routines' );
			yes.textContent = button ? button.firstChild.textContent : __( 'Confirm', 'facilitated-routines' );
			row.appendChild( no );
			row.appendChild( yes );
			dialog.appendChild( text );
			dialog.appendChild( row );
			document.body.appendChild( dialog );
			no.addEventListener( 'click', function () {
				dialog.close();
			} );
			yes.addEventListener( 'click', function () {
				form.setAttribute( 'data-fr-sure', '1' );
				dialog.close();
				form.requestSubmit( button );
				form.removeAttribute( 'data-fr-sure' );
			} );
			dialog.addEventListener( 'close', function () {
				dialog.remove();
				if ( button ) {
					button.focus();
				}
			} );
			dialog.showModal();
			no.focus();
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		all( '[data-fr-tabs]' ).forEach( tabs );
		all( 'form' ).forEach( function ( form ) {
			if ( form.querySelector( '.fr-chosen' ) ) {
				count( form );
			}
		} );
		all( '[data-fr-run]' ).forEach( run );
		all( 'form[data-fr-ask]' ).forEach( ask );
		var target = window.location.hash ? document.getElementById( window.location.hash.slice( 1 ) ) : null;
		if ( target && target.classList.contains( 'fr-section' ) ) {
			target.focus( { preventScroll: true } );
			target.scrollIntoView();
		}
	} );
}( window.wp ) );
