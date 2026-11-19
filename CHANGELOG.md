# Changelog

## Unreleased

### Added

- Display: new automatic position **Category: top**, right above the products (after the top toolbar), the opposite
  of "Category: bottom". It is where most retailers place their banners in a listing.
- **Sensitive categories** (Stores → Configuration → IRIOS Media → Sensitive Categories): health categories whose
  pages, products and purchases are never tied to the shopper (GDPR, art. 9; Digital Services Act, art. 26.3). A
  category covers all its subcategories, also the ones created later; a product is sensitive if any of its categories
  is (a variant, also through its configurable). No events are sent from those pages, cart events go without those
  products (and are not sent if none is left), the ads there are requested without identifiers (as without consent)
  and the sync API leaves out the orders with any of those products. What cannot be checked counts as sensitive.
- "Treat all searches as sensitive" (off by default, per store view): no search events, and the search results and the
  live search request their ads without identifiers.

### Changed

- Display: "Category: sidebar" is desktop only. A sidebar placement for all devices or for mobile is not saved (on
  phones the sidebar is far below the products, so the ad would be requested and not seen); one saved for all devices
  before this version keeps working, on desktop only.

- Display: the "Category: sidebar" placement goes at the end of the sidebar, below the layered navigation, instead of
  at the top: the filters stay where the shopper expects them.

### Fixed

- Themes other than Luma: where the ads go is overridable from the store's own `di.xml` (`Model\Selectors`), and
  so is what the anti-flicker hides. Covered by tests of a storefront with no jQuery and no RequireJS, as Hyvä is.
- The storefront JS is one file per thing it does (`web/js/src`), built into the file Magento serves.
- Looking for a new version runs on Magento's cron, twice a day, instead of hanging off every admin page load:
  the first request after the cached answer expired used to wait for GitHub before rendering.


### Added

- Configuration in Stores → Configuration → IRIOS Media, per store view, by ad format: Sponsored Products, Display
  (image and video placements, with the format of each ad unit) and push notifications. Tables validated when saved
  (also with `bin/magento config:set`).
- Page type (`pageType`) of home, search, category, product, cart, checkout and order success pages.
- Consent: Magento cookie restriction notice, an external consent platform (`window.IriosMagento.setConsent()`) or
  always. Private content section `irios` with consent and the uids of the logged-in customer.
- IRIOS Media tracker loaded only with consent; IRIOS Media domain added to the Content Security Policy.
- Shopper events: page, category, search, product and variant views, cart changes (wherever they happen), cart view
  and checkout; uids of logged-in customers (customer ID, email and phone hashes).
- The IRIOS browser ID is kept on each order placed with consent (`irios_uid`, `irios_consent`) in the module's own
  table `irios_media_order`.
- REST API for the IRIOS Media sync service (`/V1/irios-media/orders`, `/V1/irios-media/customers`, ACL resource
  `Irios_Media::feed`): paid orders and customers with the identifiers already hashed in the store; no access to Sales
  or Customers is needed.
- Sponsored Products in the search results, with the theme's own product cards (Luma and Hyvä), the "Sponsored"
  label and "About this ad"; and in live search dropdowns that list products (at most one, at the top).
- Display (image and video): placements at the automatic positions of the category and product pages, per device,
  and the "IRIOS Media Display" widget for the home page, CMS pages and blocks, with its page type.
- Push notifications: the service worker at `/irios-sw.js`, and the permission asked after a purchase (default) or
  after a number of pages, only with consent, not again for a number of days; the subscription is cancelled when
  consent is withdrawn.
- End-to-end tests (Playwright) with an IRIOS Media simulator.
- Version: the installed version in the configuration, and a notice in the admin notifications when a newer release
  is published (checked at most once every 12 hours).
