import { addLabel, trackAd } from './ad-info.mjs';
import { cfg, current, state } from './config.mjs';
import { nativeOf, placeAt, requestAds } from './search-ads.mjs';

// ---- Live search (SEARCH_BAR) ----------------------------------------------------------------------------------
//
// Only when the store's search dropdown lists products (Luma's and Hyvä's own one suggests search terms: nothing
// there): the auction starts 250 ms after the shopper stops typing and before the search is submitted; its ad
// (at most one, at the top) is a copy of a product row of the dropdown with the ad's link, name, image and price.

export var live = { ads: {}, typedInput: null, timer: null, prefetch: null };
export var LIVE_HOLD_MS = 600; // max time the list stays hidden waiting for the ad
export var SEARCH_INPUT = 'input[name="q"], input[type="search"]';
export var LIVE_DROPDOWN = '#search_autocomplete, [class*="autocomplete"], [class*="suggest"], [class*="search-result"], [class*="quick-search"]';

export function liveUnits() {
	return cfg.sponsored && cfg.sponsored.liveSearch;
}

/** With consent, once the uids are known; without it, at once (contextual ads). */
export function liveSearchEnabled() {
	return !! liveUnits() && state.ready;
}

export function takeLiveAds( term ) {
	var pending = live.ads[ term ] || requestAds( liveUnits(), 'SEARCH_BAR', term, 'data' ).catch( function () { return null; } );
	delete live.ads[ term ];
	return pending;
}

export function isSearchInput( el ) {
	return el instanceof Element && el.matches( SEARCH_INPUT );
}

export function normalizeUrl( url ) {
	try {
		var u = new URL( url, window.location.href );
		return ( u.host + u.pathname ).replace( /\/+$/, '' );
	} catch ( e ) {
		return '';
	}
}

/** A link to a product page of this store (URL key with the product suffix, or catalog/product/view). */
export function isProductLink( a ) {
	try {
		var u = new URL( a.href, window.location.href );
		var suffix = cfg.productUrlSuffix || '.html';
		return u.host === window.location.host && ( /\/catalog\/product\/view\//.test( u.pathname ) ||
			( suffix && u.pathname.slice( -suffix.length ) === suffix ) );
	} catch ( e ) {
		return false;
	}
}

export function itemOf( container, el ) {
	while ( el && el.parentElement !== container ) {
		el = el.parentElement;
	}
	return el;
}

/** Copy of a dropdown row with the ad's link, name, image and price. */
export function cloneRow( template, templateUrl, card ) {
	var row = template.cloneNode( true );
	row.classList.add( 'irios-sponsored' );
	row.removeAttribute( 'id' );
	row.style.display = '';
	// The product name: the longest text of the row's links to its product, outside the price
	var title = '';
	Array.prototype.forEach.call( template.querySelectorAll( 'a[href]' ), function ( a ) {
		if ( normalizeUrl( a.href ) !== templateUrl ) {
			return;
		}
		[ a ].concat( Array.prototype.slice.call( a.querySelectorAll( '*' ) ) ).forEach( function ( el ) {
			var text = el.children.length ? '' : el.textContent.trim();
			if ( text.length > title.length && ! el.closest( '[class*="price"]' ) ) {
				title = text;
			}
		} );
	} );
	Array.prototype.forEach.call( row.querySelectorAll( 'a[href]' ), function ( a ) {
		if ( normalizeUrl( a.href ) === templateUrl ) {
			a.setAttribute( 'href', card.link );
		}
	} );
	var img = row.querySelector( 'img' );
	if ( img && card.image ) {
		img.setAttribute( 'src', card.image );
		img.removeAttribute( 'srcset' );
		img.setAttribute( 'alt', card.title );
	}
	Array.prototype.forEach.call( row.querySelectorAll( '*' ), function ( el ) {
		if ( title && ! el.children.length && el.textContent.trim() === title ) {
			el.textContent = card.title;
		}
	} );
	var price = row.querySelector( '[class*="price"]' );
	if ( price ) {
		price.innerHTML = card.priceHtml || ''; // never the cloned row's price
	}
	return row;
}

document.addEventListener( 'input', function ( e ) {
	if ( ! current() || ! isSearchInput( e.target ) || ! liveSearchEnabled() ) {
		return;
	}
	live.typedInput = e.target;
	var term = e.target.value.trim();
	window.clearTimeout( live.prefetch );
	if ( term ) {
		// When the shopper stops typing: the auction is ready by the time the dropdown renders that term
		live.prefetch = window.setTimeout( function () {
			live.ads = {};
			live.ads[ term ] = requestAds( liveUnits(), 'SEARCH_BAR', term, 'data' ).catch( function () { return null; } );
		}, 250 );
	}
}, true );

export function scanLiveSearch() {
	var input = live.typedInput;
	var term = input ? input.value.trim() : '';
	if ( ! term || ! liveSearchEnabled() ) {
		return;
	}
	var form = input.closest( 'form' ) || document;
	var links = Array.prototype.filter.call( document.querySelectorAll( 'a[href]' ), function ( a ) {
		return isProductLink( a ) && a.offsetParent !== null && ! a.closest( '.irios-sponsored, [data-irios-ads]' ) &&
			( form.contains( a ) || a.closest( LIVE_DROPDOWN ) );
	} );
	if ( ! links.length ) {
		return; // no dropdown with products
	}
	var container = links[ 0 ].parentElement;
	var other = links.find( function ( a ) { return normalizeUrl( a.href ) !== normalizeUrl( links[ 0 ].href ); } );
	if ( other ) {
		while ( container && ! container.contains( other ) ) {
			container = container.parentElement;
		}
	} else {
		var node = links[ 0 ];
		while ( node.parentElement && node.parentElement.children.length < 2 ) {
			node = node.parentElement;
		}
		container = node.parentElement;
	}
	var template = container && itemOf( container, links[ 0 ] );
	if ( ! container || ! template || ( container.getAttribute( 'data-irios-live-term' ) === term &&
		container.__iriosRow && container.__iriosRow.parentElement === container ) ) {
		return; // already done for this term and this list
	}
	container.setAttribute( 'data-irios-live-term', term );
	Array.prototype.forEach.call( container.querySelectorAll( ':scope > .irios-sponsored' ), function ( el ) { el.remove(); } );
	Array.prototype.forEach.call( container.querySelectorAll( ':scope > [data-irios-hidden]' ), function ( el ) {
		el.style.display = '';
		el.removeAttribute( 'data-irios-hidden' );
	} );
	container.__iriosRow = template;
	var templateUrl = normalizeUrl( links[ 0 ].href );
	container.style.transition = 'none';
	container.style.opacity = '0';
	var release = function () {
		container.style.transition = 'opacity .15s ease-in';
		container.style.opacity = '';
	};
	var hold = window.setTimeout( release, LIVE_HOLD_MS );
	takeLiveAds( term )
		.then( function ( result ) {
			window.clearTimeout( hold );
			if ( ! result || container.getAttribute( 'data-irios-live-term' ) !== term || container.__iriosRow !== template || ! container.isConnected ) {
				return; // no ad, or the shopper kept typing (it goes into the new list)
			}
			var card = result.cards.find( function ( c ) {
				return String( c.id ) === String( nativeOf( result.placements[ 0 ].response ).product.id );
			} );
			if ( ! card || ! card.link ) {
				return;
			}
			Array.prototype.forEach.call( container.children, function ( row ) {
				var link = row.querySelector( 'a[href]' );
				if ( link && normalizeUrl( link.href ) === normalizeUrl( card.link ) ) {
					row.style.display = 'none';
					row.setAttribute( 'data-irios-hidden', '1' );
				}
			} );
			var row = cloneRow( template, templateUrl, card );
			placeAt( container, row, 1 );
			addLabel( row, result.placements[ 0 ].response );
			trackAd( row, result.placements[ 0 ].response, 'SEARCH_BAR' );
		} )
		.catch( function () {} )
		.then( release );
}

if ( window.MutationObserver && cfg.sponsored && cfg.sponsored.liveSearch ) {
	new window.MutationObserver( function () {
		if ( current() ) {
			window.clearTimeout( live.timer );
			live.timer = window.setTimeout( scanLiveSearch, 50 ); // batches the changes of one render
		}
	} ).observe( document.body, { childList: true, subtree: true } );
}

