/*
 * IRIOS Media for Magento — the storefront JS (plain script: no RequireJS or Alpine, so it works with Luma and Hyvä).
 *
 * DO NOT EDIT: built from src/view/frontend/web/js/src (npm run build:js). Each part is a module of its own in that
 * folder: config, context, scripts, session, events, sensitive, consent, revoke, search-ads, ad-info, live-search, display and push.
 */
(function() {
  // src/view/frontend/web/js/src/config.mjs
  var cfg = readConfig();
  function readConfig() {
    var node = document.getElementById("irios-config");
    if (!node) {
      return null;
    }
    try {
      return JSON.parse(node.textContent);
    } catch (e) {
      return null;
    }
  }
  function shouldRun() {
    return !!cfg && (!window.IriosMagento || window.IriosMagento._queued === true);
  }
  function selector(name, fallback) {
    var given = cfg && cfg.selectors && cfg.selectors[name];
    return typeof given === "string" && given.trim() ? given : fallback;
  }
  var LANGUAGE_FORMAT = /^[a-z]{2,3}(-[A-Z]{2,3})?$/;
  function normalizeLanguage(value) {
    if (typeof value !== "string") {
      return null;
    }
    var parts = value.trim().split(/[-_]/);
    var language = parts[0].toLowerCase();
    var tag = parts.length > 1 ? language + "-" + parts[1].toUpperCase() : language;
    if (LANGUAGE_FORMAT.test(tag)) {
      return tag;
    }
    return LANGUAGE_FORMAT.test(language) ? language : null;
  }
  function auctionLanguage() {
    return normalizeLanguage(cfg && cfg.language);
  }
  var SESSION_KEY = "irios_session_id";
  var api = null;
  function setApi(value) {
    api = value;
  }
  function current() {
    return window.IriosMagento === api;
  }
  var DEDUP_MS = 2e3;
  var SENT_KEYS = "irios_sent_events";
  var state = { consent: false, uids: [], ready: false, trackerReady: false, queue: [], recent: {}, lastVariant: null, pageEventsSent: false, cspNonce: null, earlyContext: null };
  var readyCallbacks = [];

  // src/view/frontend/web/js/src/sensitive.mjs
  function sensitivePage() {
    return !!(cfg.sensitive && cfg.sensitive.page);
  }
  function sensitiveSearches() {
    return !!(cfg.sensitive && cfg.sensitive.searches);
  }
  function sensitiveAds(pageType) {
    return sensitivePage() || sensitiveSearches() && (pageType === "SEARCH" || pageType === "SEARCH_BAR");
  }
  function sensitiveIds() {
    var ids = {};
    (Array.isArray(cfg.variants) ? cfg.variants : []).forEach(function(v) {
      if (v && v.sensitive) {
        ids[String(v.id)] = true;
      }
    });
    return ids;
  }
  function allowedEvent(event) {
    if (sensitivePage() || event.id === "search" && sensitiveSearches()) {
      return null;
    }
    if (!Array.isArray(event.products)) {
      return event;
    }
    var sensitive = sensitiveIds();
    var products = event.products.filter(function(p) {
      return !(p && sensitive[String(p.id)]);
    });
    if (!products.length) {
      return null;
    }
    return products.length === event.products.length ? event : Object.assign({}, event, { products: products });
  }

  // src/view/frontend/web/js/src/session.mjs
  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === "function") {
      return window.crypto.randomUUID();
    }
    return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, function(c) {
      var r = Math.random() * 16 | 0;
      return (c === "x" ? r : r & 3 | 8).toString(16);
    });
  }
  var pageSession = null;
  function sessionId() {
    try {
      var id = window.sessionStorage.getItem(SESSION_KEY);
      if (!id) {
        id = uuid();
        window.sessionStorage.setItem(SESSION_KEY, id);
      }
      return id;
    } catch (e) {
      pageSession = pageSession || uuid();
      return pageSession;
    }
  }
  function adUser(pageType) {
    return state.consent && !sensitiveAds(pageType) ? { uids: state.uids, sessionId: sessionId(), consent: { gdpr: true } } : { uids: [], consent: { gdpr: false } };
  }

  // src/view/frontend/web/js/src/events.mjs
  function isDuplicate(event) {
    var key = JSON.stringify([event.id, event.value, event.products]);
    var now = Date.now();
    var last = state.recent[key];
    state.recent[key] = now;
    return last !== void 0 && now - last < DEDUP_MS;
  }
  function send(event) {
    if (isDuplicate(event)) {
      return;
    }
    var payload = {};
    Object.keys(event).forEach(function(k) {
      if (k !== "key") {
        payload[k] = event[k];
      }
    });
    payload.storeId = String(cfg.storeId);
    payload.sessionId = sessionId();
    payload.uids = state.uids;
    payload.consent = { gdpr: true };
    try {
      new window.IriosEvent([payload]);
    } catch (e) {
    }
  }
  function flush() {
    if (!state.consent || !state.trackerReady) {
      return;
    }
    state.queue.splice(0).forEach(send);
  }
  function track(event) {
    if (event && event.id) {
      enqueue(allowedEvent(event));
    }
  }
  function enqueue(event) {
    if (!event || !event.id || state.ready && !state.consent || Array.isArray(event.products) && !event.products.length) {
      return;
    }
    state.queue.push(event);
    flush();
  }
  function pageEvents() {
    var events = [{ id: "page-view", value: window.location.pathname }];
    (cfg.events || []).forEach(function(e) {
      if (e && e.id === "product-view" && e.products && e.products[0]) {
        state.lastVariant = e.products[0].id;
      }
      events.push(e);
    });
    return events;
  }
  function sentKeys() {
    try {
      return JSON.parse(window.sessionStorage.getItem(SENT_KEYS) || "[]");
    } catch (e) {
      return [];
    }
  }
  function pendingEvents(events) {
    if (!Array.isArray(events) || !events.length) {
      return;
    }
    var sent = sentKeys();
    events.forEach(function(e) {
      if (e && e.key && sent.indexOf(e.key) === -1) {
        sent.push(e.key);
        enqueue(e);
      }
    });
    try {
      window.sessionStorage.setItem(SENT_KEYS, JSON.stringify(sent.slice(-50)));
    } catch (e) {
    }
  }
  function chosenVariant() {
    var variants = cfg.variants;
    if (!Array.isArray(variants) || !variants.length) {
      return;
    }
    var chosen = {};
    Array.prototype.forEach.call(document.querySelectorAll("select, input"), function(field) {
      var id = (/^super_attribute\[(\d+)\]$/.exec(field.name || "") || [])[1];
      if (id && field.value) {
        chosen[id] = String(field.value);
      }
    });
    var variant = variants.find(function(v) {
      var keys = Object.keys(v.options || {});
      return keys.length && keys.every(function(k) {
        return chosen[k] === String(v.options[k]);
      });
    });
    if (!variant || variant.id === state.lastVariant) {
      return;
    }
    state.lastVariant = variant.id;
    var item = { id: String(variant.id), quantity: 1 };
    if (typeof variant.price === "number" && isFinite(variant.price)) {
      item.price = Math.round(variant.price * 100) / 100;
    }
    track({ id: "product-view", products: [item] });
  }
  if (Array.isArray(cfg.variants) && cfg.variants.length) {
    document.addEventListener("change", function(e) {
      if (current() && e.target && /^super_attribute\[/.test(e.target.name || "")) {
        chosenVariant();
      }
    }, true);
    window.setInterval(function() {
      if (current()) {
        chosenVariant();
      }
    }, 1e3);
  }
  var CART_REQUEST = /\/checkout\/(cart\/(add|delete|updatePost|updateItemOptions|updateItemQty)|sidebar\/(removeItem|updateItemQty))/;
  var cartTimer = null;
  if (window.PerformanceObserver) {
    try {
      new window.PerformanceObserver(function(list) {
        var cart = list.getEntries().some(function(entry) {
          return CART_REQUEST.test(entry.name || "");
        });
        if (cart && current()) {
          window.clearTimeout(cartTimer);
          cartTimer = window.setTimeout(refresh, 300);
        }
      }).observe({ type: "resource", buffered: false });
    } catch (e) {
    }
  }
  window.addEventListener("private-content-loaded", function(e) {
    var data = e && e.detail && e.detail.data;
    if (current() && data && data.irios) {
      apply(data.irios);
    }
  });

  // src/view/frontend/web/js/src/push.mjs
  var PUSH_PAGES_KEY = "irios_push_pages";
  var PUSH_VISIT_KEY = "irios_push_visit";
  var PUSH_ASKED_KEY = "irios_push_asked";
  var DAY_MS = 24 * 3600 * 1e3;
  function stored(storage, key) {
    try {
      return window[storage].getItem(key);
    } catch (e) {
      return null;
    }
  }
  function store(storage, key, value) {
    try {
      window[storage].setItem(key, value);
    } catch (e) {
    }
  }
  function pushSupported() {
    return "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;
  }
  function rememberAnswer() {
    var answered = function() {
      store("localStorage", PUSH_ASKED_KEY, String(Date.now()));
    };
    var request = window.Notification.requestPermission;
    if (typeof request === "function" && !request.__iriosAnswer) {
      var asking = function() {
        answered();
        return request.apply(window.Notification, arguments);
      };
      asking.__iriosAnswer = true;
      try {
        window.Notification.requestPermission = asking;
      } catch (e) {
      }
    }
    if (!document.__iriosPushNo) {
      document.__iriosPushNo = true;
      document.addEventListener("click", function(event) {
        var target = event.target;
        if (target && target.closest && target.closest(".push-notification-popup__button_no")) {
          answered();
        }
      }, true);
    }
  }
  function pushOnPage() {
    var push = cfg.push;
    if (!push || !state.consent || !pushSupported()) {
      return;
    }
    var pages = Number(stored("sessionStorage", PUSH_PAGES_KEY) || 0) + 1;
    store("sessionStorage", PUSH_PAGES_KEY, String(pages));
    if (window.Notification.permission === "denied" || stored("sessionStorage", PUSH_VISIT_KEY)) {
      return;
    }
    var asked = Number(stored("localStorage", PUSH_ASKED_KEY) || 0);
    if (window.Notification.permission === "default" && Date.now() - asked < Number(push.repeatDays) * DAY_MS) {
      return;
    }
    if (sensitivePage()) {
      return;
    }
    var moment = push.trigger === "after_pages" ? pages >= Number(push.afterPages) : (cfg.page || {}).pageType === "CONFIRMATION";
    if (!moment) {
      return;
    }
    store("sessionStorage", PUSH_VISIT_KEY, "1");
    rememberAnswer();
    navigator.serviceWorker.register(push.serviceWorker, { scope: push.scope }).then(function() {
      return loadLoader();
    }).then(function() {
      if (!window.IriosLoader || !state.consent) {
        return;
      }
      window.__iriosMagentoPush = new window.IriosLoader(Object.assign(adUser(), {
        adUnits: [{ id: Number(push.id), auth: push.auth, type: "push" }]
      }));
      var script = document.createElement("script");
      if (state.cspNonce) {
        script.setAttribute("nonce", state.cspNonce);
      }
      script.text = "window.__iriosMagentoPush && window.__iriosMagentoPush.render(" + Number(push.id) + ");";
      document.body.appendChild(script);
    }).catch(function() {
    });
  }
  function cancelPush() {
    if (!cfg.push || !("serviceWorker" in navigator)) {
      return;
    }
    try {
      navigator.serviceWorker.getRegistration(cfg.push.serviceWorker).then(function(registration) {
        return registration && registration.pushManager.getSubscription();
      }).then(function(subscription) {
        return subscription && subscription.unsubscribe();
      }).catch(function() {
      });
    } catch (e) {
    }
  }

  // src/view/frontend/web/js/src/revoke.mjs
  var BROWSER_COOKIE = "irs1P";
  var pending = null;
  function cookie(name) {
    var match = new RegExp("(?:^|;\\s*)" + name + "=([^;]*)").exec(document.cookie);
    return match ? match[1] : null;
  }
  function hasBrowserId() {
    return !!cookie(BROWSER_COOKIE);
  }
  function clearBrowserId() {
    document.cookie = BROWSER_COOKIE + "=; Max-Age=0; path=/";
  }
  function formKey() {
    var key = cookie("form_key");
    if (key) {
      return decodeURIComponent(key);
    }
    var chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789";
    key = "";
    for (var i = 0; i < 16; i++) {
      key += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    var secure = window.location.protocol === "https:" ? "; Secure" : "";
    document.cookie = "form_key=" + key + "; path=/; SameSite=Strict" + secure;
    return key;
  }
  function post(url, body) {
    if (window.fetch) {
      return window.fetch(url, {
        method: "POST",
        credentials: "same-origin",
        keepalive: true,
        // still sent if the shopper leaves the page
        headers: { "Content-Type": "application/x-www-form-urlencoded", Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
        body: body
      });
    }
    if (window.navigator && typeof window.navigator.sendBeacon === "function" && window.navigator.sendBeacon(url, new window.Blob([body], { type: "application/x-www-form-urlencoded" }))) {
      return new Promise(function(resolve) {
        window.setTimeout(resolve, 1e3);
      });
    }
    return Promise.resolve();
  }
  function revoke() {
    if (pending) {
      return pending;
    }
    var url = cfg.urls && cfg.urls.revoke;
    var sent;
    try {
      sent = url ? post(url, "form_key=" + encodeURIComponent(formKey())) : Promise.resolve();
    } catch (e) {
      sent = Promise.resolve();
    }
    pending = Promise.resolve(sent).catch(function() {
    }).then(function() {
      clearBrowserId();
      pending = null;
    });
    return pending;
  }

  // src/view/frontend/web/js/src/scripts.mjs
  var scripts = {};
  function loadScript(name) {
    if (!scripts[name]) {
      scripts[name] = new Promise(function(resolve, reject) {
        var s = document.createElement("script");
        s.async = true;
        s.src = "https://" + cfg.jsDomain + "/v1/" + name;
        s.onload = function() {
          resolve();
        };
        s.onerror = function() {
          delete scripts[name];
          reject(new Error(name + " not loaded"));
        };
        document.head.appendChild(s);
      });
    }
    return scripts[name];
  }
  function loadLoader() {
    return window.IriosLoader ? Promise.resolve() : loadScript("irios-loader.js");
  }
  function start() {
    loadScript("irios-tracker.js").then(function() {
      state.trackerReady = !!window.IriosEvent;
      flush();
    }).catch(function() {
    });
  }
  function stop(withdrawn) {
    state.uids = [];
    state.queue = [];
    state.trackerReady = false;
    cancelPush();
    document.cookie = "irsUserData=; Max-Age=0; path=/";
    if (withdrawn) {
      revoke();
    }
    try {
      window.sessionStorage.removeItem(SESSION_KEY);
    } catch (e) {
    }
  }

  // src/view/frontend/web/js/src/search-ads.mjs
  var ITEM_SELECTOR = selector("item", ".product-item, .item.product");
  var GRID_SELECTOR = selector("grid", ".products.wrapper, .products-grid, .product-items");
  var TITLE_SELECTOR = ".product-item-name, .product-item-link, .product-name, h2, h3";
  var NOT_RESULTS_SELECTOR = "header, footer, nav, .block.related, .block.upsell, .block.crosssell, .widget, .irios-sponsored";
  var REVEAL_CLASS = "irios-ads-ready";
  function nativeOf(ad) {
    return ad ? ad.native || ad.nativee : null;
  }
  function revealResults() {
    document.documentElement.classList.add(REVEAL_CLASS);
  }
  function productIdOf(item) {
    var input = item.querySelector('input[name="product"]');
    if (input && input.value) {
      return Number(input.value);
    }
    var holder = item.querySelector("[data-product-id]");
    if (holder) {
      return Number(holder.getAttribute("data-product-id"));
    }
    var info = item.querySelector('[id^="product-item-info_"]');
    return info ? Number(info.id.replace("product-item-info_", "")) : 0;
  }
  function cellOf(item, stop2) {
    var cell = item;
    while (cell.parentElement && cell.parentElement !== stop2 && cell.parentElement.children.length === 1 && !cell.parentElement.matches("ul, ol, " + GRID_SELECTOR)) {
      cell = cell.parentElement;
    }
    return cell;
  }
  function holdsItem(el) {
    return el.matches(ITEM_SELECTOR) || !!el.querySelector(ITEM_SELECTOR);
  }
  function findGrid() {
    var item = Array.prototype.find.call(document.querySelectorAll(ITEM_SELECTOR), function(el) {
      return !el.closest(NOT_RESULTS_SELECTOR) && el.parentElement;
    });
    return item ? cellOf(item).parentElement : null;
  }
  function emptyResultsGrid() {
    var notice = document.querySelector(".search.results .message.notice, .column.main .message.notice");
    if (!notice || !notice.parentNode) {
      return null;
    }
    var wrapper = document.createElement("div");
    wrapper.className = "products wrapper grid products-grid irios-empty-results";
    var list = document.createElement("ol");
    list.className = "products list items product-items";
    wrapper.appendChild(list);
    notice.parentNode.insertBefore(wrapper, notice);
    return list;
  }
  function placeWinners(units, responses) {
    var used = {};
    var placements = [];
    units.forEach(function(unit) {
      var positions = unit.positions.slice().sort(function(a, b) {
        return a - b;
      });
      var winners = responses.filter(function(r) {
        var creative = nativeOf(r);
        return r && Number(r.adUnitId) === Number(unit.adUnit) && creative && creative.product && creative.product.id;
      }).sort(function(a, b) {
        return (a.position || 0) - (b.position || 0);
      });
      var next = 0;
      winners.forEach(function(r) {
        var id = String(nativeOf(r).product.id);
        if (next >= positions.length || used[id]) {
          return;
        }
        used[id] = true;
        placements.push({ position: positions[next++], response: r });
      });
    });
    return placements.sort(function(a, b) {
      return a.position - b.position;
    });
  }
  function requestAds(units, pageType, term, layout) {
    units = (units || []).filter(function(u) {
      return u && u.adUnit && u.auth && u.positions && u.positions.length;
    });
    var language = auctionLanguage();
    if (!units.length || !term || !language || !cfg.urls || !cfg.urls.cards) {
      return Promise.resolve(null);
    }
    return loadLoader().then(function() {
      var loader = new window.IriosLoader(Object.assign(adUser(pageType), {
        pageType: pageType,
        searchQuery: String(term).slice(0, 255),
        language: language,
        adUnits: units.map(function(u) {
          return { id: u.adUnit, auth: u.auth, type: "product", maxAds: u.positions.length };
        })
      }));
      if (typeof loader.getAds === "function") {
        return Promise.all(units.map(function(u) {
          return loader.getAds(u.adUnit);
        })).then(function(lists) {
          return [].concat.apply([], lists);
        });
      }
      return loader.adResponsesPromise;
    }).then(function(responses) {
      var placements = placeWinners(units, responses || []);
      if (!placements.length) {
        return null;
      }
      var ids = placements.map(function(p) {
        return String(nativeOf(p.response).product.id);
      });
      var url = cfg.urls.cards + (cfg.urls.cards.indexOf("?") === -1 ? "?" : "&") + "ids=" + encodeURIComponent(ids.join(",")) + (layout ? "&layout=" + layout : "") + // The cards' add to cart, wishlist and compare go back to this page
      "&return=" + encodeURIComponent(window.location.href);
      return window.fetch(url, { credentials: "same-origin", headers: { Accept: "application/json" } }).then(function(r) {
        return r.ok ? r.json() : { cards: [] };
      }).catch(function() {
        return { cards: [] };
      }).then(function(body) {
        var cards = body && body.cards || [];
        return cards.length ? { placements: placements, cards: cards, html: body.html || "" } : null;
      });
    });
  }
  function placeAt(container, item, position) {
    var visible = Array.prototype.filter.call(container.children, function(el) {
      return el.style.display !== "none" && !el.hidden && ["SCRIPT", "STYLE", "TEMPLATE"].indexOf(el.tagName) === -1;
    });
    var before = visible[position - 1];
    if (before) {
      container.insertBefore(item, before);
    } else {
      container.appendChild(item);
    }
  }
  function insertCards(grid, result) {
    var holder = document.createElement("div");
    holder.innerHTML = result.html;
    var items = Array.prototype.filter.call(holder.querySelectorAll(ITEM_SELECTOR), function(el) {
      return !el.parentElement.closest(ITEM_SELECTOR);
    });
    var byProduct = {};
    items.forEach(function(el) {
      byProduct[productIdOf(el)] = cellOf(el, holder);
    });
    var cardOf = {};
    result.cards.forEach(function(c) {
      cardOf[String(c.id)] = c;
    });
    var placed = [];
    result.placements.forEach(function(p) {
      var card = cardOf[String(nativeOf(p.response).product.id)];
      var source = card && byProduct[Number(card.productId)];
      if (!source) {
        return;
      }
      Array.prototype.forEach.call(grid.children, function(el) {
        if (!el.classList.contains("irios-sponsored") && holdsItem(el) && productIdOf(el) === Number(card.productId)) {
          el.style.display = "none";
        }
      });
      var item = source.cloneNode(true);
      item.classList.add("irios-sponsored");
      placed.push({ item: item, placement: p });
    });
    placed.forEach(function(entry) {
      placeAt(grid, entry.item, entry.placement.position);
      addLabel(entry.item, entry.placement.response);
      syncFormKeys(entry.item);
      startWidgets(entry.item);
      trackAd(entry.item, entry.placement.response, "SEARCH");
    });
    return placed.length;
  }
  function syncFormKeys(root) {
    var fields = root.querySelectorAll('input[name="form_key"]');
    if (!fields.length) {
      return;
    }
    var key = formKey();
    Array.prototype.forEach.call(fields, function(field) {
      field.value = key;
    });
  }
  document.addEventListener("submit", function(e) {
    var form = e.target;
    if (form && typeof form.closest === "function" && form.closest(".irios-sponsored")) {
      try {
        syncFormKeys(form);
      } catch (err) {
      }
    }
  }, true);
  function startWidgets(item) {
    if (typeof window.require !== "function" || !window.jQuery) {
      return;
    }
    try {
      window.jQuery(item).trigger("contentUpdated");
      window.require(["jquery", "catalogAddToCart"], function($) {
        $(item).find('form[data-role="tocart-form"]').catalogAddToCart({});
      });
    } catch (e) {
    }
  }
  function renderSearchAds() {
    var page = cfg.page || {};
    var sponsored = cfg.sponsored;
    if (page.pageType !== "SEARCH" || !sponsored || !page.searchQuery) {
      revealResults();
      return;
    }
    var grid = findGrid() || emptyResultsGrid();
    if (!grid || grid.getAttribute("data-irios-ads")) {
      revealResults();
      return;
    }
    grid.setAttribute("data-irios-ads", "1");
    requestAds(sponsored.units, "SEARCH", page.searchQuery).then(function(result) {
      var shown = result ? insertCards(grid, result) : 0;
      var wrapper = grid.closest(".irios-empty-results");
      if (!shown && wrapper) {
        wrapper.remove();
      }
    }).catch(function() {
    }).then(revealResults);
  }

  // src/view/frontend/web/js/src/ad-info.mjs
  var PROFILING = ["CUSTOM_PARAM", "SEGMENT", "ADVERTISER_AUDIENCE"];
  function esc(text) {
    var div = document.createElement("div");
    div.textContent = text == null ? "" : String(text);
    return div.innerHTML;
  }
  function adInfoButton(response) {
    var texts = cfg.adInfo || {};
    var button = document.createElement("span");
    button.className = "irios-ad-info";
    button.setAttribute("role", "button");
    button.setAttribute("tabindex", "0");
    button.setAttribute("aria-label", texts.button || "Information about this ad");
    button.title = texts.button || "";
    button.style.cssText = "display:inline-flex;vertical-align:middle;margin-left:0.3em;cursor:pointer;";
    button.innerHTML = '<svg width="1.1em" height="1.1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4M12 8h.01" stroke-linecap="round"></path></svg>';
    var open = function(event) {
      event.preventDefault();
      event.stopPropagation();
      showAdInfo(response);
    };
    button.addEventListener("click", open);
    button.addEventListener("keydown", function(event) {
      if (event.key === "Enter" || event.key === " ") {
        open(event);
      }
    });
    return button;
  }
  function showAdInfo(response) {
    var texts = cfg.adInfo || {};
    var reasons = texts.reasons || {};
    var types = (response && Array.isArray(response.targetingTypes) ? response.targetingTypes : []).filter(function(t, i, all) {
      return reasons[t] && all.indexOf(t) === i;
    });
    var brand = response && (response.brandName || response.advertiserName) || texts.unknown || "";
    var payer = response && (response.advertiserName || response.brandName) || texts.unknown || "";
    var profiling = types.some(function(t) {
      return PROFILING.indexOf(t) !== -1;
    });
    var overlay = document.createElement("div");
    overlay.className = "irios-ad-info-overlay";
    overlay.style.cssText = "position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;padding:16px;";
    overlay.innerHTML = '<div role="dialog" aria-modal="true" aria-labelledby="irios-ad-info-title" style="background:#fff;color:#222;max-width:480px;width:100%;border-radius:12px;padding:24px;position:relative;font-size:15px;line-height:1.55;box-shadow:0 10px 40px rgba(0,0,0,.25)"><button type="button" data-close aria-label="' + esc(texts.ok) + '" style="position:absolute;top:12px;right:12px;background:none;border:0;font-size:24px;line-height:1;cursor:pointer;color:#333">×</button><h2 id="irios-ad-info-title" style="margin:0 0 14px;font-size:20px">' + esc(texts.title) + '</h2><p style="margin:0"><strong>' + esc(texts.why) + "</strong><br>" + esc(texts.because) + '</p><ul style="margin:4px 0 0;padding-left:1.2em">' + (types.length ? types.map(function(t) {
      return "<li>" + esc(reasons[t]) + "</li>";
    }).join("") : "<li>" + esc(texts.noTargeting) + "</li>") + "</ul>" + (profiling ? '<p style="margin:8px 0 0;opacity:.8">' + esc(texts.profiling) + " " + (texts.privacyUrl ? '<a href="' + esc(texts.privacyUrl) + '">' + esc(texts.privacy) + "</a>" : esc(texts.privacy)) + ".</p>" : "") + '<p style="margin:16px 0 0"><strong>' + esc(texts.advertiser) + '</strong></p><ul style="margin:4px 0 0;padding-left:1.2em"><li>' + esc(texts.name) + ": <strong>" + esc(brand) + "</strong></li><li>" + esc(texts.payer) + ": <strong>" + esc(payer) + '</strong></li></ul><div style="text-align:right;margin-top:20px"><button type="button" data-close class="action primary" style="cursor:pointer">' + esc(texts.ok) + "</button></div></div>";
    var previous = document.activeElement;
    var onKey = function(event) {
      if (event.key === "Escape") {
        close();
      }
    };
    var close = function() {
      overlay.remove();
      document.removeEventListener("keydown", onKey, true);
      if (previous && previous.focus) {
        previous.focus();
      }
    };
    overlay.addEventListener("click", function(event) {
      if (event.target === overlay || event.target.closest && event.target.closest("[data-close]")) {
        close();
      }
    });
    document.addEventListener("keydown", onKey, true);
    document.body.appendChild(overlay);
    var ok = overlay.querySelector(".action[data-close]");
    if (ok) {
      ok.focus();
    }
  }
  function addLabel(item, response) {
    var label = document.createElement("span");
    label.className = "irios-sponsored-label";
    label.textContent = cfg.sponsored && cfg.sponsored.label || "Sponsored";
    label.appendChild(adInfoButton(response));
    label.style.cssText = "display:block;white-space:nowrap;font-size:0.75em;opacity:0.7;margin:0.25em 0;";
    var title = item.querySelector(TITLE_SELECTOR);
    if (title && title.parentNode) {
      var style = window.getComputedStyle(title);
      label.style.textAlign = style.textAlign || "";
      label.style.color = style.color || "";
      if (parseFloat(style.fontSize)) {
        label.style.fontSize = Math.max(11, parseFloat(style.fontSize) * 0.75) + "px";
      }
      title.parentNode.insertBefore(label, title);
    } else {
      item.insertBefore(label, item.firstChild);
    }
  }
  function trackAd(item, response, pageType) {
    loadLoader().then(function() {
      var urls = nativeOf(response).trackingUrls || {};
      if (typeof window.IriosTracker !== "function") {
        return;
      }
      var user = adUser(pageType);
      var units = [Object.assign({}, user, {
        element: item,
        "tracking-load": urls.loadTrackingUrl,
        "tracking-view": urls.viewTrackingUrl,
        loadUrls: urls.loadTrackingUrl,
        viewUrls: urls.viewTrackingUrl
      })];
      if (urls.clickTrackingUrl) {
        Array.prototype.forEach.call(item.querySelectorAll("a[href]"), function(link) {
          if (!link.closest(".actions-secondary, .product-item-actions, form") && link.getAttribute("href") !== "#") {
            units.push(Object.assign({}, user, {
              element: link,
              "tracking-click": urls.clickTrackingUrl,
              clickUrls: urls.clickTrackingUrl
            }));
          }
        });
      }
      try {
        new window.IriosTracker(units);
      } catch (e) {
      }
    }).catch(function() {
    });
  }

  // src/view/frontend/web/js/src/display.mjs
  var DESKTOP_FROM = 768;
  var CATEGORY_POSITIONS = ["category_sidebar", "category_before_products", "category_in_grid", "category_after_products"];
  var PRODUCT_POSITIONS = ["product_before_description", "product_before_related"];
  var SIDEBAR_SELECTOR = selector("sidebar", ".sidebar.sidebar-main, .sidebar-main, aside.sidebar, .sidebar");
  var LISTING_CONTROLS_SELECTOR = selector("listingControls", ".toolbar, .toolbar-products, .pages");
  var PRODUCT_TABS_SELECTOR = selector("productTabs", ".product.info.detailed, .product-info-detailed, #product-details, #description");
  var RELATED_SELECTOR = selector("related", ".block.related, .block.upsell, section.related, .related.products");
  function forThisDevice(device) {
    return !device || device === "all" || window.innerWidth >= DESKTOP_FROM === (device === "desktop");
  }
  function displaySlot(row) {
    var slot = document.createElement("div");
    slot.className = "irios-banner";
    slot.setAttribute("data-tag", row.tag);
    slot.setAttribute("data-ad-unit", String(row.id));
    slot.setAttribute("data-auth", row.auth);
    slot.setAttribute("data-type", row.type === "video" ? "video" : "banner");
    slot.style.cssText = "display:flex;flex-direction:column;align-items:center;clear:both;margin:0;";
    return slot;
  }
  function inGridTarget() {
    var grid = findGrid();
    if (!grid) {
      return null;
    }
    var products = Array.prototype.filter.call(grid.children, holdsItem);
    var after = products[Math.min(Number(cfg.displayInGridAfter) || 6, products.length) - 1];
    if (!after || after === products[products.length - 1]) {
      return null;
    }
    var item = document.createElement(grid.tagName === "UL" || grid.tagName === "OL" ? "li" : "div");
    item.className = "irios-banner-grid-item";
    item.style.cssText = "grid-column:1/-1;width:100%;flex:0 0 100%;max-width:100%;float:none;clear:both;list-style:none;";
    grid.insertBefore(item, after.nextSibling);
    if (actionsOpenBelow(after)) {
      item.style.paddingTop = HOVER_ROOM + "px";
    }
    return { parent: item, before: null };
  }
  var HOVER_ROOM = 56;
  function actionsOpenBelow(product) {
    var inner = product.querySelector(".product-item-inner");
    return !!inner && window.getComputedStyle(inner).position === "absolute";
  }
  function positionTarget(position) {
    if (position === "category_sidebar") {
      var sidebar = document.querySelector(SIDEBAR_SELECTOR);
      return sidebar && { parent: sidebar, before: null };
    }
    if (position === "category_before_products") {
      var first = findGrid();
      var listing = first && (first.closest(".products.wrapper") || first);
      return listing && { parent: listing.parentNode, before: listing };
    }
    if (position === "category_in_grid") {
      return inGridTarget();
    }
    if (position === "category_after_products") {
      var grid = findGrid();
      var after = grid && (grid.closest(".products.wrapper") || grid);
      while (after && after.nextElementSibling && after.nextElementSibling.matches(LISTING_CONTROLS_SELECTOR)) {
        after = after.nextElementSibling;
      }
      return after && { parent: after.parentNode, before: after.nextSibling };
    }
    if (position === "product_before_description") {
      var tabs = Array.prototype.find.call(document.querySelectorAll(PRODUCT_TABS_SELECTOR), function(el) {
        return !el.closest(RELATED_SELECTOR);
      });
      return tabs && { parent: tabs.parentNode, before: tabs };
    }
    if (position === "product_before_related") {
      var related = document.querySelector(RELATED_SELECTOR);
      return related && { parent: related.parentNode, before: related };
    }
    return null;
  }
  var displayPlaced = false;
  function pageHasDisplay() {
    var rows = (Array.isArray(cfg.display) ? cfg.display : []).filter(function(r) {
      return forThisDevice(r.device);
    });
    var pageType = (cfg.page || {}).pageType;
    var positions = pageType === "CATEGORY" ? CATEGORY_POSITIONS : pageType === "PRODUCT_DETAIL" ? PRODUCT_POSITIONS : [];
    return rows.some(function(r) {
      return positions.indexOf(r.position) !== -1;
    }) || Array.prototype.some.call(document.querySelectorAll(".irios-display[data-tag]"), function(widget) {
      return rows.some(function(r) {
        return r.tag === widget.getAttribute("data-tag");
      });
    });
  }
  function displaySlots() {
    var rows = Array.isArray(cfg.display) ? cfg.display : [];
    var pageType = (cfg.page || {}).pageType;
    var positions = displayPlaced ? [] : pageType === "CATEGORY" ? CATEGORY_POSITIONS : pageType === "PRODUCT_DETAIL" ? PRODUCT_POSITIONS : [];
    displayPlaced = true;
    var slots = [];
    rows.forEach(function(row) {
      if (positions.indexOf(row.position) === -1 || !forThisDevice(row.device)) {
        return;
      }
      var target = positionTarget(row.position);
      if (target) {
        var slot = displaySlot(row);
        target.parent.insertBefore(slot, target.before);
        slots.push(slot);
      }
    });
    Array.prototype.forEach.call(document.querySelectorAll(".irios-display[data-tag]:not([data-irios-rendered])"), function(widget) {
      widget.setAttribute("data-irios-rendered", "1");
      var row = rows.find(function(r) {
        return r.tag === widget.getAttribute("data-tag");
      });
      if (!row || !forThisDevice(row.device)) {
        return;
      }
      var slot = displaySlot(row);
      if (widget.getAttribute("data-page-type")) {
        slot.setAttribute("data-page-type", widget.getAttribute("data-page-type"));
      }
      widget.appendChild(slot);
      slots.push(slot);
    });
    return slots;
  }
  function displayContext(slots) {
    var page = cfg.page || {};
    var pageType = page.pageType || "";
    if (!pageType) {
      slots.some(function(slot) {
        pageType = slot.getAttribute("data-page-type") || "";
        return !!pageType;
      });
    }
    var language = auctionLanguage();
    if (!pageType || !language) {
      return null;
    }
    var context = { pageType: pageType, language: language };
    if (pageType === "SEARCH") {
      context.searchQuery = String(page.searchQuery || "").trim().slice(0, 255);
      return context.searchQuery ? context : null;
    }
    if (pageType === "CATEGORY" || pageType === "PRODUCT_DETAIL") {
      context.category = page.category || [];
      return context.category.length ? context : null;
    }
    return context;
  }
  function renderDisplay() {
    var slots = displaySlots();
    if (!slots.length) {
      return;
    }
    var context = displayContext(slots);
    if (!context) {
      slots.forEach(function(slot) {
        slot.remove();
      });
      return;
    }
    var units = {};
    slots.forEach(function(slot) {
      units[slot.getAttribute("data-ad-unit")] = { auth: slot.getAttribute("data-auth"), type: slot.getAttribute("data-type") };
    });
    loadLoader().then(function() {
      window.__iriosMagentoDisplay = new window.IriosLoader(Object.assign(adUser(context.pageType), context, {
        adUnits: Object.keys(units).map(function(id) {
          return { id: Number(id), auth: units[id].auth, type: units[id].type };
        })
      }));
      slots.forEach(function(slot) {
        var script = document.createElement("script");
        if (state.cspNonce) {
          script.setAttribute("nonce", state.cspNonce);
        }
        script.text = "window.__iriosMagentoDisplay && window.__iriosMagentoDisplay.render(" + Number(slot.getAttribute("data-ad-unit")) + ");";
        slot.appendChild(script);
        labelDisplay(slot);
      });
    }).catch(function() {
      slots.forEach(function(slot) {
        slot.remove();
      });
    });
  }
  function labelDisplay(slot) {
    var loader = window.__iriosMagentoDisplay;
    if (!loader || typeof loader.getAds !== "function") {
      return;
    }
    loader.getAds(Number(slot.getAttribute("data-ad-unit"))).then(function(ads) {
      if (!ads || !ads.length) {
        var holder = slot.closest(".irios-banner-grid-item");
        (holder || slot).remove();
        return;
      }
      if (slot.querySelector(".irios-sponsored-label")) {
        return;
      }
      var label = document.createElement("span");
      label.className = "irios-sponsored-label";
      label.textContent = cfg.sponsored && cfg.sponsored.label || cfg.sponsoredLabel || "Sponsored";
      label.style.cssText = "display:block;white-space:nowrap;text-align:right;font-size:11px;opacity:0.7;margin:0 0 0.25em;box-sizing:border-box;max-width:100%;";
      var creative = ads[0].banner || ads[0].video || {};
      if (Number(creative.width)) {
        label.style.width = Number(creative.width) + "px";
      }
      label.appendChild(adInfoButton(ads[0]));
      slot.insertBefore(label, slot.firstChild);
      slot.style.margin = slot.closest(".irios-banner-grid-item") ? "1em 0" : "1.5em 0";
      fitLabelToCreative(slot, label);
    }, function() {
    });
  }
  function fitLabelToCreative(slot, label) {
    var box = null;
    var fit = function() {
      box = box || Array.prototype.find.call(slot.children, function(el) {
        return el !== label && el.tagName !== "SCRIPT" && el.offsetWidth > 0;
      });
      if (!box) {
        return false;
      }
      var natural = Math.max(box.offsetWidth, box.scrollWidth);
      var room = slot.clientWidth;
      var scale = room > 0 && natural > room ? room / natural : 1;
      box.style.alignSelf = scale < 1 ? "flex-start" : "";
      box.style.transformOrigin = scale < 1 ? "top left" : "";
      box.style.transform = scale < 1 ? "scale(" + scale + ")" : "";
      box.style.marginBottom = scale < 1 ? -Math.round(box.offsetHeight * (1 - scale)) + "px" : "";
      label.style.width = Math.round(natural * scale) + "px";
      if (window.ResizeObserver && !slot.__iriosResize) {
        slot.__iriosResize = new window.ResizeObserver(fit);
        slot.__iriosResize.observe(slot);
        slot.__iriosResize.observe(box);
      }
      return true;
    };
    if (fit() || !window.MutationObserver) {
      return;
    }
    var observer = new window.MutationObserver(function() {
      if (fit()) {
        observer.disconnect();
      }
    });
    observer.observe(slot, { childList: true, subtree: true });
    window.setTimeout(function() {
      observer.disconnect();
    }, 1e4);
  }

  // src/view/frontend/web/js/src/context.mjs
  function fetchContext() {
    var early = state.earlyContext;
    state.earlyContext = null;
    if (early) {
      return early.then(fromSections, function() {
        return fromSections(null);
      });
    }
    if (!window.fetch || !cfg.urls || !cfg.urls.context) {
      return Promise.resolve({ consent: cfg.consentMode === "always", uids: [], unknown: true });
    }
    return window.fetch(cfg.urls.context, {
      credentials: "same-origin",
      headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }
    }).then(function(r) {
      return r.ok ? r.json() : {};
    }).then(fromSections).catch(function() {
      return fromSections(null);
    });
  }
  function fromSections(sections) {
    return sections && sections.irios || { consent: false, uids: [], unknown: true };
  }
  function refresh() {
    return fetchContext().then(apply);
  }
  function apply(context) {
    var consent = !!(context && context.consent);
    var answered = !(context && context.unknown);
    if (context && typeof context.cspNonce === "string") {
      state.cspNonce = context.cspNonce;
    }
    state.uids = consent && Array.isArray(context.uids) ? context.uids : [];
    if (consent && !state.consent) {
      start();
    } else if (!consent && state.consent) {
      stop(answered);
    } else if (!consent && answered && hasBrowserId()) {
      revoke();
    }
    state.consent = consent;
    var first = !state.ready;
    state.ready = true;
    if (!consent) {
      state.queue = [];
    } else {
      if (!state.pageEventsSent) {
        state.pageEventsSent = true;
        pageEvents().forEach(track);
        safe(pushOnPage);
      }
      pendingEvents(context.events);
    }
    flush();
    if (first) {
      safe(renderSearchAds);
      safe(renderDisplay);
      readyCallbacks.splice(0).forEach(function(fn) {
        safe(fn);
      });
    }
    return state;
  }
  function safe(fn) {
    try {
      fn(state);
    } catch (e) {
    }
  }

  // src/view/frontend/web/js/src/consent.mjs
  function setConsent(granted) {
    if (storeConsent(granted)) {
      refresh();
    }
  }
  function storeConsent(granted) {
    if (cfg.consentMode !== "external") {
      return false;
    }
    var secure = window.location.protocol === "https:" ? "; Secure" : "";
    document.cookie = cfg.consentCookie + "=" + (granted ? "1" : "0") + "; Max-Age=31536000; path=/; SameSite=Lax" + secure;
    return true;
  }
  function earlyContext() {
    var early = window.IriosMagento;
    return early && early._queued === true && early._context && typeof early._context.then === "function" ? early._context : null;
  }
  function earlyCalls() {
    var early = window.IriosMagento;
    return early && early._queued === true && Array.isArray(early._queue) ? early._queue.slice() : [];
  }
  if (cfg.consentMode === "cookie_restriction" && document.cookie.indexOf("user_allowed_save_cookie=") === -1) {
    watch = window.setInterval(function() {
      if (document.cookie.indexOf("user_allowed_save_cookie=") !== -1) {
        window.clearInterval(watch);
        refresh();
      }
    }, 1e3);
  }
  var watch;
  var gcm = { layer: null, read: 0, defaults: {}, updates: {}, updated: false };
  var SIGNALS = ["ad_storage", "ad_user_data", "ad_personalization"];
  function consentCommand(entry) {
    if (!entry || typeof entry !== "object" || entry[0] !== "consent") {
      return null;
    }
    var type = entry[1];
    var params = entry[2];
    return (type === "default" || type === "update") && params && typeof params === "object" ? [type, params] : null;
  }
  function readConsentMode() {
    var layer = window.dataLayer;
    if (!Array.isArray(layer)) {
      return false;
    }
    if (layer !== gcm.layer) {
      gcm.layer = layer;
      gcm.read = 0;
    }
    var read = false;
    for (; gcm.read < layer.length; gcm.read++) {
      var command = consentCommand(layer[gcm.read]);
      if (!command) {
        continue;
      }
      read = true;
      SIGNALS.forEach(function(signal) {
        var value = command[1][signal];
        if (value !== "granted" && value !== "denied") {
          return;
        }
        if (command[0] === "update") {
          gcm.updates[signal] = value;
          gcm.updated = true;
        } else if (gcm.defaults[signal] !== "denied") {
          gcm.defaults[signal] = value;
        }
      });
    }
    return read;
  }
  function consentModeAnswer() {
    var merged = {};
    SIGNALS.forEach(function(signal) {
      merged[signal] = gcm.updates[signal] || gcm.defaults[signal];
    });
    if (!merged.ad_storage) {
      return null;
    }
    return merged.ad_storage === "granted" && merged.ad_user_data !== "denied" && merged.ad_personalization !== "denied";
  }
  function storedConsent() {
    var match = new RegExp("(?:^|;\\s*)" + cfg.consentCookie + "=([^;]*)").exec(document.cookie);
    return match ? match[1] : null;
  }
  function applyConsentMode() {
    if (cfg.consentMode !== "google_consent_mode" || !readConsentMode()) {
      return false;
    }
    var answer = consentModeAnswer();
    var stored2 = storedConsent();
    if (answer === null || !gcm.updated && (answer === false || stored2 === "1" || stored2 === "0")) {
      return false;
    }
    var value = answer ? "1" : "0";
    if (stored2 === value) {
      return false;
    }
    var secure = window.location.protocol === "https:" ? "; Secure" : "";
    document.cookie = cfg.consentCookie + "=" + value + "; Max-Age=31536000; path=/; SameSite=Lax" + secure;
    return true;
  }
  if (cfg && cfg.consentMode === "google_consent_mode") {
    window.setInterval(function() {
      var changed = applyConsentMode();
      var stored2 = storedConsent();
      var elsewhere = seen !== void 0 && stored2 !== seen;
      seen = stored2;
      if (changed || elsewhere) {
        refresh();
      }
    }, 1e3);
  }
  var seen;

  // src/view/frontend/web/js/src/live-search.mjs
  var live = { ads: {}, typedInput: null, timer: null, prefetch: null };
  var LIVE_HOLD_MS = 600;
  var SEARCH_INPUT = 'input[name="q"], input[type="search"]';
  var LIVE_DROPDOWN = '#search_autocomplete, [class*="autocomplete"], [class*="suggest"], [class*="search-result"], [class*="quick-search"]';
  function liveUnits() {
    return cfg.sponsored && cfg.sponsored.liveSearch;
  }
  function liveSearchEnabled() {
    return !!liveUnits() && state.ready;
  }
  function takeLiveAds(term) {
    var pending2 = live.ads[term] || requestAds(liveUnits(), "SEARCH_BAR", term, "data").catch(function() {
      return null;
    });
    delete live.ads[term];
    return pending2;
  }
  function isSearchInput(el) {
    return el instanceof Element && el.matches(SEARCH_INPUT);
  }
  function normalizeUrl(url) {
    try {
      var u = new URL(url, window.location.href);
      return (u.host + u.pathname).replace(/\/+$/, "");
    } catch (e) {
      return "";
    }
  }
  function isProductLink(a) {
    try {
      var u = new URL(a.href, window.location.href);
      var suffix = cfg.productUrlSuffix || ".html";
      return u.host === window.location.host && (/\/catalog\/product\/view\//.test(u.pathname) || suffix && u.pathname.slice(-suffix.length) === suffix);
    } catch (e) {
      return false;
    }
  }
  function itemOf(container, el) {
    while (el && el.parentElement !== container) {
      el = el.parentElement;
    }
    return el;
  }
  function cloneRow(template, templateUrl, card) {
    var row = template.cloneNode(true);
    row.classList.add("irios-sponsored");
    row.removeAttribute("id");
    row.style.display = "";
    var title = "";
    Array.prototype.forEach.call(template.querySelectorAll("a[href]"), function(a) {
      if (normalizeUrl(a.href) !== templateUrl) {
        return;
      }
      [a].concat(Array.prototype.slice.call(a.querySelectorAll("*"))).forEach(function(el) {
        var text = el.children.length ? "" : el.textContent.trim();
        if (text.length > title.length && !el.closest('[class*="price"]')) {
          title = text;
        }
      });
    });
    Array.prototype.forEach.call(row.querySelectorAll("a[href]"), function(a) {
      if (normalizeUrl(a.href) === templateUrl) {
        a.setAttribute("href", card.link);
      }
    });
    var img = row.querySelector("img");
    if (img && card.image) {
      img.setAttribute("src", card.image);
      img.removeAttribute("srcset");
      img.setAttribute("alt", card.title);
    }
    Array.prototype.forEach.call(row.querySelectorAll("*"), function(el) {
      if (title && !el.children.length && el.textContent.trim() === title) {
        el.textContent = card.title;
      }
    });
    var price = row.querySelector('[class*="price"]');
    if (price) {
      price.innerHTML = card.priceHtml || "";
    }
    return row;
  }
  document.addEventListener("input", function(e) {
    if (!current() || !isSearchInput(e.target) || !liveSearchEnabled()) {
      return;
    }
    live.typedInput = e.target;
    var term = e.target.value.trim();
    window.clearTimeout(live.prefetch);
    if (term) {
      live.prefetch = window.setTimeout(function() {
        live.ads = {};
        live.ads[term] = requestAds(liveUnits(), "SEARCH_BAR", term, "data").catch(function() {
          return null;
        });
      }, 250);
    }
  }, true);
  function scanLiveSearch() {
    var input = live.typedInput;
    var term = input ? input.value.trim() : "";
    if (!term || !liveSearchEnabled()) {
      return;
    }
    var form = input.closest("form") || document;
    var links = Array.prototype.filter.call(document.querySelectorAll("a[href]"), function(a) {
      return isProductLink(a) && a.offsetParent !== null && !a.closest(".irios-sponsored, [data-irios-ads]") && (form.contains(a) || a.closest(LIVE_DROPDOWN));
    });
    if (!links.length) {
      return;
    }
    var container = links[0].parentElement;
    var other = links.find(function(a) {
      return normalizeUrl(a.href) !== normalizeUrl(links[0].href);
    });
    if (other) {
      while (container && !container.contains(other)) {
        container = container.parentElement;
      }
    } else {
      var node = links[0];
      while (node.parentElement && node.parentElement.children.length < 2) {
        node = node.parentElement;
      }
      container = node.parentElement;
    }
    var template = container && itemOf(container, links[0]);
    if (!container || !template || container.getAttribute("data-irios-live-term") === term && container.__iriosRow && container.__iriosRow.parentElement === container) {
      return;
    }
    container.setAttribute("data-irios-live-term", term);
    Array.prototype.forEach.call(container.querySelectorAll(":scope > .irios-sponsored"), function(el) {
      el.remove();
    });
    Array.prototype.forEach.call(container.querySelectorAll(":scope > [data-irios-hidden]"), function(el) {
      el.style.display = "";
      el.removeAttribute("data-irios-hidden");
    });
    container.__iriosRow = template;
    var templateUrl = normalizeUrl(links[0].href);
    container.style.transition = "none";
    container.style.opacity = "0";
    var release = function() {
      container.style.transition = "opacity .15s ease-in";
      container.style.opacity = "";
    };
    var hold = window.setTimeout(release, LIVE_HOLD_MS);
    takeLiveAds(term).then(function(result) {
      window.clearTimeout(hold);
      if (!result || container.getAttribute("data-irios-live-term") !== term || container.__iriosRow !== template || !container.isConnected) {
        return;
      }
      var card = result.cards.find(function(c) {
        return String(c.id) === String(nativeOf(result.placements[0].response).product.id);
      });
      if (!card || !card.link) {
        return;
      }
      Array.prototype.forEach.call(container.children, function(row2) {
        var link = row2.querySelector("a[href]");
        if (link && normalizeUrl(link.href) === normalizeUrl(card.link)) {
          row2.style.display = "none";
          row2.setAttribute("data-irios-hidden", "1");
        }
      });
      var row = cloneRow(template, templateUrl, card);
      placeAt(container, row, 1);
      addLabel(row, result.placements[0].response);
      trackAd(row, result.placements[0].response, "SEARCH_BAR");
    }).catch(function() {
    }).then(release);
  }
  if (window.MutationObserver && cfg.sponsored && cfg.sponsored.liveSearch) {
    new window.MutationObserver(function() {
      if (current()) {
        window.clearTimeout(live.timer);
        live.timer = window.setTimeout(scanLiveSearch, 50);
      }
    }).observe(document.body, { childList: true, subtree: true });
  }

  // src/view/frontend/web/js/src/index.mjs
  if (shouldRun()) {
    early = earlyCalls();
    changed = false;
    try {
      changed = applyConsentMode();
    } catch (e) {
    }
    state.earlyContext = changed || early.some(function(call) {
      return call && call[0] === "setConsent";
    }) ? null : earlyContext();
    window.IriosMagento = {
      setConsent: setConsent,
      /** Sends a custom event ({id, value} or {id, products}); only with consent */
      track: track,
      /** Runs fn(state) once consent and uids are known */
      onReady: function(fn) {
        if (state.ready) {
          safe(fn);
        } else {
          readyCallbacks.push(fn);
        }
      },
      // Used by the other parts of this file (events, ads, display, push) and by the tests
      _internal: {
        cfg: cfg,
        state: state,
        adUser: adUser,
        loadLoader: loadLoader,
        sessionId: sessionId,
        refresh: refresh,
        renderSearchAds: renderSearchAds,
        scanLiveSearch: scanLiveSearch,
        renderDisplay: renderDisplay
      }
    };
    setApi(window.IriosMagento);
    early.forEach(function(call) {
      if (call && call[0] === "setConsent") {
        storeConsent(call[1] && call[1][0]);
      }
    });
    early.forEach(function(call) {
      var fn = call && (call[0] === "track" || call[0] === "onReady") && window.IriosMagento[call[0]];
      if (fn) {
        try {
          fn.apply(null, call[1] || []);
        } catch (e) {
        }
      }
    });
    try {
      sponsored = (cfg.page || {}).pageType === "SEARCH" && cfg.sponsored && cfg.sponsored.units && cfg.sponsored.units.length;
      if (sponsored || pageHasDisplay()) {
        loadLoader().catch(function() {
        });
      }
    } catch (e) {
    }
    refresh();
  }
  var early;
  var changed;
  var sponsored;
})();
