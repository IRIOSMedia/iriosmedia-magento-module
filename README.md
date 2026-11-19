# IRIOS Media for Magento

Magento 2 module that connects a Magento Open Source / Adobe Commerce store with IRIOS Media, the retail media
network: shopper events, Sponsored Products, display ads (image and video) and push notifications.

> **Status: in development.** It has the configuration (Stores → Configuration → IRIOS Media), the page type of
> every page, consent, the shopper events, the IRIOS uid on the orders, the API for the sync service, Sponsored
> Products, Display and push notifications. Next: end-to-end tests, compatibility and the first release (see
> CHANGELOG).

## Setup checklist

1. **Get from IRIOS Media**, per IRIOS Media store: the IRIOS Media domain, the Store ID and the ad unit ID and auth
   of every ad unit (Sponsored Products, Display, push).
2. **Install** the module ([Installation](#installation)).
3. **General** (Stores → Configuration → IRIOS Media → General): Enable, IRIOS Media domain, Store ID, Consent
   ([Configuration reference](#configuration-reference)). With store views tied to different IRIOS Media stores, set
   them per store view.
4. **Consent**: with "Magento cookie restriction notice", turn Cookie Restriction Mode on; with an external consent
   platform, make it call `window.IriosMagento.setConsent()` ([Consent](#consent)).
5. **Sensitive categories**, if the store sells health products ([Sensitive categories](#sensitive-categories)).
6. **Sponsored Products**, **Display** and **Push Notifications**: enable each one and fill in its ad units.
7. **Push**: check that `https://<store>/irios-sw.js` answers JavaScript with no redirect and give IRIOS Media that
   path, `/irios-sw.js`, with the leading slash ([Push notifications](#push-notifications)).
8. **Sync service**: create the Magento integration and send IRIOS Media its access token
   ([Purchases and customers](#purchases-and-customers-irios-media-sync-service)).
9. **Flush the cache** (`bin/magento cache:flush`, and Varnish or the CDN) and check the storefront
   ([Verification and troubleshooting](#verification-and-troubleshooting)).

## Installation

```bash
composer require iriosmedia/module-irios-media   # once published on Packagist
bin/magento module:enable Irios_Media
bin/magento setup:upgrade
# In production mode (bin/magento deploy:mode:show), also:
bin/magento setup:di:compile
bin/magento setup:static-content:deploy <locales, e.g. en_US es_ES>
bin/magento cache:flush
```

Or with the release zip (`iriosmedia-module-irios-media-<version>.zip`), as a Composer artifact repository: put it in a
folder, `composer config repositories.irios-media artifact <folder>` and `composer require
iriosmedia/module-irios-media:<version>`; or unzipped in `app/code/Irios/Media`. Then the same `bin/magento`
commands.

The module adds one table of its own (`irios_media_order`, created by `setup:upgrade`), an admin section, a widget, a
REST API for the sync service, a cron job (`irios_media_check_for_updates`, so Magento's cron must be running) and the
storefront script `Irios_Media::js/irios.js`. Until it is enabled and configured it changes nothing on the
storefront.

### Compatibility

| | |
|---|---|
| Magento | Magento Open Source and Adobe Commerce 2.4.6 – 2.4.8 (tested end to end on 2.4.8-p5) |
| PHP | 8.2, 8.3, 8.4 (every file linted with each one; the Docker store runs 8.3) |
| Themes | Luma and themes based on it (tested end to end in a store); Hyvä and custom themes (see below) |
| CSP | Report-only and restrict mode (the scripts that render the ads carry the page's nonce, Magento 2.4.7+) |
| Code | Magento Coding Standard: no errors at severity 10 |

### Configuration reference

Stores → Settings → Configuration → **IRIOS Media** (its own tab) → **IRIOS Media**. The admin role needs the
"Stores → Settings → Configuration → IRIOS Media" resource. Every setting is per store view (Default Config, website or
store view, picked with the scope switcher at the top left) except "Sensitive categories", which is only shown in
Default Config. Without Enable, the domain and the Store ID, the store stays exactly as without the module.

| Group → setting | Config path (`irios_media/…`) | Default | What it is, and where the value comes from |
|---|---|---|---|
| General → Version | – | – | Installed version (read only) |
| General → Enable IRIOS Media | `general/enabled` | No | Master switch: events, ads and push |
| General → IRIOS Media domain | `general/js_domain` | – | Given by IRIOS Media, e.g. `yourstore.iriosmedia.online`. Saved without `https://` or trailing slash; an invalid one is not saved |
| General → Store ID | `general/store_id` | – | Given by IRIOS Media: numeric id of the IRIOS Media store |
| General → Consent | `general/consent_mode` | Magento cookie restriction notice | How consent is known ([Consent](#consent)) |
| Sensitive Categories → Sensitive categories | `sensitive/categories` | none | Categories chosen by the merchant (Default Config only) |
| Sensitive Categories → Treat all searches as sensitive | `sensitive/searches` | No | See [Sensitive categories](#sensitive-categories) |
| Sponsored Products → Enable | `sponsored/enabled` | No | |
| Sponsored Products → Search results positions | `sponsored/slots` | – | One row per position of the results grid (1–50): **Position**, **Ad unit ID** and **Auth** of a Sponsored Products ad unit given by IRIOS Media. An ad unit can fill several positions |
| Sponsored Products → Sponsored label | `sponsored/label` | "Sponsored", translated | Text of the ad label |
| Display → Enable | `display/enabled` | No | |
| Display → Placements | `display/list` | – | One row per placement: **Tag** (your own name: lowercase letters, numbers, `-`, `_`), **Format** (Image or Video, as the ad unit in IRIOS Media), **Device** (All, Desktop from 768 px, Mobile), **Ad unit ID** and **Auth** (given by IRIOS Media), **Position** ([Display](#display-image-and-video); "Manual only" for the widget) |
| Display → Grid: after product | `display/in_grid_after` | 6 | For "Category: in grid" |
| Push Notifications → Enable | `push/enabled` | No | |
| Push Notifications → Ad unit ID, Ad unit auth | `push/ad_unit`, `push/auth` | – | The push ad unit, given by IRIOS Media. Push stays off without both |
| Push Notifications → When to ask for permission | `push/trigger` | After a purchase | Or "After a number of pages" |
| Push Notifications → Number of pages | `push/after_pages` | 2 | With "After a number of pages" |
| Push Notifications → Ask again after (days) | `push/repeat_days` | 30 | 0: on every visit |

The tables are validated when saved, also with `bin/magento config:set` (a wrong row is reported and not saved).
The settings are written into the page HTML, so after changing them flush the cache (Full Page Cache and, if used,
Varnish or the CDN).

The catalog, customers and purchases are not sent by the module: the IRIOS Media sync service reads them with the
Magento REST API and is the only one that sends them to IRIOS Media.

### Themes other than Luma

The module is a plain script with no RequireJS, Knockout or Alpine of its own, so it runs on a Hyvä storefront: that
much is covered by tests (`test/js/hyva.test.mjs`) that mount a page with neither jQuery nor RequireJS, with Alpine
driving it and Hyvä's private content reload, and check that the ads are placed, labelled and tracked and that the
events are sent. How the ads look depends on each theme's CSS, so check them on your own storefront.

To place the ads, the module has to find certain parts of your pages: the product listing, each product in it, the
toolbar with sorting and pagination, the sidebar, the product tabs and the related products. It finds them by their
CSS class, and out of the box it looks for the ones Luma uses. **If your theme is Luma or based on it, you don't need
to do anything here.** If it can't find a part, that ad simply isn't shown: the store keeps working as usual.

If your theme names those parts differently, you have two ways to fix it, and you can combine them.

**Option 1: tell the module what your theme calls each part.** This is done in your theme's `di.xml`, without waiting
for a new version of the module. You only give the parts that are different; the rest keep the default
(`src/Model/Selectors.php`):

```xml
<type name="Irios\Media\Model\Selectors">
    <arguments>
        <argument name="selectors" xsi:type="array">
            <item name="item" xsi:type="string">.my-product-card</item>
            <item name="sidebar" xsi:type="string">.page-sidebar</item>
        </argument>
    </arguments>
</type>
```

What each name is for:

- `grid` and `item`: Sponsored Products are inserted *inside* the search results, so the module needs to know where
  the listing is and what a product in it looks like. Display placements in or around the listing use them too.
- `listingControls`, `sidebar`, `productTabs` and `related`: only the other automatic Display positions.

To find a selector, open the page in your browser, right-click the part and choose *Inspect*. Look for a class or an
id that only that part has, for example `.my-product-card`. You can check it in the browser console with
`document.querySelectorAll('.my-product-card')`: it should find exactly that part (for `item`, one per product).

**Option 2: place the Display ads by hand.** Display ads don't need the automatic positions. Set the placement's
position to *Manual only* and put the **IRIOS Media Display** widget wherever you want it
([Display](#display-image-and-video)). Then `listingControls`, `sidebar`, `productTabs` and `related` are not needed.
This doesn't work for Sponsored Products: they have to go inside the search results, so for them option 1 is the only
one.

What is kept hidden while the ads are placed, so the results are not seen jumping, is Luma's too. A theme overrides
the `results_selector` argument of the `irios.media.anti.flicker` block in its own `catalogsearch_result_index.xml`;
empty means nothing is hidden and the ads simply appear when they arrive.

The script is added by the layout (`default.xml`, before the end of the body) and reads the shopper's state on each
page from Magento's private content endpoint (`customer/section/load/?sections=irios`), so a theme must keep Magento's
layouts and that endpoint (Luma and Hyvä do). Headless storefronts (PWA Studio and the like) do not render the
Magento layout, so the storefront part does not run there.

### Consent

| Mode | |
|---|---|
| Magento cookie restriction notice | Magento's own notice (General → Web → Default Cookie Settings → Cookie Restriction Mode must be on; if it is off nobody is asked, so there is no consent) |
| External consent platform | Cookiebot, OneTrust, Amasty… call `window.IriosMagento.setConsent(true \| false)` when the shopper decides |
| Always | Consent handled elsewhere |

With the cookie restriction notice, the shopper's "Allow Cookies" is picked up on the same page, with no reload.

With an external platform, `setConsent()` stores the answer in the `irios_consent` cookie (one year), which the
server reads too (consent on the order). `window.IriosMagento` exists once the module's deferred script has run, so
call it from the platform's "consent given / changed" callback, guarded:

```js
function iriosConsent(granted) {
    var set = function () { window.IriosMagento && window.IriosMagento.setConsent(granted); };
    window.IriosMagento ? set() : document.addEventListener('DOMContentLoaded', set);
}
// e.g. in the platform's callback: iriosConsent(<true if the shopper accepted advertising / marketing>);
```

Without consent there is no tracker and nothing identifies the shopper; ads, if any, are contextual.

### Page type

| Magento page | `pageType` |
|---|---|
| Home | `HOMEPAGE` |
| Search results | `SEARCH`, with the search |
| Category | `CATEGORY`, with the category path |
| Product | `PRODUCT_DETAIL`, with its deepest category |
| Cart and checkout | `CHECKOUT` |
| Order success | `CONFIRMATION` |

Other pages get the type their Display widget sets. A page without a type, or without the category or search its type
requires, requests no ads. In IRIOS Media, the store must have those page types associated.

### Events

With consent, the store sends IRIOS Media:

| Event | When |
|---|---|
| `page-view` | Every page |
| `category-view` | Category page, with the category path |
| `search` | Search results, with the search |
| `product-view` | Product page (a configurable product counts as its first variant in stock) and each variant chosen (swatches or dropdowns) |
| `add-to-cart`, `remove-from-cart` | Adding, removing or changing the quantity of a cart line, wherever it happens (product page, cart, mini cart): the difference |
| `cart-view` | Cart page, with its lines |
| `checkout-step` | Checkout |

Products are identified by their entity ID (the simple product of a configurable). Logged-in customers are identified
with their customer ID (`CRM`) and the SHA-256 of their email and of the phone of their default billing address in
E.164. Custom events: `window.IriosMagento.track({id, value})`.

### Sensitive categories

What a shopper looks at or buys in a health category (pharmacy, medical devices, intimate care…) may reveal their
health, which the GDPR (art. 9) treats as a special category of data; the Digital Services Act (art. 26.3) does not
allow ads based on profiles built with it. Stores → Configuration → IRIOS Media → **Sensitive Categories**:

- **Sensitive categories** (Default Config scope, the same for every store view, as categories are global): the whole
  tree of every root catalog. A category covers all its subcategories, also the ones created later (a category is
  sensitive if its path contains a marked one). A product is sensitive if any of its categories is; a variant, also
  if its configurable is.
- **Treat all searches as sensitive** (per store view, off by default): a search is free text and can reveal a
  condition from any page.

With something sensitive, nothing of it is tied to the shopper:

| | |
|---|---|
| Category or product page of a sensitive category (and, with sensitive searches, the search results) | No events at all (`page-view`, `category-view`, `product-view`, `search`, custom ones). The ads are still shown, requested without identifiers, exactly as without consent |
| A sensitive variant chosen on a product page | No `product-view` |
| Cart events (`add-to-cart`, `remove-from-cart`, `cart-view`) | Without the sensitive products; nothing if none is left. Filtered in the store before they reach the browser |
| Live search, with sensitive searches | Its ad is requested without identifiers |
| Push notifications | The permission is not asked on a sensitive page (it waits for the next page) |
| Checkout steps | Sent: they carry no product and no category |
| Sync API (`irios-media/orders`) | Orders with any sensitive product are left out (`orders/:id` answers not found), so the purchase never reaches IRIOS Media. A page of the list may then hold fewer orders than the limit; follow `next_cursor` as usual. Customers and the catalog are not affected |

What cannot be checked counts as sensitive: a product that no longer exists (an order line of a deleted product), a
category page whose category cannot be read, a catalog that cannot be read. Whether a page is sensitive is catalog
data, the same for every visitor, so pages stay cacheable (Full Page Cache, Varnish). The storefront cannot check the
products of a custom event sent from a page that is not sensitive (it only knows the page's own variants): do not send
products of sensitive categories with `window.IriosMagento.track()`.

### Sponsored Products

- **Search results:** one auction (`SEARCH`) with every ad unit of "Search results positions", each one asking for as
  many ads as it has positions. Each ad is the theme's own listing item (rendered by the search results list block of
  the theme, `GET /irios/ads/cards`), so it looks and works like an organic result (price, swatches, add to cart),
  with the "Sponsored" label and an ⓘ button that opens "About this ad" (EU Digital Services Act, art. 26). An ad
  for a variant shows its configurable; the organic result of the same product is hidden; products that are not
  enabled and visible in the store view are not shown. A search with no results shows its sponsored products before
  the notice. The results wait for the ads for at most 1.5 s (CSS only), so they do not jump.
- **Live search** (`SEARCH_BAR`): at most one ad, at the top, when the store's search dropdown lists products (theme
  or extension). Luma's and Hyvä's own dropdown suggests search terms only: nothing is shown there. The auction
  starts 250 ms after the shopper stops typing.
- Load, viewability and clicks on the links to the product page are tracked with the IRIOS tracker. Without consent
  the ads are contextual (no identifiers).

### Display (Image and Video)

Each placement of "Display (Image and Video)" has a tag, a format (image or video, as its ad unit in IRIOS Media), a
device (all, desktop from 768 px wide, or mobile), its ad unit and, optionally, an automatic position:

| Position | Where |
|---|---|
| Category: sidebar | End of the category sidebar (Luma: below the layered navigation). Desktop only: on phones the sidebar is far below the products |
| Category: top | Right above the products, after the top toolbar (count and sorting) |
| Category: in grid | Inside the product grid, after product N ("Grid: after product", 6 by default), the full width of the grid |
| Category: bottom | After the products, their toolbar and pagination |
| Product: description | Before the product details tabs |
| Product: related | Before the related (or upsell) products |

Any placement can also be placed by hand with the **IRIOS Media Display** widget (Content → Widgets, or the widget
button of the CMS editor) by its tag, on the home page, CMS pages or blocks. On pages the module does not classify
(CMS pages…) the widget's **Page type** goes to IRIOS Media; without it, no ads are requested there.

One auction with every ad unit of the page, with the page type and its category or search. The IRIOS loader renders
an image or a video player depending on the ad unit type; a placement without an ad leaves no gap. Each ad has the
"Sponsored" label and "About this ad". With Content Security Policy in restrict mode on the storefront, the script
that renders each ad carries the page's CSP nonce (Magento 2.4.7+).

### Push notifications

With consent, the shoppers can subscribe to brand notifications. The browser asks for permission at the moment set in
"When to ask for permission": **after a purchase** (the order success page, by default) or **after a number of pages**
of the visit; at most once per visit and, if the shopper does not answer, not again until "Ask again after (days)"
(0: on every visit). If the browser blocks it, nothing is asked. Withdrawing consent cancels the subscription.

The permission is never asked on a page of a [sensitive category](#sensitive-categories) (it waits for the next
page).

The module serves the service worker at the store root, **`/irios-sw.js`**: no file is written, a router of the
module answers that URL from Magento (`Controller/Router.php`), with `Content-Type: application/javascript`,
`Service-Worker-Allowed` (so it covers the whole store) and `Cache-Control: no-cache`. It answers 404 until General
and Push Notifications are set up (enabled, with ad unit ID and auth) for that store view. With the store code in the
URL (Stores → Configuration → General → Web → Url Options), each store view has its own: `/<store code>/irios-sw.js`.
It only shows the IRIOS Media notifications and opens their link; it caches nothing and intercepts no request.
Service workers need HTTPS (or `localhost`).

**Give IRIOS Media that exact path, with the leading slash** (`/irios-sw.js`, or `/<store code>/irios-sw.js`), to be
set as the service worker of your store in IRIOS Media. A name without the slash (`irios-sw.js`) is resolved against
each page's URL and breaks on every page that is not at the root.

Web server and caches: the URL must reach Magento's `index.php` and come back directly, as JavaScript.

- nginx with Magento's `nginx.conf.sample`, and Apache with Magento's `.htaccess`, send it to Magento as they are. A
  custom nginx rule that serves every `*.js` as a static file (`location ~* \.js$ { try_files $uri =404; }` at server
  level) answers 404: exclude `/irios-sw.js` from it or let it fall through to `/index.php`.
- No redirect: browsers refuse a service worker whose URL redirects (http → https, `www`, trailing slash, store or
  language redirects, a CDN rule). Varnish with Magento's VCL respects the `no-cache`; a CDN (Fastly, Cloudflare…)
  that caches `.js` by extension must bypass this path or honour the origin headers.

Check: open `https://<store>/irios-sw.js` (or `curl -sI`): status 200 on that same URL (no 301/302), `Content-Type:
application/javascript` and the `Service-Worker-Allowed` header. In the browser, DevTools → Application → Service
Workers shows it registered after the prompt.

Testing tip: the prompt is shown at most once per visit and, if not answered, not again for "Ask again after (days)".
To see it again, reset the site's notification permission and delete the keys `irios_push_asked` (localStorage),
`irios_push_visit` and `irios_push_pages` (sessionStorage), or set "Ask again after (days)" to 0 and open a new tab.

### Purchases and customers (IRIOS Media sync service)

The module does not send purchases or customers: the IRIOS Media sync service reads them with the module's own REST
API and sends each purchase once. That API gives the shopper's identifiers **already hashed in the store** (SHA-256 of
the normalized email and of the phone in E.164, with the same rules as the storefront), so names, emails, phones,
addresses and IP addresses never leave Magento.

| Endpoint (`/rest/<store code>/V1/...`) | Returns |
|---|---|
| `GET irios-media/orders?updatedSince=&cursor=&limit=` | Paid orders (`processing`, `complete`) of the store view: number, dates, consent, amounts and lines (the variant of a configurable). Only with consent: the hashed identifiers, the IRIOS browser ID and the billing country, region and postcode. Never an order with a product of a [sensitive category](#sensitive-categories). |
| `GET irios-media/orders/:id` | One paid order (not found if it has a sensitive product) |
| `GET irios-media/customers?updatedSince=&cursor=&limit=` | Registered customers with at least one order placed with consent: customer ID, hashed identifiers and billing country, region and postcode |

Lists are ordered by update time and paginated with `next_cursor`. Magento wraps the response in a one-element list:
`[{"data": [...], "next_cursor": "..."}]`.

When an order is placed from the checkout, the module keeps whether there was consent and, with consent, the IRIOS
browser ID (irs1P cookie) in its own table `irios_media_order` (Magento core tables are not altered; the row is deleted
with the order).

**Integration for the sync service** (System → Extensions → Integrations), with only these resources:

- IRIOS Media sync API (hashed identifiers);
- Catalog → Inventory → Products and Categories; Stores → Settings → All Stores; Stores → Attributes → Product;
  and, with MSI, Catalog → Inventory → Sources.

It needs no access to Sales or Customers. Since Magento 2.4.4, enable Stores → Configuration → Services → OAuth →
Consumer Settings → **Allow OAuth Access Tokens to be used as standalone Bearer tokens**.

Step by step:

1. System → Extensions → Integrations → **Add New Integration**. Name: `IRIOS Media`; your admin password in "Your
   Password"; leave Callback URL and Identity link URL empty.
2. **API** tab → Resource Access: Custom, and tick only the resources above.
3. **Save**, then **Activate** → **Allow**. Magento shows four values; only the **Access Token** is needed.
4. Check it: `curl -H "Authorization: Bearer <access token>"
   "https://<store>/rest/<store code>/V1/irios-media/orders?limit=1"` answers `[{"data": [...], ...}]`. "The consumer
   isn't authorized" means the standalone Bearer setting above is off or a resource is missing.

**What to send IRIOS Media**, through a secure channel:

- the store's base URL and, for each IRIOS Media store, the Magento store view code it maps to;
- the integration's Access Token;
- the service worker path of each store view (`/irios-sw.js`, see [Push notifications](#push-notifications)).

Deleting the integration revokes the token; Reauthorize issues a new one, which must be sent again.

### Verification and troubleshooting

Check, on the storefront of each store view (with consent given):

1. The page source has `<script type="application/json" id="irios-config">` and a script `…/Irios_Media/js/irios.js`
   (or `irios.min.js`). Missing: the module is not enabled, or the domain or Store ID is empty for that store view,
   or the page comes from a cache filled before (flush it).
2. DevTools → Network: `customer/section/load/?sections=irios` (the shopper's consent and identifiers, never
   cached) and requests to the IRIOS Media domain (its scripts and the events).
3. `window.IriosMagento` exists in the console.
4. A search with sponsored products shows them with the "Sponsored" label; the Display placements of the category and
   product pages show their ads (a placement with no ad leaves no gap, so an empty campaign looks like no ads).
5. `https://<store>/irios-sw.js` answers JavaScript with no redirect ([Push notifications](#push-notifications)).

| Symptom | Cause |
|---|---|
| Nothing on the storefront after saving the settings | Full Page Cache, Varnish or the CDN still serve pages from before: flush them (`bin/magento cache:flush`, purge Varnish/CDN) |
| 404 for `irios.js` | Production mode without `setup:static-content:deploy` for that theme and locale after installing or updating |
| No events, contextual ads only | No consent: Cookie Restriction Mode off with "Magento cookie restriction notice", or the consent platform does not call `setConsent(true)`. Or a sensitive page |
| Consent not picked up, or the same state for every shopper | A CDN or proxy caching `customer/section/load` (Magento sends it as private, no-cache): bypass it, as for any Magento store |
| No ads on a page | That page type has no ad units in IRIOS Media, the page has no type (CMS page without a widget page type) or no campaign is running |
| Ads blocked in the console (CSP) | The module allows the IRIOS Media domain of each store view in `script-src`, `connect-src`, `img-src` and `frame-src` (no `csp_whitelist.xml`: it follows the configured domain). Another directive reported by the store's own policy needs that domain in a `csp_whitelist.xml` of the store's own module |
| `irios.js` changed or broken by a JS optimizer | Magento's JS merging, bundling and minification do not affect it (it is its own `<script defer>`, not a RequireJS module). Third-party "defer/move/inline JS" tools must leave it and the `irios-config` JSON block untouched |
| Push prompt never shown | Push not fully set up (ad unit ID and auth), no HTTPS, the browser blocked notifications, a sensitive page, or it was already asked ([testing tip](#push-notifications)) |
| Sync service gets "not authorized" | See the integration check in [Purchases and customers](#purchases-and-customers-irios-media-sync-service) |

### After changing a constructor

Magento compiles a factory per class into `generated/`, so adding or removing a constructor argument leaves the
store answering `Too few arguments to ...::__construct` until it is compiled again. In the Docker store:

```bash
docker compose exec -T -u www-data php bin/magento setup:di:compile
docker compose exec -T -u www-data php bin/magento cache:flush
```

In a real store, `bin/magento setup:upgrade` after the `composer update` does it.

### Storefront JS

It is written as modules in `src/view/frontend/web/js/src` and built into `src/view/frontend/web/js/irios.js`, which
is the file Magento serves and the one committed: one plain ES5 script, no RequireJS or Alpine, so it works with Luma
and Hyvä. Change a module, run the build, commit both; CI fails if the committed file is not what the sources build
to.

```bash
npm run build:js    # web/js/src → web/js/irios.js
npm run lint        # eslint over the modules and the tests
bin/coverage-js.sh  # coverage of that JS, instrumented before the eval the tests run it with
```

### Version and updates

Stores → Configuration → IRIOS Media → General → **Version** shows the installed version. The module checks the latest
release on GitHub twice a day, from Magento's cron and never from an admin page load, sending no store data. When
there is a newer one, it adds a notice to the admin notifications (the bell), once per version, with a link to its
release notes. To update:

```bash
composer update iriosmedia/module-irios-media
bin/magento setup:upgrade
```

The check can be turned off with `bin/magento config:set irios_media/general/check_updates 0`.

The module adds the IRIOS Media domain to the Content Security Policy (enforced by Magento on the checkout payment
pages).

## Local store (Docker)

Magento Open Source 2.4.8 with the Luma sample data: PHP-FPM 8.3, nginx, MariaDB 11.4, OpenSearch 2 and Valkey.
Development only.

1. Magento Marketplace access keys (free): sign in at https://commercemarketplace.adobe.com → My Profile →
   Access Keys → Create a new access key. Copy `auth.json.example` to `auth.json` and put the public key as
   `username` and the private key as `password`. `auth.json` is git-ignored.
2. Add `127.0.0.1 magento.test` to `/etc/hosts` (IRIOS Media checks the page domain, without a port).
3. Port 80 must be free (stop any other local store).
4. Run:

```bash
bin/setup-store.sh
```

The first run downloads Magento and its sample data and installs them (it takes a while). Then:

- Store: http://magento.test
- Admin: http://magento.test/admin (`admin` / `admin123`, two-factor authentication off)
- `docker compose exec -u www-data php bin/magento …` for Magento commands
- `docker compose --profile web stop` to stop it, `docker compose --profile web up -d` to start it again

The module source (`src/`) is mounted read-only in the store at `app/code/Irios/Media` and enabled by the setup.

Package: `bin/package.sh [version]` builds `dist/iriosmedia-module-irios-media-<version>.zip` with the version in its
`composer.json` (the source has none: Composer takes it from the git tag).

Release: run `bin/test.sh` and `e2e/run.sh`, rename "Unreleased" in `CHANGELOG.md` to `X.Y.Z - date`, then
`git tag vX.Y.Z && git push origin vX.Y.Z`. The Release workflow (`.github/workflows/release.yml`) lints the PHP on
8.2–8.4, runs the storefront JS tests, builds the zip and publishes the GitHub release with that version's notes.

Tests (store up):

- `bin/test.sh`: PHPUnit inside the store and vitest for the storefront JS (`npm install` first).
- `e2e/run.sh`: end to end with Playwright (in Docker) and an IRIOS Media simulator (`e2e/irios-stub.js`, served in
  place of the IRIOS scripts): page events, Sponsored Products in the search results (with "About this ad" and add
  to cart from the ad), Display on the category and product pages, and push (the service worker; in Firefox, which
  can treat the HTTP store as a secure origin). It saves the store's IRIOS Media settings, uses test ones and restores
  them afterwards.

## License

[GPL-2.0-or-later](LICENSE).
