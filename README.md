# IRIOS Media for Magento

This is a Magento 2 module that connects a Magento Open Source or Adobe Commerce store with IRIOS Media, a retail
media network. A retail media network lets brands advertise inside a retailer's online store. With this module, your
store can:

- send shopper events (what shoppers view, search and add to the cart) to IRIOS Media;
- show Sponsored Products, which are ads that look like normal products in the search results;
- show display ads, with an image or a video;
- offer push notifications from brands.

The module is covered by unit tests and by end-to-end tests in a Docker store ([Tests](#tests)). What each version
brings is in the [CHANGELOG](CHANGELOG.md).

## Setup checklist

This is the whole setup, in order. Each step links to the section that explains it in detail.

1. **Get your values from IRIOS Media.** For each IRIOS Media store, you need the IRIOS Media domain, the Store ID,
   and the ad unit ID and auth of every ad unit (Sponsored Products, Display, push). An *ad unit* is a space for ads
   that IRIOS Media creates for you; its ID and auth tell the module which ads to ask for.
2. **Install** the module ([Installation](#installation)).
3. **Fill in the General page** in the admin menu IRIOS Media → General: Enable IRIOS Media, IRIOS Media domain,
   Store ID and Consent ([Configuration reference](#configuration-reference)). If your store views are tied to
   different IRIOS Media stores, set these values for each store view. If you have one store view per language, see
   [Store views in several languages](#store-views-in-several-languages). If someone other than a full administrator
   does it, first give their admin role the IRIOS Media pages they need
   ([Who can change the settings](#who-can-change-the-settings)).
4. **Set up consent** ([Consent](#consent)):
   - If you use "Magento cookie restriction notice", turn Cookie Restriction Mode on.
   - If you use an external consent platform, make it call `window.IriosMagento.setConsent()`.
5. **Mark your sensitive categories**, if the store sells health products, in IRIOS Media → General → Privacy
   ([Sensitive categories](#sensitive-categories)).
6. **Turn on Sponsored Products, Display and Push Notifications.** Each one has its own page in the IRIOS Media menu:
   enable the ones you want and fill in their ad units.
7. **Check push notifications.** Open `https://<store>/irios-sw.js` and check that it answers JavaScript with no
   redirect. Then give IRIOS Media that path, `/irios-sw.js`, with the leading slash
   ([Push notifications](#push-notifications)).
8. **Give the sync service access.** Create the Magento integration and send IRIOS Media its access token
   ([Purchases and customers](#purchases-and-customers-irios-media-sync-service)).
9. **Flush the cache** (`bin/magento cache:flush`, and Varnish or the CDN), then check the storefront
   ([Verification and troubleshooting](#verification-and-troubleshooting)).

## Installation

There are three ways to install the module. Pick the one that matches how you manage your store.

**Option 1: Composer, from Packagist.** This is the usual way if you manage your store with Composer.

```bash
composer require iriosmedia/module-irios-media
```

The module is not on Packagist yet: it will be once it is submitted there. Until then, use option 2 or 3.

**Option 2: Composer, from the release zip.** Use this if you manage your store with Composer but want to install a
given release file (`iriosmedia-module-irios-media-<version>.zip`, from the GitHub releases).

1. Put the zip in a folder.
2. Run `composer config repositories.irios-media artifact <folder>`.
3. Run `composer require iriosmedia/module-irios-media:<version>`.

**Option 3: unzipped in `app/code/Irios/Media`.** Use this if you don't install modules with Composer: unzip the
release zip there.

Whichever you chose, then run:

```bash
bin/magento module:enable Irios_Media
bin/magento setup:upgrade
# In production mode (bin/magento deploy:mode:show), also:
bin/magento setup:di:compile
bin/magento setup:static-content:deploy <locales, e.g. en_US es_ES>
bin/magento cache:flush
```

What the module adds to your store:

- three tables of its own, created by `setup:upgrade`: `irios_media_order` (consent and IRIOS browser ID of each
  order), `irios_media_customer` (each customer's latest answer about consent) and `irios_media_revocation` (consent
  withdrawals);
- the **IRIOS Media** admin menu, with four configuration pages and a permission for each one;
- a widget;
- a REST API for the sync service;
- two cron jobs, so Magento's cron must be running: `irios_media_check_for_updates` (looks for a new version twice a
  day) and `irios_media_purge_revocations` (deletes old consent withdrawals once a day, see
  [Consent withdrawn](#consent-withdrawn));
- the storefront script `Irios_Media::js/irios.js`.

Until you enable and configure it, the module changes nothing on the storefront.

### Compatibility

| | |
|---|---|
| Magento | Magento Open Source and Adobe Commerce 2.4.6 – 2.4.8 (tested end to end on 2.4.8-p5) |
| PHP | 8.2, 8.3, 8.4 (every file linted with each one; the Docker store runs 8.3) |
| Themes | Luma and themes based on it (tested end to end in a store); Hyvä and custom themes (see below) |
| CSP | Report-only and restrict mode (the scripts that render the ads carry the page's nonce, Magento 2.4.7+) |
| Code | Magento Coding Standard: no errors at severity 10 |

The module adds the IRIOS Media domain to the Content Security Policy (CSP), which Magento enforces on the checkout
payment pages.

### Themes other than Luma

The module's storefront part is a plain script. It has no RequireJS, Knockout or Alpine code of its own, so it also
runs on a Hyvä storefront. Tests cover this (`test/js/hyva.test.mjs`): they mount a page with neither jQuery nor
RequireJS, driven by Alpine and with Hyvä's private content reload. They check that the ads are placed, labelled and
tracked, and that the events are sent. How the ads look depends on each theme's CSS, so check them on your own
storefront.

To place the ads, the module has to find certain parts of your pages: the product listing, each product in it, the
toolbar with sorting and pagination, the sidebar, the product tabs and the related products. It finds them by their CSS class, and out of the box it looks for the ones Luma uses. **If your theme is
Luma or based on it, you don't need to do anything here.** If it can't find a part, that ad simply isn't shown: the
store keeps working as usual.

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
([Display](#display-image-and-video)). Then `listingControls`, `sidebar`, `productTabs` and `related` are not
needed.
This doesn't work for Sponsored Products: they have to go inside the search results, so for them option 1 is the only
one.

**Hiding the results while the ads load.** On the search results page, the module briefly hides the results while it
places the ads, so shoppers don't see the results jump. By default it hides Luma's results element. To change this,
override the `results_selector` argument of the `irios.media.anti.flicker` block in your theme's own
`catalogsearch_result_index.xml`. If you leave it empty, nothing is hidden and the ads simply appear when they arrive.

**What your theme must keep.** The layout (`default.xml`) adds the script before the end of the body. On each page,
the script reads the shopper's state from Magento's private content endpoint
(`customer/section/load/?sections=irios`). So a theme must keep Magento's layouts and that endpoint; Luma and Hyvä do.
Headless storefronts (PWA Studio and the like) do not render the Magento layout, so the storefront part does not run
there.

## Configuration reference

Use this section as a reference while you fill in the settings.

**Where they are.** The settings have their own entry in the admin menu, **IRIOS Media**, with four pages:

- **General**: the version, the master switch, the IRIOS Media domain and Store ID, the new version notice, Consent,
  and Privacy (sensitive categories).
- **Sponsored Products**
- **Display (Image and Video)**
- **Push Notifications**

These are the same pages, with the same names, as in the other IRIOS Media integrations. You also find them in
Stores → Settings → Configuration, under the **IRIOS Media** tab.

### Who can change the settings

Each page has its own permission, so you can let someone manage, for example, Display only. In System → Permissions →
User Roles → Role Resources, the permissions are under Stores → Settings → Configuration → **IRIOS Media**:

| Permission | Lets the role open |
|---|---|
| IRIOS Media (`Irios_Media::config`) | The IRIOS Media menu. Tick it together with at least one page below. |
| General (`Irios_Media::config_general`) | The General page |
| Sponsored Products (`Irios_Media::config_sponsored`) | The Sponsored Products page |
| Display (Image and Video) (`Irios_Media::config_display`) | The Display (Image and Video) page |
| Push Notifications (`Irios_Media::config_push`) | The Push Notifications page |

Tick each page together with the resources above it in the tree (Stores, Settings, Configuration and IRIOS Media):
Magento needs them to show the menu and open a configuration page. "IRIOS Media sync API" is a different permission,
for the sync service only ([Create the integration](#create-the-integration)).

### Settings

You can set every setting per store view: for Default Config, a website or a store view, picked with the scope
switcher at the top left. The only exceptions are "Sensitive categories" and "Tell me about new versions", which are
only shown in Default Config.

Every setting is stored at `irios_media/<group>/<field>`, whatever page shows it, so you can also read and write it
with `bin/magento config:show` and `config:set`.

Until Enable, the domain and the Store ID are all set, the store behaves exactly as if the module were not installed.

| Page → group → setting | Config path (`irios_media/…`) | Default | What it is, and where the value comes from |
|---|---|---|---|
| General → General → Version | – | – | The installed version (read only). |
| General → General → Enable IRIOS Media | `general/enabled` | No | The master switch for events, ads and push. |
| General → General → IRIOS Media domain | `general/js_domain` | – | Given by IRIOS Media, for example `yourstore.iriosmedia.online`. It is saved without `https://` or a trailing slash. An invalid domain is not saved. |
| General → General → Store ID | `general/store_id` | – | Given by IRIOS Media. The numeric ID of the IRIOS Media store. |
| General → General → Tell me about new versions | `general/check_updates` | Yes | The new version notice in the admin notifications ([Version and updates](#version-and-updates)). Default Config only. |
| General → Consent → Consent | `general/consent_mode` | Magento cookie restriction notice | How the module knows whether the shopper gave consent ([Consent](#consent)). |
| General → Privacy → Sensitive categories | `sensitive/categories` | none | The categories you choose as sensitive (Default Config only). |
| General → Privacy → Treat all searches as sensitive | `sensitive/searches` | No | See [Sensitive categories](#sensitive-categories). |
| Sponsored Products → Enable Sponsored Products | `sponsored/enabled` | No | |
| Sponsored Products → Sponsored label | `sponsored/label` | "Sponsored", translated | The text of the ad label. |
| Sponsored Products → Search results positions | `sponsored/slots` | – | One row for each position of the results grid (1–50). Each row has a **Position**, and the **Ad unit ID** and **Auth** of a Sponsored Products ad unit given by IRIOS Media. One ad unit can fill several positions. |
| Display (Image and Video) → Enable Display | `display/enabled` | No | |
| Display (Image and Video) → Placements | `display/list` | – | One row for each placement. **Tag**: a name you choose, with lowercase letters, numbers, `-` and `_`. **Format**: Image or Video, the same as the ad unit in IRIOS Media. **Device**: All, Desktop (from 768 px) or Mobile. **Ad unit ID** and **Auth**: given by IRIOS Media. **Position**: see [Display](#display-image-and-video); choose "Manual only" to use the widget. |
| Display (Image and Video) → Grid: after product | `display/in_grid_after` | 6 | Used by the "Category: in grid" position. |
| Push Notifications → Enable Push Notifications | `push/enabled` | No | |
| Push Notifications → Ad unit ID, Ad unit auth | `push/ad_unit`, `push/auth` | – | The push ad unit, given by IRIOS Media. Push stays off until both are set. |
| Push Notifications → When to ask for permission | `push/trigger` | After a purchase | The other choice is "After a number of pages". |
| Push Notifications → Number of pages | `push/after_pages` | 2 | Used with "After a number of pages". |
| Push Notifications → Ask again after (days) | `push/repeat_days` | 30 | 0 means on every visit. |

The tables (positions and placements) are checked when you save them, also when you save with
`bin/magento config:set`. A wrong row is reported and not saved.

The settings are written into the page HTML. So after you change them, flush the cache: the Full Page Cache and, if
you use them, Varnish or the CDN.

The module itself does not send the catalog, the customers or the purchases. The IRIOS Media sync service reads them
with the Magento REST API, and it is the only one that sends them to IRIOS Media.

## Consent

The module only tracks a shopper and uses their data for ads if the shopper agrees. This agreement is called
*consent*. The "Consent" setting tells the module where to get the shopper's answer:

| Mode | When to use it |
|---|---|
| Magento cookie restriction notice | You use Magento's own cookie notice. Cookie Restriction Mode must be on (General → Web → Default Cookie Settings). If it is off, nobody is asked, so there is no consent. |
| External consent platform | You use a platform such as Cookiebot, OneTrust or Amasty. It must call `window.IriosMagento.setConsent(true \| false)` when the shopper decides. |
| Google Consent Mode v2 | Your cookie banner sets Google Consent Mode v2, as most banners do (Google requires it for its own ads). Nothing else to do. |
| Always | Consent is handled elsewhere. |

**With the cookie restriction notice**, the module picks up the shopper's "Allow Cookies" on the same page, with no
reload.

**With an external platform**, `setConsent()` stores the answer in the `irios_consent` cookie for one year. The server
reads that cookie too, to record consent on the order. Call it from the platform's "consent given / changed"
callback:

```js
// e.g. in the platform's callback:
window.IriosMagento.setConsent(true); // or false, if the shopper declined or withdrew advertising / marketing
```

**With Google Consent Mode v2**, the module reads the consent commands your banner adds to `dataLayer`. The shopper
consents when `ad_storage` is `granted` and neither `ad_user_data` nor `ad_personalization` is `denied` (a banner that
does not set these two is judged by `ad_storage` alone). Until the shopper answers there is no consent. Only the
shopper's answer (a consent `update`) can withdraw consent: a default of `denied`, which many banners set again on
every page before they apply the answer they kept, is not a withdrawal. The answer is kept in the `irios_consent`
cookie, as with an external platform.

The cookie is shared by every tab of the browser. A page stores an answer only when the banner gives a new one, and
when the shopper answers in another tab, the pages already open follow that answer. For example, a shopper has the
store open in two tabs and rejects the cookies in the second one: the first tab stops tracking too, instead of putting
back its older "yes".

`window.IriosMagento` is there from the `<head>` of every page, so the platform can call it as early as it likes. The
module's own script loads later (deferred); calls made before that are kept and applied when it loads, and the last
answer counts.

Without consent, there is no tracker and nothing identifies the shopper. If ads are shown, they are contextual: they
depend only on the page, not on the shopper.

### Consent withdrawn

When a shopper who had given consent withdraws it (in the external platform, or by removing Magento's cookie
consent), the module:

1. records the withdrawal in the store, in its own table `irios_media_revocation`, with the IRIOS browser ID and, for
   a logged-in customer, their hashed identifiers (never an email or a phone in the clear);
2. then forgets the shopper in the browser: the IRIOS cookies, the session ID and the push subscription.

The IRIOS Media sync service reads these withdrawals (`GET irios-media/v1/revocations`, see
[Purchases and customers](#purchases-and-customers-irios-media-sync-service)) and erases the shopper in IRIOS Media.
The store reads the IRIOS browser ID from the shopper's own cookie, and records a withdrawal only when the store no
longer has their consent. The same withdrawal is recorded once. That includes a withdrawal sent again by another tab
of the store that was still open with the old consent: by then the first tab has removed the IRIOS cookie, so it
comes without a browser ID, and a customer who already withdrew has nothing new to erase.

**How long withdrawals are kept.** The table is only a mailbox: the sync service reads it every few minutes, so
nothing needs a withdrawal for long. Once a day, the cron job `irios_media_purge_revocations` deletes the
withdrawals older than 90 days. If a browser keeps sending the same withdrawal (for example, because it could not
delete the IRIOS cookie), each new attempt resets the 90 days of the row it already has. So the row stays while the
browser keeps trying, and the withdrawal is still recorded only once, before and after the purge. The sync service
does not see these attempts: the date it reads (`revoked_at`) never changes.

For a logged-in customer, the withdrawal is also their latest answer: they are no longer sent as a customer until
they give consent again.

**Buying without consent after a "yes".** A registered customer who had given consent and then places an order
without it withdraws it too. For example, they accepted the cookies on their laptop and later buy from their phone,
where they never accepted them. Their order is sent without identifiers, and the store records a withdrawal of that
customer (their hashed identifiers, with no browser ID), so IRIOS Media erases them. A customer counts as having
given consent by the same rule as the customers list of the sync API: their latest answer is yes or, if they have
none yet, their most recent order was placed with consent. A customer who had not given consent is not withdrawn:
the order without consent is only their new answer.

## Page type

IRIOS Media chooses ads based on the type of page the shopper is on. The module sets the page type (`pageType`)
automatically for these pages:

| Magento page | `pageType` |
|---|---|
| Home | `HOMEPAGE` |
| Search results | `SEARCH`, with the search |
| Category | `CATEGORY`, with the category path |
| Product | `PRODUCT_DETAIL`, with its deepest category |
| Cart and checkout | `CHECKOUT` |
| Order success | `CONFIRMATION` |

Other pages get the page type set in their Display widget. A page with no type requests no ads. The same happens if
the page is missing the category or the search that its type needs. In IRIOS Media, these page types must be
associated with the store.

`MERCHANDISING` (landing pages, brand pages, selections) is set with the **IRIOS Media Display** widget: Magento's
own listings are categories and search results, which already have their type. Add the widget to the CMS page or
block of your landing, brand or selection page and choose "Merchandising" as its page type.

### Language

Every ad request also carries the store language, which IRIOS Media uses to choose ads meant for it. You do not set
it anywhere: the module takes the locale of the store view (**Stores → Configuration → General → Locale Options**)
as language and region, for example `es_ES` becomes `es-ES`. If the region is not a usable one, it sends the language
alone (`es`). Banners, videos and Sponsored Products all use the same one. If the store view has no usable locale at
all, the page shows no ads rather than failing; push notifications do not need it.

### Store views in several languages

**Who needs this.** Stores that sell the same catalog in several languages, with one Magento store view per language
(for example `es` in Spanish and `en` in English, under the same website).

**How it works.** All those store views are **one IRIOS Media store**: the same products, prices and stock, with the
texts of each language. IRIOS Media keeps each product once, with its name, description, link and option labels in
every language of its catalog.

**What to do.** Set the General page (Enable IRIOS Media, IRIOS Media domain and Store ID) at the **website** scope,
or in Default Config, so every language store view gets the same values. Then:

- the events, ads and stock notices of every language store view go to that IRIOS Media store;
- the purchases of every store view of the website with the same Store ID reach IRIOS Media
  ([Purchases and customers](#purchases-and-customers-irios-media-sync-service)), whichever language the shopper
  bought in;
- the sync service reads each product's texts from the store view of each language. You only tell IRIOS Media the
  code of the main store view: it finds the others by their locale (**Stores → Configuration → General → Locale
  Options**).

A store view set up with a different Store ID is a different IRIOS Media store, and its orders are not mixed with the
others.

## Events

Events tell IRIOS Media what shoppers do in the store. The module sends them only with consent:

| Event | When |
|---|---|
| `page-view` | Every page |
| `category-view` | Category page, with the category path |
| `search` | Search results, with the search |
| `product-view` | Product page (a configurable product counts as its first variant in stock) and each variant chosen (swatches or dropdowns) |
| `add-to-cart`, `remove-from-cart` | Adding, removing or changing the quantity of a cart line, wherever it happens (product page, cart, mini cart). The event carries the difference in quantity |
| `cart-view` | Cart page, with its lines |
| `checkout-step` | Checkout |

Products are identified by their entity ID. For a configurable product, that is the ID of the simple product.

Logged-in customers are identified by:

- their customer ID (`CRM`);
- the SHA-256 hash of their email, trimmed and lowercased (a value without an "@" is left out);
- the SHA-256 hash of the phone of their default billing address, in E.164 format.

To send custom events, use `window.IriosMagento.track({id, value})`.

## Sensitive categories

You need this section if your store sells health products (pharmacy, medical devices, intimate care…). Otherwise you
can skip it.

Here is why it matters. What a shopper looks at or buys in a health category may reveal their health. The GDPR
(art. 9) treats health data as a special category of data, and the Digital Services Act (art. 26.3) does not allow ads
based on profiles built with it. So the module lets you mark these categories, and it never ties them to the shopper.

You find the settings in IRIOS Media → General, in the **Privacy** group:

- **Sensitive categories**: it is set in the Default Config scope and is the same for every store view, because
  categories are global in Magento.
  - At first you only see one line, which tells you what is marked, for example "2 categories marked: Default
    Category > Health, Default Category > Beauty > Intimate care", or "No sensitive categories". Click **Show
    categories** to open the tree of every root catalog, and **Hide categories** to fold it again.
  - Each category has a checkbox. Check it to mark the category, uncheck it to unmark it. Clicking one never changes
    the others, so you cannot lose your marks by accident.
  - Branches with subcategories open and close with the small arrow next to them. They start closed, except the
    ones that hold a marked category, so you see your marks right away.
  - In a big catalog, type in **Filter categories**: you see only the categories whose name contains what you typed
    (accents and capital letters do not matter), each with its full path, and the branches above them open.
  - A category covers all its subcategories, including the ones created later. In other words, a category is
    sensitive if its path contains a marked one. That is why, when you check "Health", all its subcategories show as
    checked and greyed out, with "included by Health". You do not need to mark them one by one. If you uncheck
    "Health", they go back to how they were.
  - Only the categories you checked yourself are saved. To clear the setting, uncheck everything and save.
  - A product is sensitive if any of its categories is sensitive. A variant is also sensitive if its configurable
    product is.
- **Treat all searches as sensitive**: set per store view, off by default. Turn it on if you want to protect searches
  too: a search is free text, and a shopper can type a health condition from any page.

When something is sensitive, the module handles it like this:

| Situation | What happens |
|---|---|
| Category or product page of a sensitive category (and, with sensitive searches, the search results) | No events at all (`page-view`, `category-view`, `product-view`, `search`, custom ones). The ads are still shown, but requested without identifiers, exactly as without consent. |
| A sensitive variant chosen on a product page | No `product-view`. |
| Cart events (`add-to-cart`, `remove-from-cart`, `cart-view`) | Sent without the sensitive products, or not sent if none is left. The store checks them product by product before they reach the browser, so they are sent on a sensitive page too. |
| Live search, with sensitive searches | Its ad is requested without identifiers. |
| Push notifications | The permission is not asked on a sensitive page. It waits for the next page. |
| Checkout steps | Sent, because they carry no product and no category. The cart and the checkout are never sensitive pages. |
| Sync API (`irios-media/v1/orders`) | Orders with any sensitive product are left out (`orders/:id` answers not found), so the purchase never reaches IRIOS Media. Because of this, a page of the list may hold fewer orders than the limit; just follow `next_cursor` as usual. Customers and the catalog are not affected. |

When the module cannot check something, it treats it as sensitive. This covers a product that does not exist anymore
(an order line of a deleted product), a category page whose category cannot be read, and a catalog that cannot be
read.

Whether a page is sensitive depends only on the catalog, so it is the same for every visitor. This means pages stay
cacheable (Full Page Cache, Varnish).

One limit to keep in mind: on a page that is not sensitive, the storefront cannot check the products of a custom
event, because it only knows the page's own variants. So do not send products of sensitive categories with
`window.IriosMagento.track()`.

## Sponsored Products

Sponsored Products are ads for products, shown among the normal search results. To choose which ads to show, IRIOS
Media runs an *auction*: a single request that collects the ads for the page's ad units.

**Search results.** The module runs one auction (`SEARCH`) with every ad unit of "Search results positions". Each ad
unit asks for as many ads as it has positions.

- Each ad is the theme's own listing item, rendered by the theme's search results list block
  (`GET /irios/ads/cards`). So it looks and works like a normal result, with price, swatches and add to cart.
- Each ad has the "Sponsored" label and an ⓘ button that opens "About this ad" (EU Digital Services Act, art. 26).
- An ad for a variant shows its configurable product.
- When a product is shown as an ad, its normal result is hidden.
- Products that are not enabled and visible in the store view are not shown.
- A search with no results shows its sponsored products before the "no results" notice.
- The results wait for the ads for at most 1.5 s, so they do not jump. This is done with CSS only.

**Live search** (`SEARCH_BAR`). This is the dropdown that appears while the shopper types in the search box.

- It shows at most one ad, at the top, when the store's search dropdown lists products (from the theme or an
  extension).
- Luma's and Hyvä's own dropdowns suggest search terms only, so nothing is shown there.
- The auction starts 250 ms after the shopper stops typing.

**Tracking.** Loads, viewability and clicks on the links to the product page are tracked with the IRIOS tracker.
Without consent, the ads are contextual (no identifiers).

## Display (Image and Video)

Display ads are banners with an image or a video. You create one *placement* for each place where you want a banner.
Each placement of "Display (Image and Video)" has:

- a tag;
- a format: image or video, the same as its ad unit in IRIOS Media;
- a device: all, desktop (from 768 px wide) or mobile;
- its ad unit;
- optionally, an automatic position from this table:

| Position | Ad unit in IRIOS Media | Where |
|---|---|---|
| Category: top | `plp-top` | Right above the products, after the top toolbar (count and sorting) |
| Category: in grid | `plp-in-grid` | Inside the product grid, after product N ("Grid: after product", 6 by default), the full width of the grid. In Luma, with some room above it for the Add to Cart box that opens below a product on hover |
| Category: bottom | `plp-bottom` | After the products, their toolbar and pagination |
| Category: sidebar | `plp-sidebar` | End of the category sidebar (Luma: below the layered navigation). Desktop only, because on phones the sidebar is far below the products |
| Product: description | `pdp-main` | Before the product details tabs |
| Product: related | `pdp-secondary` | Before the related (or upsell) products |

**Matching a placement with its ad unit.** These positions are the same in every IRIOS Media integration, and the ad
units in IRIOS Media are named after them: `plp-top` for the banner above the category products, and `plp-top-mobile`
for the one shown on phones. The admin shows that name next to each position, for example "Category: top (plp-top)".
When you choose a position and the row's Tag is still empty, the Tag is filled in with that name (`plp-top-mobile` if
the row's device is Mobile). A Tag you type yourself is never changed. For example, a banner above the category
products with one creative for computers and another for phones is two rows: Tag `plp-top`, Device Desktop, Position
"Category: top", with the ad unit `plp-top`; and Tag `plp-top-mobile`, Device Mobile, the same position, with the ad
unit `plp-top-mobile`.

**The home page is always placed by hand.** Every home page is different (a big photo, a slider, blocks of
products…), so there is no automatic position that would suit them all. You decide where its banners go:

1. Add the rows with Position *Manual only*: Tag `home-main`, Device Desktop, with the ad unit `home-main`; and Tag
   `home-main-mobile`, Device Mobile, with the ad unit `home-main-mobile`. Do the same with `home-secondary` for a
   second spot, for example at the end of the page.
2. In the home page (Content → Pages → Home Page) or in one of its blocks, put two **IRIOS Media Display** widgets
   together where you want the banner, one with each tag and Page type *Home page*. Each one only shows on its own
   device, so the shopper sees one banner. For example, right below the main photo:

   ```
   {{widget type="Irios\Media\Block\Widget\Display" tag="home-main" page_type="HOMEPAGE"}}
   {{widget type="Irios\Media\Block\Widget\Display" tag="home-main-mobile" page_type="HOMEPAGE"}}
   ```

**Placing a banner by hand.** You can also place any placement by hand, using its tag, with the **IRIOS Media
Display** widget. Add the widget in Content → Widgets, or with the widget button of the CMS editor. You can use it on
the home page, CMS pages or blocks. On pages that the module does not classify (CMS pages…), the widget's **Page
type** is sent to IRIOS Media. Without it, no ads are requested there.

**How the ads are shown.** The module runs one auction with every ad unit of the page, together with the page type and
its category or search. The IRIOS loader then shows an image or a video player, depending on the ad unit type. A
placement without an ad leaves no gap. Each ad has the "Sponsored" label and "About this ad". If the storefront's
Content Security Policy is in restrict mode, the script that renders each ad carries the page's CSP nonce (Magento
2.4.7+).

## Push notifications

Push notifications let brands send messages to shoppers through their browser. You need this
section only if you enable Push Notifications.

**When the shopper is asked.** Only shoppers who gave consent can subscribe. The browser asks for permission at the
moment set in "When to ask for permission":

- **after a purchase**, on the order success page (the default); or
- **after a number of pages** of the visit.

The shopper is asked at most once per visit. If they say no ("NO" in the invitation, or the browser's prompt closed
without allowing), they are not asked again until "Ask again after (days)" has passed (0 means on every visit). If they
leave without answering, for example by going to another page, they are asked again on their next visit. If the
browser blocks notifications, nothing is asked. If the shopper withdraws consent, the subscription is cancelled.

The permission is never asked on a page of a [sensitive category](#sensitive-categories). It waits for the next page.

**The service worker.** A *service worker* is a small script that the browser installs for your store; it is what
receives and shows the notifications. The module serves it at the store root, **`/irios-sw.js`**.

- No file is written to disk. A router of the module answers that URL from Magento (`Controller/Router.php`).
- It answers with `Content-Type: application/javascript`, `Service-Worker-Allowed` (so it covers the whole store) and
  `Cache-Control: no-cache`.
- It answers 404 until General and Push Notifications are set up (enabled, with ad unit ID and auth) for that store
  view.
- If you have the store code in the URL (Stores → Configuration → General → Web → Url Options), each store view has
  its own: `/<store code>/irios-sw.js`.
- It only shows the IRIOS Media notifications and opens their link. It caches nothing and intercepts no request.
- Service workers need HTTPS (or `localhost`).

**Give IRIOS Media that exact path, with the leading slash** (`/irios-sw.js`, or `/<store code>/irios-sw.js`). IRIOS
Media sets it as the service worker of your store. A name without the slash (`irios-sw.js`) is resolved against each
page's URL, so it breaks on every page that is not at the root.

**Web server and caches.** The URL must reach Magento's `index.php` and come back directly, as JavaScript.

- nginx with Magento's `nginx.conf.sample`, and Apache with Magento's `.htaccess`, already send it to Magento as they
  are.
- A custom nginx rule that serves every `*.js` as a static file (`location ~* \.js$ { try_files $uri =404; }` at
  server level) answers 404. Exclude `/irios-sw.js` from that rule, or let it fall through to `/index.php`.
- There must be no redirect. Browsers refuse a service worker whose URL redirects: http → https, `www`, trailing
  slash, store or language redirects, or a CDN rule.
- Varnish with Magento's VCL respects the `no-cache`. A CDN (Fastly, Cloudflare…) that caches `.js` by extension must
  bypass this path or honour the origin headers.

**Check it.** Open `https://<store>/irios-sw.js` (or use `curl -sI`). You should get:

- status 200 on that same URL (no 301/302);
- `Content-Type: application/javascript`;
- the `Service-Worker-Allowed` header.

In the browser, DevTools → Application → Service Workers shows it registered after the prompt.

**Testing tip.** The prompt is shown at most once per visit and, if the shopper said no, not again for "Ask again
after (days)". To see it again, use one of these options:

- **Option 1:** reset the site's notification permission and delete the keys `irios_push_asked` (localStorage),
  `irios_push_visit` and `irios_push_pages` (sessionStorage).
- **Option 2:** set "Ask again after (days)" to 0 and open a new tab.

## Purchases and customers (IRIOS Media sync service)

The *sync service* is a service run by IRIOS Media. It reads your purchases, customers and catalog through the
Magento REST API and sends them to IRIOS Media. You need this section to give it access.

The module itself does not send purchases or customers. The sync service reads them with the module's own REST API and
sends each purchase once. That API gives the shopper's identifiers **already hashed in the store**: the SHA-256 of the
normalized email and of the phone in E.164, with the same rules as the storefront. So names, emails, phones, addresses
and IP addresses never leave Magento.

The API has its own version, the `v1` after `irios-media` (the `V1` before it is Magento's REST API version). A change
that could break the sync service, such as removing a field, will come as a new version (`v2`), and `v1` keeps working
until the sync service no longer uses it. New optional fields can be added to `v1`.

| Endpoint (`/rest/<store code>/V1/...`) | Returns |
|---|---|
| `GET irios-media/v1/orders?updatedSince=&cursor=&limit=` | Paid orders (`processing`, `complete`) of the store view and of the other store views of its website set up with the same Store ID ([several languages](#store-views-in-several-languages)): number, dates, consent, amounts and lines (the variant of a configurable). Only with consent: the hashed identifiers, the IRIOS browser ID and the billing country, region and postcode. Never an order with a product of a [sensitive category](#sensitive-categories). |
| `GET irios-media/v1/orders/:id` | One paid order of those store views (not found if it has a sensitive product) |
| `GET irios-media/v1/customers?updatedSince=&cursor=&limit=` | Registered customers of the store view's website whose latest answer about consent is yes, with or without orders: customer ID, hashed identifiers and billing country, region and postcode |
| `GET irios-media/v1/revocations?updatedSince=&cursor=&limit=` | Consent withdrawals in any store view of the website, oldest first: `{"id", "revoked_at", "uids": {"crm", "email_sha256", "phone_sha256", "browser_id"}}`, each uid only when known. The sync service erases those uids in IRIOS Media |
| `GET irios-media/v1/prices` | The store view's tax settings and the tax rate of each product tax class, so that prices go to IRIOS Media as shoppers see them ([Prices](#prices-with-or-without-tax)) |
| `GET irios-media/v1/sync` | Where the module sends its [stock notices](#stock-notices) for the store view and the secret it signs them with: `[{"webhook_url", "webhook_secret"}]`, both null when IRIOS Media is not set up there |

Lists are ordered by update time (`revoked_at` for withdrawals) and paginated with `next_cursor`. Magento wraps the
response in a one-element list: `[{"data": [...], "next_cursor": "..."}]`.

A customer's latest answer is the most recent of these: consent given on the storefront while logged in, consent
withdrawn, or the answer at the checkout of each order (an order without consent after a "yes" is a withdrawal, see
[Consent withdrawn](#consent-withdrawn)). For a customer with none of these yet, the consent of their most recent
order counts. The module keeps it in its own table, `irios_media_customer`.

A customer does not need to buy anything to be sent. For example, a shopper registers, accepts the IRIOS cookies
while logged in, and leaves without buying: the next time the sync service asks for the customers changed since its
last read, that customer is in the list. The moment their answer turns yes counts as a change of the customer, just
like editing their account. If they withdraw consent later, they are no longer listed, and their withdrawal goes to
IRIOS Media through `irios-media/v1/revocations`.

**Amounts of an order.** All amounts are in the order currency, with two decimals. IRIOS Media wants the amounts
without tax and all the tax apart, so each order gives both forms:

| Field | What it is |
|---|---|
| `total` | What the shopper paid (grand total) |
| `tax` | All the tax: products and shipping |
| `subtotal` / `subtotal_excl_tax` | The lines before discounts, without tax and without shipping (the same value; `subtotal_excl_tax` says it in its name) |
| `subtotal_incl_tax` | The same, with tax |
| `shipping_excl_tax` | Shipping, without tax |
| `shipping_tax` | The tax on shipping |
| `shipping` | Shipping with tax |
| `discount_excl_tax` | All discounts, without tax, as a positive amount |
| `discount` | All discounts as Magento stores them: with tax if the store applies discounts on prices including tax |

So `subtotal_excl_tax - discount_excl_tax + shipping_excl_tax + tax = total`, whatever your tax settings. When your
store applies discounts on prices including tax (Stores → Configuration → Sales → Tax → Calculation Settings),
Magento keeps the discount with its tax and that tax apart; the module takes that tax out for `discount_excl_tax`.

**Payment and shipping methods of an order.** `payment_method` is the payment method's title as the shopper saw it
at the checkout (Magento keeps it with the order; if it is missing, the method's current title, or its code when the
method is no longer installed). `shipping_method` is the shipping description of the order, for example
`Flat Rate - Fixed`. Each is `null` when the order has none: a virtual order has no shipping.

Each line has `price` (unit price with tax, before discounts) and `price_after_discounts`, and also:
`price_excl_tax` and `price_incl_tax` (unit price before discounts), `row_total_excl_tax` and `row_total_incl_tax`
(the line before discounts), `row_discount_excl_tax` (the line's discount without tax) and `row_tax` (the line's tax).

When an order is placed from the checkout, the module records whether there was consent. With consent, it also
records the IRIOS browser ID (the irs1P cookie). It keeps both in its own table, `irios_media_order`. Magento core
tables are not altered, and the row is deleted together with the order.

### Stock notices

**Stock changes from sales reach IRIOS Media within seconds.** When an order is placed, the module tells the sync
service which products it took stock from (only their IDs), so a product that runs out stops being advertised right
away instead of at the next periodic read, a few minutes later. For example, a shopper buys the last size M of a
T-shirt: seconds later, IRIOS Media knows it is out of stock and stops showing it in ads.

There is nothing to configure. The notice goes to `https://<IRIOS Media domain>/v1/webhooks/magento/<Store ID>` of the
store view of the order, with the IDs of its products (for a configurable product, the configurable and the simple
product sold). It is signed with a secret the module generates the first time and keeps encrypted in
`core_config_data` (`irios_media/sync/secret`). The sync service reads that secret from `GET irios-media/v1/sync`
with the integration token it already has, so nobody copies it by hand.

It is sent for every order, with or without the shopper's consent: it carries catalog data, not the shopper's. It
covers the storefront, REST and GraphQL checkouts, multishipping and orders created in the admin. The notice has a
2-second timeout and never stops an order: if it fails, it is logged as a warning and the periodic read still catches
the change.

### Prices: with or without tax

IRIOS Media shows each product with the price the shopper sees in your catalog. If your catalog shows prices with
tax, IRIOS Media gets them with tax; if it shows them without tax, IRIOS Media gets them without tax. The purchases
follow the same rule, so a product costs the same in the catalog sent to IRIOS Media and in its purchases.

Magento's catalog API gives the price as you typed it in the admin. That is not always the price the shopper sees.
For example, a store enters its prices without tax (Stores → Configuration → Sales → Tax → Calculation Settings →
Catalog Prices: Excluding Tax) but shows them with tax (Price Display Settings → Display Product Prices In Catalog:
Including Tax). A T-shirt entered at 10.00 with 21% VAT is shown at 12.10. The sync service needs your tax settings
and rates to send 12.10, and it reads them from `GET irios-media/v1/prices`:

```json
[{
  "price_includes_tax": false,
  "display": "incl",
  "shown_with_tax": true,
  "cross_border_trade": false,
  "destination": {"country": "ES", "region_id": null, "postcode": "*"},
  "rates": [
    {"tax_class_id": "2", "name": "Taxable Goods", "rate": 21, "store_rate": 21},
    {"tax_class_id": "5", "name": "Reduced", "rate": 10, "store_rate": 10}
  ]
}]
```

- `price_includes_tax`: you enter catalog prices with tax (Catalog Prices: Including Tax).
- `display`: how the catalog shows prices: `excl`, `incl`, or `both` ("Including and Excluding Tax"). With `both`,
  the main price has tax, so `shown_with_tax` is true.
- `cross_border_trade`: Calculation Settings → Enable Cross Border Trade.
- `destination`: your Default Tax Destination Calculation (country, region and postcode). Magento shows catalog
  prices with the tax of that place to shoppers who are not logged in, and so does IRIOS Media.
- `rates`: for each product tax class, `rate` is the rate there for a shopper who is not logged in, and `store_rate`
  is the rate at your shipping origin (Shipping Settings → Origin). When you enter prices with tax, Magento takes
  `store_rate` out to get the price without tax. A class with no tax rule has 0.

The rates come from your own tax rules (Stores → Tax Rules), worked out by Magento. You don't need to set anything
for this: if you change a tax setting or a rate, the sync service picks it up within an hour.

### Create the integration

A Magento *integration* gives an external service an access token for the REST API, limited to the resources you
choose. Create one for the sync service (System → Extensions → Integrations) with only these resources:

- IRIOS Media sync API (hashed identifiers);
- Catalog → Inventory → Products and Categories; Stores → Settings → All Stores; Stores → Attributes → Product;
  and, with MSI, Catalog → Inventory → Sources.

It needs no access to Sales or Customers.

Since Magento 2.4.4, you also need to enable Stores → Configuration → Services → OAuth → Consumer Settings → **Allow
OAuth Access Tokens to be used as standalone Bearer tokens**.

Step by step:

1. Go to System → Extensions → Integrations → **Add New Integration**. Set Name to `IRIOS Media`, and enter your admin
   password in "Your Password". Leave Callback URL and Identity link URL empty.
2. In the **API** tab, set Resource Access to Custom, and tick only the resources above.
3. Click **Save**, then **Activate** → **Allow**. Magento shows four values; you only need the **Access Token**.
4. Check it: `curl -H "Authorization: Bearer <access token>"
   "https://<store>/rest/<store code>/V1/irios-media/v1/orders?limit=1"` should answer `[{"data": [...], ...}]`. If you
   get "The consumer isn't authorized", either the standalone Bearer setting above is off or a resource is missing.

### What to send IRIOS Media

Send these through a secure channel:

- the store's base URL and, for each IRIOS Media store, the Magento store view code it maps to (with one store view
  per language, the main one: the others are found by their locale);
- the integration's Access Token;
- the service worker path of each store view (`/irios-sw.js`, see [Push notifications](#push-notifications)).

If you delete the integration, the token is revoked. If you click Reauthorize, Magento issues a new token, and you must
send it again.

## Verification and troubleshooting

Use this section after setup, or when something does not work as expected.

On the storefront of each store view, give consent and check these points:

1. The page source has `<script type="application/json" id="irios-config">` and a script `…/Irios_Media/js/irios.js`
   (or `irios.min.js`). If they are missing, one of these is the reason: the module is not enabled, the domain or
   Store ID is empty for that store view, or the page comes from a cache filled before the setup (flush it).
2. In DevTools → Network, you see `customer/section/load/?sections=irios` and requests to the IRIOS Media domain. The
   first one carries the shopper's consent and identifiers and is never cached. The others load the IRIOS Media
   scripts and send the events.
3. `window.IriosMagento` exists in the console.
4. A search with sponsored products shows them with the "Sponsored" label, and the Display placements of the category
   and product pages show their ads. Note that a placement with no ad leaves no gap, so an empty campaign looks like
   no ads.
5. `https://<store>/irios-sw.js` answers JavaScript with no redirect ([Push notifications](#push-notifications)).

If something is wrong, look for the symptom here:

| Symptom | Cause and fix |
|---|---|
| Nothing on the storefront after saving the settings | Full Page Cache, Varnish or the CDN still serve the old pages. Flush them (`bin/magento cache:flush`, purge Varnish/CDN). |
| 404 for `irios.js` | The store is in production mode and `setup:static-content:deploy` was not run for that theme and locale after installing or updating. |
| No events, contextual ads only | There is no consent. Either Cookie Restriction Mode is off while you use "Magento cookie restriction notice", or the consent platform does not call `setConsent(true)`. It can also be a sensitive page. |
| Consent not picked up, or the same state for every shopper | A CDN or proxy is caching `customer/section/load` (Magento sends it as private, no-cache). Bypass it, as for any Magento store. |
| No ads on a page | That page type has no ad units in IRIOS Media, the page has no type (a CMS page without a widget page type), or no campaign is running. |
| Ads blocked in the console (CSP) | The module allows the IRIOS Media domain of each store view in `script-src`, `connect-src`, `img-src` and `frame-src`. It does this without a `csp_whitelist.xml`, because it follows the configured domain. If the store's own policy reports another directive, add that domain in a `csp_whitelist.xml` of the store's own module. |
| `irios.js` changed or broken by a JS optimizer | Magento's JS merging, bundling and minification do not affect it, because it is its own `<script defer>`, not a RequireJS module. Third-party "defer/move/inline JS" tools must leave it and the `irios-config` JSON block untouched. |
| Push prompt never shown | Push is not fully set up (ad unit ID and auth), there is no HTTPS, the browser blocked notifications, the page is sensitive, or the shopper was already asked (see the [testing tip](#push-notifications)). |
| Sync service gets "not authorized" | See the integration check in [Purchases and customers](#purchases-and-customers-irios-media-sync-service). |

## Version and updates

IRIOS Media → General → **Version** shows the installed version.

The module checks for the latest release on GitHub twice a day. The check runs from Magento's cron, never when an
admin page loads, and it sends no store data. When there is a newer release, the module adds a notice to the admin
notifications (the bell), once per version, with a link to its release notes.

To update:

```bash
composer update iriosmedia/module-irios-media
bin/magento setup:upgrade
# In production mode (bin/magento deploy:mode:show), also:
bin/magento setup:di:compile
bin/magento setup:static-content:deploy <locales, e.g. en_US es_ES>
bin/magento cache:flush
```

If you installed it from the release zip, put the new zip in place the same way you installed it (see
[Installation](#installation)), then run the same `bin/magento` commands.

You can turn the check off in IRIOS Media → General → **Tell me about new versions** (Default Config), or with
`bin/magento config:set irios_media/general/check_updates 0`.

## Local store (Docker)

This section is for developers who work on the module itself. If you are installing the module in your store, you can
skip it.

The local store is Magento Open Source 2.4.8 with the Luma sample data, running on PHP-FPM 8.3, nginx, MariaDB 11.4,
OpenSearch 2 and Valkey. It is for development only.

1. Get Magento Marketplace access keys (they are free): sign in at https://commercemarketplace.adobe.com → My
   Profile → Access Keys → Create a new access key. Copy `auth.json.example` to `auth.json`, and put the public key as
   `username` and the private key as `password`. `auth.json` is git-ignored.
2. Add `127.0.0.1 magento.test` to `/etc/hosts`. IRIOS Media checks the page domain, without a port.
3. Make sure port 80 is free (stop any other local store).
4. Run:

```bash
bin/setup-store.sh
```

The first run downloads Magento and its sample data and installs them, so it takes a while. Then you have:

- Store: http://magento.test
- Admin: http://magento.test/admin (`admin` / `admin123`, two-factor authentication off)
- `docker compose exec -u www-data php bin/magento …` for Magento commands
- `docker compose --profile web stop` to stop it, `docker compose --profile web up -d` to start it again

The module source (`src/`) is mounted read-only in the store at `app/code/Irios/Media`, and the setup enables it.

The store is in English (`en_US`, prices in euros, time zone UTC), like the end-to-end tests that run against it. The
Spanish translation of the storefront texts (`src/i18n/es_ES.csv`) is checked by a unit test instead. A store installed
earlier in Spanish switches to English with:

```bash
docker compose exec -T -u www-data php bin/magento config:set general/locale/code en_US
docker compose exec -T -u www-data php bin/magento config:set general/locale/timezone UTC
docker compose exec -T -u www-data php sh -c 'rm -rf pub/static/frontend/Magento/luma/en_US var/view_preprocessed/*'
docker compose exec -T -u www-data php bin/magento cache:flush
```

To see the storefront in Spanish, set `general/locale/code` to `es_ES` for the store view (`--scope=stores
--scope-code=default`) and flush the cache.

### After changing a constructor

Magento compiles a factory for each class into `generated/`. So if you add or remove a constructor argument, the
store answers `Too few arguments to ...::__construct` until it is compiled again. In the Docker store, run:

```bash
docker compose exec -T -u www-data php bin/magento setup:di:compile
docker compose exec -T -u www-data php bin/magento cache:flush
```

In a store in production mode, run `bin/magento setup:di:compile` after `setup:upgrade`, as in
[Installation](#installation).

### Storefront JS

The storefront code is written as modules in `src/view/frontend/web/js/src`. A build turns them into
`src/view/frontend/web/js/irios.js`, which is the file Magento serves and the one committed to the repository. It is
one plain ES5 script, with no RequireJS or Alpine, so it works with Luma and Hyvä.

When you change a module, run the build and commit both the module and the built file. CI fails if the committed file
is not what the sources build to.

```bash
npm run build:js    # web/js/src → web/js/irios.js
npm run lint        # eslint over the storefront and admin JS, the tests and the scripts
bin/coverage-js.sh  # coverage of that JS, instrumented before the eval the tests run it with
```

### Package and release

**Package.** The package is described in two `composer.json` files that must say the same:

- `composer.json` at the root is what Composer reads from Packagist and GitHub. Its `archive.exclude` and
  `.gitattributes` (`export-ignore`) leave the development files out of the download, so a store gets only `src/`,
  the README, the CHANGELOG and the license.
- `src/composer.json` goes inside the release zip. `bin/package.sh [version]` builds
  `dist/iriosmedia-module-irios-media-<version>.zip` and writes the version into it.

Neither has a version, because Composer takes it from the git tag. If you change the name, description or
requirements, change both: `test/js/composer.test.mjs` (in `npm test`) fails when they differ. Check the root one
with `composer validate` (for example `docker compose exec -T php sh -c 'cd /tmp && cp /dev/stdin composer.json &&
composer validate --no-check-lock' < composer.json`).

**Release.**

1. Run `bin/test.sh` and `e2e/run.sh`.
2. Rename "Unreleased" in `CHANGELOG.md` to `X.Y.Z - date`.
3. Run `git tag vX.Y.Z && git push origin vX.Y.Z`.

The Release workflow (`.github/workflows/release.yml`) then lints the PHP on 8.2–8.4, runs the storefront JS tests,
builds the zip and publishes the GitHub release with that version's notes.

### Tests

The store must be up to run the tests.

- `bin/test.sh`: PHPUnit inside the store, and vitest for the storefront JS (run `npm install` first).
- `e2e/run.sh`: end-to-end tests with Playwright (in Docker) and an IRIOS Media simulator (`e2e/irios-stub.js`,
  served in place of the IRIOS scripts). They cover page events, Sponsored Products in the search results (with
  "About this ad" and add to cart from the ad), Display on the category and product pages, and push (the service
  worker, tested in Firefox, which can treat the HTTP store as a secure origin). The script saves the store's IRIOS
  Media settings, uses test ones and restores them afterwards.

## License

[GPL-2.0-or-later](LICENSE).
