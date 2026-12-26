=== Cobuyo Smart Bundles for WooCommerce ===
Contributors: syedekram
Tags: frequently bought together, product bundles, upsell, cross-sell, woocommerce
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

"Frequently bought together" bundles that learn from your real orders, add every item to the cart in one click and give a bundle discount.

== Description ==

Cobuyo shows a **"Frequently bought together"** box on your product pages. Shoppers tick the items they want, pick options for variable products, see the bundle price and savings, and add everything to the cart with one click.

What makes Cobuyo different: **it learns from your own orders.** Every paid order teaches Cobuyo which products customers buy together, so your bundles keep getting better without any work.

= Smart bundles =

* **Learns from orders** – products bought together in paid orders are paired automatically. New orders update the pairs in real time.
* **Rebuild from orders** – learn from all your past orders with one click.
* **Your own picks first** – choose bundle products by hand for any product.
* **Never empty** – new stores without orders get cross-sells, upsells and best sellers of the same category.
* **Only products that can be bought** – drafts, private, hidden and out-of-stock products are never suggested.

= One click to the cart =

* Add every selected item to the cart at once, without leaving the page.
* Variable products get an options dropdown inside the bundle.
* Works with classic themes, block themes, the mini cart and the Mini Cart block.

= Bundle discount =

* Percentage or fixed amount per bundle.
* Its own value for any product.
* Applied automatically in the cart when enough bundle items are in it, as one clear "Bundle discount" line.
* Correct with taxes (inclusive or exclusive prices) and with more than one of each item.
* Works with the Cart and Checkout blocks.

= Cart suggestions =

* "Complete your order" under the cart, based on what is already in it.

= Analytics =

* Bundle views, add-to-carts and conversion rate.
* Orders, items, **revenue from bundles** and discount given.
* Daily chart, top bundles and most added products.
* CSV export.

= Easy to place =

* Choose a position: below the "Add to cart" button, below the summary, above related products or in its own tab.
* **Cobuyo Bundle** block for the Site Editor and pages.
* Shortcode: `[cobuyo_bundle]` or `[cobuyo_bundle id="123"]`.

= Built right =

* WooCommerce HPOS (High-Performance Order Storage) compatible.
* Cart and Checkout blocks compatible.
* Fast: bundles are cached, assets load only on pages with a bundle.
* No external services. No personal data stored.
* Translation ready.

== Installation ==

1. Upload the plugin in Plugins → Add New → Upload Plugin and activate it. WooCommerce must be active.
2. Go to WooCommerce → Cobuyo Bundles and check the settings.
3. Existing store? Open the Tools tab and click "Rebuild from orders".
4. Optional: open any product, go to Product data → Cobuyo bundle and pick products by hand.

== Frequently Asked Questions ==

= Where do the suggested products come from? =

First the products you picked on the product edit screen, then products customers bought together in paid orders, then cross-sells, upsells and best sellers of the same category.

= My store has no orders yet. Does it work? =

Yes. Until there are enough orders, Cobuyo fills the bundle with cross-sells, upsells and best sellers. You can also pick products by hand.

= When does the discount apply? =

When at least the number of items set in "Items needed" from one bundle are in the cart. If a shopper removes items, the discount updates automatically.

= Does it work with variable products? =

Yes. Variable products show an options dropdown inside the bundle. Variations that use "Any …" attributes need a choice on the product page, so they are not offered in bundles.

= Does it work with block themes and the Cart/Checkout blocks? =

Yes. The box is added to the product page in block themes too, and the discount appears in the Cart and Checkout blocks.

= Is any data sent outside my site? =

No. Everything runs on your own site. Analytics stores only dates, product IDs, counts and order totals.

== Screenshots ==

1. Bundle box on a product page (cards layout).
2. Bundle discount in the cart, with "Complete your order" suggestions.
3. Settings.
4. Analytics with revenue from bundles.
5. Tools: rebuild from orders and learned pairs.
6. Product data → Cobuyo bundle.

== Changelog ==

= 1.0.0 =
* First release.
