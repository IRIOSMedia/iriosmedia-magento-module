// Language of every auction: irios-loader.js rejects a banner, video or product auction without a valid language
// (es or es-ES). Every auction takes the store's (#irios-config language, from the store view locale); a locale not in
// that format is fixed and, without any language, the auction is skipped instead of failing.
import { describe, expect, it } from "vitest";
import { productAd, settle, storefront } from "./harness.mjs";

const DISPLAY = [
  { tag: "home", format: "image", type: "banner", device: "all", id: 12, auth: "u", position: "" },
  { tag: "home-video", format: "video", type: "video", device: "all", id: 9, auth: "x", position: "" },
];
const WIDGETS =
  '<div class="irios-display" data-tag="home"></div><div class="irios-display" data-tag="home-video"></div>';

const SEARCH = { pageType: "SEARCH", searchQuery: "bag" };
const UNITS = { units: [{ adUnit: 7, auth: "a", positions: [1] }], label: "Advertisement" };
const RESULTS =
  '<div class="search results"><div class="products wrapper grid products-grid"><ol class="products list items product-items">' +
  '<li class="item product product-item"><div class="price-box" data-product-id="1"></div></li></ol></div></div>';

function home(language) {
  return storefront({ config: { language, page: { pageType: "HOMEPAGE" }, display: DISPLAY }, body: WIDGETS });
}

describe("auction language", () => {
  it("banner and video auctions carry the store's language", async () => {
    const page = home("es-ES");
    await settle(100);
    expect(page.auctions).toHaveLength(1);
    expect(page.auctions[0].language).toBe("es-ES");
    expect(page.auctions[0].adUnits.map((u) => u.type).sort()).toEqual(["banner", "video"]);
  });

  it.each([
    ["es_ES", "es-ES"],
    ["es-es", "es-ES"],
    ["es_419", "es"],
    ["ca", "ca"],
  ])("a store locale %s goes to the auction as %s", async (locale, expected) => {
    const page = home(locale);
    await settle(100);
    expect(page.auctions[0].language).toBe(expected);
  });

  it.each([[null], [undefined], [""], ["??"]])("without a usable language (%s) no banner auction and nothing throws", async (language) => {
    const page = home(language);
    await settle(100);
    expect(page.auctions).toHaveLength(0);
    expect(page.auctions.rejected).toBeUndefined();
  });

  it("Sponsored Products use the same language, and skip the auction without one", async () => {
    const page = storefront({ config: { page: SEARCH, sponsored: UNITS }, body: RESULTS, ads: () => [productAd(7, 2)] });
    await settle(100);
    expect(page.auctions[0]).toMatchObject({ language: "es-ES", adUnits: [{ type: "product" }] });

    const none = storefront({ config: { language: null, page: SEARCH, sponsored: UNITS }, body: RESULTS });
    await settle(100);
    expect(none.auctions).toHaveLength(0);
    expect(none.auctions.rejected).toBeUndefined();
  });
});
