// Consent withdrawn (the store records the revocation, for IRIOS Media to erase the shopper) and the calls a consent
// platform makes before the module's script loads.
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";

const UID = "3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b";

// The inline queue exactly as the page prints it (ViewModel\Storefront::QUEUE_SCRIPT)
const php = readFileSync(resolve("src/ViewModel/Storefront.php"), "utf8");
const QUEUE_SCRIPT = /QUEUE_SCRIPT = <<<'JS'\n([\s\S]*?)\nJS;/.exec(php)[1];

describe("consent withdrawn", () => {
  it("posts the revocation with the form key while irs1P is still there, then clears it", async () => {
    let consent = true;
    const page = storefront({ config: { consentMode: "external" }, context: () => ({ consent, uids: [] }) });
    await settle();
    document.cookie = `irs1P=fc:${UID}; path=/`;
    document.cookie = "form_key=AbCdEf0123456789; path=/";

    consent = false;
    window.IriosMagento.setConsent(false);
    await settle();

    expect(page.posts).toHaveLength(1);
    expect(page.posts[0].url).toBe("/irios/consent/revoke/");
    expect(page.posts[0].keepalive).toBe(true);
    // The store reads the browser id from the request's own cookie, never from the body
    expect(page.posts[0].body).toBe("form_key=AbCdEf0123456789");
    expect(page.posts[0].cookies).toContain(`irs1P=fc:${UID}`);
    expect(document.cookie).not.toContain("irs1P");
    expect(document.cookie).toContain("irios_consent=0");
  });

  it("without a form_key cookie, stores one as Magento does and sends it", async () => {
    let consent = true;
    const page = storefront({ config: { consentMode: "external" }, context: () => ({ consent, uids: [] }) });
    await settle();
    document.cookie = `irs1P=fc:${UID}; path=/`;

    consent = false;
    window.IriosMagento.setConsent(false);
    await settle();

    const key = /(?:^|;\s*)form_key=([^;]*)/.exec(document.cookie)[1];
    expect(key).toMatch(/^[A-Za-z0-9]{16}$/);
    expect(page.posts[0].body).toBe(`form_key=${key}`);
  });

  it("a failed request for the context is not a withdrawal: nothing is posted and irs1P stays", async () => {
    let answer = { consent: true, uids: [] };
    const page = storefront({ config: {}, context: () => answer });
    await settle();
    document.cookie = `irs1P=fc:${UID}; path=/`;

    answer = undefined; // the store gave no `irios` section
    await window.IriosMagento._internal.refresh();
    await settle();

    expect(page.posts).toEqual([]);
    expect(document.cookie).toContain("irs1P");
  });

  it("a page that finds irs1P without consent finishes a withdrawal whose request did not end", async () => {
    const page = storefront({
      config: {},
      context: { consent: false, uids: [] },
      before: () => {
        document.cookie = `irs1P=fc:${UID}; path=/`;
      },
    });
    await settle();

    expect(page.posts).toHaveLength(1);
    expect(page.posts[0].cookies).toContain("irs1P");
    expect(document.cookie).not.toContain("irs1P");
  });

  it("without consent and without irs1P, nothing is posted", async () => {
    const page = storefront({ config: {} });
    await settle();
    expect(page.posts).toEqual([]);
  });

  it("consent given is never a revocation", async () => {
    const page = storefront({ config: {}, context: { consent: true, uids: [] } });
    await settle();
    expect(page.posts).toEqual([]);
  });
});

// The queue as printed in the <head>, with the consent URL in its data-context attribute
function headQueue(url = "/customer/section/load/?sections=irios") {
  const script = document.createElement("script");
  script.setAttribute("data-context", url);
  Object.defineProperty(document, "currentScript", { configurable: true, get: () => script });
  try {
    window.eval(QUEUE_SCRIPT);
  } finally {
    delete document.currentScript;
  }
}

describe("the consent request starts in the <head>", () => {
  it("one request, made by the queue before the script loads, and its answer is used", async () => {
    let asked = 0;
    const page = storefront({
      config: { consentMode: "cookie_restriction" },
      context: () => {
        asked++;
        return { consent: true, uids: [] };
      },
      before: () => {
        headQueue();
        expect(asked, "already asked from the <head>").toBe(1);
      },
    });
    await settle();
    expect(asked).toBe(1);
    expect(page.requests).toEqual(["/customer/section/load/?sections=irios"]);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
  });

  it("asked again when a consent platform answered before the script loaded", async () => {
    let asked = 0;
    const page = storefront({
      config: { consentMode: "external" },
      context: () => {
        asked++;
        return { consent: document.cookie.indexOf("irios_consent=1") !== -1, uids: [] };
      },
      before: () => {
        headQueue();
        window.IriosMagento.setConsent(true);
      },
    });
    await settle();
    expect(asked).toBe(2);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
  });

  it("a failed request from the <head> is an unknown answer, as before: nothing is withdrawn", async () => {
    const page = storefront({
      config: { consentMode: "cookie_restriction" },
      before: () => {
        window.IriosMagento = { _queued: true, _queue: [], _context: Promise.reject(new Error("offline")) };
      },
    });
    await settle();
    expect(page.posts).toEqual([]);
    expect(window.IriosMagento._internal.state.ready).toBe(true);
  });
});

describe("calls made before the script loads", () => {
  it("setConsent() from a consent platform in the <head> is kept: its last answer counts", async () => {
    const page = storefront({
      config: { consentMode: "external" },
      context: () => ({ consent: document.cookie.indexOf("irios_consent=1") !== -1, uids: [] }),
      before: () => {
        window.eval(QUEUE_SCRIPT);
        window.IriosMagento.setConsent(false);
        window.IriosMagento.setConsent(true);
      },
    });
    await settle();

    expect(document.cookie).toContain("irios_consent=1");
    // The answer is stored before the context is read: one request, already with consent
    expect(page.requests).toHaveLength(1);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
    expect(window.IriosMagento._queued).toBeUndefined();
  });

  it("track() and onReady() made early run once the script is there", async () => {
    let ready = null;
    const page = storefront({
      config: { consentMode: "external" },
      context: () => ({ consent: document.cookie.indexOf("irios_consent=1") !== -1, uids: [] }),
      before: () => {
        window.eval(QUEUE_SCRIPT);
        window.IriosMagento.track({ id: "wishlist", value: "early" });
        window.IriosMagento.onReady((state) => {
          ready = state.consent;
        });
        window.IriosMagento.setConsent(true);
      },
    });
    await settle();

    expect(ready).toBe(true);
    expect(page.sent.map((e) => [e.id, e.value])).toContainEqual(["wishlist", "early"]);
  });

  it("the queue does not replace a running copy of the script", () => {
    storefront({ config: {} });
    const running = window.IriosMagento;
    window.eval(QUEUE_SCRIPT);
    expect(window.IriosMagento).toBe(running);
  });

  it("with another consent mode, an early setConsent() changes nothing", async () => {
    const page = storefront({
      config: { consentMode: "cookie_restriction" },
      before: () => {
        window.eval(QUEUE_SCRIPT);
        window.IriosMagento.setConsent(true);
      },
    });
    await settle();
    expect(document.cookie).not.toContain("irios_consent");
    expect(page.scripts()).toEqual([]);
  });
});
