// Display (image and video): automatic positions of the common catalog and the "IRIOS Media Display" widget.
import { afterEach, describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";

const ROWS = [
  { tag: "plp-desktop", format: "image", type: "banner", device: "desktop", id: 8, auth: "y", position: "category_sidebar" },
  { tag: "plp-mobile", format: "image", type: "banner", device: "mobile", id: 10, auth: "w", position: "category_in_grid" },
  { tag: "plp-bottom", format: "image", type: "banner", device: "all", id: 11, auth: "v", position: "category_after_products" },
  { tag: "pdp", format: "video", type: "video", device: "all", id: 9, auth: "x", position: "product_before_related" },
  { tag: "home", format: "image", type: "banner", device: "all", id: 12, auth: "u", position: "" },
];

const banner = (adUnitId, extra = {}) => ({ adUnitId, banner: { width: 300, height: 250 }, brandName: "Brand", targetingTypes: ["PAGE_TYPE"], ...extra });

const category = (n) =>
  `<div class="sidebar sidebar-main"><div class="block filter">Filters</div></div>
   <div class="column main"><div class="toolbar toolbar-products">top</div><div class="products wrapper grid products-grid"><ol class="products list items product-items">${Array.from(
     { length: n },
     (_, i) => `<li class="item product product-item"><div data-product-id="${i + 1}">P${i + 1}</div></li>`
   ).join("")}</ol></div><div class="toolbar toolbar-products">bottom</div></div>`;

function width(px) {
  Object.defineProperty(window, "innerWidth", { configurable: true, value: px });
}

afterEach(() => width(1024));

describe("Display: automatic positions", () => {
  it("category page on desktop: sidebar and bottom in one auction with the category, rendered by the loader with a label", async () => {
    const page = storefront({
      config: { page: { pageType: "CATEGORY", category: ["Men", "Tops"] }, display: ROWS, displayInGridAfter: 2, sponsored: { label: "Advertisement" } },
      body: category(4),
      ads: () => [banner(8), banner(11)],
    });
    await settle(150);

    expect(page.auctions).toHaveLength(1);
    expect(page.auctions[0]).toMatchObject({
      pageType: "CATEGORY",
      category: ["Men", "Tops"],
      adUnits: [
        { id: 8, auth: "y", type: "banner" },
        { id: 11, auth: "v", type: "banner" },
      ],
    });
    // The mobile placement in the grid is not requested on desktop
    expect(document.querySelector(".irios-banner-grid-item")).toBeNull();
    const sidebar = document.querySelector(".sidebar-main").lastElementChild;
    expect(sidebar.matches(".irios-banner[data-ad-unit='8']")).toBe(true);
    expect(sidebar.querySelector(".creative")).not.toBeNull();
    expect(sidebar.querySelector(".irios-sponsored-label").textContent).toBe("Advertisement");
    // Bottom: after the listing and its bottom toolbar
    const bottom = document.querySelector(".irios-banner[data-ad-unit='11']");
    expect(bottom.previousElementSibling.textContent).toBe("bottom");
    expect(page.auctions.rendered).toEqual([8, 11]);
  });

  it("category top: right above the products, after the top toolbar", async () => {
    const page = storefront({
      config: { page: { pageType: "CATEGORY", category: ["Men", "Tops"] }, display: [{ tag: "plp-top", format: "image", type: "banner", device: "all", id: 13, auth: "t", position: "category_before_products" }] },
      body: category(4),
      ads: () => [banner(13)],
    });
    await settle(150);

    const top = document.querySelector(".irios-banner[data-ad-unit='13']");
    expect(top.previousElementSibling.textContent).toBe("top");
    expect(top.nextElementSibling.matches(".products.wrapper")).toBe(true);
    expect(page.auctions.rendered).toEqual([13]);
  });

  it("on mobile, inside the grid after product N; a placement without an ad leaves no gap", async () => {
    width(375);
    const page = storefront({
      config: { page: { pageType: "CATEGORY", category: ["Men"] }, display: ROWS, displayInGridAfter: 2 },
      body: category(4),
      ads: () => [banner(10)],
    });
    await settle(150);

    const items = [...document.querySelector(".product-items").children];
    expect(items[2].classList.contains("irios-banner-grid-item")).toBe(true);
    expect(items[2].querySelector(".creative")).not.toBeNull();
    // The bottom placement (all devices) had no ad: removed
    expect(document.querySelector(".irios-banner[data-ad-unit='11']")).toBeNull();
    expect(page.auctions[0].adUnits.map((u) => u.id)).toEqual([10, 11]);
  });

  it("room above the in-grid banner when the actions box opens below a product on hover (Luma)", async () => {
    width(375); // the in-grid row of ROWS is for mobile; the box's style is what counts here
    const luma = category(4).replace(/<\/div><\/li>/g, '</div><div class="product-item-inner" style="position:absolute">Add to Cart</div></li>');
    storefront({
      config: { page: { pageType: "CATEGORY", category: ["Men"] }, display: ROWS, displayInGridAfter: 2 },
      body: luma,
      ads: () => [banner(10), banner(11)],
    });
    await settle(150);

    expect(document.querySelector(".irios-banner-grid-item").style.paddingTop).toBe("56px");
  });

  it("no extra room above the in-grid banner when the theme shows the actions inside the product", async () => {
    width(375);
    storefront({
      config: { page: { pageType: "CATEGORY", category: ["Men"] }, display: ROWS, displayInGridAfter: 2 },
      body: category(4),
      ads: () => [banner(10), banner(11)],
    });
    await settle(150);

    expect(document.querySelector(".irios-banner-grid-item").style.paddingTop).toBe("");
  });

  it("no in-grid placement when the grid has N products or fewer", async () => {
    width(375);
    storefront({ config: { page: { pageType: "CATEGORY", category: ["Men"] }, display: ROWS, displayInGridAfter: 6 }, body: category(6), ads: () => [banner(10)] });
    await settle(150);
    expect(document.querySelector(".irios-banner-grid-item")).toBeNull();
  });

  it("product page: the video placement before the related products, with its type", async () => {
    const page = storefront({
      config: { page: { pageType: "PRODUCT_DETAIL", category: ["Men", "Hoodies"] }, display: ROWS },
      body: '<div class="product info detailed">tabs</div><div class="block related">related</div>',
      ads: () => [{ adUnitId: 9, video: { width: 640, height: 360 } }],
    });
    await settle(150);

    expect(page.auctions[0]).toMatchObject({ pageType: "PRODUCT_DETAIL", adUnits: [{ id: 9, type: "video" }] });
    expect(document.querySelector(".block.related").previousElementSibling.querySelector("video")).not.toBeNull();
  });

  it("no ads without the category the page type requires", async () => {
    const page = storefront({ config: { page: { pageType: "CATEGORY", category: [] }, display: ROWS }, body: category(4), ads: () => [banner(8)] });
    await settle(150);
    expect(page.auctions).toEqual([]);
    expect(document.querySelector(".irios-banner")).toBeNull();
  });
});

describe("Display: the home page is placed by hand", () => {
  const HOME_ROWS = [
    { tag: "home-main", format: "image", type: "banner", device: "desktop", id: 21, auth: "a", position: "" },
    { tag: "home-main-mobile", format: "image", type: "banner", device: "mobile", id: 22, auth: "b", position: "" },
  ];
  const home = '<main id="maincontent"><div class="column main"><div class="hero">hero</div>' +
    '<div class="irios-display" data-tag="home-main" data-page-type="HOMEPAGE"></div>' +
    '<div class="irios-display" data-tag="home-main-mobile" data-page-type="HOMEPAGE"></div><div class="cms-block">blocks</div></div></main>';

  it("on desktop: only the home-main widget, where the store put it, in one HOMEPAGE auction", async () => {
    const page = storefront({ config: { page: { pageType: "HOMEPAGE" }, display: HOME_ROWS }, body: home, ads: () => [banner(21)] });
    await settle(150);
    expect(page.auctions).toHaveLength(1);
    expect(page.auctions[0]).toMatchObject({ pageType: "HOMEPAGE", adUnits: [{ id: 21 }] });
    expect(document.querySelector(".hero").nextElementSibling.querySelector(".irios-banner").getAttribute("data-ad-unit")).toBe("21");
  });

  it("on mobile: only the home-main-mobile widget", async () => {
    width(375);
    const page = storefront({ config: { page: { pageType: "HOMEPAGE" }, display: HOME_ROWS }, body: home, ads: () => [banner(22)] });
    await settle(150);
    expect(page.auctions[0].adUnits.map((u) => u.id)).toEqual([22]);
    expect(document.querySelector(".irios-banner[data-ad-unit='21']")).toBeNull();
  });

  it("no automatic position on the home page: a row without a widget is not shown", async () => {
    const page = storefront({ config: { page: { pageType: "HOMEPAGE" }, display: HOME_ROWS }, body: '<main id="maincontent"><div class="column main">hero</div></main>', ads: () => [banner(21)] });
    await settle(150);
    expect(page.auctions).toEqual([]);
    expect(document.querySelector(".irios-banner")).toBeNull();
  });
});

describe("Display: irios-loader.js is fetched at once on a page with ads", () => {
  const ROWS = [{ tag: "home-main", format: "image", type: "banner", device: "desktop", id: 21, auth: "a", position: "" }];
  const loaderRequested = (page) => page.scripts().some((src) => /irios-loader\.js$/.test(src));

  it("with a widget of this device: requested before the consent is known, and still one auction", async () => {
    const page = storefront({
      config: { page: { pageType: "HOMEPAGE" }, display: ROWS },
      body: '<div class="irios-display" data-tag="home-main" data-page-type="HOMEPAGE"></div>',
      ads: () => [banner(21)],
    });
    expect(loaderRequested(page), "before the context answer").toBe(true);
    await settle(150);
    expect(page.auctions).toHaveLength(1);
    expect(page.scripts().filter((src) => /irios-loader\.js$/.test(src))).toHaveLength(1);
  });

  it("not on a page without ads: no widget, or only one for the other device", async () => {
    const none = storefront({ config: { page: { pageType: "HOMEPAGE" }, display: ROWS }, body: "<div>home</div>" });
    expect(loaderRequested(none)).toBe(false);
    width(375);
    const other = storefront({
      config: { page: { pageType: "HOMEPAGE" }, display: ROWS },
      body: '<div class="irios-display" data-tag="home-main" data-page-type="HOMEPAGE"></div>',
    });
    expect(loaderRequested(other)).toBe(false);
  });

  it("on a category page with an automatic position", () => {
    const page = storefront({
      config: { page: { pageType: "CATEGORY", category: ["Men"] }, display: [{ ...ROWS[0], tag: "plp-top", position: "category_before_products" }] },
      body: category(4),
    });
    expect(loaderRequested(page)).toBe(true);
  });
});

describe("Display: the IRIOS Media Display widget", () => {
  it("resolves its tag with the configuration and uses its page type on pages the module does not classify", async () => {
    const page = storefront({
      config: { page: { pageType: "" }, display: ROWS },
      body: '<div class="cms-content"><div class="irios-display" data-tag="home" data-page-type="HOMEPAGE"></div></div>',
      ads: () => [banner(12)],
    });
    await settle(150);

    expect(page.auctions[0]).toMatchObject({ pageType: "HOMEPAGE", adUnits: [{ id: 12, auth: "u", type: "banner" }] });
    expect(document.querySelector(".irios-display .irios-banner .creative")).not.toBeNull();
  });

  it("without a page type on an unclassified page, or with an unknown tag, no auction", async () => {
    const page = storefront({
      config: { page: { pageType: "" }, display: ROWS },
      body: '<div class="irios-display" data-tag="home"></div><div class="irios-display" data-tag="unknown" data-page-type="HOMEPAGE"></div>',
      ads: () => [banner(12)],
    });
    await settle(150);
    expect(page.auctions).toEqual([]);
    expect(document.querySelector(".irios-banner")).toBeNull();
  });

  it("the script that renders the creative carries the CSP nonce, which comes with the private content and not with the cached page", async () => {
    storefront({
      config: { page: { pageType: "" }, display: ROWS },
      context: { consent: false, uids: [], cspNonce: "abc123" },
      body: '<div class="irios-display" data-tag="home" data-page-type="PROMOTIONS"></div>',
      ads: () => [banner(12)],
    });
    await settle(150);
    expect(document.querySelector(".irios-banner script").getAttribute("nonce")).toBe("abc123");
  });
});

describe("Display: once per page", () => {
  it("running it again does not place the automatic positions twice", async () => {
    storefront({
      config: { page: { pageType: "PRODUCT_DETAIL", category: ["Men"] }, display: ROWS },
      body: '<div class="block related">related</div>',
      ads: () => [{ adUnitId: 9, video: { width: 640, height: 360 } }],
    });
    await settle(150);
    window.IriosMagento._internal.renderDisplay();
    await settle(150);
    expect(document.querySelectorAll(".irios-banner")).toHaveLength(1);
    expect(document.querySelector(".irios-banner").style.margin).toBe("1.5em 0px");
  });
});

describe("Display: creative wider than the room the theme leaves", () => {
  // jsdom has no layout: the creative is 728×90 and the slot as wide as the test says
  const sizes = (room) => {
    const proto = window.HTMLElement.prototype;
    const saved = ["offsetWidth", "offsetHeight", "scrollWidth", "clientWidth"].map((k) => [k, Object.getOwnPropertyDescriptor(proto, k)]);
    const creative = (el) => el.classList.contains("creative");
    Object.defineProperty(proto, "offsetWidth", { configurable: true, get() { return creative(this) ? 728 : 0; } });
    Object.defineProperty(proto, "scrollWidth", { configurable: true, get() { return creative(this) ? 728 : 0; } });
    Object.defineProperty(proto, "offsetHeight", { configurable: true, get() { return creative(this) ? 90 : 0; } });
    Object.defineProperty(proto, "clientWidth", { configurable: true, get() { return this.classList.contains("irios-banner") ? room : 0; } });
    return () => saved.forEach(([k, d]) => (d ? Object.defineProperty(proto, k, d) : delete proto[k]));
  };
  const page = (room) => {
    const restore = sizes(room);
    storefront({
      config: { page: { pageType: "CATEGORY", category: ["Gear"] }, display: [{ tag: "plp-bottom", format: "image", type: "banner", device: "all", id: 11, auth: "v", position: "category_after_products" }] },
      body: category(2),
      ads: () => [banner(11, { banner: { width: 728, height: 90 } })],
    });
    return restore;
  };

  it("is scaled down to the room, from the slot's left edge, and gives back the height it no longer takes; the label follows it", async () => {
    const restore = page(674);
    await settle(150);
    const slot = document.querySelector(".irios-banner");
    const creative = slot.querySelector(".creative");
    expect(creative.style.transform).toBe(`scale(${674 / 728})`);
    expect(creative.style.transformOrigin).toBe("top left");
    expect(creative.style.alignSelf).toBe("flex-start");
    expect(creative.style.marginBottom).toBe("-7px");
    expect(slot.querySelector(".irios-sponsored-label").style.width).toBe("674px");
    restore();
  });

  it("is never scaled up: with room to spare it stays at its own size", async () => {
    const restore = page(1000);
    await settle(150);
    const slot = document.querySelector(".irios-banner");
    const creative = slot.querySelector(".creative");
    expect(creative.style.transform).toBe("");
    expect(creative.style.marginBottom).toBe("");
    expect(slot.querySelector(".irios-sponsored-label").style.width).toBe("728px");
    restore();
  });
});
