/*
 * IRIOS Media simulator for the end-to-end tests: the same API as irios-loader.js and irios-tracker.js (IriosLoader
 * with getAds() and render(), IriosTracker, IriosEvent), served by Playwright in place of the real scripts. Nothing
 * leaves the page: auctions, events, tracking and renders are recorded in window.__irios for the tests to check.
 * The ads of each auction come from window.__iriosAds(request) (set by each test), like the IRIOS loader validates
 * the page type: without it, or without its category or search, the auction is rejected.
 */
(function () {
  "use strict";
  var log = (window.__irios = window.__irios || { auctions: [], events: [], tracked: [], renders: [], rejected: [] });
  var NEEDS_CATEGORY = ["CATEGORY", "PRODUCT_DETAIL"];
  var NEEDS_SEARCH = ["SEARCH", "SEARCH_BAR"];

  window.IriosEvent = function (events) {
    (events || []).forEach(function (e) {
      if (typeof e.storeId !== "string" || !e.id) {
        console.warn("IriosEvent validation errors", e);
        return;
      }
      log.events.push(e);
    });
  };

  window.IriosTracker = function (units) {
    (units || []).forEach(function (u) {
      log.tracked.push({ load: !!u["tracking-load"], click: !!u["tracking-click"], tag: u.element && u.element.className });
    });
  };

  window.IriosLoader = function (config) {
    var auction = (config.adUnits || []).some(function (a) { return ["banner", "video", "product"].indexOf(a.type) >= 0; });
    var reason = null;
    if (auction && !config.pageType) {
      reason = "pageType is mandatory";
    } else if (NEEDS_CATEGORY.indexOf(config.pageType) >= 0 && !(config.category && config.category.length)) {
      reason = "category is mandatory for " + config.pageType;
    } else if (NEEDS_SEARCH.indexOf(config.pageType) >= 0 && !config.searchQuery) {
      reason = "searchQuery is mandatory for " + config.pageType;
    }
    if (reason) {
      log.rejected.push(reason);
      throw new TypeError(reason);
    }
    log.auctions.push(JSON.parse(JSON.stringify(config)));
    var ads = typeof window.__iriosAds === "function" ? window.__iriosAds(config) || [] : [];
    this.adResponsesPromise = Promise.resolve(ads);
    this.getAds = function (id) {
      return Promise.resolve(ads.filter(function (a) { return Number(a.adUnitId) === Number(id); }));
    };
    this.render = function (id) {
      var unit = (config.adUnits || []).find(function (a) { return Number(a.id) === Number(id); });
      var slot = document.currentScript && document.currentScript.parentElement;
      log.renders.push({ id: Number(id), type: unit && unit.type });
      var ad = ads.find(function (a) { return Number(a.adUnitId) === Number(id); });
      if (!unit || !ad || !slot || unit.type === "push") {
        return;
      }
      var creative = document.createElement("div");
      creative.className = "irios-e2e-creative";
      creative.textContent = unit.type + " " + id;
      var size = ad.banner || ad.video || {};
      creative.style.cssText = "width:" + (size.width || 300) + "px;height:" + (size.height || 250) + "px;background:#1979c3;color:#fff";
      slot.appendChild(creative);
    };
  };
})();
