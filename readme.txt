=== Custom Product Validation ===

Contributors: johirrihan
Tags: woocommerce, validation, product verification, elementor, certification, verify
Requires at least: 5.0
Tested up to: 6.4
Requires PHP: 7.2
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Product validation system with custom validation IDs for WooCommerce. Add verification forms via Elementor widgets.

== Description ==

Custom Product Validation lets you assign unique validation IDs to WooCommerce products so customers can verify authenticity. Use Elementor to add verification forms to any page.

= Features =

* **Custom Post Type** — Stores all product validation IDs in one place
* **WooCommerce Integration** — Add Validation ID, Autograph, Date, and Event to products (Product Data > General)
* **Elementor Widgets** — Two widgets: **Product Validation** (simple form) and **ICON COA Verification** (card layout with logo)
* **Add/Edit Validation ID** — Quick admin page to assign or edit validation data per product
* **AJAX Validation** — Real-time check without page reload
* **Success Popup** — Shows verification ID, product name, image, and custom fields when valid
* **Optional Redirects** — Send users to success or error pages after verification
* **Manage Fields** — Enable/disable and rename fields (Validation ID, Autograph, Date, custom fields)
* **Order Integration** — Validation ID shown in order details, thank-you page, and emails

= Requirements =

* WordPress 5.0+
* WooCommerce 3.0+
* Elementor (for frontend verification forms)
* PHP 7.2+

== Installation ==

1. Install and activate **WooCommerce** and **Elementor**.
2. Upload the plugin folder to `/wp-content/plugins/` or install via Plugins > Add New.
3. Activate **Custom Product Validation**.
4. Go to **Product Validations** in the admin menu to add/edit validation IDs or use **Products** > edit a product > Product Data > General.
5. Edit a page with Elementor and add the **Product Validation** or **ICON COA Verification** widget where you want the form.

= Adding Validation IDs =

* **Option A:** Products > Edit product > Product Data > General — set Product Validation ID (and optional Autograph, Date, Event).
* **Option B:** Product Validations > Add/Edit Validation ID — select product and enter the same fields.

Validation entries sync automatically to the **Product Validations** list.

== Frequently Asked Questions ==

= Do I need Elementor? =

Yes. The verification forms are added via Elementor widgets. Install Elementor to place the forms on your pages.

= Can I change the prefix (e.g. "ICON - ")? =

Yes. In the Elementor widget settings, use the **Input Prefix** field. Default is "ICON - " (with space and hyphen).

= What if a customer pastes "ICON - 12345 - Product Name"? =

The plugin accepts it. It uses the part before " - " when the rest looks like a name, so "ICON - 12345" is used for the lookup.

== Screenshots ==

1. Product Validation widget (label, input, GO button)
2. ICON COA Verification widget (card with logo and VERIFY button)
3. Add/Edit Validation ID admin page
4. Product Validations list
5. Success popup after verification

== Changelog ==

= 1.0.5 =
* Maintenance release; popup, mobile, and print/PDF styling improvements
* Documentation and version alignment with plugin header

= 1.0.0 =
* Initial release
* Custom post type for validation IDs
* WooCommerce product fields (Validation ID, Autograph, Date, Event)
* Elementor widgets: Product Validation, ICON COA Verification
* Add/Edit Validation ID page
* Manage Fields page
* AJAX validation and success/error popup
* Optional success and error redirect URLs
* Validation ID on orders and emails

== Upgrade Notice ==

= 1.0.5 =
Maintenance update. Requires WooCommerce and Elementor.

= 1.0.0 =
Initial release. Requires WooCommerce and Elementor.
