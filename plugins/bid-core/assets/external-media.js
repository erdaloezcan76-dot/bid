/**
 * Externe Produktbilder und Einbettungen. Mit Einwilligung „Externe Medien“ (Stufe `media` im Banner,
 * bid-consent) lädt das Skript alles sofort, sonst nur einzelne Inhalte nach Klick auf „laden“.
 * Der alte Merker „Bilder immer laden“ (localStorage `bid_external_media`) gilt seit 06.12.2026
 * nicht mehr als Einwilligung und wird beim Besuch gelöscht.
 */
( function () {
	'use strict';

	const legacyKey = 'bid_external_media';

	const dropLegacy = () => {
		try {
			window.localStorage.removeItem( legacyKey );
		} catch ( e ) {
			// Speicher nicht verfügbar: nichts zu löschen.
		}
	};
	const allowed = () => !! window.bidConsent && window.bidConsent.granted( 'media' );

	const load = ( holder ) => {
		const frame = holder.getAttribute( 'data-bid-ext-frame' );
		if ( frame ) {
			if ( frame.indexOf( 'https://' ) !== 0 ) {
				return;
			}
			const iframe = document.createElement( 'iframe' );
			iframe.src = frame;
			iframe.title = holder.getAttribute( 'data-bid-ext-alt' ) || '';
			iframe.loading = 'lazy';
			iframe.allowFullscreen = true;
			iframe.referrerPolicy = 'strict-origin-when-cross-origin';
			holder.replaceChildren( iframe );
			holder.classList.add( 'is-loaded' );
			return;
		}
		const src = holder.getAttribute( 'data-bid-ext-src' );
		if ( ! src || src.indexOf( 'https://' ) !== 0 ) {
			return;
		}
		const img = document.createElement( 'img' );
		img.src = src;
		img.alt = holder.getAttribute( 'data-bid-ext-alt' ) || '';
		img.loading = 'lazy';
		img.decoding = 'async';
		img.addEventListener( 'error', () => {
			// Bild lädt nicht: Platzhalter statt leerem Rahmen.
			holder.classList.add( 'is-broken' );
			img.remove();
		} );
		holder.replaceChildren( img );
		holder.classList.add( 'is-loaded' );
	};
	const loadAll = () => {
		document.querySelectorAll( '.bid-ext-media:not(.is-loaded)' ).forEach( load );
		document.querySelectorAll( '[data-bid-ext-hint]' ).forEach( ( hint ) => {
			hint.hidden = true;
		} );
	};

	// Direkt gezeigte Produktbilder, die nicht laden: Platzhalter statt leerem Rahmen.
	document.addEventListener(
		'error',
		( event ) => {
			const img = event.target instanceof HTMLImageElement ? event.target : null;
			const frame = img ? img.closest( '.bid-shelf__image, .bid-pick__image' ) : null;
			if ( frame ) {
				frame.classList.add( 'is-broken' );
				img.remove();
			}
		},
		true
	);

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
		}
	} );

	dropLegacy();
	if ( allowed() ) {
		loadAll();
	}
} )();
