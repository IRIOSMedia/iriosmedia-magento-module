// Runs the storefront JS (src/view/frontend/web/js/irios.js) in jsdom with a given configuration and the answer of
// the private content section `irios`.
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { afterAll, vi } from "vitest";
import { createInstrumenter } from "istanbul-lib-instrument";

// From the repo root (npm test): in jsdom import.meta.url is not a file URL
const SCRIPT_PATH = resolve("src/view/frontend/web/js/irios.js");
const SOURCE_CODE = readFileSync(SCRIPT_PATH, "utf8");

/**
 * The storefront JS is run with window.eval, exactly as Magento serves it, so no coverage tool can see inside it.
 * With IRIOS_COVERAGE=1 it is instrumented first and each page leaves what it covered in build/js-coverage/, which
 * bin/coverage-js.sh adds up: what is tested can be measured without changing how it is tested.
 */
const COVERAGE = process.env.IRIOS_COVERAGE === "1";
const SOURCE = COVERAGE
  ? createInstrumenter({ esModules: false, coverageGlobalScopeFunc: false }).instrumentSync(SOURCE_CODE, SCRIPT_PATH)
  : SOURCE_CODE;
const COVERAGE_DIR = resolve("build/js-coverage");
let pagesCovered = 0;

function keepWhatThisPageCovered(window) {
  if (!COVERAGE || !window.__coverage__) {
    return;
  }
  mkdirSync(COVERAGE_DIR, { recursive: true });
  writeFileSync(`${COVERAGE_DIR}/${process.pid}-${pagesCovered++}.json`, JSON.stringify([window.__coverage__]));
}

// jsdom does not run the inline <script> that renders a Display placement in this realm: run it here, with the
// script as the "current script" (what the IRIOS loader uses to find the slot)
const nativeAppendChild = window.Element.prototype.appendChild;
window.Element.prototype.appendChild = function (node) {
  const result = nativeAppendChild.call(this, node);
  if (node && node.tagName === "SCRIPT" && !node.src && !node.type && node.text && this !== document.head) {
    window.__currentScript = node;
    try {
      window.eval(node.text);
    } finally {
      window.__currentScript = null;
    }
  }
  return result;
};

// Observers of a test's page (live search, Display labels) must not act on the next one nor after jsdom is closed
const observers = [];
const NativeObserver = window.MutationObserver;
window.MutationObserver = class extends NativeObserver {
  constructor(callback) {
    super(callback);
    observers.push(this);
  }
};
afterAll(() => observers.splice(0).forEach((o) => o.disconnect()));

// All the tests of a file share this page: what it covered is saved once, at the end
afterAll(() => keepWhatThisPageCovered(window));

const intervals = [];
const nativeSetInterval = window.setInterval.bind(window);
window.setInterval = (...args) => {
  const id = nativeSetInterval(...args);
  intervals.push(id);
  return id;
};

// jsdom does not load external scripts: the IRIOS tracker "loads" at once and records the events in `sent`; the
// loader answers each auction with `ads` (a function of the request) and records the requests and trackers
function fakeScripts(sent, auctions, tracked, ads) {
  const append = document.head.appendChild.bind(document.head);
  document.head.appendChild = (node) => {
    const result = append(node);
    if (node.tagName === "SCRIPT" && /irios-tracker\.js$/.test(node.src)) {
      window.IriosEvent = function (events) {
        sent.push(...events);
      };
      setTimeout(() => node.onload && node.onload(), 0);
    }
    if (node.tagName === "SCRIPT" && /irios-loader\.js$/.test(node.src)) {
      window.IriosLoader = function (request) {
        // Like irios-loader.js: an auction with a banner, video or product ad unit needs a valid language
        const pushOnly = (request.adUnits || []).every((u) => u.type === "push");
        if (!pushOnly && (typeof request.language !== "string" || !/^[a-z]{2,3}(-[A-Z]{2,3})?$/.test(request.language))) {
          auctions.rejected = (auctions.rejected || 0) + 1;
          throw new TypeError("language is mandatory unless all adUnits are push");
        }
        auctions.push(request);
        const responses = ads(request);
        this.getAds = (id) => Promise.resolve(responses.filter((r) => Number(r.adUnitId) === Number(id)));
        // render() into the slot of the script that calls it, like the IRIOS loader (document.currentScript)
        this.render = (id) => {
          const slot = window.__currentScript && window.__currentScript.parentElement;
          const ad = responses.find((r) => Number(r.adUnitId) === Number(id));
          if (slot && ad) {
            const creative = document.createElement(ad.video ? "video" : "img");
            creative.className = "creative";
            slot.appendChild(creative);
          }
          auctions.rendered = (auctions.rendered || []).concat([id]);
        };
      };
      window.IriosTracker = function (units) {
        tracked.push(...units);
      };
      setTimeout(() => node.onload && node.onload(), 0);
    }
    return result;
  };
}

/** An IRIOS product ad of an ad unit, for `ads`. */
export function productAd(adUnitId, productId, position = 0, extra = {}) {
  return {
    adUnitId,
    position,
    targetingTypes: ["SEARCH"],
    brandName: "Brand",
    advertiserName: "Advertiser Ltd",
    native: { product: { id: String(productId) }, trackingUrls: { loadTrackingUrl: ["l"], viewTrackingUrl: ["v"], clickTrackingUrl: ["c"] } },
    ...extra,
  };
}

export function storefront({ config, context = { consent: false, uids: [] }, body = "", ads = () => [], cards = () => ({ cards: [] }), before }) {
  document.head.innerHTML = "";
  document.body.innerHTML = body;
  window.sessionStorage.clear();
  document.cookie.split(";").forEach((c) => {
    document.cookie = c.split("=")[0].trim() + "=; Max-Age=0; path=/";
  });
  delete window.IriosMagento;
  delete window.IriosEvent;
  delete window.IriosLoader;
  delete window.IriosTracker;
  document.documentElement.className = "";
  // Timers of the previous test's page (e.g. the cookie notice watch) must not act on this one
  intervals.splice(0).forEach((id) => clearInterval(id));
  observers.splice(0).forEach((o) => o.disconnect());
  const sent = [];
  const auctions = [];
  const tracked = [];
  fakeScripts(sent, auctions, tracked, ads);
  const requests = [];
  // POSTs (the consent revocation), with the cookies the browser had when each one was sent
  const posts = [];
  window.fetch = vi.fn((url, options = {}) => {
    if (options.method === "POST") {
      posts.push({ url, body: options.body, keepalive: options.keepalive, cookies: document.cookie });
      return Promise.resolve({ ok: true, json: () => Promise.resolve({ recorded: true }) });
    }
    requests.push(url);
    if (String(url).indexOf("/irios/ads/cards") !== -1) {
      return Promise.resolve({ ok: true, json: () => Promise.resolve(cards(new URL(url, "http://shop.test"))) });
    }
    const answer = typeof context === "function" ? context() : context;
    return Promise.resolve({ ok: true, json: () => Promise.resolve({ irios: answer }) });
  });
  const node = document.createElement("script");
  node.type = "application/json";
  node.id = "irios-config";
  node.textContent = JSON.stringify({
    jsDomain: "shop.irios.test",
    storeId: 42,
    consentMode: "cookie_restriction",
    consentCookie: "irios_consent",
    language: "es-ES",
    page: { pageType: "" },
    urls: { context: "/customer/section/load/?sections=irios", cards: "/irios/ads/cards/", revoke: "/irios/consent/revoke/" },
    ...config,
  });
  document.body.appendChild(node);
  // What the page does before the script loads (e.g. the inline queue and a consent platform calling it)
  if (before) {
    before();
  }
  window.eval(SOURCE);
  return {
    requests,
    posts,
    sent,
    auctions,
    tracked,
    scripts: () => [...document.head.querySelectorAll("script")].map((s) => s.src),
  };
}

export const settle = (ms = 60) => new Promise((r) => setTimeout(r, ms));
