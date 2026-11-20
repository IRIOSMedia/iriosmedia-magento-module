// Sponsored Products: search results (SEARCH) and live search (SEARCH_BAR), with Luma's listing markup.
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

/** A Luma listing item of a product. */
function item(id, name) {
  return `<li class="item product product-item"><div class="product-item-info" id="product-item-info_${id}">
    <a href="http://localhost:3000/p${id}.html" class="product photo product-item-photo"><img src="/i${id}.jpg"></a>
    <div class="product details product-item-details"><strong class="product name product-item-name">
    <a class="product-item-link" href="http://localhost:3000/p${id}.html">${name}</a></strong>
    <div class="price-box price-final_price" data-product-id="${id}"><span class="price">${id},00 €</span></div>
    <form data-role="tocart-form" action="/checkout/cart/add/product/${id}/"><input type="hidden" name="product" value="${id}"></form>
    </div></div></li>`;
}

const results = (ids) =>
  `<div class="search results"><div class="products wrapper grid products-grid"><ol class="products list items product-items">${ids
    .map((id) => item(id, "Organic " + id))
    .join("")}</ol></div></div>`;

const SEARCH = { pageType: "SEARCH", searchQuery: "bag" };
const UNITS = { units: [{ adUnit: 7, auth: "a", positions: [1, 3] }], label: "Advertisement", liveSearch: [{ adUnit: 7, auth: "a", positions: [1] }] };
const AD_INFO = { title: "Why you see this ad", reasons: { SEARCH: "The search terms you typed." }, name: "Name", payer: "Paid by", ok: "Got it" };

/** The cards endpoint: the listing with the products shown for the ads (a variant shows its configurable, 62). */
function cards(url) {
  const ids = url.searchParams.get("ids").split(",");
  const tile = (id) => (id === "47" ? 62 : Number(id));
  if (url.searchParams.get("layout") === "data") {
    return { cards: ids.map((id) => ({ id, productId: tile(id), link: `http://localhost:3000/p${tile(id)}.html`, title: "Ad " + tile(id), image: `/ad${tile(id)}.jpg`, priceHtml: '<span class="price">9,99 €</span>' })) };
  }
  return {
    cards: ids.map((id) => ({ id, productId: tile(id) })),
    html: `<div class="toolbar"></div><ol class="products list items product-items">${ids.map((id) => item(tile(id), "Ad " + tile(id))).join("")}</ol>
      <script type="text/x-magento-init">{}</script>`,
  };
}

const visibleItems = () =>
  [...document.querySelectorAll(".search.results .product-item")]
    .filter((el) => el.style.display !== "none")
    .map((el) => (el.classList.contains("irios-sponsored") ? "ad:" : "") + el.querySelector("[data-product-id]").getAttribute("data-product-id"));

describe("Sponsored Products in the search results", () => {
  it("places each winner at its position with the theme's card, a label and tracking, hiding the organic duplicate", async () => {
    const page = storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      context: { consent: true, uids: [{ namespace: "CRM", uid: "5" }] },
      body: results([1, 2, 3, 4]),
      ads: () => [productAd(7, 47, 0), productAd(7, 2, 1)],
      cards,
    });
    await settle(60);

    expect(page.auctions).toHaveLength(1);
    expect(page.auctions[0]).toMatchObject({
      pageType: "SEARCH",
      searchQuery: "bag",
      adUnits: [{ id: 7, auth: "a", type: "product", maxAds: 2 }],
      uids: [{ namespace: "CRM", uid: "5" }],
      consent: { gdpr: true },
    });
    // The variant 47 is shown with its configurable 62 at position 1; product 2 at position 3, its organic hidden
    expect(visibleItems()).toEqual(["ad:62", "1", "ad:2", "3", "4"]);
    const ad = document.querySelector(".irios-sponsored");
    expect(ad.querySelector(".irios-sponsored-label").textContent).toBe("Advertisement");
    expect(ad.querySelector(".irios-sponsored-label").nextElementSibling.classList.contains("product-item-link")).toBe(false);
    expect(page.tracked.some((u) => u.element === ad && u["tracking-load"][0] === "l")).toBe(true);
    // Clicks only on the links to the product page, never on the add-to-cart form
    expect(page.tracked.filter((u) => u["tracking-click"]).every((u) => !u.element.closest("form"))).toBe(true);
    expect(document.documentElement.classList.contains("irios-ads-ready")).toBe(true);
  });

  it("the cards' add to cart sends the form key of the cookie, also one stored after the cards are inserted", async () => {
    // The store rendered the cards with its own key: the first page of a visit, before the theme stored the cookie
    const stale = (url) => {
      const body = cards(url);
      body.html = body.html.replace(/(<form [^>]*>)/g, '$1<input type="hidden" name="form_key" value="RenderedKey00000">');
      return body;
    };
    storefront({ config: { page: SEARCH, sponsored: UNITS }, body: results([1, 2]), ads: () => [productAd(7, 2)], cards: stale });
    await settle(60);

    const form = document.querySelector(".irios-sponsored form");
    const cookieKey = /(?:^|;\s*)form_key=([^;]*)/.exec(document.cookie)[1];
    expect(form.querySelector("[name=form_key]").value).toBe(cookieKey);
    expect(cookieKey).not.toBe("RenderedKey00000");

    // The theme stores its own key afterwards: the form takes it when it is sent, before the theme's handlers
    document.cookie = "form_key=ThemeKey00000000; path=/";
    let sentKey = null;
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      sentKey = form.querySelector("[name=form_key]").value;
    });
    form.dispatchEvent(new Event("submit", { bubbles: true, cancelable: true }));
    expect(sentKey).toBe("ThemeKey00000000");
    // An organic card keeps the page's own key (Magento's form key provider handles it)
    expect(document.querySelector(".product-item:not(.irios-sponsored) [name=form_key]")).toBeNull();
  });

  it("without consent the auction is contextual", async () => {
    const page = storefront({
      config: { page: SEARCH, sponsored: UNITS },
      context: { consent: false, uids: [{ namespace: "CRM", uid: "5" }] },
      body: results([1, 2]),
      ads: () => [productAd(7, 47)],
      cards,
    });
    await settle(60);

    expect(page.auctions[0]).toMatchObject({ uids: [], consent: { gdpr: false } });
    expect(page.auctions[0].sessionId).toBeUndefined();
    expect(visibleItems()).toEqual(["ad:62", "1", "2"]);
  });

  it("with no winners nothing changes and the results are shown", async () => {
    const page = storefront({ config: { page: SEARCH, sponsored: UNITS }, body: results([1, 2]), cards });
    await settle(60);

    expect(page.auctions).toHaveLength(1);
    expect(page.requests.some((u) => String(u).includes("/irios/ads/cards"))).toBe(false);
    expect(visibleItems()).toEqual(["1", "2"]);
    expect(document.documentElement.classList.contains("irios-ads-ready")).toBe(true);
  });

  it("a product that is not visible in the store is neither shown nor tracked", async () => {
    const page = storefront({
      config: { page: SEARCH, sponsored: UNITS },
      body: results([1, 2]),
      ads: () => [productAd(7, 99)],
      cards: () => ({ cards: [] }),
    });
    await settle(60);

    expect(visibleItems()).toEqual(["1", "2"]);
    expect(page.tracked).toEqual([]);
  });

  it("a search with no results shows its sponsored products before the notice, and nothing if there are none", async () => {
    const empty = '<div class="search results"><div class="message notice"><div>Your search returned no results.</div></div></div>';
    storefront({ config: { page: SEARCH, sponsored: UNITS }, body: empty, ads: () => [productAd(7, 2)], cards });
    await settle(60);
    expect(visibleItems()).toEqual(["ad:2"]);

    storefront({ config: { page: SEARCH, sponsored: UNITS }, body: empty, cards });
    await settle(60);
    expect(document.querySelector(".irios-empty-results")).toBeNull();
  });

  it("only on search pages with a search term", async () => {
    const page = storefront({ config: { page: { pageType: "CATEGORY", category: ["Bags"] }, sponsored: UNITS }, body: results([1]) });
    await settle(60);
    expect(page.auctions).toEqual([]);
    expect(document.documentElement.classList.contains("irios-ads-ready")).toBe(true);
  });

  it("the ⓘ button opens About this ad with the reasons and the advertiser, without following the link", async () => {
    storefront({
      config: { page: SEARCH, sponsored: UNITS, adInfo: AD_INFO },
      body: results([1]),
      ads: () => [productAd(7, 2)],
      cards,
    });
    await settle(60);
    let followed = false;
    document.querySelector(".irios-sponsored").addEventListener("click", () => (followed = true));

    document.querySelector(".irios-ad-info").click();

    const dialog = document.querySelector(".irios-ad-info-overlay [role=dialog]");
    expect(dialog.textContent).toContain("Why you see this ad");
    expect(dialog.textContent).toContain("The search terms you typed.");
    expect(dialog.textContent).toContain("Brand");
    expect(dialog.textContent).toContain("Advertiser Ltd");
    expect(followed).toBe(false);
    dialog.querySelector(".action[data-close]").click();
    expect(document.querySelector(".irios-ad-info-overlay")).toBeNull();
  });
});

describe("Sponsored Products in the live search", () => {
  const dropdown = (ids) =>
    `<ul id="search_autocomplete-list">${ids
      .map((id) => `<li><a href="http://localhost:3000/p${id}.html"><img src="/s${id}.jpg"><span class="name">Organic ${id}</span><span class="price">${id} €</span></a></li>`)
      .join("")}</ul>`;
  const form = '<form id="search_mini_form"><input name="q" id="search"><div id="search_autocomplete"></div></form>';

  it("once the shopper stops typing, one ad at the top of a dropdown that lists products", async () => {
    const page = storefront({
      config: { page: { pageType: "" }, sponsored: UNITS },
      body: form,
      ads: () => [productAd(7, 2)],
      cards,
    });
    await settle(150); // the context (consent) is known: typing counts from now on
    const input = document.getElementById("search");
    input.value = "ba";
    input.dispatchEvent(new window.Event("input", { bubbles: true }));
    input.value = "bag";
    input.dispatchEvent(new window.Event("input", { bubbles: true }));
    await settle(600);
    expect(page.auctions).toHaveLength(1);
    expect(page.auctions[0]).toMatchObject({ pageType: "SEARCH_BAR", searchQuery: "bag", adUnits: [{ id: 7, maxAds: 1 }] });

    document.getElementById("search_autocomplete").innerHTML = dropdown([1, 2, 3]);
    await settle(250);

    const rows = [...document.querySelectorAll("#search_autocomplete-list > li")].filter((li) => li.style.display !== "none");
    expect(rows.map((li) => li.querySelector("a").getAttribute("href"))).toEqual([
      "http://localhost:3000/p2.html",
      "http://localhost:3000/p1.html",
      "http://localhost:3000/p3.html",
    ]);
    const ad = rows[0];
    expect(ad.classList.contains("irios-sponsored")).toBe(true);
    expect(ad.querySelector(".name").textContent).toBe("Ad 2");
    expect(ad.querySelector("img").getAttribute("src")).toBe("/ad2.jpg");
    expect(ad.querySelector(".price").textContent).toBe("9,99 €");
    expect(ad.querySelector(".irios-sponsored-label")).not.toBeNull();
    expect(page.auctions).toHaveLength(1); // the prefetched auction, not a second one
  });

  it("nothing in a dropdown that only suggests search terms (Luma's own)", async () => {
    const page = storefront({ config: { page: { pageType: "" }, sponsored: UNITS }, body: form, ads: () => [productAd(7, 2)], cards });
    await settle(150); // the context (consent) is known: typing counts from now on
    const input = document.getElementById("search");
    input.value = "bag";
    input.dispatchEvent(new window.Event("input", { bubbles: true }));
    await settle(600);
    document.getElementById("search_autocomplete").innerHTML =
      '<ul role="listbox"><li class="qs-option-0"><span class="qs-option-name">bag</span></li></ul>';
    await settle(250);

    expect(document.querySelector(".irios-sponsored")).toBeNull();
    expect(page.requests.some((u) => String(u).includes("layout=data"))).toBe(true); // the auction ran, no place for it
  });
});
