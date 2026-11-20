// Sensitive categories: nothing of a sensitive page is tied to the shopper (GDPR, art. 9; DSA, art. 26.3). The page
// says whether it is sensitive; the cart events come from the server already without the sensitive products.
import { beforeAll, describe, expect, it } from "vitest";
import { productAd, settle, storefront } from "./harness.mjs";

beforeAll(() => {
  // jsdom does no layout: every attached element counts as visible
  Object.defineProperty(window.HTMLElement.prototype, "offsetParent", {
    configurable: true,
    get() {
      return this.isConnected ? this.parentNode : null;
    },
  });
});

const CRM = [{ namespace: "CRM", uid: "5" }];
const consent = (events = []) => ({ consent: true, uids: CRM, events });
const productView = { id: "product-view", products: [{ id: "11", quantity: 1, price: 45 }] };
const CATEGORY = { pageType: "CATEGORY", category: ["Health", "Vitamins"] };
const DISPLAY = [{ tag: "plp-bottom", format: "image", type: "banner", device: "all", id: 11, auth: "v", position: "category_after_products" }];
const listing = `<div class="column main"><div class="products wrapper grid products-grid"><ol class="products list items product-items">
  <li class="item product product-item"><div data-product-id="1">P1</div></li></ol></div><div class="toolbar toolbar-products">bottom</div></div>`;

const results = `<div class="search results"><div class="products wrapper grid products-grid"><ol class="products list items product-items">
  <li class="item product product-item"><div class="product-item-info" id="product-item-info_1"><strong class="product-item-name">
  <a class="product-item-link" href="http://localhost:3000/p1.html">Organic 1</a></strong>
  <div class="price-box" data-product-id="1"></div></div></li></ol></div></div>`;
const SPONSORED = { units: [{ adUnit: 7, auth: "a", positions: [1] }], label: "Advertisement" };
const cards = (url) => {
  const ids = url.searchParams.get("ids").split(",");
  return {
    cards: ids.map((id) => ({ id, productId: Number(id) })),
    html: `<ol>${ids.map((id) => `<li class="item product product-item"><div class="product-item-info" id="product-item-info_${id}"><strong class="product-item-name"><a class="product-item-link" href="http://localhost:3000/p${id}.html">Ad ${id}</a></strong><div class="price-box" data-product-id="${id}"></div></div></li>`).join("")}</ol>`,
  };
};

describe("sensitive page", () => {
  it("sends none of its events, not even custom ones, but the cart events from the session still go", async () => {
    const added = { key: "s1", id: "add-to-cart", products: [{ id: "3", quantity: 1, price: 9 }] };
    const page = storefront({
      config: { page: CATEGORY, sensitive: { page: true, searches: false }, events: [productView] },
      context: consent([added]),
    });
    await settle();
    window.IriosMagento.track({ id: "wishlist", value: "x" });
    await settle();
    expect(page.sent.map((e) => e.id)).toEqual(["add-to-cart"]);
    expect(page.sent[0].products).toEqual(added.products);
  });

  it("its cart events with products that are not sensitive are sent; one with no product left is not", async () => {
    const PRODUCT = { pageType: "PRODUCT_DETAIL", category: ["Health", "Vitamins"] };
    const added = { key: "s2", id: "add-to-cart", products: [{ id: "4", quantity: 2, price: 5 }] };
    const viewed = { key: "s3", id: "cart-view", products: [{ id: "4", quantity: 2, price: 5 }, { id: "9", quantity: 1, price: 3 }] };
    const empty = { key: "s4", id: "remove-from-cart", products: [] };
    const page = storefront({
      config: { page: PRODUCT, sensitive: { page: true, searches: false }, events: [productView] },
      context: consent([added, viewed, empty]),
    });
    await settle();
    expect(page.sent.map((e) => e.id)).toEqual(["add-to-cart", "cart-view"]);
    expect(page.sent[1].products).toEqual(viewed.products);
  });

  it("the checkout step is sent: the checkout is never a sensitive page", async () => {
    const page = storefront({
      config: { page: { pageType: "CHECKOUT" }, sensitive: { page: false, searches: true }, events: [{ id: "checkout-step", value: "checkout" }] },
      context: consent(),
    });
    await settle();
    expect(page.sent.map((e) => e.id)).toEqual(["page-view", "checkout-step"]);
  });

  it("requests its ads without identifiers, as without consent, and still shows them", async () => {
    const page = storefront({
      config: { page: CATEGORY, sensitive: { page: true, searches: false }, display: DISPLAY },
      context: consent(),
      body: listing,
      ads: () => [{ adUnitId: 11, banner: { width: 300, height: 250 }, targetingTypes: ["PAGE_TYPE"] }],
    });
    await settle(150);
    expect(page.auctions).toHaveLength(1);
    expect(page.auctions[0]).toMatchObject({ pageType: "CATEGORY", category: CATEGORY.category, uids: [], consent: { gdpr: false } });
    expect(page.auctions[0]).not.toHaveProperty("sessionId");
    expect(page.auctions.rendered).toEqual([11]);
  });

  it("a page that is not sensitive keeps its events and its identifiers", async () => {
    const page = storefront({
      config: { page: CATEGORY, sensitive: { page: false, searches: false }, events: [productView], display: DISPLAY },
      context: consent(),
      body: listing,
      ads: () => [],
    });
    await settle(150);
    expect(page.sent.map((e) => e.id)).toEqual(["page-view", "product-view"]);
    expect(page.auctions[0]).toMatchObject({ uids: CRM, consent: { gdpr: true } });
  });
});

describe("sensitive variants and products", () => {
  it("a sensitive variant chosen on the page sends no product-view", async () => {
    const variants = [
      { id: "11", price: 45, options: { 93: "50" } },
      { id: "12", price: 47.5, options: { 93: "51" }, sensitive: true },
    ];
    const body = '<select name="super_attribute[93]"><option value=""></option><option value="50">Red</option><option value="51">Blue</option></select>';
    const page = storefront({ config: { events: [productView], variants, sensitive: { page: false, searches: false } }, context: consent(), body });
    await settle();
    const select = document.querySelector('[name="super_attribute[93]"]');
    select.value = "51";
    select.dispatchEvent(new Event("change", { bubbles: true }));
    await settle();
    const views = page.sent.filter((e) => e.id === "product-view").map((e) => e.products[0].id);
    expect(views).toEqual(["11"]);
  });

  it("an event with sensitive and other products goes with the others only; with only sensitive ones, not at all", async () => {
    const variants = [{ id: "12", price: 47.5, options: { 93: "51" }, sensitive: true }];
    const page = storefront({ config: { variants, sensitive: { page: false, searches: false } }, context: consent() });
    await settle();
    window.IriosMagento.track({ id: "wishlist-add", products: [{ id: "12", quantity: 1 }, { id: "13", quantity: 1 }] });
    window.IriosMagento.track({ id: "compare-add", products: [{ id: "12", quantity: 1 }] });
    await settle();
    const custom = page.sent.filter((e) => e.id !== "page-view");
    expect(custom).toHaveLength(1);
    expect(custom[0]).toMatchObject({ id: "wishlist-add", products: [{ id: "13", quantity: 1 }] });
  });
});

describe("treat all searches as sensitive", () => {
  it("no search event, and the search results' auction and tracking go without identifiers", async () => {
    const page = storefront({
      config: {
        page: { pageType: "SEARCH", searchQuery: "cystitis" },
        sensitive: { page: false, searches: true },
        events: [{ id: "search", value: "cystitis" }],
        sponsored: SPONSORED,
      },
      context: consent(),
      body: results,
      ads: () => [productAd(7, 2, 0)],
      cards,
    });
    await settle(80);
    expect(page.sent.map((e) => e.id)).toEqual(["page-view"]);
    expect(page.auctions[0]).toMatchObject({ pageType: "SEARCH", uids: [], consent: { gdpr: false } });
    expect(page.tracked.length).toBeGreaterThan(0);
    expect(page.tracked.every((u) => u.uids.length === 0 && u.consent.gdpr === false)).toBe(true);
    expect(document.querySelector(".irios-sponsored")).not.toBeNull();
  });

  it("other pages keep their identifiers", async () => {
    const page = storefront({
      config: { page: CATEGORY, sensitive: { page: false, searches: true }, display: DISPLAY },
      context: consent(),
      body: listing,
      ads: () => [],
    });
    await settle(150);
    expect(page.auctions[0]).toMatchObject({ uids: CRM, consent: { gdpr: true } });
  });
});
