// "Google Consent Mode v2" mode: the store's cookie banner sets Google Consent Mode, and the module reads its consent
// commands from window.dataLayer. Yes = ad_storage granted, neither ad_user_data nor ad_personalization denied. Only an
// "update" (the shopper's answer) can withdraw a stored answer.
import { describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";

const UID = "3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b";
const mode = { consentMode: "google_consent_mode" };

/** gtag() as Google's snippet defines it: pushes its arguments object to dataLayer */
function gtag(w, ...args) {
  w.dataLayer = w.dataLayer || [];
  (function () {
    w.dataLayer.push(arguments);
  }).apply(null, args);
}

describe("Google Consent Mode v2", () => {
  it("the shopper's update granting ad_storage is stored and the consent is asked again", async () => {
    delete window.dataLayer;
    let consent = false;
    const page = storefront({ config: mode, context: () => ({ consent, uids: [] }), before: () => gtag(window, "consent", "default", { ad_storage: "denied" }) });
    await settle();
    expect(document.cookie).not.toContain("irios_consent");

    consent = true;
    gtag(window, "consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" });
    await settle(1100);

    expect(document.cookie).toContain("irios_consent=1");
    expect(page.requests).toHaveLength(2);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
  });

  it("ad_user_data denied is a no", async () => {
    delete window.dataLayer;
    storefront({ config: mode, before: () => gtag(window, "consent", "update", { ad_storage: "granted", ad_user_data: "denied" }) });
    await settle();

    expect(document.cookie).toContain("irios_consent=0");
  });

  it("a default that denies, set again on every page before the banner applies the kept answer, is not a withdrawal", async () => {
    delete window.dataLayer;
    const page = storefront({
      config: mode,
      context: { consent: true, uids: [] },
      before: () => {
        document.cookie = "irios_consent=1; path=/";
        document.cookie = `irs1P=fc:${UID}; path=/`;
        gtag(window, "consent", "default", { ad_storage: "denied" });
      },
    });
    await settle();

    expect(document.cookie).toContain("irios_consent=1");
    expect(document.cookie).toContain("irs1P");
    expect(page.posts).toEqual([]);
  });

  it("an update denying after a yes withdraws: the store records it before irs1P is cleared", async () => {
    delete window.dataLayer;
    let consent = true;
    const page = storefront({ config: mode, context: () => ({ consent, uids: [] }), before: () => (document.cookie = "irios_consent=1; path=/") });
    await settle();
    document.cookie = `irs1P=fc:${UID}; path=/`;

    consent = false;
    gtag(window, "consent", "update", { ad_storage: "denied" });
    await settle(1100);

    expect(document.cookie).toContain("irios_consent=0");
    expect(page.posts).toHaveLength(1);
    expect(page.posts[0].cookies).toContain(`irs1P=fc:${UID}`);
    expect(document.cookie).not.toContain("irs1P");
  });

  it("an answer another tab stored is never overwritten with this page's older one: this page follows it", async () => {
    delete window.dataLayer;
    let consent = true;
    const page = storefront({
      config: mode,
      context: () => ({ consent, uids: [] }),
      before: () => gtag(window, "consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" }),
    });
    await settle(1100);
    expect(document.cookie).toContain("irios_consent=1");
    expect(window.IriosMagento._internal.state.consent).toBe(true);
    const asked = page.requests.length;

    // Another tab of the same browser: the shopper rejected there (the cookie is shared)
    consent = false;
    document.cookie = "irios_consent=0; path=/";
    await settle(2100);

    expect(document.cookie).toContain("irios_consent=0");
    expect(page.requests).toHaveLength(asked + 1);
    expect(window.IriosMagento._internal.state.consent).toBe(false);
    await settle(1100);
    expect(document.cookie).toContain("irios_consent=0");
    expect(page.requests).toHaveLength(asked + 1);
  });

  it("a default that grants (a store outside the EU) is a yes when there is no answer yet; a regional deny wins", async () => {
    delete window.dataLayer;
    storefront({ config: mode, before: () => gtag(window, "consent", "default", { ad_storage: "granted" }) });
    await settle();
    expect(document.cookie).toContain("irios_consent=1");

    delete window.dataLayer;
    storefront({
      config: mode,
      before: () => {
        gtag(window, "consent", "default", { ad_storage: "denied", region: ["ES"] });
        gtag(window, "consent", "default", { ad_storage: "granted" });
      },
    });
    await settle();
    expect(document.cookie).not.toContain("irios_consent=1");
  });

  it("setConsent does nothing in this mode", async () => {
    delete window.dataLayer;
    storefront({ config: mode });
    await settle();

    window.IriosMagento.setConsent(true);

    expect(document.cookie).not.toContain("irios_consent");
  });
});
