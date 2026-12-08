/**
 * Startseite: Entdecken als Reiter. Aus den Bereichen (je eine section.bid-discover mit Überschrift) wird eine
 * Reiterleiste; sichtbar ist immer ein Bereich. Ohne JavaScript stehen alle Bereiche untereinander.
 * Tastatur nach dem ARIA-Muster „Tabs“: Pfeil links/rechts, Pos1, Ende. Nichts wird gespeichert.
 */
( function () {
	'use strict';

	const wrap = document.querySelector( '[data-bid-tabs]' );
	if ( ! wrap ) {
		return;
	}
	const panels = Array.from( wrap.querySelectorAll( ':scope > .bid-discover' ) );
	if ( panels.length < 2 ) {
		return;
	}

	const list = document.createElement( 'div' );
	list.className = 'bid-tabs';
	list.setAttribute( 'role', 'tablist' );
	const head = wrap.querySelector( '.bid-section__head h2' );
	if ( head && head.id ) {
		list.setAttribute( 'aria-labelledby', head.id );
	}

	const tabs = panels.map( ( panel, index ) => {
		const title = panel.querySelector( '.bid-discover__title' );
		const tab = document.createElement( 'button' );
		const id = panel.getAttribute( 'aria-labelledby' ) || 'bid-discover-' + index;
		tab.type = 'button';
		tab.className = 'bid-tabs__tab';
		tab.id = id + '-tab';
		tab.setAttribute( 'role', 'tab' );
		if ( ! panel.id ) {
			panel.id = id + '-panel';
		}
		tab.setAttribute( 'aria-controls', panel.id );
		tab.textContent = title ? title.textContent : String( index + 1 );
		panel.setAttribute( 'role', 'tabpanel' );
		panel.setAttribute( 'aria-labelledby', tab.id );
		panel.classList.add( 'bid-discover--tab' );
		list.appendChild( tab );
		return tab;
	} );

	const select = ( index, focus ) => {
		tabs.forEach( ( tab, i ) => {
			const on = i === index;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			panels[ i ].hidden = ! on;
		} );
		if ( focus ) {
			tabs[ index ].focus();
		}
	};

	list.addEventListener( 'click', ( event ) => {
		const index = tabs.indexOf( event.target.closest( '.bid-tabs__tab' ) );
		if ( index >= 0 ) {
			select( index, false );
		}
	} );
	list.addEventListener( 'keydown', ( event ) => {
		const current = tabs.indexOf( document.activeElement );
		if ( current < 0 ) {
			return;
		}
		const keys = {
			ArrowRight: ( current + 1 ) % tabs.length,
			ArrowLeft: ( current - 1 + tabs.length ) % tabs.length,
			Home: 0,
			End: tabs.length - 1,
		};
		if ( event.key in keys ) {
			event.preventDefault();
			select( keys[ event.key ], true );
		}
	} );

	panels[ 0 ].parentNode.insertBefore( list, panels[ 0 ] );
	wrap.classList.add( 'has-tabs' );
	select( 0, false );
} )();
