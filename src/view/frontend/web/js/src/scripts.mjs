import { SESSION_KEY, cfg, state } from './config.mjs';
import { flush } from './events.mjs';
import { cancelPush } from './push.mjs';
import { revoke } from './revoke.mjs';

// ---- IRIOS scripts -------------------------------------------------------------------------------------------

export var scripts = {};

export function loadScript( name ) {
	if ( ! scripts[ name ] ) {
		scripts[ name ] = new Promise( function ( resolve, reject ) {
			var s = document.createElement( 'script' );
			s.async = true;
			s.src = 'https://' + cfg.jsDomain + '/v1/' + name;
			s.onload = function () { resolve(); };
			s.onerror = function () {
				delete scripts[ name ];
				reject( new Error( name + ' not loaded' ) );
			};
			document.head.appendChild( s );
		} );
	}
	return scripts[ name ];
}

export function loadLoader() {
	return window.IriosLoader ? Promise.resolve() : loadScript( 'irios-loader.js' );
}

export function start() {
	loadScript( 'irios-tracker.js' ).then( function () {
		state.trackerReady = !! window.IriosEvent;
		flush();
	} ).catch( function () {} );
}

/**
 * No consent any more: forget the visitor (IRIOS cookies and the session id). withdrawn: the shopper withdrew it (a
 * real answer of the store, not a failed request), so the store records the revocation before irs1P is cleared.
 */
export function stop( withdrawn ) {
	state.uids = [];
	state.queue = [];
	state.trackerReady = false;
	cancelPush();
	document.cookie = 'irsUserData=; Max-Age=0; path=/';
	if ( withdrawn ) {
		revoke();
	}
	try {
		window.sessionStorage.removeItem( SESSION_KEY );
	} catch ( e ) {
		// no storage
	}
}
