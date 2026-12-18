# Changelog

## 1.0.0 - 2026-12-18

First release.

### Added

- **IRIOS Media admin menu** with four pages: **General** (version, master switch, IRIOS Media domain, Store ID, new
  version notice, Consent and Privacy), **Sponsored Products**, **Display (Image and Video)** and **Push
  Notifications**. They are also under the IRIOS Media tab of Stores → Configuration. Settings are per store view and
  stored at `irios_media/…`; the tables are validated when saved, also with `bin/magento config:set`.
- One admin permission per page (`Irios_Media::config_general`, `config_sponsored`, `config_display`, `config_push`,
  under `Irios_Media::config`), so a role can be given only some of them.
- Page type (`pageType`) of home, search, category, product, cart, checkout and order success pages.
- Consent from Magento's cookie restriction notice, from an external consent platform
  (`window.IriosMagento.setConsent()`), from Google Consent Mode v2 (read from `dataLayer`: `ad_storage` granted, and
  neither `ad_user_data` nor `ad_personalization` denied) or always. Calls to `setConsent()`, `track()` and `onReady()` made before the
  module's script loads are kept by a small inline queue and applied when it loads. Private content section `irios`
  with consent and the uids of the logged-in customer.
- With Google Consent Mode v2, a page stores the shopper's answer only when the banner gives a new one, and follows the
  answer another tab of the same browser stored. So two open tabs with different answers never undo each other
  (giving and withdrawing consent again and again, and asking IRIOS Media to erase the shopper each time).
- IRIOS Media tracker loaded only with consent; the IRIOS Media domain added to the Content Security Policy.
- Shopper events: page, category, search, product and variant views, cart changes (wherever they happen), cart view
  and checkout; uids of logged-in customers (customer ID, and the SHA-256 of the email and of the phone). An email is
  hashed only when it has an "@".
- **Sensitive categories** (IRIOS Media → General → Privacy) for health categories, whose pages, products and
  purchases are never tied to the shopper (GDPR, art. 9; Digital Services Act, art. 26.3). A category covers all its
  subcategories, also the ones created later, and a product is sensitive if any of its categories is (a variant, also
  through its configurable). No events are sent from those pages, cart events go without those products, the ads there
  are requested without identifiers and the sync API leaves out the orders with any of those products. What cannot be
  checked counts as sensitive. The cart and the checkout are never sensitive pages.
- The sensitive categories are chosen in a folding tree of checkboxes, with a one-line summary, a filter by name and
  the subcategories of a checked category shown as "included by" it.
- "Treat all searches as sensitive" (per store view): no search events, and the search results and the live search
  request their ads without identifiers.
- The IRIOS browser ID and the consent of each order placed from the checkout, in the module's own table
  `irios_media_order`.
- Each registered customer's latest answer about consent, in the module's own table `irios_media_customer`: given on
  the storefront while logged in, withdrawn, or at the checkout of each order. A customer who had said yes and then
  buys without consent, for example from another browser where they never accepted the cookies, withdraws it: the
  store records a withdrawal of that customer, so IRIOS Media erases them.
- Consent withdrawals: the storefront posts the withdrawal to the store (`irios/consent/revoke`) before it clears the
  IRIOS cookies, and the store records it in its own table `irios_media_revocation` (the IRIOS browser ID and, for a
  logged-in customer, their hashed identifiers), once per withdrawal, also when another open tab sends it again
  after the first one removed the IRIOS cookie. A daily cron job,
  `irios_media_purge_revocations`, deletes the withdrawals the storefront has not sent for 90 days.
- REST API for the IRIOS Media sync service (ACL resource `Irios_Media::feed`, no access to Sales or Customers
  needed), with the identifiers already hashed in the store. The API is versioned (`irios-media/v1`), so that a
  breaking change comes as a new version and does not break stores already connected:
  - `GET /V1/irios-media/v1/orders` and `/V1/irios-media/v1/orders/:id`: paid orders, with their amounts with and without
    tax, their payment and shipping methods (by the names the shopper saw at the checkout) and their lines;
  - `GET /V1/irios-media/v1/customers`: registered customers whose latest answer about consent is yes, with or without
    orders;
  - `GET /V1/irios-media/v1/revocations`: consent withdrawals, for the sync service to erase the shopper in IRIOS Media;
  - `GET /V1/irios-media/v1/prices`: the store view's tax settings and the rate of each product tax class, so that
    prices reach IRIOS Media as shoppers see them in the catalog;
  - `GET /V1/irios-media/v1/sync`: where the stock notices go and the secret they are signed with.
- **Store views in several languages.** The store views of a website set up with the same IRIOS Media Store ID are one
  IRIOS Media store: the sync API gives the paid orders of all of them, so purchases made in any language reach IRIOS
  Media.
- **Stock notices.** When an order is placed, the module tells the sync service which products it took stock from
  (`POST https://<IRIOS Media domain>/v1/webhooks/magento/<Store ID>`), so a product that runs out stops being
  advertised within seconds. Nothing to configure: the notice is signed with a secret the module generates (encrypted
  in `core_config_data`), which the sync service reads with `GET /V1/irios-media/v1/sync`. A 2-second timeout, and a
  failure never stops the order.
- **Sponsored Products** in the search results, with the theme's own product cards (Luma and Hyvä), the "Sponsored"
  label and "About this ad"; and in live search dropdowns that list products (at most one, at the top).
  Adding a sponsored card to the cart sends the form key of the shopper's form_key cookie, also on the first page of
  a visit (when the cards may be rendered before the theme stores that cookie).
- **Display (image and video)**: placements at the automatic positions of the category pages (sidebar, desktop only;
  top; in grid; bottom) and product pages (before the description; before the related products), per device, and the
  "IRIOS Media Display" widget for the home page, CMS pages and blocks, with its page type. A creative wider than the
  room the theme leaves (a 728×90 banner in Hyvä's padded product card) is scaled down to fit, never up.
- The Display positions follow the common catalog of every IRIOS Media integration, and the admin shows the name of
  each one, which is also the name of its ad unit in IRIOS Media (`plp-top`, `pdp-main`…; `-mobile` for the mobile
  one). Choosing a position fills in an empty Tag with that name; a typed Tag is never changed. The home page has no
  automatic position, because every home page is different: `home-main` and `home-secondary` are placed by hand with
  the widget, one for each device.
- Ads show sooner: the page opens the connection to the IRIOS Media script domain in the `<head>` (preconnect), and on
  a page with ads `irios-loader.js` is fetched while consent is being read instead of after it.
- The visitor's consent and uids are asked from the `<head>`, as soon as the page starts loading, instead of when the
  module's script runs at the end of the page; the ads, which wait for that answer, start sooner.
- Every ad request (banners, videos and Sponsored Products) carries the store view's language, as IRIOS Media
  requires: its locale as language and region (`es-ES`), the language alone (`es`) if the region is not usable, and
  no ads (instead of an error) if there is no usable locale at all.
- **Push notifications**: the service worker at `/irios-sw.js`, and the permission asked after a purchase (default)
  or after a number of pages, only with consent and not on sensitive pages, and not again for a number of days if the
  shopper said no ("NO" in the invitation, or the browser's prompt closed without allowing); a shopper who leaves
  without answering is asked again on the next visit. The subscription is cancelled when consent is withdrawn.
- Themes other than Luma: where the ads go can be changed from the theme's own `di.xml` (`Model\Selectors`), and so
  can what the anti-flicker hides. Tested with a storefront with no jQuery and no RequireJS, as Hyvä is, and with the
  listing of Hyvä's default theme, where each product card has a `<li>` of its own: the sponsored products and the
  in-grid banner go into the grid as cells of their own.
- Version: the installed version on the General page, and a notice in the admin notifications when a newer release
  is published, checked by Magento's cron twice a day (`irios_media_check_for_updates`).
- Spanish (es_ES) translation of the storefront texts.
- Installable with Composer from Packagist (`composer require iriosmedia/module-irios-media`) once it is submitted
  there, from the release zip as an artifact repository, or unzipped in `app/code/Irios/Media`.
