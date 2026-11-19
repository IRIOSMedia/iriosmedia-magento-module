// End-to-end flow in the Docker store (Luma, sample data) with the IRIOS Media simulator (irios-stub.js): page
// events, Sponsored Products in the search results (with About this ad and add to cart from the ad), Display at the
// automatic positions of the category and product pages, and push (service worker at the store root). Settings: the
// ones e2e/run.sh puts in the store for the run (consent "always", so every page has consent).
import { readFileSync } from "node:fs";
import { expect, test } from "@playwright/test";

const STUB = readFileSync(new URL("./irios-stub.js", import.meta.url), "utf8");

/** Ads of the simulated auctions: products for the search, a creative for every Display ad unit. */
function ads(config) {
  if (config.pageType === "SEARCH") {
    const ad = (id, position) => ({
      adUnitId: 7,
      position,
      targetingTypes: ["SEARCH", "PAGE_TYPE"],
      brandName: "E2E brand",
      advertiserName: "E2E advertiser",
      native: { product: { id: String(id) }, trackingUrls: { loadTrackingUrl: ["https://shop.irios.test/t/l"], viewTrackingUrl: ["https://shop.irios.test/t/v"], clickTrackingUrl: ["https://shop.irios.test/t/c"] } },
    });
    return [ad(47, 0), ad(5, 1)]; // a variant of the Chaz Kangeroo Hoodie, and the Rival Field Messenger
  }
  return (config.adUnits || [])
    .filter((u) => u.type === "banner" || u.type === "video")
    .map((u) => ({ adUnitId: u.id, brandName: "E2E brand", targetingTypes: ["PAGE_TYPE"], [u.type]: { width: 240, height: 300 } }));
}

test.beforeEach(async ({ page }) => {
  await page.route("https://shop.irios.test/**", (route) =>
    route.request().url().endsWith(".js")
      ? route.fulfill({ contentType: "application/javascript", body: STUB })
      : route.fulfill({ status: 204, body: "" })
  );
  await page.addInitScript(`window.__iriosAds = ${ads.toString()};`);
});

const irios = (page) => page.evaluate(() => window.__irios || { auctions: [], events: [], tracked: [], renders: [], rejected: [] });

test("search: page events, Sponsored Products at their positions, About this ad and add to cart from the ad", async ({ page }) => {
  await page.goto("/catalogsearch/result/?q=bag");
  const sponsored = page.locator(".search.results .product-item.irios-sponsored");
  await expect(sponsored).toHaveCount(2);

  const order = await page.$$eval(".search.results ol.product-items > li", (items) =>
    items
      .filter((li) => li.style.display !== "none")
      .slice(0, 3)
      .map((li) => (li.classList.contains("irios-sponsored") ? "ad:" : "") + li.querySelector("[data-product-id]").getAttribute("data-product-id"))
  );
  expect(order).toEqual(["ad:62", expect.not.stringMatching(/^ad:/), "ad:5"]);
  await expect(sponsored.first().locator(".irios-sponsored-label")).toContainText("Patrocinado");

  const seen = await irios(page);
  expect(seen.auctions[0]).toMatchObject({ pageType: "SEARCH", searchQuery: "bag", adUnits: [{ id: 7, type: "product", maxAds: 2 }] });
  expect(seen.events.map((e) => e.id)).toEqual(expect.arrayContaining(["page-view", "search"]));
  expect(seen.tracked.some((t) => t.load)).toBe(true);
  expect(seen.rejected).toEqual([]);

  // About this ad: opens without following the product link
  await sponsored.first().locator(".irios-ad-info").click();
  const dialog = page.locator(".irios-ad-info-overlay [role=dialog]");
  await expect(dialog).toContainText("Acerca de este anuncio");
  await expect(dialog).toContainText("E2E brand");
  await expect(page).toHaveURL(/catalogsearch\/result/);
  await dialog.locator(".action[data-close]").click();
  await expect(dialog).toHaveCount(0);

  // Add to cart from the sponsored card of a simple product (AJAX, as from an organic card)
  const messenger = sponsored.nth(1);
  await messenger.hover();
  await messenger.locator("button.tocart").click();
  await expect
    .poll(async () => (await irios(page)).events.filter((e) => e.id === "add-to-cart").map((e) => e.products[0].id), { timeout: 20000 })
    .toContain("5");
  await expect(page.locator(".minicart-wrapper .counter-number")).not.toHaveText("");
});

test("category and product pages: Display at the automatic positions, with the page's category", async ({ page }) => {
  await page.goto("/men/tops-men/jackets-men.html");
  await expect(page.locator(".sidebar-main .irios-banner .irios-e2e-creative")).toBeVisible();
  await expect(page.locator(".sidebar-main .irios-banner .irios-sponsored-label")).toContainText("Patrocinado");
  let seen = await irios(page);
  const display = seen.auctions.find((a) => a.adUnits.some((u) => u.type === "banner"));
  expect(display).toMatchObject({ pageType: "CATEGORY", category: ["Men", "Tops", "Jackets"] });

  await page.goto("/chaz-kangeroo-hoodie.html");
  const video = page.locator(".irios-banner:has(.irios-e2e-creative)");
  await expect(video).toHaveCount(1);
  expect(await video.evaluate((slot) => slot.nextElementSibling && slot.nextElementSibling.matches(".block.related"))).toBe(true);
  seen = await irios(page);
  expect(seen.auctions.find((a) => a.pageType === "PRODUCT_DETAIL")).toMatchObject({
    category: ["Men", "Tops", "Hoodies & Sweatshirts"],
    adUnits: [{ id: 9, type: "video" }],
  });
  expect(seen.renders).toContainEqual({ id: 9, type: "video" });
});

test("push: the service worker at the store root, and the loader subscribes at the moment set (after 1 page)", async ({ page }) => {
  await page.goto("/");
  // From the browser (it resolves magento.test to the store's container)
  const sw = await page.evaluate(() =>
    fetch("/irios-sw.js").then((r) => ({ status: r.status, allowed: r.headers.get("service-worker-allowed"), type: r.headers.get("content-type") }))
  );
  expect(sw).toMatchObject({ status: 200, allowed: "/" });
  expect(sw.type).toContain("javascript");

  await expect.poll(async () => (await irios(page)).renders.filter((r) => r.type === "push").length).toBe(1);
  const registration = await page.evaluate(async () => {
    const r = await navigator.serviceWorker.getRegistration("/");
    return r && { scope: r.scope, script: (r.active || r.installing || r.waiting).scriptURL };
  });
  expect(registration).toEqual({ scope: "http://magento.test/", script: "http://magento.test/irios-sw.js" });
});
