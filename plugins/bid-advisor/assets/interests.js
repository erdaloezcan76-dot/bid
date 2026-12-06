/**
 * Freiwillige Interessenauswahl. Speichert nur Welt-Schlüssel im Browser (localStorage),
 * sendet nichts an den Server und sortiert Elemente mit data-bid-world nach der Auswahl.
 */
( function () {
	'use strict';

	const root = document.querySelector( '.bid-interests' );
	if ( ! root ) {
		return;
	}
	const key = root.getAttribute( 'data-bid-storage' ) || 'bid_interests';

	const read = () => {
		try {
			const value = JSON.parse( window.localStorage.getItem( key ) || '[]' );
			return Array.isArray( value ) ? value.filter( ( v ) => typeof v === 'string' ) : [];
		} catch ( e ) {
			return [];
		}
	};
	const write = ( list ) => {
		try {
			if ( list.length ) {
				window.localStorage.setItem( key, JSON.stringify( list ) );
			} else {
				window.localStorage.removeItem( key );
			}
		} catch ( e ) {
			// Speicher nicht verfügbar: Auswahl wirkt nur bis zum Neuladen.
		}
	};

	const apply = ( list ) => {
		root.querySelectorAll( '[data-bid-interest]' ).forEach( ( chip ) => {
			chip.setAttribute( 'aria-pressed', list.includes( chip.getAttribute( 'data-bid-interest' ) ) ? 'true' : 'false' );
		} );
		document.querySelectorAll( '[data-bid-world-list]' ).forEach( ( container ) => {
			const items = Array.from( container.querySelectorAll( ':scope > [data-bid-world]' ) );
			// Nur die Plätze der Welt-Karten neu belegen; fremde Einträge (Produktkarten, Hinweise) bleiben stehen.
			const slots = items.map( ( el ) => el.parentNode.insertBefore( document.createComment( '' ), el ) );
			items
				.map( ( el, index ) => ( { el, index, rank: list.indexOf( el.getAttribute( 'data-bid-world' ) ) } ) )
				.sort( ( a, b ) => ( a.rank < 0 ? 999 : a.rank ) - ( b.rank < 0 ? 999 : b.rank ) || a.index - b.index )
				.forEach( ( item, i ) => slots[ i ].replaceWith( item.el ) );
		} );
		document.documentElement.toggleAttribute( 'data-bid-personal', list.length > 0 );
	};

	let selection = read();
	apply( selection );

	root.addEventListener( 'click', ( event ) => {
		const chip = event.target.closest( '[data-bid-interest]' );
		if ( chip ) {
			const slug = chip.getAttribute( 'data-bid-interest' );
			selection = selection.includes( slug ) ? selection.filter( ( s ) => s !== slug ) : [ ...selection, slug ];
			write( selection );
			apply( selection );
			return;
		}
		if ( event.target.closest( '[data-bid-interest-reset]' ) ) {
			selection = [];
			write( selection );
			apply( selection );
		}
	} );
}() );
