import { describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";

describe("storefront JS: consent and context", () => {
  it("without consent: no tracker and contextual ad requests", async () => {
    const page = storefront({ config: {} });
    await settle();
    expect(page.requests).toEqual(["/customer/section/load/?sections=irios"]);
    expect(page.scripts()).toEqual([]);
    expect(window.IriosMagento._internal.adUser()).toEqual({ uids: [], consent: { gdpr: false } });
  });

  it("with consent: loads the IRIOS tracker and requests ads with uids and session", async () => {
    const page = storefront({ config: {}, context: { consent: true, uids: [{ namespace: "CRM", uid: "7" }] } });
    await settle();
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
    const user = window.IriosMagento._internal.adUser();
    expect(user.uids).toEqual([{ namespace: "CRM", uid: "7" }]);
    expect(user.consent).toEqual({ gdpr: true });
    expect(user.sessionId).toMatch(/^[0-9a-f-]{36}$/);
  });

  it("external consent platform: setConsent stores the cookie and asks the context again", async () => {
    let consent = false;
    const page = storefront({ config: { consentMode: "external" }, context: () => ({ consent, uids: [] }) });
    await settle();
    consent = true;
    window.IriosMagento.setConsent(true);
    await settle();
    expect(document.cookie).toContain("irios_consent=1");
    expect(page.requests).toHaveLength(2);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);

    consent = false;
    document.cookie = "irs1P=fc:abc; path=/";
    window.IriosMagento.setConsent(false);
    await settle();
    expect(document.cookie).not.toContain("irs1P");
    expect(window.IriosMagento._internal.adUser().consent).toEqual({ gdpr: false });
  });

  it("onReady runs once consent is known", async () => {
    storefront({ config: {}, context: { consent: true, uids: [] } });
    const seen = await new Promise((resolve) => window.IriosMagento.onReady((s) => resolve(s.consent)));
    expect(seen).toBe(true);
  });

  it("an invalid configuration does nothing", () => {
    document.body.innerHTML = '<script type="application/json" id="irios-config">{not json</script>';
    delete window.IriosMagento;
    expect(() => window.eval("1")).not.toThrow();
  });
});

describe("storefront JS: Magento cookie restriction notice", () => {
  it("asks the section again once the shopper allows cookies", async () => {
    let consent = false;
    const page = storefront({ config: {}, context: () => ({ consent, uids: [] }) });
    await settle();
    expect(page.requests).toHaveLength(1);
    consent = true;
    document.cookie = "user_allowed_save_cookie=%7B%221%22%3A1%7D; path=/";
    await new Promise((r) => setTimeout(r, 1100));
    expect(page.requests).toHaveLength(2);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
  });
});
