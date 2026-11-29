/**
 * Klicksignal: meldet beim Klick auf einen Partnerlink nur Inhalts-ID und Partner.
 * Kein Cookie, kein lokaler Speicher, keine Kennung des Besuchs.
 *
 * Gesendet wird nur, wenn im Banner „Statistik“ erlaubt ist (bid-core, window.bidConsent).
 * Die Einwilligung wird bei jedem Klick neu geprüft: Nach Ablehnung oder Widerruf geht sofort
 * nichts mehr raus. Ohne bid-core gibt es keine Einwilligung und damit keine Zählung.
 */
( function () {
	'use strict';

	const config = window.bidClicks;
	if ( ! config || ! config.url || ! config.post || ! navigator.sendBeacon ) {
		return;
	}
	const allowed = () =>
		!! window.bidConsent &&
		typeof window.bidConsent.granted === 'function' &&
		window.bidConsent.granted( 'statistics' ) === true;

	document.addEventListener(
		'click',
		( event ) => {
			const link = event.target instanceof Element ? event.target.closest( 'a[data-bid-partner]' ) : null;
			if ( ! link || ! allowed() ) {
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
