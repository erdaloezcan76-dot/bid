/**
 * Geschützte Kontaktdaten: macht aus dem rückwärts gespeicherten Wert einen Link
 * (mailto/tel) mit lesbarem Text für Screenreader. Markieren bleibt abgeschaltet.
 */
( function () {
	const swap = {
		'(': ')',
		')': '(',
		'[': ']',
		']': '[',
		'{': '}',
		'}': '{',
		'<': '>',
		'>': '<',
	};

	function decode( text ) {
		return Array.from( text )
			.reverse()
			.map( ( c ) => swap[ c ] || c )
			.join( '' );
	}

	function enhance( wrapper ) {
		const visual = wrapper.querySelector( '.bid-geschuetzt__wert' );
		if ( ! visual || wrapper.dataset.bidFertig ) {
			return;
		}
		wrapper.dataset.bidFertig = '1';
		const value = decode( visual.textContent || '' );
		const type = wrapper.dataset.bidTyp;

		const readable = document.createElement( 'span' );
		readable.className = 'bid-geschuetzt__text';
		readable.textContent = value;
		visual.setAttribute( 'aria-hidden', 'true' );

		let href = '';
		if ( 'email' === type ) {
			href = 'mailto:' + value;
		} else if ( 'telefon' === type ) {
			href =
				'tel:' +
				value.replace( /\(0\)/g, '' ).replace( /[^0-9+]/g, '' );
		}
		if ( href ) {
			const link = document.createElement( 'a' );
			link.href = href;
			link.rel = 'nofollow';
			link.appendChild( readable );
			link.appendChild( visual );
			wrapper.appendChild( link );
		} else {
			wrapper.insertBefore( readable, visual );
		}
	}

	document.querySelectorAll( '.bid-geschuetzt' ).forEach( enhance );
	document.addEventListener( 'copy', ( event ) => {
		const target = event.target;
		if (
			target &&
			target.closest &&
			target.closest( '.bid-geschuetzt' )
		) {
			event.preventDefault();
		}
	} );
} )();
