/**
 * Klicksignal: meldet beim Klick auf einen Partnerlink nur Inhalts-ID und Partner.
 * Kein Cookie, kein lokaler Speicher, keine Kennung des Besuchs.
 */
( function () {
	'use strict';

	const config = window.bidClicks;
	if ( ! config || ! config.url || ! config.post || ! navigator.sendBeacon ) {
		return;
	}
	document.addEventListener(
		'click',
		( event ) => {
			const link = event.target instanceof Element ? event.target.closest( 'a[data-bid-partner]' ) : null;
			if ( ! link ) {
				return;
			}
			const data = new FormData();
			data.append( 'post', String( config.post ) );
			data.append( 'partner', link.getAttribute( 'data-bid-partner' ) || '' );
			navigator.sendBeacon( config.url, data );
		},
		{ capture: true }
	);
} )();
