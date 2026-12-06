/**
 * Einwilligung (z. B. Produktbilder, Statistik). Speichert die Auswahl nur im Browser (localStorage).
 *
 * window.bidConsent.granted( 'statistics' ) liefert erst nach „Erlauben“ true. Andere Skripte
 * fragen das vor jeder Übertragung ab, damit Ablehnung und Widerruf sofort wirken.
 * Nach einem Widerruf wird die Seite neu geladen, damit nichts Laufendes übrig bleibt.
 */
( function () {
	'use strict';

	const config = window.bidConsentConfig || {};
	const key = config.key || 'bid_consent';
	const known = Array.isArray( config.categories ) ? config.categories : [];
	const labels = config.labels && typeof config.labels === 'object' ? config.labels : {};
	const banner = document.getElementById( 'bid-consent' );
	let state = null;

	const hashes = config.hashes && typeof config.hashes === 'object' ? config.hashes : null;

	/*
	 * Gespeichert wird je Stufe ein Abdruck (h) der Stufe, zu der entschieden wurde, und die erlaubten
	 * Stufen (c). Ändert sich eine Stufe, ist nur sie wieder offen (pending), die übrigen gelten weiter.
	 * Ältere Einträge ohne Abdruck gelten, solange die Gesamtversion (v) passt.
	 */
	const read = () => {
		try {
			const data = JSON.parse( window.localStorage.getItem( key ) || 'null' );
			if ( ! data || ! Array.isArray( data.c ) ) {
				return null;
			}
			let decided;
			if ( hashes && data.h && typeof data.h === 'object' ) {
				decided = known.filter( ( c ) => typeof hashes[ c ] === 'string' && data.h[ c ] === hashes[ c ] );
			} else if ( data.v === config.version ) {
				decided = known.slice();
			} else {
				return null;
			}
			return {
				c: data.c.filter( ( c ) => decided.includes( c ) ),
				pending: known.filter( ( c ) => ! decided.includes( c ) ),
			};
		} catch ( e ) {
			return null;
		}
	};
	const write = ( categories ) => {
		state = { c: categories, pending: [] };
		const h = {};
		known.forEach( ( c ) => {
			if ( hashes && typeof hashes[ c ] === 'string' ) {
				h[ c ] = hashes[ c ];
			}
		} );
		try {
			window.localStorage.setItem(
				key,
				JSON.stringify( { v: config.version, h, c: categories, t: Math.floor( Date.now() / 1000 ) } )
			);
		} catch ( e ) {
			// Speicher nicht verfügbar: Auswahl gilt nur für diesen Seitenaufruf.
		}
	};
	const undecided = () => ! state || state.pending.length > 0;

	const granted = ( category ) => category === 'necessary' || ( !! state && state.c.includes( category ) );

	window.bidConsent = Object.freeze( {
		granted,
		open: () => show( true ),
	} );

	const summary = () => {
		const on = known.filter( ( c ) => granted( c ) ).map( ( c ) => labels[ c ] || c );
		document.querySelectorAll( '[data-bid-consent-summary]' ).forEach( ( el ) => {
			el.textContent = on.length
				? 'Erlaubt: ' + on.join( ', ' ) + '.'
				: 'Erlaubt ist nur das Notwendige, bis du mehr erlaubst.';
		} );
		document.querySelectorAll( '[data-bid-consent-choice]' ).forEach( ( box ) => {
			box.checked = granted( box.getAttribute( 'data-bid-consent-choice' ) );
		} );
	};

	let lastFocus = null;
	const details = ( open ) => {
		const box = banner ? banner.querySelector( '#bid-consent-details' ) : null;
		const toggle = banner ? banner.querySelector( '[data-bid-consent-details]' ) : null;
		if ( box ) {
			box.hidden = ! open;
		}
		if ( toggle ) {
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
	};
	const show = ( focus ) => {
		if ( ! banner ) {
			return;
		}
		summary();
		// Immer nur die drei Knöpfe zeigen; die einzelnen Stufen klappt erst „Einstellungen“ auf.
		details( false );
		banner.hidden = false;
		if ( focus ) {
			lastFocus = document.activeElement;
			const title = banner.querySelector( '#bid-consent-title' );
			if ( title ) {
				title.focus();
			}
		}
	};
	const hide = () => {
		if ( banner ) {
			banner.hidden = true;
		}
		if ( lastFocus && typeof lastFocus.focus === 'function' ) {
			lastFocus.focus();
		}
		lastFocus = null;
	};

	const choose = ( categories ) => {
		const before = state ? state.c.slice() : [];
		write( categories );
		hide();
		summary();
		document.dispatchEvent( new CustomEvent( 'bid:consent', { detail: { categories: categories.slice() } } ) );
		if ( before.some( ( c ) => ! categories.includes( c ) ) ) {
			// Widerruf: neu laden, damit keine bereits gestartete Messung weiterläuft.
			window.location.reload();
		}
	};

	document.addEventListener( 'click', ( event ) => {
		const target = event.target instanceof Element ? event.target : null;
		if ( ! target ) {
			return;
		}
		const toggle = target.closest( '[data-bid-consent-details]' );
		if ( toggle ) {
			details( toggle.getAttribute( 'aria-expanded' ) !== 'true' );
			return;
		}
		const action = target.closest( '[data-bid-consent]' );
		if ( action ) {
			const mode = action.getAttribute( 'data-bid-consent' );
			if ( mode === 'accept' ) {
				choose( known.slice() );
			} else if ( mode === 'save' ) {
				const picked = [];
				document.querySelectorAll( '[data-bid-consent-choice]' ).forEach( ( box ) => {
					const c = box.getAttribute( 'data-bid-consent-choice' );
					if ( box.checked && known.includes( c ) && ! picked.includes( c ) ) {
						picked.push( c );
					}
				} );
				choose( picked );
			} else {
				choose( [] );
			}
			return;
		}
		const opener = target.closest( '[data-bid-consent-open], a[href$="#datenschutz-einstellungen"], a[href$="#cookie-einstellungen"]' );
		if ( opener ) {
			event.preventDefault();
			show( true );
		}
	} );
	document.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' && ! undecided() && banner && ! banner.hidden ) {
			hide();
		}
	} );

	/*
	 * Andere offene Tabs und Seiten aus dem Zurück-Speicher des Browsers übernehmen eine neue Auswahl
	 * sofort: Bilder laden, Banner schließen, nach einem Widerruf neu laden.
	 */
	const sync = () => {
		const before = state ? state.c.slice() : [];
		state = read();
		summary();
		const now = state ? state.c.slice() : [];
		if ( before.some( ( c ) => ! now.includes( c ) ) ) {
			window.location.reload();
			return;
		}
		if ( undecided() ) {
			if ( banner && banner.hidden ) {
				show( false );
			}
			return;
		}
		if ( banner && ! banner.hidden ) {
			hide();
		}
		if ( now.some( ( c ) => ! before.includes( c ) ) ) {
			document.dispatchEvent( new CustomEvent( 'bid:consent', { detail: { categories: now } } ) );
		}
	};
	window.addEventListener( 'storage', ( event ) => {
		if ( event.key === key || event.key === null ) {
			sync();
		}
	} );
	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			sync();
		} else {
			// Manche Browser stellen Häkchen nach dem Laden wieder her: Stand neu setzen.
			summary();
		}
	} );

	state = read();
	summary();
	if ( undecided() ) {
		show( false );
	}
} )();
