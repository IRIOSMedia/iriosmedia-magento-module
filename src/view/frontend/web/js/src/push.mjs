import { cfg, state } from './config.mjs';
import { loadLoader } from './scripts.mjs';
import { sensitivePage } from './sensitive.mjs';
import { adUser } from './session.mjs';

// ---- Push notifications ---------------------------------------------------------------------------------------

export var PUSH_PAGES_KEY = 'irios_push_pages'; // pages seen in this visit (sessionStorage)
export var PUSH_VISIT_KEY = 'irios_push_visit'; // already tried in this visit (sessionStorage)
export var PUSH_ASKED_KEY = 'irios_push_asked'; // when the browser prompt was last shown (localStorage)
export var DAY_MS = 24 * 3600 * 1000;

export function stored( storage, key ) {
	try {
		return window[ storage ].getItem( key );
	} catch ( e ) {
		return null;
	}
}

export function store( storage, key, value ) {
	try {
		window[ storage ].setItem( key, value );
	} catch ( e ) {}
}

export function pushSupported() {
	return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

/**
 * With consent, once per page: counts the page and asks the shopper to subscribe to push notifications at the
 * moment set in the configuration: after a purchase (order success page) or after a number of pages of the visit.
 * At most once per visit and, if the shopper did not answer, not again until repeatDays have passed (0: on every
 * visit). Blocked in the browser: nothing. The IRIOS loader makes the subscription (render() of the push ad unit)
 * once the service worker at the store root is registered.
 */
export function pushOnPage() {
	var push = cfg.push;
	if ( ! push || ! state.consent || ! pushSupported() ) {
		return;
	}
	var pages = Number( stored( 'sessionStorage', PUSH_PAGES_KEY ) || 0 ) + 1;
	store( 'sessionStorage', PUSH_PAGES_KEY, String( pages ) );
	if ( window.Notification.permission === 'denied' || stored( 'sessionStorage', PUSH_VISIT_KEY ) ) {
		return;
	}
	var asked = Number( stored( 'localStorage', PUSH_ASKED_KEY ) || 0 );
	if ( window.Notification.permission === 'default' && Date.now() - asked < Number( push.repeatDays ) * DAY_MS ) {
		return;
	}
	// Not on a sensitive page (sensitive categories): the subscription carries the shopper's identifiers
	if ( sensitivePage() ) {
		return;
	}
	var moment = push.trigger === 'after_pages'
		? pages >= Number( push.afterPages )
		: ( cfg.page || {} ).pageType === 'CONFIRMATION';
	if ( ! moment ) {
		return;
	}
	store( 'sessionStorage', PUSH_VISIT_KEY, '1' );
	if ( window.Notification.permission === 'default' ) {
		store( 'localStorage', PUSH_ASKED_KEY, String( Date.now() ) );
	}
	navigator.serviceWorker.register( push.serviceWorker, { scope: push.scope } )
		.then( function () { return loadLoader(); } )
		.then( function () {
			if ( ! window.IriosLoader || ! state.consent ) {
				return;
			}
			window.__iriosMagentoPush = new window.IriosLoader( Object.assign( adUser(), {
				adUnits: [ { id: Number( push.id ), auth: push.auth, type: 'push' } ],
			} ) );
			// The IRIOS loader renders from a <script> (document.currentScript)
			var script = document.createElement( 'script' );
			if ( state.cspNonce ) {
				script.setAttribute( 'nonce', state.cspNonce );
			}
			script.text = 'window.__iriosMagentoPush && window.__iriosMagentoPush.render(' + Number( push.id ) + ');';
			document.body.appendChild( script );
		} )
		.catch( function () {} );
}

/** Consent withdrawn: the push subscription of this browser is cancelled. */
export function cancelPush() {
	if ( ! cfg.push || ! ( 'serviceWorker' in navigator ) ) {
		return;
	}
	try {
		navigator.serviceWorker.getRegistration( cfg.push.serviceWorker )
			.then( function ( registration ) { return registration && registration.pushManager.getSubscription(); } )
			.then( function ( subscription ) { return subscription && subscription.unsubscribe(); } )
			.catch( function () {} );
	} catch ( e ) {}
}
