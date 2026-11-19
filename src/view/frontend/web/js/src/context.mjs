import { cfg, readyCallbacks, state } from './config.mjs';
import { renderDisplay } from './display.mjs';
import { flush, pageEvents, pendingEvents, track } from './events.mjs';
import { pushOnPage } from './push.mjs';
import { start, stop } from './scripts.mjs';
import { renderSearchAds } from './search-ads.mjs';

// ---- Context (consent and uids) ------------------------------------------------------------------------------

export function fetchContext() {
	if ( ! window.fetch || ! cfg.urls || ! cfg.urls.context ) {
		return Promise.resolve( { consent: cfg.consentMode === 'always', uids: [] } );
	}
	return window.fetch( cfg.urls.context, {
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
	} )
		.then( function ( r ) { return r.ok ? r.json() : {}; } )
		.then( function ( sections ) { return ( sections && sections.irios ) || { consent: false, uids: [] }; } )
		.catch( function () { return { consent: false, uids: [] }; } );
}

export function refresh() {
	return fetchContext().then( apply );
}

/** Applies the `irios` section (from our own request, or from the theme's private content reload). */
export function apply( context ) {
	var consent = !! ( context && context.consent );
	if ( context && typeof context.cspNonce === 'string' ) {
		state.cspNonce = context.cspNonce;
	}
	state.uids = consent && Array.isArray( context.uids ) ? context.uids : [];
	if ( consent && ! state.consent ) {
		start();
	} else if ( ! consent && state.consent ) {
		stop();
	}
	state.consent = consent;
	var first = ! state.ready;
	state.ready = true;
	if ( ! consent ) {
		state.queue = []; // events of this page before knowing there is no consent: dropped
	} else {
		if ( ! state.pageEventsSent ) {
			// The page's events once per page: on load, or when consent is given while on it
			state.pageEventsSent = true;
			pageEvents().forEach( track );
			safe( pushOnPage );
		}
		pendingEvents( context.events );
	}
	flush();
	if ( first ) {
		// Ads once the consent (and with it the uids) is known: personalised with consent, contextual without it
		safe( renderSearchAds );
		safe( renderDisplay );
		readyCallbacks.splice( 0 ).forEach( function ( fn ) { safe( fn ); } );
	}
	return state;
}

export function safe( fn ) {
	try {
		fn( state );
	} catch ( e ) {
		// never break the storefront
	}
}

