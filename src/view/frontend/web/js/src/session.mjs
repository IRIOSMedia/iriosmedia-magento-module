import { SESSION_KEY, state } from './config.mjs';
import { sensitiveAds } from './sensitive.mjs';

// ---- Session id: one per browser tab -------------------------------------------------------------------------

export function uuid() {
	if ( window.crypto && typeof window.crypto.randomUUID === 'function' ) {
		return window.crypto.randomUUID();
	}
	return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
		var r = Math.random() * 16 | 0;
		return ( c === 'x' ? r : ( r & 0x3 | 0x8 ) ).toString( 16 );
	} );
}

export var pageSession = null;
export function sessionId() {
	try {
		var id = window.sessionStorage.getItem( SESSION_KEY );
		if ( ! id ) {
			id = uuid();
			window.sessionStorage.setItem( SESSION_KEY, id );
		}
		return id;
	} catch ( e ) {
		pageSession = pageSession || uuid();
		return pageSession;
	}
}

/**
 * User part of every ad request: with consent, uids and session; without it, or on a sensitive page (or a sensitive
 * search: pageType SEARCH or SEARCH_BAR), contextual only.
 */
export function adUser( pageType ) {
	return state.consent && ! sensitiveAds( pageType )
		? { uids: state.uids, sessionId: sessionId(), consent: { gdpr: true } }
		: { uids: [], consent: { gdpr: false } };
}

