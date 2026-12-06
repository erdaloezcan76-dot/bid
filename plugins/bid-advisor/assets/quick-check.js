/**
 * Schnellcheck „Brauch ich das?“ (bid-advisor): wertet nur im Browser aus, speichert und sendet nichts.
 */
( function () {
	'use strict';

	function setup( box ) {
		var form = box.querySelector( '.bid-check__form' );
		var missing = box.querySelector( '.bid-check__missing' );
		var again = box.querySelector( '.bid-check__again' );
		var results = box.querySelectorAll( '.bid-check__result' );
		var threshold = parseInt( box.getAttribute( 'data-threshold' ), 10 ) || 1;
		if ( ! form ) {
			return;
		}
		box.classList.add( 'is-ready' );

		// Anker auf Regale, die es auf dieser Seite nicht gibt (z. B. ohne Amazon-Freigabe), ausblenden.
		box.querySelectorAll( 'a[data-bid-anchor]' ).forEach( function ( link ) {
			var id = ( link.getAttribute( 'href' ) || '' ).slice( 1 );
			if ( ! id || ! document.getElementById( id ) ) {
				link.parentNode.hidden = true;
			}
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var groups = form.querySelectorAll( '.bid-check__question' );
			var yes = 0;
			var open = 0;
			groups.forEach( function ( group ) {
				var checked = group.querySelector( 'input:checked' );
				if ( ! checked ) {
					open++;
				} else if ( '1' === checked.value ) {
					yes++;
				}
			} );
			if ( open > 0 ) {
				missing.hidden = false;
				return;
			}
			missing.hidden = true;
			var kind = yes >= threshold ? 'yes' : 'no';
			results.forEach( function ( result ) {
				var match = result.getAttribute( 'data-result' ) === kind;
				result.classList.toggle( 'is-shown', match );
				if ( match ) {
					result.focus();
				}
			} );
			box.classList.add( 'is-done' );
			again.hidden = false;
		} );

		again.addEventListener( 'click', function () {
			form.reset();
			results.forEach( function ( result ) {
				result.classList.remove( 'is-shown' );
			} );
			box.classList.remove( 'is-done' );
			again.hidden = true;
			var first = form.querySelector( 'input' );
			if ( first ) {
				first.focus();
			}
		} );
	}

	function init() {
		document.querySelectorAll( '[data-bid-check]' ).forEach( setup );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
