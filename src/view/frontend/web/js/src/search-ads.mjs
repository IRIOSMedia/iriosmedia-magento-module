import { addLabel, trackAd } from './ad-info.mjs';
import { auctionLanguage, cfg, selector } from './config.mjs';
import { formKey } from './revoke.mjs';
import { loadLoader } from './scripts.mjs';
import { adUser } from './session.mjs';

// ---- Sponsored Products ---------------------------------------------------------------------------------------
//
// Search results (SEARCH): one auction with every ad unit, each one asking for as many ads as it has positions;
// the winners' cards are the theme's own listing items (GET irios/ads/cards, rendered by the search results list
// block), placed at their positions with a "Sponsored" label and "About this ad", and the organic result of the
// same product is hidden. Live search (SEARCH_BAR): at most one ad, at the top of a dropdown that lists products.
// Load, viewability and click are tracked with IriosTracker (bundled in irios-loader.js). Without consent the
// ads are contextual.

export var ITEM_SELECTOR = selector( 'item', '.product-item, .item.product' );
export var GRID_SELECTOR = selector( 'grid', '.products.wrapper, .products-grid, .product-items' );
export var TITLE_SELECTOR = '.product-item-name, .product-item-link, .product-name, h2, h3';
export var NOT_RESULTS_SELECTOR = 'header, footer, nav, .block.related, .block.upsell, .block.crosssell, .widget, .irios-sponsored';
export var REVEAL_CLASS = 'irios-ads-ready';

/** Creative of a product ad: "native" (documented API); "nativee" with older loaders. */
export function nativeOf( ad ) {
	return ad ? ad.native || ad.nativee : null;
}

/** Shows the results hidden by the anti-flicker style of the search page (they show by themselves after 1.5 s). */
export function revealResults() {
	document.documentElement.classList.add( REVEAL_CLASS );
}

/** Product id of a listing item: its add-to-cart form, its price box or its info container. */
export function productIdOf( item ) {
	var input = item.querySelector( 'input[name="product"]' );
	if ( input && input.value ) {
		return Number( input.value );
	}
	var holder = item.querySelector( '[data-product-id]' );
	if ( holder ) {
		return Number( holder.getAttribute( 'data-product-id' ) );
	}
	var info = item.querySelector( '[id^="product-item-info_"]' );
	return info ? Number( info.id.replace( 'product-item-info_', '' ) ) : 0;
}

/**
 * Cell of a listing item: the element the list holds, one per product. In Luma it is the item itself
 * (li.product-item); Hyvä wraps each product card (form.product-item) in a <li> of its own, and that <li> is the cell.
 * It goes up through wrappers that hold only the item, and stops at a list (ul, ol), at the listing (the grid
 * selector) or at the given element.
 */
export function cellOf( item, stop ) {
	var cell = item;
	while ( cell.parentElement && cell.parentElement !== stop && cell.parentElement.children.length === 1 &&
		! cell.parentElement.matches( 'ul, ol, ' + GRID_SELECTOR ) ) {
		cell = cell.parentElement;
	}
	return cell;
}

/** Whether an element of the results list is a product: the item itself or the cell around it. */
export function holdsItem( el ) {
	return el.matches( ITEM_SELECTOR ) || !! el.querySelector( ITEM_SELECTOR );
}

/** Results list of the page: the container of the organic product cells (not related products, widgets…). */
export function findGrid() {
	var item = Array.prototype.find.call( document.querySelectorAll( ITEM_SELECTOR ), function ( el ) {
		return ! el.closest( NOT_RESULTS_SELECTOR ) && el.parentElement;
	} );
	return item ? cellOf( item ).parentElement : null;
}

/** Search with no results: an empty list before the "no results" notice, removed if no ads arrive. */
export function emptyResultsGrid() {
	var notice = document.querySelector( '.search.results .message.notice, .column.main .message.notice' );
	if ( ! notice || ! notice.parentNode ) {
		return null;
	}
	var wrapper = document.createElement( 'div' );
	wrapper.className = 'products wrapper grid products-grid irios-empty-results';
	var list = document.createElement( 'ol' );
	list.className = 'products list items product-items';
	wrapper.appendChild( list );
	notice.parentNode.insertBefore( wrapper, notice );
	return list;
}

/**
 * Assigns winners to positions: each ad unit's winners, in IRIOS order, fill its positions from lowest to highest.
 * A product that already won in another ad unit is not repeated (its position goes to the organic result).
 */
export function placeWinners( units, responses ) {
	var used = {};
	var placements = [];
	units.forEach( function ( unit ) {
		var positions = unit.positions.slice().sort( function ( a, b ) { return a - b; } );
		var winners = responses
			.filter( function ( r ) {
				var creative = nativeOf( r );
				return r && Number( r.adUnitId ) === Number( unit.adUnit ) && creative && creative.product && creative.product.id;
			} )
			.sort( function ( a, b ) { return ( a.position || 0 ) - ( b.position || 0 ); } );
		var next = 0;
		winners.forEach( function ( r ) {
			var id = String( nativeOf( r ).product.id );
			if ( next >= positions.length || used[ id ] ) {
				return;
			}
			used[ id ] = true;
			placements.push( { position: positions[ next++ ], response: r } );
		} );
	} );
	return placements.sort( function ( a, b ) { return a.position - b.position; } );
}

/**
 * Sponsored Products auction for a term plus the winners' cards. Resolves to null without winners, else to
 * { placements: [{ position, response }], cards: [{ id, productId }], html } (html: the listing with the cards;
 * with layout "data", cards carry link, title, image and priceHtml instead).
 */
export function requestAds( units, pageType, term, layout ) {
	units = ( units || [] ).filter( function ( u ) {
		return u && u.adUnit && u.auth && u.positions && u.positions.length;
	} );
	// Same language as every other auction; irios-loader.js rejects a product auction without a valid one
	var language = auctionLanguage();
	if ( ! units.length || ! term || ! language || ! cfg.urls || ! cfg.urls.cards ) {
		return Promise.resolve( null );
	}
	return loadLoader()
		.then( function () {
			var loader = new window.IriosLoader( Object.assign( adUser( pageType ), {
				pageType: pageType,
				searchQuery: String( term ).slice( 0, 255 ),
				language: language,
				adUnits: units.map( function ( u ) {
					return { id: u.adUnit, auth: u.auth, type: 'product', maxAds: u.positions.length };
				} ),
			} ) );
			if ( typeof loader.getAds === 'function' ) {
				return Promise.all( units.map( function ( u ) { return loader.getAds( u.adUnit ); } ) )
					.then( function ( lists ) { return [].concat.apply( [], lists ); } );
			}
			return loader.adResponsesPromise; // loaders older than getAds(): all responses at once
		} )
		.then( function ( responses ) {
			var placements = placeWinners( units, responses || [] );
			if ( ! placements.length ) {
				return null;
			}
			var ids = placements.map( function ( p ) { return String( nativeOf( p.response ).product.id ); } );
			var url = cfg.urls.cards + ( cfg.urls.cards.indexOf( '?' ) === -1 ? '?' : '&' ) + 'ids=' +
				encodeURIComponent( ids.join( ',' ) ) + ( layout ? '&layout=' + layout : '' ) +
				// The cards' add to cart, wishlist and compare go back to this page
				'&return=' + encodeURIComponent( window.location.href );
			return window.fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
				.then( function ( r ) { return r.ok ? r.json() : { cards: [] }; } )
				.catch( function () { return { cards: [] }; } )
				.then( function ( body ) {
					var cards = ( body && body.cards ) || [];
					return cards.length ? { placements: placements, cards: cards, html: body.html || '' } : null;
				} );
		} );
}

/**
 * Places the ad at its position (1 = first) counting only the container's visible elements; if there are fewer,
 * at the end. Ads are placed from lowest to highest position, so each one counts the previous ones.
 */
export function placeAt( container, item, position ) {
	var visible = Array.prototype.filter.call( container.children, function ( el ) {
		return el.style.display !== 'none' && ! el.hidden && [ 'SCRIPT', 'STYLE', 'TEMPLATE' ].indexOf( el.tagName ) === -1;
	} );
	var before = visible[ position - 1 ];
	if ( before ) {
		container.insertBefore( item, before );
	} else {
		container.appendChild( item );
	}
}

/**
 * Inserts the cards of the listing (html) into the results list: each one at its position, after hiding the
 * organic result of the same product. Luma's widgets (add to cart, swatches) are started on the inserted items;
 * Hyvä's Alpine components start by themselves.
 */
export function insertCards( grid, result ) {
	var holder = document.createElement( 'div' );
	holder.innerHTML = result.html;
	var items = Array.prototype.filter.call( holder.querySelectorAll( ITEM_SELECTOR ), function ( el ) {
		return ! el.parentElement.closest( ITEM_SELECTOR );
	} );
	var byProduct = {};
	items.forEach( function ( el ) {
		byProduct[ productIdOf( el ) ] = cellOf( el, holder ); // in Hyvä, the card with its <li>
	} );
	var cardOf = {};
	result.cards.forEach( function ( c ) {
		cardOf[ String( c.id ) ] = c;
	} );
	var placed = [];
	result.placements.forEach( function ( p ) {
		var card = cardOf[ String( nativeOf( p.response ).product.id ) ];
		var source = card && byProduct[ Number( card.productId ) ];
		if ( ! source ) {
			return; // not visible in the store: neither shown nor tracked
		}
		Array.prototype.forEach.call( grid.children, function ( el ) {
			if ( ! el.classList.contains( 'irios-sponsored' ) && holdsItem( el ) && productIdOf( el ) === Number( card.productId ) ) {
				el.style.display = 'none';
			}
		} );
		var item = source.cloneNode( true );
		item.classList.add( 'irios-sponsored' );
		placed.push( { item: item, placement: p } );
	} );
	placed.forEach( function ( entry ) {
		placeAt( grid, entry.item, entry.placement.position );
		addLabel( entry.item, entry.placement.response );
		syncFormKeys( entry.item );
		startWidgets( entry.item );
		trackAd( entry.item, entry.placement.response, 'SEARCH' );
	} );
	return placed.length;
}

/**
 * The cards' forms carry the form key the store had when it rendered them (GET irios/ads/cards). On the first page
 * of a visit that request may go out before the theme stores the form_key cookie, and the store then checks a POST
 * against the cookie: a stale key makes the add to cart fail (Invalid Form Key) without any message. Magento's own
 * form key provider only updates the fields printed with the page, so the cards' fields take the cookie's key here,
 * and again when a card's form is sent (the cookie may be set after the cards are inserted).
 */
export function syncFormKeys( root ) {
	var fields = root.querySelectorAll( 'input[name="form_key"]' );
	if ( ! fields.length ) {
		return;
	}
	var key = formKey();
	Array.prototype.forEach.call( fields, function ( field ) {
		field.value = key;
	} );
}

// Capture phase: before the theme's own submit handlers (Luma's AJAX add to cart serializes the form)
document.addEventListener( 'submit', function ( e ) {
	var form = e.target;
	if ( form && typeof form.closest === 'function' && form.closest( '.irios-sponsored' ) ) {
		try {
			syncFormKeys( form );
		} catch ( err ) {}
	}
}, true );

/** Luma: data-mage-init / x-magento-init of the item (swatches…) and the AJAX add to cart of its form. */
export function startWidgets( item ) {
	if ( typeof window.require !== 'function' || ! window.jQuery ) {
		return;
	}
	try {
		window.jQuery( item ).trigger( 'contentUpdated' );
		window.require( [ 'jquery', 'catalogAddToCart' ], function ( $ ) {
			$( item ).find( 'form[data-role="tocart-form"]' ).catalogAddToCart( {} );
		} );
	} catch ( e ) {}
}

export function renderSearchAds() {
	var page = cfg.page || {};
	var sponsored = cfg.sponsored;
	if ( page.pageType !== 'SEARCH' || ! sponsored || ! page.searchQuery ) {
		revealResults();
		return;
	}
	var grid = findGrid() || emptyResultsGrid();
	if ( ! grid || grid.getAttribute( 'data-irios-ads' ) ) {
		revealResults();
		return;
	}
	grid.setAttribute( 'data-irios-ads', '1' );
	requestAds( sponsored.units, 'SEARCH', page.searchQuery )
		.then( function ( result ) {
			var shown = result ? insertCards( grid, result ) : 0;
			var wrapper = grid.closest( '.irios-empty-results' );
			if ( ! shown && wrapper ) {
				wrapper.remove(); // no sponsored products for a search with no results
			}
		} )
		.catch( function () {} )
		.then( revealResults );
}

