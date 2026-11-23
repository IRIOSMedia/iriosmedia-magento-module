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

