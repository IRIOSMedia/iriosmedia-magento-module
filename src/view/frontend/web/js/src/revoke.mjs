import { cfg } from './config.mjs';

// ---- Consent withdrawn: erase the shopper in IRIOS Media ------------------------------------------------------
//
// The store records the revocation (POST irios/consent/revoke) and the IRIOS Media sync service erases the shopper.
// The store reads the IRIOS browser id from the request's own irs1P cookie, never from its body: the cookie is cleared
// only once the request is done. If the page is left before that, the next page finds the cookie without consent and
// sends the revocation again (the store records it once).

export var BROWSER_COOKIE = 'irs1P';
var pending = null;

function cookie( name ) {
	var match = new RegExp( '(?:^|;\\s*)' + name + '=([^;]*)' ).exec( document.cookie );
	return match ? match[ 1 ] : null;
}

export function hasBrowserId() {
	return !! cookie( BROWSER_COOKIE );
}

export function clearBrowserId() {
	document.cookie = BROWSER_COOKIE + '=; Max-Age=0; path=/';
}

/**
 * Magento's form key, from its form_key cookie (Luma and Hyvä keep it there, so it works with the Full Page Cache).
 * Without one, a new one is stored the way Magento's own form key provider does, which the store then accepts.
 */
export function formKey() {
	var key = cookie( 'form_key' );
	if ( key ) {
		return decodeURIComponent( key );
	}
	var chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	key = '';
	for ( var i = 0; i < 16; i++ ) {
		key += chars.charAt( Math.floor( Math.random() * chars.length ) );
	}
	var secure = window.location.protocol === 'https:' ? '; Secure' : '';
	document.cookie = 'form_key=' + key + '; path=/; SameSite=Strict' + secure;
	return key;
}

function post( url, body ) {
	if ( window.fetch ) {
		return window.fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: true, // still sent if the shopper leaves the page
			headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
			body: body,
		} );
	}
	if ( window.navigator && typeof window.navigator.sendBeacon === 'function'
		&& window.navigator.sendBeacon( url, new window.Blob( [ body ], { type: 'application/x-www-form-urlencoded' } ) ) ) {
		// No answer to wait for: the cookie goes a moment later
		return new Promise( function ( resolve ) { window.setTimeout( resolve, 1000 ); } );
	}
	return Promise.resolve();
}

/** Sends the revocation, then clears the browser id. Once at a time. */
export function revoke() {
	if ( pending ) {
		return pending;
	}
	var url = cfg.urls && cfg.urls.revoke;
	var sent;
	try {
		sent = url ? post( url, 'form_key=' + encodeURIComponent( formKey() ) ) : Promise.resolve();
	} catch ( e ) {
		sent = Promise.resolve();
	}
	pending = Promise.resolve( sent ).catch( function () {} ).then( function () {
		clearBrowserId();
		pending = null;
	} );
	return pending;
}
