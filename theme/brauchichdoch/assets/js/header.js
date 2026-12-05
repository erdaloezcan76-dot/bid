/**
 * Seitenkopf: Menü in einer Zeile („Mehr“ für den Rest), Menüknopf auf schmalen Bildschirmen,
 * aufklappbare Suche und Farbschema (Hell, Dunkel, Automatisch).
 *
 * Das Farbschema speichert nur der Browser (localStorage `bid_color_scheme`), kein Cookie,
 * nichts geht an den Server. „Automatisch“ speichert nichts und folgt dem Gerät.
 * Das kleine Skript im <head> (functions.php) setzt das Schema schon vor dem ersten Zeichnen.
 */
( function () {
	'use strict';

	const root = document.documentElement;
	const header = document.querySelector( '.bid-header' );
	if ( ! header ) {
		return;
	}

	const KEY = 'bid_color_scheme';
	const SCHEMES = [ 'light', 'dark', 'auto' ];
	const narrow = window.matchMedia( '(max-width: 960px)' );
	const prefersDark = window.matchMedia( '(prefers-color-scheme: dark)' );

	/* Aufklappbare Bereiche: immer nur einer offen, Escape und Klick daneben schließen. */
	const panels = [];
	const closeAll = ( except ) => panels.forEach( ( p ) => p !== except && p.close( false ) );

	const disclosure = ( toggle, open, close ) => {
		const panel = {
			isOpen: () => 'true' === toggle.getAttribute( 'aria-expanded' ),
			open() {
				closeAll( panel );
				toggle.setAttribute( 'aria-expanded', 'true' );
				open();
			},
			close( focus ) {
				if ( ! panel.isOpen() ) {
					return;
				}
				toggle.setAttribute( 'aria-expanded', 'false' );
				close();
				if ( focus ) {
					toggle.focus();
				}
			},
			toggle,
		};
		toggle.addEventListener( 'click', () => ( panel.isOpen() ? panel.close( false ) : panel.open() ) );
		panels.push( panel );
		return panel;
	};

	/* Farbschema. */
	const scheme = header.querySelector( '[data-bid-scheme]' );
	if ( scheme ) {
		const toggle = scheme.querySelector( '.bid-scheme__toggle' );
		const menu = scheme.querySelector( '.bid-scheme__menu' );
		const options = Array.from( scheme.querySelectorAll( '[data-bid-scheme-value]' ) );
		const labels = {};
		options.forEach( ( o ) => ( labels[ o.dataset.bidSchemeValue ] = o.textContent.trim() ) );
		const srLabel = toggle.querySelector( '.screen-reader-text' );
		const baseLabel = srLabel.textContent;

		const apply = ( value ) => {
			const chosen = SCHEMES.includes( value ) ? value : 'auto';
			root.setAttribute( 'data-bid-scheme', chosen );
			root.setAttribute( 'data-bid-theme', 'auto' === chosen ? ( prefersDark.matches ? 'dark' : 'light' ) : chosen );
			options.forEach( ( o ) => o.setAttribute( 'aria-pressed', o.dataset.bidSchemeValue === chosen ? 'true' : 'false' ) );
			srLabel.textContent = baseLabel + ' (' + labels[ chosen ] + ')';
		};

		const panel = disclosure(
			toggle,
			() => ( menu.hidden = false ),
			() => ( menu.hidden = true )
		);

		menu.addEventListener( 'click', ( event ) => {
			const option = event.target.closest( '[data-bid-scheme-value]' );
			if ( ! option ) {
				return;
			}
			const value = option.dataset.bidSchemeValue;
			try {
				if ( 'auto' === value ) {
					window.localStorage.removeItem( KEY );
				} else {
					window.localStorage.setItem( KEY, value );
				}
			} catch ( e ) {
				// Speicher nicht verfügbar: Auswahl gilt bis zum Neuladen.
			}
			apply( value );
			panel.close( true );
		} );

		prefersDark.addEventListener( 'change', () => {
			if ( 'auto' === root.getAttribute( 'data-bid-scheme' ) ) {
				apply( 'auto' );
			}
		} );

		apply( root.getAttribute( 'data-bid-scheme' ) );
		scheme.hidden = false;
	}

	/* Suche. */
	const searchToggle = header.querySelector( '[data-bid-search-toggle]' );
	const search = header.querySelector( '.bid-header__search' );
	if ( searchToggle && search ) {
		const input = search.querySelector( 'input[type="search"]' );
		const closer = search.querySelector( '[data-bid-search-close]' );
		const panel = disclosure(
			searchToggle,
			() => {
				header.classList.add( 'is-search-open' );
				input.focus();
			},
			() => header.classList.remove( 'is-search-open' )
		);
		closer.hidden = false;
		closer.addEventListener( 'click', () => panel.close( true ) );
		searchToggle.hidden = false;
	}

	/* Menü. */
	const nav = header.querySelector( '[data-bid-nav]' );
	const menuToggle = header.querySelector( '[data-bid-menu-toggle]' );
	if ( nav && menuToggle ) {
		const panel = disclosure(
			menuToggle,
			() => header.classList.add( 'is-menu-open' ),
			() => header.classList.remove( 'is-menu-open' )
		);
		menuToggle.hidden = false;
		narrow.addEventListener( 'change', () => panel.close( false ) );
	}

	/* Desktop: alles in einer Zeile, was nicht passt, kommt unter „Mehr“. */
	const more = nav ? nav.querySelector( '[data-bid-nav-more]' ) : null;
	const list = nav ? nav.querySelector( '.bid-world-nav' ) : null;
	if ( more && list ) {
		const moreList = more.querySelector( '.bid-nav__more-list' );
		const morePanel = disclosure(
			more.querySelector( '.bid-nav__more-toggle' ),
			() => ( moreList.hidden = false ),
			() => ( moreList.hidden = true )
		);
		const fit = () => {
			const items = Array.from( list.children );
			items.forEach( ( li ) => ( li.hidden = false ) );
			more.hidden = true;
			moreList.replaceChildren();
			if ( ! narrow.matches && list.scrollWidth > list.clientWidth ) {
				more.hidden = false;
				for ( let i = items.length - 1; i > 0 && list.scrollWidth > list.clientWidth; i-- ) {
					items[ i ].hidden = true;
				}
				items
					.filter( ( li ) => li.hidden )
					.forEach( ( li ) => {
						const copy = li.cloneNode( true );
						copy.hidden = false;
						copy.removeAttribute( 'data-bid-world' );
						moreList.appendChild( copy );
					} );
			}
			if ( more.hidden ) {
				morePanel.close( false );
			}
		};

		let frame = 0;
		const schedule = () => {
			window.cancelAnimationFrame( frame );
			frame = window.requestAnimationFrame( fit );
		};
		if ( 'ResizeObserver' in window ) {
			new window.ResizeObserver( schedule ).observe( header );
		} else {
			window.addEventListener( 'resize', schedule );
		}
		// Lieblingswelten (bid-advisor) sortieren die Liste um.
		new window.MutationObserver( schedule ).observe( list, { childList: true } );
		if ( document.fonts && document.fonts.ready ) {
			document.fonts.ready.then( schedule );
		}
		fit();
	}

	/* Aktuelle Welt oder aktueller Bereich markieren (Adresse beginnt mit dem Link). */
	if ( nav ) {
		const here = window.location.pathname;
		nav.querySelectorAll( '.bid-world-nav a[href]' ).forEach( ( link ) => {
			const path = new window.URL( link.href, window.location.href ).pathname;
			if ( '/' !== path && here.startsWith( path ) ) {
				link.setAttribute( 'aria-current', 'page' );
			}
		} );
	}

	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key ) {
			const open = panels.find( ( p ) => p.isOpen() );
			if ( open ) {
				open.close( true );
			}
		}
	} );
	document.addEventListener( 'click', ( event ) => {
		panels.forEach( ( p ) => {
			const controlled = document.getElementById( p.toggle.getAttribute( 'aria-controls' ) );
			const inside = p.toggle.contains( event.target ) || ( controlled && controlled.contains( event.target ) );
			if ( ! inside && p.isOpen() ) {
				p.close( false );
			}
		} );
	} );
}() );
