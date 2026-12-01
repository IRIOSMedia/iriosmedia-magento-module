// Push notifications: when the permission is asked (after a purchase or after N pages, not again for N days), only
// with consent, and the subscription cancelled when consent is withdrawn.
import { beforeEach, describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";

const PUSH = { id: 11, auth: "z", trigger: "after_purchase", afterPages: 2, repeatDays: 30, serviceWorker: "http://shop.test/irios-sw.js", scope: "/" };
const WITH_CONSENT = { consent: true, uids: [] };

let browser;

beforeEach(() => {
  window.localStorage.clear();
  browser = { registered: [], unsubscribed: 0 };
  window.PushManager = function () {};
  window.Notification = { permission: "default" };
  Object.defineProperty(window.navigator, "serviceWorker", {
    configurable: true,
    value: {
      register: (url, options) => {
        browser.registered.push([url, options]);
        return Promise.resolve({});
      },
      getRegistration: () =>
        Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve({ unsubscribe: () => ((browser.unsubscribed += 1), Promise.resolve(true)) }) } }),
    },
  });
});

const pushAuctions = (page) => page.auctions.filter((a) => a.adUnits.some((u) => u.type === "push"));

describe("Push notifications", () => {
  it("after a purchase: registers the service worker at the store root and the loader subscribes", async () => {
    const page = storefront({ config: { page: { pageType: "CONFIRMATION" }, push: PUSH }, context: WITH_CONSENT });
    await settle(80);

    expect(browser.registered).toEqual([["http://shop.test/irios-sw.js", { scope: "/" }]]);
    expect(pushAuctions(page)).toHaveLength(1);
    expect(pushAuctions(page)[0]).toMatchObject({ adUnits: [{ id: 11, auth: "z", type: "push" }], consent: { gdpr: true } });
    expect(page.auctions.rendered).toEqual([11]);
    expect(window.localStorage.getItem("irios_push_asked")).toBeNull(); // invited, not answered yet
  });

  it("remembers only an answer («NO» in the invitation, or the browser's prompt), not an invitation left unanswered", async () => {
    window.Notification = { permission: "default", requestPermission: () => Promise.resolve("default") };
    storefront({ config: { page: { pageType: "CONFIRMATION" }, push: PUSH }, context: WITH_CONSENT });
    await settle(80);
    expect(browser.registered).toHaveLength(1);
    expect(window.localStorage.getItem("irios_push_asked")).toBeNull();

    // Left without answering: invited again on the next visit
    window.sessionStorage.clear();
    storefront({ config: { page: { pageType: "CONFIRMATION" }, push: PUSH }, context: WITH_CONSENT });
    await settle(80);
    expect(browser.registered).toHaveLength(2);

    // The IRIOS loader opens the browser's prompt (after «YES»)
    await window.Notification.requestPermission();
    expect(Number(window.localStorage.getItem("irios_push_asked"))).toBeGreaterThan(0);

    // «NO» in the IRIOS invitation
    window.localStorage.clear();
    const popup = document.createElement("div");
    popup.innerHTML = '<div class="push-notification-popup__button push-notification-popup__button_no">NO</div>';
    document.body.appendChild(popup);
    popup.firstChild.click();
    expect(Number(window.localStorage.getItem("irios_push_asked"))).toBeGreaterThan(0);
  });

  it("not on other pages with the after-purchase trigger, nor without consent", async () => {
    storefront({ config: { page: { pageType: "HOMEPAGE" }, push: PUSH }, context: WITH_CONSENT });
    await settle(80);
    storefront({ config: { page: { pageType: "CONFIRMATION" }, push: PUSH }, context: { consent: false, uids: [] } });
    await settle(80);
    expect(browser.registered).toEqual([]);
  });

  it("not on a sensitive page: it waits for the next page of the visit", async () => {
    const config = { page: { pageType: "" }, push: { ...PUSH, trigger: "after_pages", afterPages: 1 }, sensitive: { page: true, searches: false } };
    const page = storefront({ config, context: WITH_CONSENT });
    await settle(80);
    expect(browser.registered).toEqual([]);
    expect(pushAuctions(page)).toEqual([]);
    expect(window.sessionStorage.getItem("irios_push_visit")).toBeNull();
  });

  it("after N pages of the visit, once per visit", async () => {
    const config = { page: { pageType: "" }, push: { ...PUSH, trigger: "after_pages", afterPages: 2 } };
    storefront({ config, context: WITH_CONSENT });
    await settle(80);
    expect(browser.registered).toEqual([]); // first page

    storefront({ config, context: WITH_CONSENT });
    window.sessionStorage.setItem("irios_push_pages", "1"); // the same visit (the harness starts a new one)
    await settle(80);
    expect(browser.registered).toHaveLength(1);

    storefront({ config, context: WITH_CONSENT });
    window.sessionStorage.setItem("irios_push_pages", "2");
    window.sessionStorage.setItem("irios_push_visit", "1");
    await settle(80);
    expect(browser.registered).toHaveLength(1); // already asked in this visit
  });

  it("not again for repeatDays if the shopper said no; never when the browser blocks it", async () => {
    window.localStorage.setItem("irios_push_asked", String(Date.now() - 2 * 24 * 3600 * 1000));
    storefront({ config: { page: { pageType: "CONFIRMATION" }, push: PUSH }, context: WITH_CONSENT });
    await settle(80);
    expect(browser.registered).toEqual([]);

    window.localStorage.clear();
    window.Notification = { permission: "denied" };
    storefront({ config: { page: { pageType: "CONFIRMATION" }, push: PUSH }, context: WITH_CONSENT });
    await settle(80);
    expect(browser.registered).toEqual([]);
  });

  it("the script that subscribes carries the CSP nonce, which comes with the private content and not with the cached page", async () => {
    storefront({ config: { page: { pageType: "CONFIRMATION" }, push: PUSH }, context: { ...WITH_CONSENT, cspNonce: "n0nce" } });
    await settle(80);
    const script = [...document.body.querySelectorAll("script")].find((s) => s.text.includes("__iriosMagentoPush"));
    expect(script.getAttribute("nonce")).toBe("n0nce");
  });

  it("withdrawing consent cancels the push subscription of the browser", async () => {
    let consent = true;
    storefront({
      config: { page: { pageType: "" }, push: PUSH, consentMode: "external" },
      context: () => ({ consent, uids: [] }),
    });
    await settle(80);
    consent = false;
    window.IriosMagento.setConsent(false);
    await settle(80);
    expect(browser.unsubscribed).toBe(1);
  });
});
