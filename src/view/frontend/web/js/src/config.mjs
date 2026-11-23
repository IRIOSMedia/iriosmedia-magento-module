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

/**
 * Nothing runs without the configuration, or if another copy of the script is already running. The inline queue of
 * early calls (Storefront::QUEUE_SCRIPT) is not a copy: this script takes its place.
 */
export function shouldRun() {
	return !! cfg && ( ! window.IriosMagento || window.IriosMagento._queued === true );
}

/**
 * Where each thing is in this theme's HTML. The page serves them (Model\Selectors), so a theme changes them in its
 * own di.xml without waiting for a version of the module; the values passed here are the same defaults, for a cached
 * page printed without them.
 */
export function selector( name, fallback ) {
	var given = cfg && cfg.selectors && cfg.selectors[ name ];
	return typeof given === 'string' && given.trim() ? given : fallback;
}

/** Format irios-loader.js requires for the language of a banner, video or product auction: es or es-ES. */
export var LANGUAGE_FORMAT = /^[a-z]{2,3}(-[A-Z]{2,3})?$/;

/**
 * A locale in the format irios-loader.js accepts: es-ES as is, es_ES or es-es rewritten as es-ES and, if the region
 * cannot be used, the language alone (es). null if there is no language in it.
 */
export function normalizeLanguage( value ) {
	if ( typeof value !== 'string' ) {
		return null;
	}
	var parts = value.trim().split( /[-_]/ );
	var language = parts[ 0 ].toLowerCase();
	var tag = parts.length > 1 ? language + '-' + parts[ 1 ].toUpperCase() : language;
	if ( LANGUAGE_FORMAT.test( tag ) ) {
		return tag;
	}
	return LANGUAGE_FORMAT.test( language ) ? language : null;
}

/**
 * Language of every banner, video and Sponsored Products auction: the store's (cfg.language, from the store view
 * locale). null if it is not usable: then the auction is skipped, since irios-loader.js would reject it.
 */
export function auctionLanguage() {
	return normalizeLanguage( cfg && cfg.language );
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
export var state = { consent: false, uids: [], ready: false, trackerReady: false, queue: [], recent: {}, lastVariant: null, pageEventsSent: false, cspNonce: null, earlyContext: null };
export var readyCallbacks = [];

