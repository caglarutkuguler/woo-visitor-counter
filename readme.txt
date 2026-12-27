=== MEG Live Visitor Counter for WooCommerce ===
Contributors: megventure
Tags: social proof, visitor counter, sales counter, stock, woocommerce
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Real figures on your product pages: recent visitors, units sold and shopping carts. No invented numbers, no tracking cookie, works with page caches.

== Description ==

= Real numbers only =

This plugin has no random numbers, no minimum that is added and no multiplier. Recent visitors, sales, carts and stock never take a starting value: when a real figure is below the threshold you set, nothing is shown. Invented urgency and popularity claims can be treated as a misleading commercial practice under EU and UK consumer law; a quiet shop therefore shows less, and that is intended.

= What can be shown =

* Visitors who viewed the product in the last 15, 30 or 60 minutes. The number includes the person reading the page. It is not a claim that they are all still on the page.
* Units sold in the last 24 hours, 7 days or 30 days, from orders with a paid status, placed in the period. Returned units and refunded or cancelled orders are left out. An amount-only partial refund does not change the units.
* Number of shopping carts that hold the product and changed in the last 1, 6, 24 or 48 hours. A placed order takes its cart out.
* Low stock (off by default), from WooCommerce stock data and its low stock threshold. WooCommerce can already print the stock level itself.
* A store-wide recent visitor figure for a shortcode (off by default).
* A running total of visits to the store (off by default, shortcode `[megv_total_visits]`). It is the only figure that accepts a starting value, so that a shop can carry over the count of a previous counter. The value is 0 unless you set it. Enter only visits your shop really had. A visit is one visitor arriving after at least one visitor time window without a page view.

Each indicator can be switched off and has its own threshold (default: 3 visitors, 2 sales, 2 carts).

= Where =

Product page (automatic, or the "Live product figures" block, or `[megv_social_proof]` / `[megv_social_proof id="12"]`), optionally shop and category lists, `[megv_store_visitors]` and `[megv_total_visits]`.

= Caching and load =

No figure is written into the page, so full page caches and CDNs can keep it. After the page is seen, one small POST request (`/wp-json/megv-vc/v1/pulse`) counts the visit and returns the texts; its answer is sent with `no-store`. Counting uses the database connection WordPress already has and one table of the plugin: at most one write per page view, and none when the same visitor was counted less than a minute before. The request still starts WordPress, so it uses PHP and one database connection like any other uncached request: on hosting that limits new connections, count it in. The sales table is rebuilt from orders by WP-Cron, every ten minutes and about a minute after an order changes, never during a page view. Only the newest 2,000 orders of the period are read. If WP-Cron is switched off and nothing else runs it, the sales figure disappears after an hour.

= Privacy =

No cookie, local storage or browser fingerprinting script is used for visitor counting. On the server the network address and browser name are turned into a keyed code with a key that changes daily and is derived from the secret keys of your site; the address is not stored. Someone who has both those secret keys and the table could test addresses against a code while its row still exists. Visitor codes are deleted within about two hours. Carts are told apart by a random number inside the WooCommerce cart session, which WooCommerce itself keeps with its own cookie; it leaves the counting table within about two days. Old rows are removed by WP-Cron, so on a site without traffic they stay until the next visit. Whether this needs consent or a privacy notice in your country is your decision; we have not had it confirmed by a lawyer. The personal data export and erase tools of WordPress include the cart counting rows of customers with an account; visitor codes cannot be looked up by e-mail address. A suggested privacy policy text is added under Settings > Privacy.

= Limits =

* Visitors are approximate: one person on two devices counts twice; people sharing an address and browser version count once.
* Behind a proxy or CDN that hides visitor addresses, more people are merged and one product can reach at most 50 visitors (the visit total is lower too). Use the `megv_vc_client_ip` filter to pass the real address, only if your proxy sets it reliably.
* A visit is not counted for programs recognised by their browser name, automated browsers, prefetched or preview pages, staff who can edit products, and browsers without JavaScript. A program that imitates a browser can still be counted.
* Each list counts at most 1,000 visitors or carts.
* Opening a product in a quick view window (MEG Quick View) is not counted as a visit.
* On a network of sites, deleting the plugin cleans up the main site only.
* Sentences use the site language.

= For developers =

`megv_vc_should_count` (can only refuse a visit, for example until consent is given), `megv_vc_client_ip`, `megv_vc_per_source_limit`.

== Installation ==

1. Install and activate the plugin. WooCommerce is required.
2. Set it up under WooCommerce > Settings > Products > Live visitor counter.

== Frequently Asked Questions ==

= I see nothing =

The real figures are still below your thresholds, or you are signed in as shop staff (your visits are not counted). Sales appear only after WP-Cron has run.

= Can I start from a higher number? =

Only the visit total has a starting value, for visits counted by a counter you used before. Recent visitors, sales, carts and stock have none.

== Changelog ==

= 1.0.0 =
* First release.
