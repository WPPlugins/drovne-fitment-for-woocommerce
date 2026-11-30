=== DROVNE Fitment for WooCommerce ===
Contributors: drovne
Tags: woocommerce, auto parts, fitment, spare parts, compatibility
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tells customers which parts fit what they own, with levels you name, K-Type numbers and search by original part code.

== Description ==

DROVNE Fitment for WooCommerce is an independent plugin. It is not affiliated with or endorsed by Automattic, WooCommerce or the WordPress Foundation.

It tells customers which parts fit what they own: a vehicle, an appliance, a printer. Customers choose what they own once, and the shop shows the parts that fit.

* **Parts finder** as a block, or as the `[drovne_fitment_finder]` shortcode in classic themes and page builders. Each list fills in from the choice above it, down to the model and its year.
* **Catalog filter**: once a model is chosen, shop, category and search pages list only the parts that fit it, plus universal parts. A banner shows the model, with links to show everything or remove it.
* **Fit notice and Compatibility tab** on the product page: whether the part fits the chosen model, the full list of compatible models with years and notes, and the reference codes.
* **Garage without an account**: the shop remembers the chosen model and up to two models chosen before, so a customer with several vehicles or devices switches with one click.
* **CSV import and export** with a preview: nothing changes until you apply it. Three kinds of file (compatibility, reference codes, the model list) and three ways to apply them: add to what is there, replace what the products in the file have, or remove the rows of the file. Large files are written in the background. Exported files import back as they are.
* **K-Type numbers in files**: a compatibility row can name its model by K-Type number alone, so files from catalogs based on TecDoc match your models whatever their names. A model list fills in the years and K-Type numbers your models lack.
* **A page for each model**, when you turn them on: addresses such as /parts/maker/model-125/ list the parts that fit, with their own title, description, canonical address and breadcrumbs, and join the WordPress sitemap. Pages without parts made for the model ask search engines not to index them. The pages live under one page the plugin creates; rename its slug to change the start of every address.
* **Your own levels**: from one to ten, such as make, model, version and engine, with your own names. Add or remove levels at any time: new levels give your models a name you choose, and removing one merges models left with the same names, with their parts and years.
* **K-Type numbers**: each model can carry the TecDoc number of its exact type, unique to that model and searchable in the list.
* **Production years** on each model, or none for things without a model year.
* **Compatibility on every product**: a Compatibility tab in the product editor lists the models a part fits, each chosen level by level, with optional years and a short note such as "rear only". Universal parts fit every model.
* **Original and equivalent codes**: each product lists its OE and equivalent codes. The shop search and the product list in the dashboard find products by code, written with or without spaces, dots and dashes, with exact matches first.
* The whole plugin is free. There is no paid version.

This plugin does not contact any external service and does not track anyone. The chosen models are kept in a cookie on the customer's browser; see the FAQ.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate this plugin from Plugins > Add New.
3. Open WooCommerce > Fitment to review the settings.

== Frequently Asked Questions ==

= Does it work with page caching? =

Pages that depend on the chosen model define DONOTCACHEPAGE, which many caching plugins honour. If your cache ignores it, exclude pages for visitors with the drovne_fitment_model cookie.

= What does the cookie hold? =

The cookie drovne_fitment_model holds the ID of the chosen model and its year, whether the catalog is filtered, and up to two models chosen before. It holds no personal data, lasts 90 days and the choice is removed with the "Remove" link. A suggested paragraph for your privacy policy is in Settings > Privacy.

= What happens to my data when I uninstall the plugin? =

By default models, compatibility and codes are kept. Turn on "Data on uninstall" in the settings to delete them on uninstall.

= Do the model pages work with SEO plugins? =

The pages set their title, description and canonical address through the WordPress functions for them. An SEO plugin that replaces those for every page may show its own instead; check the page source after turning the pages on.

= Does the plugin include vehicle data? =

No. You add your own models by hand or from a file. Catalog data such as TecDoc is licensed by its owner, so none is included.

== Screenshots ==

1. The parts finder: one list per level, the chosen model with its year, and the models chosen before, one click away. Sample data.
2. The shop filtered to the chosen model, with the banner to show everything again. Sample data.
3. A product page: the fit notice under the price and the Compatibility tab with the reference codes. Sample data.
4. A page for one model, as search engines find it. Sample data.
5. The model list in the dashboard: levels, years, K-Type numbers and the products that fit each model. Sample data.
6. The Compatibility tab of the product editor: models chosen level by level, years, notes and reference codes. Sample data.
7. The preview of a CSV import: rows ready, products not found and rows with errors, before anything is saved. Sample data.
8. Settings: levels, the shop, model pages and data on uninstall.

== Changelog ==

= 0.1.0 =
* First version.

== Upgrade Notice ==

= 0.1.0 =
First version.
