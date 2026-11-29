/**
 * Externe Bilder erst nach Klick. „Immer laden“ wird nur im Browser gespeichert (localStorage).
 */
( function () {
	'use strict';

	const key = 'bid_external_media';

	const allowed = () => {
		try {
			return window.localStorage.getItem( key ) === '1';
		} catch ( e ) {
			return false;
		}
	};
	const remember = ( value ) => {
		try {
			if ( value ) {
				window.localStorage.setItem( key, '1' );
			} else {
				window.localStorage.removeItem( key );
			}
		} catch ( e ) {
			// Speicher nicht verfügbar: Einwilligung gilt nur für diesen Seitenaufruf.
		}
	};

	const load = ( holder ) => {
		const src = holder.getAttribute( 'data-bid-ext-src' );
		if ( ! src || src.indexOf( 'https://' ) !== 0 ) {
			return;
		}
		const img = document.createElement( 'img' );
		img.src = src;
		img.alt = holder.getAttribute( 'data-bid-ext-alt' ) || '';
		img.loading = 'lazy';
		img.decoding = 'async';
		holder.replaceChildren( img );
		holder.classList.add( 'is-loaded' );
	};
	const loadAll = () => {
		document.querySelectorAll( '.bid-ext-media:not(.is-loaded)' ).forEach( load );
		document.querySelectorAll( '[data-bid-ext-hint]' ).forEach( ( hint ) => {
			hint.hidden = true;
		} );
	};

	document.addEventListener( 'click', ( event ) => {
		const target = event.target instanceof Element ? event.target : null;
		if ( ! target ) {
			return;
		}
		const holder = target.closest( '.bid-ext-media' );
		if ( holder && target.closest( '[data-bid-ext-load]' ) ) {
			load( holder );
		} else if ( target.closest( '[data-bid-ext-always]' ) ) {
			remember( true );
			loadAll();
		} else if ( target.closest( '[data-bid-ext-revoke]' ) ) {
			remember( false );
			window.location.reload();
		}
	} );

	if ( allowed() ) {
		loadAll();
		document.querySelectorAll( '[data-bid-ext-settings]' ).forEach( ( box ) => {
			const state = box.querySelector( '[data-bid-ext-state]' );
			const revoke = box.querySelector( '[data-bid-ext-revoke]' );
			if ( state ) {
				state.textContent = 'Externe Produktbilder werden automatisch geladen.';
			}
			if ( revoke ) {
				revoke.hidden = false;
			}
		} );
	}
} )();
