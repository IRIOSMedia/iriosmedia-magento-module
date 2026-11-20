import { DEDUP_MS, SENT_KEYS, cfg, current, state } from './config.mjs';
import { apply, refresh } from './context.mjs';
import { allowedEvent } from './sensitive.mjs';
import { sessionId } from './session.mjs';

// ---- Events -------------------------------------------------------------------------------------------------

export function isDuplicate( event ) {
	var key = JSON.stringify( [ event.id, event.value, event.products ] );
	var now = Date.now();
	var last = state.recent[ key ];
	state.recent[ key ] = now;
	return last !== undefined && now - last < DEDUP_MS;
}

export function send( event ) {
	if ( isDuplicate( event ) ) {
		return;
	}
	var payload = {};
	Object.keys( event ).forEach( function ( k ) {
		if ( k !== 'key' ) {
			payload[ k ] = event[ k ];
		}
	} );
	payload.storeId = String( cfg.storeId ); // the IRIOS tracker requires it as text
	payload.sessionId = sessionId();
	payload.uids = state.uids;
	payload.consent = { gdpr: true }; // only sent with consent
	try {
		new window.IriosEvent( [ payload ] );
	} catch ( e ) {
		// never break the store
	}
}

export function flush() {
	if ( ! state.consent || ! state.trackerReady ) {
		return;
	}
	state.queue.splice( 0 ).forEach( send );
}

/**
 * Queues an event of the page ({id, value} or {id, products}) until the tracker is loaded. Without consent, it is
 * dropped; with something sensitive, it goes without the sensitive products or not at all (allowedEvent).
 */
export function track( event ) {
	if ( event && event.id ) {
		enqueue( allowedEvent( event ) );
	}
}

/**
 * Cart events from the session go as they come, also on a sensitive page: the server already left the sensitive
 * products out (and an event with no product left is not sent).
 */
export function enqueue( event ) {
	if ( ! event || ! event.id || ( state.ready && ! state.consent )
		|| ( Array.isArray( event.products ) && ! event.products.length ) ) {
		return;
	}
	state.queue.push( event );
	flush();
}

/** Events of this page: page-view, plus the ones from the catalog data of the page (product-view, search…). */
export function pageEvents() {
	var events = [ { id: 'page-view', value: window.location.pathname } ];
	( cfg.events || [] ).forEach( function ( e ) {
		if ( e && e.id === 'product-view' && e.products && e.products[ 0 ] ) {
			state.lastVariant = e.products[ 0 ].id;
		}
		events.push( e );
	} );
	return events;
}

export function sentKeys() {
	try {
		return JSON.parse( window.sessionStorage.getItem( SENT_KEYS ) || '[]' );
	} catch ( e ) {
		return [];
	}
}

/** Cart events kept in the session (add, remove, quantity change, cart view): each one is sent once. */
export function pendingEvents( events ) {
	if ( ! Array.isArray( events ) || ! events.length ) {
		return;
	}
	var sent = sentKeys();
	events.forEach( function ( e ) {
		if ( e && e.key && sent.indexOf( e.key ) === -1 ) {
			sent.push( e.key );
			enqueue( e );
		}
	} );
	try {
		window.sessionStorage.setItem( SENT_KEYS, JSON.stringify( sent.slice( -50 ) ) );
	} catch ( e ) {}
}

/**
 * Configurable product: the variant the shopper chooses (the super_attribute[…] fields of the page, set by the
 * dropdowns and the swatches of Luma and Hyvä) sends its product-view, unless it is the one already reported.
 */
export function chosenVariant() {
	var variants = cfg.variants;
	if ( ! Array.isArray( variants ) || ! variants.length ) {
		return;
	}
	var chosen = {};
	// Every select and input whose name is super_attribute[ID] (a selector with "[" in the value is not reliable)
	Array.prototype.forEach.call( document.querySelectorAll( 'select, input' ), function ( field ) {
		var id = ( /^super_attribute\[(\d+)\]$/.exec( field.name || '' ) || [] )[ 1 ];
		if ( id && field.value ) {
			chosen[ id ] = String( field.value );
		}
	} );
	var variant = variants.find( function ( v ) {
		var keys = Object.keys( v.options || {} );
		return keys.length && keys.every( function ( k ) { return chosen[ k ] === String( v.options[ k ] ); } );
	} );
	if ( ! variant || variant.id === state.lastVariant ) {
		return;
	}
	state.lastVariant = variant.id;
	var item = { id: String( variant.id ), quantity: 1 };
	if ( typeof variant.price === 'number' && isFinite( variant.price ) ) {
		item.price = Math.round( variant.price * 100 ) / 100;
	}
	track( { id: 'product-view', products: [ item ] } );
}

if ( Array.isArray( cfg.variants ) && cfg.variants.length ) {
	document.addEventListener( 'change', function ( e ) {
		if ( current() && e.target && /^super_attribute\[/.test( e.target.name || '' ) ) {
			chosenVariant();
		}
	}, true );
	// Swatches may set the field without a change event: checked every second too
	window.setInterval( function () {
		if ( current() ) {
			chosenVariant();
		}
	}, 1000 );
}

// Cart changes made with AJAX (Luma: add to cart, mini cart; Hyvä; other themes): when one of those requests ends,
// the section is read again to get their events. Watched as network requests (PerformanceObserver), so it needs no
// jQuery (Luma loads it after this script) nor a given theme.
export var CART_REQUEST = /\/checkout\/(cart\/(add|delete|updatePost|updateItemOptions|updateItemQty)|sidebar\/(removeItem|updateItemQty))/;
export var cartTimer = null;
if ( window.PerformanceObserver ) {
	try {
		new window.PerformanceObserver( function ( list ) {
			var cart = list.getEntries().some( function ( entry ) { return CART_REQUEST.test( entry.name || '' ); } );
			if ( cart && current() ) {
				window.clearTimeout( cartTimer );
				cartTimer = window.setTimeout( refresh, 300 );
			}
		} ).observe( { type: 'resource', buffered: false } );
	} catch ( e ) {}
}
// Hyvä: its private content reload brings the irios section too
window.addEventListener( 'private-content-loaded', function ( e ) {
	var data = e && e.detail && e.detail.data;
	if ( current() && data && data.irios ) {
		apply( data.irios );
	}
} );

