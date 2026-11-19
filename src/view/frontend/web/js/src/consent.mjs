import { cfg } from './config.mjs';
import { refresh } from './context.mjs';

// ---- Consent changes -----------------------------------------------------------------------------------------

/**
 * For iriosConsentMode "external": the consent platform calls it when the shopper decides. Stores the
 * irios_consent cookie (read by the server too, e.g. to keep the IRIOS uid on the order) and applies it.
 */
export function setConsent( granted ) {
	if ( cfg.consentMode !== 'external' ) {
		return;
	}
	var secure = window.location.protocol === 'https:' ? '; Secure' : '';
	document.cookie = cfg.consentCookie + '=' + ( granted ? '1' : '0' ) + '; Max-Age=31536000; path=/; SameSite=Lax' + secure;
	refresh();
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

