/**
 * Externe Produktbilder. Mit Einwilligung „Externe Medien“ (Stufe `media` im Banner, bid-consent)
 * lädt das Skript alle Bilder sofort, sonst nur einzelne nach Klick auf „Bild laden“.
 * Ein alter Eintrag „Bilder immer laden“ (localStorage `bid_external_media`) gilt weiter,
 * bis der Besucher im Banner etwas anderes wählt.
 */
( function () {
	'use strict';

	const legacyKey = 'bid_external_media';

	const legacy = () => {
		try {
			return window.localStorage.getItem( legacyKey ) === '1';
		} catch ( e ) {
			return false;
		}
	};
	const dropLegacy = () => {
		try {
			window.localStorage.removeItem( legacyKey );
		} catch ( e ) {
			// Speicher nicht verfügbar: nichts zu löschen.
		}
	};
	const allowed = () => ( window.bidConsent && window.bidConsent.granted( 'media' ) ) || legacy();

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
		}
	} );

	document.addEventListener( 'bid:consent', ( event ) => {
		const categories = event.detail && Array.isArray( event.detail.categories ) ? event.detail.categories : [];
		if ( categories.includes( 'media' ) ) {
			loadAll();
		} else {
			// Neue Wahl im Banner ersetzt das alte „Bilder immer laden“.
			dropLegacy();
		}
	} );

	if ( allowed() ) {
		loadAll();
	}
} )();
