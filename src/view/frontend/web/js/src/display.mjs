import { adInfoButton } from './ad-info.mjs';
import { auctionLanguage, cfg, selector, state } from './config.mjs';
import { loadLoader } from './scripts.mjs';
import { findGrid, holdsItem } from './search-ads.mjs';
import { adUser } from './session.mjs';

// ---- Display (image and video) ----------------------------------------------------------------------------------
//
// Placements of "Display (Image and Video)": at the automatic positions of the common catalog (category: above the
// products, inside the grid after product N, after the products, sidebar; product page: before the description,
// before the related products) and wherever the "IRIOS Media Display" widget is placed (by tag, with an optional page
// type for pages the module does not classify). The home page has no automatic position: every home page is
// different, so its placements (home-main, home-secondary…) are placed by hand with the widget. One auction with
// every ad unit of the page and the page as context; the loader renders an image or a video player depending on the
// ad unit type, into the slot of the <script> that calls render() (document.currentScript). Only placements for this
// device (desktop from 768 px).

export var DESKTOP_FROM = 768;
export var CATEGORY_POSITIONS = [ 'category_sidebar', 'category_before_products', 'category_in_grid', 'category_after_products' ];
export var PRODUCT_POSITIONS = [ 'product_before_description', 'product_before_related' ];
export var SIDEBAR_SELECTOR = selector( 'sidebar', '.sidebar.sidebar-main, .sidebar-main, aside.sidebar, .sidebar' );
export var LISTING_CONTROLS_SELECTOR = selector( 'listingControls', '.toolbar, .toolbar-products, .pages' );
export var PRODUCT_TABS_SELECTOR = selector( 'productTabs', '.product.info.detailed, .product-info-detailed, #product-details, #description' );
export var RELATED_SELECTOR = selector( 'related', '.block.related, .block.upsell, section.related, .related.products' );
export function forThisDevice( device ) {
	return ! device || device === 'all' || ( window.innerWidth >= DESKTOP_FROM ) === ( device === 'desktop' );
}

export function displaySlot( row ) {
	var slot = document.createElement( 'div' );
	slot.className = 'irios-banner';
	slot.setAttribute( 'data-tag', row.tag );
	slot.setAttribute( 'data-ad-unit', String( row.id ) );
	slot.setAttribute( 'data-auth', row.auth );
	slot.setAttribute( 'data-type', row.type === 'video' ? 'video' : 'banner' );
	// No room until IRIOS returns an ad (labelDisplay): an empty slot leaves no gap
	slot.style.cssText = 'display:flex;flex-direction:column;align-items:center;clear:both;margin:0;';
	return slot;
}

/** Spot inside the grid after its Nth product: an item the full width of the grid (not in place of a product). */
export function inGridTarget() {
	var grid = findGrid();
	if ( ! grid ) {
		return null;
	}
	var products = Array.prototype.filter.call( grid.children, holdsItem );
	var after = products[ Math.min( Number( cfg.displayInGridAfter ) || 6, products.length ) - 1 ];
	if ( ! after || after === products[ products.length - 1 ] ) {
		return null; // fewer products than N: there is no "inside" the grid
	}
	var item = document.createElement( grid.tagName === 'UL' || grid.tagName === 'OL' ? 'li' : 'div' );
	item.className = 'irios-banner-grid-item';
	item.style.cssText = 'grid-column:1/-1;width:100%;flex:0 0 100%;max-width:100%;float:none;clear:both;list-style:none;';
	grid.insertBefore( item, after.nextSibling );
	if ( actionsOpenBelow( after ) ) {
		item.style.paddingTop = HOVER_ROOM + 'px';
	}
	return { parent: item, before: null };
}

/**
 * Room left above an in-grid banner for the box that Luma (and themes based on it) opens below a product on hover,
 * with Add to Cart, wish list and compare. Between two rows of products that box covers the next row a little, by
 * design; over a banner it would hide the top of the ad and its "Sponsored" label. In Luma it reaches about 35px into
 * the in-grid banner; the rest keeps its shadow off the label.
 */
var HOVER_ROOM = 56;

/** The theme shows the product's actions in a box that opens below the product on hover (Luma on desktop). */
function actionsOpenBelow( product ) {
	var inner = product.querySelector( '.product-item-inner' );
	return !! inner && window.getComputedStyle( inner ).position === 'absolute';
}

/** Where an automatic position goes on this page, or null if the theme has no such spot. */
export function positionTarget( position ) {
	if ( position === 'category_sidebar' ) {
		// At the end of the sidebar, below the layered navigation: the filters stay where the shopper expects them
		var sidebar = document.querySelector( SIDEBAR_SELECTOR );
		return sidebar && { parent: sidebar, before: null };
	}
	if ( position === 'category_before_products' ) {
		// Right above the products, after the top toolbar (count and sorting): the opposite of category_after_products
		var first = findGrid();
		var listing = first && ( first.closest( '.products.wrapper' ) || first );
		return listing && { parent: listing.parentNode, before: listing };
	}
	if ( position === 'category_in_grid' ) {
		return inGridTarget();
	}
	if ( position === 'category_after_products' ) {
		var grid = findGrid();
		var after = grid && ( grid.closest( '.products.wrapper' ) || grid );
		while ( after && after.nextElementSibling && after.nextElementSibling.matches( LISTING_CONTROLS_SELECTOR ) ) {
			after = after.nextElementSibling;
		}
		return after && { parent: after.parentNode, before: after.nextSibling };
	}
	if ( position === 'product_before_description' ) {
		var tabs = Array.prototype.find.call( document.querySelectorAll( PRODUCT_TABS_SELECTOR ), function ( el ) {
			return ! el.closest( RELATED_SELECTOR );
		} );
		return tabs && { parent: tabs.parentNode, before: tabs };
	}
	if ( position === 'product_before_related' ) {
		var related = document.querySelector( RELATED_SELECTOR );
		return related && { parent: related.parentNode, before: related };
	}
	return null;
}

export var displayPlaced = false;

/**
 * Whether this page will run a Display auction (an automatic position of its type, or a widget with a placement for
 * this device), without placing anything: then irios-loader.js is fetched at once, while consent is being read.
 */
export function pageHasDisplay() {
	var rows = ( Array.isArray( cfg.display ) ? cfg.display : [] ).filter( function ( r ) { return forThisDevice( r.device ); } );
	var pageType = ( cfg.page || {} ).pageType;
	var positions = pageType === 'CATEGORY' ? CATEGORY_POSITIONS : pageType === 'PRODUCT_DETAIL' ? PRODUCT_POSITIONS : [];
	return rows.some( function ( r ) { return positions.indexOf( r.position ) !== -1; } ) ||
		Array.prototype.some.call( document.querySelectorAll( '.irios-display[data-tag]' ), function ( widget ) {
			return rows.some( function ( r ) { return r.tag === widget.getAttribute( 'data-tag' ); } );
		} );
}

/** Slots of this page: the automatic positions of its type (once) and the widgets, for this device. */
export function displaySlots() {
	var rows = Array.isArray( cfg.display ) ? cfg.display : [];
	var pageType = ( cfg.page || {} ).pageType;
	var positions = displayPlaced ? [] : pageType === 'CATEGORY' ? CATEGORY_POSITIONS : pageType === 'PRODUCT_DETAIL' ? PRODUCT_POSITIONS : [];
	displayPlaced = true;
	var slots = [];
	rows.forEach( function ( row ) {
		if ( positions.indexOf( row.position ) === -1 || ! forThisDevice( row.device ) ) {
			return;
		}
		var target = positionTarget( row.position );
		if ( target ) {
			var slot = displaySlot( row );
			target.parent.insertBefore( slot, target.before );
			slots.push( slot );
		}
	} );
	// Widgets ("IRIOS Media Display"): the placement of their tag
	Array.prototype.forEach.call( document.querySelectorAll( '.irios-display[data-tag]:not([data-irios-rendered])' ), function ( widget ) {
		widget.setAttribute( 'data-irios-rendered', '1' );
		var row = rows.find( function ( r ) { return r.tag === widget.getAttribute( 'data-tag' ); } );
		if ( ! row || ! forThisDevice( row.device ) ) {
			return;
		}
		var slot = displaySlot( row );
		if ( widget.getAttribute( 'data-page-type' ) ) {
			slot.setAttribute( 'data-page-type', widget.getAttribute( 'data-page-type' ) );
		}
		widget.appendChild( slot );
		slots.push( slot );
	} );
	return slots;
}

/**
 * IRIOS page context of the auction: the page type, the store's language and what that type requires (the search
 * for SEARCH, the category path for CATEGORY and PRODUCT_DETAIL). On a page the module does not classify, the page
 * type of a widget. null without a type, without a valid language or without what the type requires: then no ads
 * are requested.
 */
export function displayContext( slots ) {
	var page = cfg.page || {};
	var pageType = page.pageType || '';
	if ( ! pageType ) {
		slots.some( function ( slot ) {
			pageType = slot.getAttribute( 'data-page-type' ) || '';
			return !! pageType;
		} );
	}
	// irios-loader.js rejects a banner or video auction without a valid language: without one, no auction
	var language = auctionLanguage();
	if ( ! pageType || ! language ) {
		return null;
	}
	var context = { pageType: pageType, language: language };
	if ( pageType === 'SEARCH' ) {
		context.searchQuery = String( page.searchQuery || '' ).trim().slice( 0, 255 );
		return context.searchQuery ? context : null;
	}
	if ( pageType === 'CATEGORY' || pageType === 'PRODUCT_DETAIL' ) {
		context.category = page.category || [];
		return context.category.length ? context : null;
	}
	return context;
}

export function renderDisplay() {
	var slots = displaySlots();
	if ( ! slots.length ) {
		return;
	}
	var context = displayContext( slots );
	if ( ! context ) {
		slots.forEach( function ( slot ) { slot.remove(); } );
		return;
	}
	var units = {};
	slots.forEach( function ( slot ) {
		units[ slot.getAttribute( 'data-ad-unit' ) ] = { auth: slot.getAttribute( 'data-auth' ), type: slot.getAttribute( 'data-type' ) };
	} );
	loadLoader().then( function () {
		window.__iriosMagentoDisplay = new window.IriosLoader( Object.assign( adUser( context.pageType ), context, {
			adUnits: Object.keys( units ).map( function ( id ) {
				return { id: Number( id ), auth: units[ id ].auth, type: units[ id ].type };
			} ),
		} ) );
		slots.forEach( function ( slot ) {
			var script = document.createElement( 'script' );
			if ( state.cspNonce ) {
				script.setAttribute( 'nonce', state.cspNonce ); // this response's CSP nonce, for stores in restrict mode
			}
			script.text = 'window.__iriosMagentoDisplay && window.__iriosMagentoDisplay.render(' + Number( slot.getAttribute( 'data-ad-unit' ) ) + ');';
			slot.appendChild( script );
			labelDisplay( slot );
		} );
	} ).catch( function () {
		slots.forEach( function ( slot ) { slot.remove(); } );
	} );
}

/**
 * Label with "About this ad" above the creative, only if IRIOS returns an ad (getAds() is the same auction as
 * render(), with the advertiser data). Without an ad the slot is removed, so it leaves no gap.
 */
export function labelDisplay( slot ) {
	var loader = window.__iriosMagentoDisplay;
	if ( ! loader || typeof loader.getAds !== 'function' ) {
		return;
	}
	loader.getAds( Number( slot.getAttribute( 'data-ad-unit' ) ) ).then( function ( ads ) {
		if ( ! ads || ! ads.length ) {
			var holder = slot.closest( '.irios-banner-grid-item' );
			( holder || slot ).remove();
			return;
		}
		if ( slot.querySelector( '.irios-sponsored-label' ) ) {
			return;
		}
		var label = document.createElement( 'span' );
		label.className = 'irios-sponsored-label';
		label.textContent = ( cfg.sponsored && cfg.sponsored.label ) || cfg.sponsoredLabel || 'Sponsored';
		label.style.cssText = 'display:block;white-space:nowrap;text-align:right;font-size:11px;opacity:0.7;margin:0 0 0.25em;box-sizing:border-box;max-width:100%;';
		var creative = ads[ 0 ].banner || ads[ 0 ].video || {};
		if ( Number( creative.width ) ) {
			label.style.width = Number( creative.width ) + 'px'; // until the creative is rendered
		}
		label.appendChild( adInfoButton( ads[ 0 ] ) );
		slot.insertBefore( label, slot.firstChild );
		slot.style.margin = slot.closest( '.irios-banner-grid-item' ) ? '1em 0' : '1.5em 0';
		fitLabelToCreative( slot, label );
	}, function () {} );
}

/**
 * The loader renders the creative at its own size (728×90 is 728 px wide) and does not shrink it. Where the theme
 * leaves less room than that (Hyvä puts the product description in a padded card), the creative is scaled down to the
 * room there is, never up, and the height it no longer takes is given back below it. The label takes the width the
 * creative is shown at, so it sits at its top-right corner. Both follow the room when the window is resized.
 */
export function fitLabelToCreative( slot, label ) {
	var box = null;
	var fit = function () {
		box = box || Array.prototype.find.call( slot.children, function ( el ) {
			return el !== label && el.tagName !== 'SCRIPT' && el.offsetWidth > 0;
		} );
		if ( ! box ) {
			return false;
		}
		// Layout sizes: a transform does not change them. scrollWidth if the theme caps the box and the ad overflows it
		var natural = Math.max( box.offsetWidth, box.scrollWidth );
		var room = slot.clientWidth;
		var scale = room > 0 && natural > room ? room / natural : 1;
		// Scaled from its left edge, from the slot's left edge: it then fills the slot exactly, whether the slot centres
		// it (automatic positions) or not
		box.style.alignSelf = scale < 1 ? 'flex-start' : '';
		box.style.transformOrigin = scale < 1 ? 'top left' : '';
		box.style.transform = scale < 1 ? 'scale(' + scale + ')' : '';
		box.style.marginBottom = scale < 1 ? -Math.round( box.offsetHeight * ( 1 - scale ) ) + 'px' : '';
		label.style.width = Math.round( natural * scale ) + 'px';
		if ( window.ResizeObserver && ! slot.__iriosResize ) {
			slot.__iriosResize = new window.ResizeObserver( fit );
			slot.__iriosResize.observe( slot );
			slot.__iriosResize.observe( box );
		}
		return true;
	};
	if ( fit() || ! window.MutationObserver ) {
		return;
	}
	var observer = new window.MutationObserver( function () {
		if ( fit() ) {
			observer.disconnect();
		}
	} );
	observer.observe( slot, { childList: true, subtree: true } );
	window.setTimeout( function () { observer.disconnect(); }, 10000 );
}

