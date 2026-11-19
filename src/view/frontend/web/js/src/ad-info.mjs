import { cfg } from './config.mjs';
import { loadLoader } from './scripts.mjs';
import { TITLE_SELECTOR, nativeOf } from './search-ads.mjs';
import { adUser } from './session.mjs';

// ---- "About this ad" (DSA, art. 26(1)) ----------------------------------------------------------------------

/** Criteria that use information about the person: in that case they are told how to change it. */
export var PROFILING = [ 'CUSTOM_PARAM', 'SEGMENT', 'ADVERTISER_AUDIENCE' ];

export function esc( text ) {
	var div = document.createElement( 'div' );
	div.textContent = text == null ? '' : String( text );
	return div.innerHTML;
}

/**
 * ⓘ button next to the ad label. It may end up inside the product link or an element with IRIOS click tracking:
 * it handles its click on its own node and stops propagation (no navigation and no ad click counted).
 */
export function adInfoButton( response ) {
	var texts = cfg.adInfo || {};
	var button = document.createElement( 'span' );
	button.className = 'irios-ad-info';
	button.setAttribute( 'role', 'button' );
	button.setAttribute( 'tabindex', '0' );
	button.setAttribute( 'aria-label', texts.button || 'Information about this ad' );
	button.title = texts.button || '';
	button.style.cssText = 'display:inline-flex;vertical-align:middle;margin-left:0.3em;cursor:pointer;';
	button.innerHTML =
		'<svg width="1.1em" height="1.1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' +
		'<circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4M12 8h.01" stroke-linecap="round"></path></svg>';
	var open = function ( event ) {
		event.preventDefault();
		event.stopPropagation();
		showAdInfo( response );
	};
	button.addEventListener( 'click', open );
	button.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Enter' || event.key === ' ' ) {
			open( event );
		}
	} );
	return button;
}

export function showAdInfo( response ) {
	var texts = cfg.adInfo || {};
	var reasons = texts.reasons || {};
	var types = ( response && Array.isArray( response.targetingTypes ) ? response.targetingTypes : [] ).filter( function ( t, i, all ) {
		return reasons[ t ] && all.indexOf( t ) === i;
	} );
	// On whose behalf the ad is shown (the brand) and who paid for it (the advertiser); they can differ
	var brand = ( response && ( response.brandName || response.advertiserName ) ) || texts.unknown || '';
	var payer = ( response && ( response.advertiserName || response.brandName ) ) || texts.unknown || '';
	var profiling = types.some( function ( t ) { return PROFILING.indexOf( t ) !== -1; } );
	var overlay = document.createElement( 'div' );
	overlay.className = 'irios-ad-info-overlay';
	overlay.style.cssText = 'position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;padding:16px;';
	overlay.innerHTML =
		'<div role="dialog" aria-modal="true" aria-labelledby="irios-ad-info-title" style="background:#fff;color:#222;max-width:480px;width:100%;border-radius:12px;padding:24px;position:relative;font-size:15px;line-height:1.55;box-shadow:0 10px 40px rgba(0,0,0,.25)">' +
		'<button type="button" data-close aria-label="' + esc( texts.ok ) + '" style="position:absolute;top:12px;right:12px;background:none;border:0;font-size:24px;line-height:1;cursor:pointer;color:#333">×</button>' +
		'<h2 id="irios-ad-info-title" style="margin:0 0 14px;font-size:20px">' + esc( texts.title ) + '</h2>' +
		'<p style="margin:0"><strong>' + esc( texts.why ) + '</strong><br>' + esc( texts.because ) + '</p>' +
		'<ul style="margin:4px 0 0;padding-left:1.2em">' +
		( types.length ? types.map( function ( t ) { return '<li>' + esc( reasons[ t ] ) + '</li>'; } ).join( '' ) : '<li>' + esc( texts.noTargeting ) + '</li>' ) +
		'</ul>' +
		( profiling ? '<p style="margin:8px 0 0;opacity:.8">' + esc( texts.profiling ) + ' ' +
			( texts.privacyUrl ? '<a href="' + esc( texts.privacyUrl ) + '">' + esc( texts.privacy ) + '</a>' : esc( texts.privacy ) ) + '.</p>' : '' ) +
		'<p style="margin:16px 0 0"><strong>' + esc( texts.advertiser ) + '</strong></p>' +
		'<ul style="margin:4px 0 0;padding-left:1.2em"><li>' + esc( texts.name ) + ': <strong>' + esc( brand ) + '</strong></li>' +
		'<li>' + esc( texts.payer ) + ': <strong>' + esc( payer ) + '</strong></li></ul>' +
		'<div style="text-align:right;margin-top:20px"><button type="button" data-close class="action primary" style="cursor:pointer">' + esc( texts.ok ) + '</button></div>' +
		'</div>';
	var previous = document.activeElement;
	var onKey = function ( event ) {
		if ( event.key === 'Escape' ) {
			close();
		}
	};
	var close = function () {
		overlay.remove();
		document.removeEventListener( 'keydown', onKey, true );
		if ( previous && previous.focus ) {
			previous.focus();
		}
	};
	overlay.addEventListener( 'click', function ( event ) {
		if ( event.target === overlay || ( event.target.closest && event.target.closest( '[data-close]' ) ) ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', onKey, true );
	document.body.appendChild( overlay );
	var ok = overlay.querySelector( '.action[data-close]' );
	if ( ok ) {
		ok.focus();
	}
}

/** "Sponsored ⓘ" above the product name, with the name's alignment and color. */
export function addLabel( item, response ) {
	var label = document.createElement( 'span' );
	label.className = 'irios-sponsored-label';
	label.textContent = ( cfg.sponsored && cfg.sponsored.label ) || 'Sponsored';
	label.appendChild( adInfoButton( response ) );
	label.style.cssText = 'display:block;white-space:nowrap;font-size:0.75em;opacity:0.7;margin:0.25em 0;';
	var title = item.querySelector( TITLE_SELECTOR );
	if ( title && title.parentNode ) {
		var style = window.getComputedStyle( title );
		label.style.textAlign = style.textAlign || '';
		label.style.color = style.color || '';
		if ( parseFloat( style.fontSize ) ) {
			label.style.fontSize = Math.max( 11, parseFloat( style.fontSize ) * 0.75 ) + 'px';
		}
		title.parentNode.insertBefore( label, title );
	} else {
		item.insertBefore( label, item.firstChild );
	}
}

/**
 * Load and viewability on the item; clicks only on its links to the product page (not on add to cart, wishlist
 * or compare, which must keep working). Waits for the loader, which bundles IriosTracker.
 */
export function trackAd( item, response, pageType ) {
	loadLoader().then( function () {
		var urls = nativeOf( response ).trackingUrls || {};
		if ( typeof window.IriosTracker !== 'function' ) {
			return;
		}
		var user = adUser( pageType ); // the same identifiers as the auction
		var units = [ Object.assign( {}, user, {
			element: item,
			'tracking-load': urls.loadTrackingUrl,
			'tracking-view': urls.viewTrackingUrl,
			loadUrls: urls.loadTrackingUrl,
			viewUrls: urls.viewTrackingUrl,
		} ) ];
		if ( urls.clickTrackingUrl ) {
			Array.prototype.forEach.call( item.querySelectorAll( 'a[href]' ), function ( link ) {
				if ( ! link.closest( '.actions-secondary, .product-item-actions, form' ) && link.getAttribute( 'href' ) !== '#' ) {
					units.push( Object.assign( {}, user, {
						element: link,
						'tracking-click': urls.clickTrackingUrl,
						clickUrls: urls.clickTrackingUrl,
					} ) );
				}
			} );
		}
		try {
			new window.IriosTracker( units );
		} catch ( e ) {}
	} ).catch( function () {} );
}

