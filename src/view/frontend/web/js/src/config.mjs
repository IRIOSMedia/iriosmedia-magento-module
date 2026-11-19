/**
 * What the page printed in #irios-config (Storefront view model): the store's settings and the page context. It is
 * cached with the page, so there is nothing about the visitor in it: that comes from the private content section.
 */

export var cfg = readConfig();

export function readConfig() {
	var node = document.getElementById( 'irios-config' );
	if ( ! node ) {
		return null;
	}
	try {
		return JSON.parse( node.textContent );
	} catch ( e ) {
		return null;
	}
}

/** Nothing runs without the configuration, or if another copy of the script is already running. */
export function shouldRun() {
	return !! cfg && ! window.IriosMagento;
}

/**
 * Where each thing is in this theme's HTML. The page serves them (Model\Selectors), so a theme changes them in its
 * own di.xml without waiting for a version of the module; the values passed here are the same defaults, kept for a
 * page printed by an older version.
 */
export function selector( name, fallback ) {
	var given = cfg && cfg.selectors && cfg.selectors[ name ];
	return typeof given === 'string' && given.trim() ? given : fallback;
}

export var SESSION_KEY = 'irios_session_id';
// window.IriosMagento of this copy: the listeners of an older copy left on the page must do nothing
var api = null;

export function setApi( value ) {
	api = value;
}

export function current() {
	return window.IriosMagento === api;
}
export var DEDUP_MS = 2000;
export var SENT_KEYS = 'irios_sent_events'; // cart events from the session already sent (sessionStorage)
// cspNonce: of the last private-content response, never of the page (which is cached)
export var state = { consent: false, uids: [], ready: false, trackerReady: false, queue: [], recent: {}, lastVariant: null, pageEventsSent: false, cspNonce: null };
export var readyCallbacks = [];

