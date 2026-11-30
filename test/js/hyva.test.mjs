// The same thing a Hyvä storefront is: Tailwind markup instead of Luma's, Alpine instead of Knockout, and neither
// jQuery nor RequireJS on the page. The module is a plain script precisely so that it works there, and these tests
// are what says it does: the ads are placed, the events are sent, and nothing is left hanging.
//
// The listing markup is the one of Hyvä's default theme (1.5): a <ul> grid in which each product card,
// form.product-item, has a <li> of its own. What this cannot show is how the theme's own CSS lays the ads out.
import { beforeAll, beforeEach, describe, expect, it } from "vitest";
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

beforeEach(() => {
  // Hyvä ships neither: anything that assumed they were there would break the whole storefront
  delete window.jQuery;
  delete window.require;
  delete window.requirejs;
  // Alpine is what drives a Hyvä page
  window.Alpine = { start() {}, data() {}, store() {} };
});

/** A product of a Hyvä listing: its card is the add to cart form, inside a <li> of its own, driven by Alpine. */
function item(id, name) {
  return `<li class="flex flex-col">
    <form method="post" action="/checkout/cart/add/product/${id}/" class="item product product-item product_addtocart_form card card-interactive grow flex flex-col w-full" x-data="initAddToCart()">
      <input type="hidden" name="product" value="${id}">
      <a href="http://localhost:3000/p${id}.html" class="product photo product-item-photo block mx-auto mb-3"><img src="/i${id}.jpg" alt="${name}" class="product-image-photo"></a>
      <div class="product-info flex flex-col grow">
        <div class="mt-2 mb-1 font-semibold text-lg text-center"><a class="product-item-link" href="http://localhost:3000/p${id}.html">${name}</a></div>
        <div class="price-box price-final_price" data-product-id="${id}"><span class="price">${id},00 €</span></div>
        <button type="submit" class="btn btn-primary">Add to Cart</button>
      </div>
    </form>
  </li>`;
}

const list = (ids, prefix) =>
  `<div class="products wrapper mode-grid products-grid">
    <ul class="mx-auto pt-4 pb-12 grid gap-4 grid-cols-1 sm:grid-cols-2 xl:grid-cols-3">${ids.map((id) => item(id, prefix + " " + id)).join("")}</ul>
  </div>`;

const results = (ids) => `<div class="search results">${list(ids, "Organic")}</div>`;

const SEARCH = { pageType: "SEARCH", searchQuery: "bag" };
const UNITS = { units: [{ adUnit: 7, auth: "a", positions: [1, 3] }], label: "Advertisement" };
const AD_INFO = { title: "Why you see this ad", reasons: { SEARCH: "The search terms you have used." }, name: "Name", payer: "Paid by", ok: "Got it" };
const WITH_CONSENT = { consent: true, uids: [] };

function cards(url) {
  const ids = url.searchParams.get("ids").split(",");
  return {
    cards: ids.map((id) => ({ id, productId: Number(id) })),
    html: list(ids.map(Number), "Ad"),
  };
}

/** Id of each visible cell of the listing, with "*" if it is an ad. */
const grid = () =>
  [...document.querySelectorAll(".products-grid > ul > li")]
    .filter((li) => li.style.display !== "none")
    .map((li) => li.querySelector("[data-product-id]").getAttribute("data-product-id") + (li.classList.contains("irios-sponsored") ? "*" : ""));

describe("Hyvä: a storefront with no jQuery and no RequireJS", () => {
  it("places the Sponsored Products at their positions", async () => {
    const store = storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      context: WITH_CONSENT,
      body: results([1, 2, 3]),
      ads: () => [productAd(7, 47, 0), productAd(7, 5, 1)],
      cards,
    });
    await settle(150);

    expect(store.auctions[0]).toMatchObject({ pageType: "SEARCH", searchQuery: "bag" });
    expect(grid()).toEqual(["47*", "1", "5*", "2", "3"]);
  });

  it("labels the ad and offers «About this ad»", async () => {
    storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      context: WITH_CONSENT,
      body: results([1, 2, 3]),
      ads: () => [productAd(7, 47, 0)],
      cards,
    });
    await settle(150);

    const label = document.querySelector(".irios-sponsored .irios-sponsored-label");
    expect(label.textContent).toContain("Advertisement");
    expect(label.querySelector("[data-irios-info], .irios-ad-info")).not.toBeNull();
  });

  it("sends the page events", async () => {
    const store = storefront({
      // The events of the page are resolved on the server (PageResolver) and printed with the config
      config: { page: SEARCH, events: [{ id: "search", value: "bag" }], sponsored: UNITS, adInfo: AD_INFO },
      context: WITH_CONSENT,
      body: results([1, 2, 3]),
      ads: () => [],
      cards,
    });
    await settle(150);

    const ids = store.sent.map((e) => e.id);
    expect(ids).toContain("page-view");
    expect(ids).toContain("search");
  });

  it("takes the consent and the uids from the theme's own private content reload", async () => {
    // Hyvä reloads its private content and announces it with this event, instead of the request the module makes
    const store = storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      context: { consent: false, uids: [] },
      body: results([1, 2]),
      ads: () => [],
      cards,
    });
    await settle(60);
    expect(store.sent).toEqual([]);

    window.dispatchEvent(
      new window.CustomEvent("private-content-loaded", {
        detail: { data: { irios: { consent: true, uids: [{ namespace: "CRM", uid: "7" }], events: [] } } },
      })
    );
    await settle(150);

    expect(store.sent.map((e) => e.id)).toContain("page-view");
    expect(store.sent.at(-1).uids).toEqual([{ namespace: "CRM", uid: "7" }]);
  });

  it("the ad's add to cart works without the Luma widget behind it", async () => {
    storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      context: WITH_CONSENT,
      body: results([1, 2, 3]),
      ads: () => [productAd(7, 47, 0)],
      cards,
    });
    await settle(150);

    const form = document.querySelector(".irios-sponsored form");
    expect(form, "the ad keeps the theme's form").not.toBeNull();
    expect(form.getAttribute("x-data"), "Alpine's own, untouched").toBe("initAddToCart()");
    expect(form.querySelector('input[name="product"]').value).toBe("47");
  });

  it("nothing on the page assumed jQuery or RequireJS", async () => {
    const errors = [];
    window.addEventListener("error", (e) => errors.push(String(e.message)));
    storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      context: WITH_CONSENT,
      body: results([1, 2, 3]),
      ads: () => [productAd(7, 47, 0)],
      cards,
    });
    await settle(200);

    expect(errors).toEqual([]);
    expect(window.jQuery, "the module must not bring it in").toBeUndefined();
    expect(window.require).toBeUndefined();
  });

  it("the ad goes into the grid as a cell of its own and the organic cell of the same product is hidden", async () => {
    storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      context: WITH_CONSENT,
      body: results([1, 2, 3]),
      ads: () => [productAd(7, 2, 0)],
      cards,
    });
    await settle(150);

    const ad = document.querySelector(".irios-sponsored");
    expect(ad.tagName, "the <li> with the card, not the card alone").toBe("LI");
    expect(ad.parentElement.tagName).toBe("UL");
    expect(ad.querySelector("form.product-item")).not.toBeNull();
    expect(grid()).toEqual(["2*", "1", "3"]);
    expect(document.querySelectorAll("li > li, form form"), "nothing nested inside a product").toHaveLength(0);
  });

  it("category page: the in-grid banner is a cell of the grid after product N", async () => {
    const store = storefront({
      config: {
        page: { pageType: "CATEGORY", category: ["Men", "Hoodies"] },
        display: [{ tag: "plp-in-grid", format: "image", type: "banner", device: "all", id: 12, auth: "g", position: "category_in_grid" }],
        displayInGridAfter: 2,
      },
      context: WITH_CONSENT,
      body: `<div class="column main">${list([1, 2, 3, 4], "Organic")}</div>`,
      ads: () => [{ adUnitId: 12, banner: { width: 728, height: 90 }, brandName: "Brand", targetingTypes: ["PAGE_TYPE"] }],
    });
    await settle(150);

    expect(store.auctions[0].adUnits.map((u) => u.id)).toEqual([12]);
    const cells = [...document.querySelector(".products-grid > ul").children];
    expect(cells.map((c) => (c.classList.contains("irios-banner-grid-item") ? "banner" : c.querySelector("[data-product-id]").getAttribute("data-product-id")))).toEqual([
      "1",
      "2",
      "banner",
      "3",
      "4",
    ]);
    expect(cells[2].tagName).toBe("LI");
  });

  it("a theme that names its listing differently is adapted from its own di.xml", async () => {
    // What the Selectors argument of a Hyvä theme would have changed
    const body = `<div class="search results"><div class="my-product-grid">
      ${[1, 2].map((id) => item(id, "Organic " + id).replace(/class="item product product-item /, 'class="my-product-card ')).join("")}
    </div></div>`;
    const store = storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO, selectors: { item: ".my-product-card" } },
      context: WITH_CONSENT,
      body,
      ads: () => [productAd(7, 47, 0)],
      cards: (url) => ({
        cards: url.searchParams.get("ids").split(",").map((id) => ({ id, productId: Number(id) })),
        html: `<div class="my-product-grid">${item(47, "Ad 47").replace(/class="item product product-item /, 'class="my-product-card ')}</div>`,
      }),
    });
    await settle(150);

    expect(store.auctions).toHaveLength(1);
    expect(document.querySelector(".my-product-grid > .irios-sponsored"), "the ad goes into the theme's own listing").not.toBeNull();
  });
});
