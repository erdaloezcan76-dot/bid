/**
 * Eigene Statistik (ADR-0014): meldet nur zusammenfassbare Werte, nie eine Kennung.
 *
 * Gesendet wird nur mit Einwilligung „Statistik“ (bid-core, window.bidConsent), geprüft vor jedem Senden.
 * Kein Cookie, kein lokaler Speicher. Gemeldet werden:
 * - einmal je Seitenaufruf: Seite (vom Server vorgegeben), Hostname der vorherigen Seite (ohne Pfad),
 *   utm-Werte der Adresse, Fenster- und Bildschirmbreite (der Server macht daraus grobe Klassen);
 * - Bereiche ([data-bid-box]) und Einträge ([data-bid-item]), die mindestens zur Hälfte zu sehen waren;
 * - Klicks auf Links in diesen Bereichen.
 */
( function () {
	'use strict';

	const config = window.bidStats;
	if ( ! config || ! config.url || ! config.page || ! navigator.sendBeacon ) {
		return;
	}
	const allowed = () =>
		!! window.bidConsent &&
		typeof window.bidConsent.granted === 'function' &&
		window.bidConsent.granted( 'statistics' ) === true;

	const type = String( config.type || 'other' );
	let started = false;
	let queue = [];
	const seen = new Set();

	const send = ( payload ) => {
		if ( ! allowed() ) {
			queue = [];
			return;
		}
		payload.page = config.page;
		navigator.sendBeacon( config.url, new Blob( [ JSON.stringify( payload ) ], { type: 'text/plain' } ) );
	};

	const flush = () => {
		while ( queue.length ) {
			send( { ev: queue.splice( 0, 60 ) } );
		}
	};

	const boxOf = ( el ) => {
		const box = el.closest( '[data-bid-box]' );
		return box ? type + '/' + box.getAttribute( 'data-bid-box' ) : '';
	};

	const view = () => {
		let ref = '';
		try {
			ref = document.referrer ? new URL( document.referrer ).hostname : '';
		} catch ( e ) {
			ref = '';
		}
		const params = new URLSearchParams( window.location.search );
		send( {
			view: {
				r: ref,
				us: params.get( 'utm_source' ) || '',
				um: params.get( 'utm_medium' ) || '',
				uc: params.get( 'utm_campaign' ) || '',
				w: Math.round( window.innerWidth || 0 ),
				s: Math.round( ( window.screen && window.screen.width ) || 0 ),
			},
		} );
	};

	const observe = () => {
		const targets = document.querySelectorAll( '[data-bid-box], [data-bid-box] [data-bid-item]' );
		if ( ! targets.length || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}
		const observer = new IntersectionObserver(
			( entries ) => {
				entries.forEach( ( entry ) => {
					if ( ! entry.isIntersecting ) {
						return;
					}
					const el = entry.target;
					observer.unobserve( el );
					const box = boxOf( el );
					const item = el.hasAttribute( 'data-bid-box' ) ? '' : el.getAttribute( 'data-bid-item' ) || '';
					const key = box + '|' + item;
					if ( box && ! seen.has( key ) ) {
						seen.add( key );
						queue.push( { b: box, i: item } );
					}
				} );
				if ( queue.length >= 40 ) {
					flush();
				}
			},
			{ threshold: 0.5 }
		);
		targets.forEach( ( el ) => observer.observe( el ) );
	};

	const start = () => {
		if ( started || ! allowed() ) {
			return;
		}
		started = true;
		view();
		observe();
	};

	const onClick = ( event ) => {
		if ( ! started || ( event.type === 'auxclick' && event.button !== 1 ) ) {
			return;
		}
		const link = event.target instanceof Element ? event.target.closest( 'a[href]' ) : null;
		const box = link ? boxOf( link ) : '';
		if ( ! box ) {
			return;
		}
		const holder = link.closest( '[data-bid-item]' );
		queue.push( { b: box, i: holder ? holder.getAttribute( 'data-bid-item' ) || '' : '', c: 1 } );
		flush();
	};

	document.addEventListener( 'click', onClick, { capture: true } );
	document.addEventListener( 'auxclick', onClick, { capture: true } );
	document.addEventListener( 'visibilitychange', () => {
		if ( document.visibilityState === 'hidden' ) {
			flush();
		}
	} );
	window.addEventListener( 'pagehide', flush );
	// Einwilligung erst während des Besuchs erteilt: ab dann zählen. Widerruf lädt die Seite neu (bid-core).
	document.addEventListener( 'bid:consent', start );
	window.addEventListener( 'load', start );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
