import { cfg, state } from './config.mjs';
import { loadLoader } from './scripts.mjs';
import { sensitivePage } from './sensitive.mjs';
import { adUser } from './session.mjs';

// ---- Push notifications ---------------------------------------------------------------------------------------

export var PUSH_PAGES_KEY = 'irios_push_pages'; // pages seen in this visit (sessionStorage)
export var PUSH_VISIT_KEY = 'irios_push_visit'; // already tried in this visit (sessionStorage)
export var PUSH_ASKED_KEY = 'irios_push_asked'; // when the shopper last said no (localStorage)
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
 * Remembers that the shopper said no, so that they are not invited again until repeatDays have passed: "NO" in the
 * IRIOS invitation, or the browser's own prompt, which the IRIOS loader opens with Notification.requestPermission()
 * (after "YES", or straight away in Chrome when the ad unit asks for the native prompt only). A shopper who leaves
 * without answering is invited again on the next visit. Once the permission is granted or blocked, the date no
 * longer matters.
 */
export function rememberAnswer() {
	var answered = function () {
		store( 'localStorage', PUSH_ASKED_KEY, String( Date.now() ) );
	};
	var request = window.Notification.requestPermission;
	if ( typeof request === 'function' && ! request.__iriosAnswer ) {
		var asking = function () {
			answered();
			return request.apply( window.Notification, arguments );
		};
		asking.__iriosAnswer = true;
		try {
			window.Notification.requestPermission = asking;
		} catch ( e ) {
			// read-only: the "NO" of the invitation is still remembered
		}
	}
	if ( ! document.__iriosPushNo ) {
		document.__iriosPushNo = true;
		document.addEventListener( 'click', function ( event ) {
			var target = event.target;
			if ( target && target.closest && target.closest( '.push-notification-popup__button_no' ) ) {
				answered();
			}
		}, true );
	}
}

/**
 * With consent, once per page: counts the page and asks the shopper to subscribe to push notifications at the
 * moment set in the configuration: after a purchase (order success page) or after a number of pages of the visit.
 * At most once per visit and, if the shopper said no, not again until repeatDays have passed (0: on every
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
	rememberAnswer();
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
