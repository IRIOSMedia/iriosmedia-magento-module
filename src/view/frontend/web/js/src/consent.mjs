import { cfg } from './config.mjs';
import { refresh } from './context.mjs';

// ---- Consent changes -----------------------------------------------------------------------------------------

/**
 * For iriosConsentMode "external": the consent platform calls it when the shopper decides. Stores the
 * irios_consent cookie (read by the server too, e.g. to keep the IRIOS uid on the order) and applies it.
 */
export function setConsent( granted ) {
	if ( storeConsent( granted ) ) {
		refresh();
	}
}

/** Stores the answer in the irios_consent cookie (external mode only); false if it does not apply. */
export function storeConsent( granted ) {
	if ( cfg.consentMode !== 'external' ) {
		return false;
	}
	var secure = window.location.protocol === 'https:' ? '; Secure' : '';
	document.cookie = cfg.consentCookie + '=' + ( granted ? '1' : '0' ) + '; Max-Age=31536000; path=/; SameSite=Lax' + secure;
	return true;
}

/**
 * Calls made before this script loaded, kept by the inline queue the page prints in its <head> (ViewModel
 * Storefront::QUEUE_SCRIPT): [[name, args]]. Only the queue's own object counts, never another copy of this script.
 */
/** The consent request the inline queue started from the <head> (a promise of the sections, or null), if any. */
export function earlyContext() {
	var early = window.IriosMagento;
	return early && early._queued === true && early._context && typeof early._context.then === 'function' ? early._context : null;
}

export function earlyCalls() {
	var early = window.IriosMagento;
	return early && early._queued === true && Array.isArray( early._queue ) ? early._queue.slice() : [];
}

// Magento cookie restriction notice: "Allow Cookies" stores the user_allowed_save_cookie cookie (no reload); the
// answer is read again from the section
if ( cfg.consentMode === 'cookie_restriction' && document.cookie.indexOf( 'user_allowed_save_cookie=' ) === -1 ) {
	var watch = window.setInterval( function () {
		if ( document.cookie.indexOf( 'user_allowed_save_cookie=' ) !== -1 ) {
			window.clearInterval( watch );
			refresh();
		}
	}, 1000 );
}


// ---- Google Consent Mode v2 ---------------------------------------------------------------------------------------
//
// For iriosConsentMode "google_consent_mode": the store's cookie banner sets Google Consent Mode v2 (gtag('consent',
// 'default' | 'update', {...}), kept in window.dataLayer). Yes = ad_storage granted and neither ad_user_data nor
// ad_personalization denied (when the banner does not set those two, ad_storage decides). Only an "update" (the
// shopper's answer) changes a stored answer: many banners set "denied" as the default on every page before they apply
// the answer they kept, and that is not the shopper saying no. The answer goes to the irios_consent cookie, as with an
// external consent platform.

export var gcm = { layer: null, read: 0, defaults: {}, updates: {}, updated: false };

var SIGNALS = [ 'ad_storage', 'ad_user_data', 'ad_personalization' ];

/** A consent command of dataLayer (gtag pushes its arguments object; some banners push an array): [type, params]. */
function consentCommand( entry ) {
	if ( ! entry || typeof entry !== 'object' || entry[ 0 ] !== 'consent' ) {
		return null;
	}
	var type = entry[ 1 ];
	var params = entry[ 2 ];
	return ( type === 'default' || type === 'update' ) && params && typeof params === 'object' ? [ type, params ] : null;
}

/**
 * Reads the consent commands added since the last time; true if there was any. A default for some regions counts for
 * everyone when it denies.
 */
export function readConsentMode() {
	var layer = window.dataLayer;
	if ( ! Array.isArray( layer ) ) {
		return false;
	}
	if ( layer !== gcm.layer ) {
		gcm.layer = layer; // a new dataLayer (a script replaced it): read from its start
		gcm.read = 0;
	}
	var read = false;
	for ( ; gcm.read < layer.length; gcm.read++ ) {
		var command = consentCommand( layer[ gcm.read ] );
		if ( ! command ) {
			continue;
		}
		read = true;
		SIGNALS.forEach( function ( signal ) {
			var value = command[ 1 ][ signal ];
			if ( value !== 'granted' && value !== 'denied' ) {
				return;
			}
			if ( command[ 0 ] === 'update' ) {
				gcm.updates[ signal ] = value;
				gcm.updated = true;
			} else if ( gcm.defaults[ signal ] !== 'denied' ) {
				gcm.defaults[ signal ] = value;
			}
		} );
	}
	return read;
}

/** The answer of Google Consent Mode: true, false, or null while there is none. */
export function consentModeAnswer() {
	var merged = {};
	SIGNALS.forEach( function ( signal ) {
		merged[ signal ] = gcm.updates[ signal ] || gcm.defaults[ signal ];
	} );
	if ( ! merged.ad_storage ) {
		return null;
	}
	return merged.ad_storage === 'granted' && merged.ad_user_data !== 'denied' && merged.ad_personalization !== 'denied';
}

function storedConsent() {
	var match = new RegExp( '(?:^|;\\s*)' + cfg.consentCookie + '=([^;]*)' ).exec( document.cookie );
	return match ? match[ 1 ] : null;
}

/**
 * Applies what Google Consent Mode says, only when there are new consent commands: the shopper's answer (an update)
 * always; a default only when it grants and there is no stored answer yet (a store whose default grants, outside the
 * EU). Returns whether the stored answer changed.
 *
 * Only new commands: an answer this page already applied is never stored again. Another tab of the same browser may
 * have stored a newer one since (the cookie is shared), and storing this page's old answer over it would make the two
 * tabs undo each other forever, each time giving and withdrawing consent (and asking IRIOS Media to erase the
 * shopper).
 */
export function applyConsentMode() {
	if ( cfg.consentMode !== 'google_consent_mode' || ! readConsentMode() ) {
		return false;
	}
	var answer = consentModeAnswer();
	var stored = storedConsent();
	if ( answer === null || ( ! gcm.updated && ( answer === false || stored === '1' || stored === '0' ) ) ) {
		return false;
	}
	var value = answer ? '1' : '0';
	if ( stored === value ) {
		return false;
	}
	var secure = window.location.protocol === 'https:' ? '; Secure' : '';
	document.cookie = cfg.consentCookie + '=' + value + '; Max-Age=31536000; path=/; SameSite=Lax' + secure;
	return true;
}

if ( cfg && cfg.consentMode === 'google_consent_mode' ) {
	// dataLayer.push is wrapped by Google's own scripts too: new commands are read every second. An answer stored by
	// another tab of the same browser is applied here too: the store is asked again
	var seen;
	window.setInterval( function () {
		var changed = applyConsentMode();
		var stored = storedConsent();
		var elsewhere = seen !== undefined && stored !== seen;
		seen = stored;
		if ( changed || elsewhere ) {
			refresh();
		}
	}, 1000 );
}
