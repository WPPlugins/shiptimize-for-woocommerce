=== Shiptimize for WooCommerce ===
Contributors: Shiptimize
Tags: shipping, multi carrier, save, automate, woocommerce
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 5.0.2
Author URI: https://www.shiptimize.me/
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Shiptimize for WooCommerce is a Digital Delivery Management Solution for online stores that helps you save time and money with your shipping. 

== Description ==
*The multi-carrier shipping software that helps you save time and money!*

Shiptimize connects your WooCommerce store to multiple shipping carriers, letting you offer customers more delivery choices at checkout while automating exports, label generation and order status updates — all from one dashboard.

*Why Shiptimize?*

* Offer customers a choice of carriers and delivery options, shown side by side at checkout
* Let customers select a pickup location on an interactive map
* Export orders and generate shipping labels with one click from the WooCommerce orders list
* Automatically sync tracking IDs and order status back to WooCommerce
* Save on shipping costs with our pre-negotiated high-volume contracts, or connect your own carrier contract
* Keep customers updated with automated, branded tracking emails in their own language

== External services ==

= Shiptimize shipping platform =

An active Shiptimize account is required. The plugin connects to https://api.shiptimize.me/v3 to authenticate the store, retrieve carriers and shipping options, find pickup locations, export shipments and create shipping labels. Authentication sends the configured API credentials and store connection information. Pickup searches send the delivery address or search coordinates and carrier. Manual exports, label requests and enabled automatic exports send the order reference, recipient name, delivery address, email, telephone, selected shipping service and pickup location, parcel weights and order items (including customs information when applicable). Label-status requests send the callback reference returned by the platform.
Terms: [https://www.shiptimize.me/terms](https://www.shiptimize.me/terms)
Privacy: [https://www.shiptimize.me/privacy-policy](https://www.shiptimize.me/privacy-policy)

= OpenStreetMap =

When the OpenStreetMap map or address lookup is used, the browser requests map tiles from tile.openstreetmap.org and address search results from nominatim.openstreetmap.org. Tile requests identify the viewed map area; search requests contain the address or postcode and country. These services also receive the browser's IP address and ordinary HTTP request metadata. Requests occur when the pickup map is opened, moved or searched using these providers.
Terms: [https://osmfoundation.org/wiki/Terms_of_Use](https://osmfoundation.org/wiki/Terms_of_Use)
Privacy: [https://osmfoundation.org/wiki/Privacy_Policy](https://osmfoundation.org/wiki/Privacy_Policy)

== Installation ==
1. Download and install the plugin from WordPress dashboard. You can also upload the entire “Shiptimize for Woocommerce” folder to the `/wp-content/plugins/` directory
1. Activate the plugin through the ‘Plugins’ menu in WordPress
1. Go to Settings > Shiptimize Settings and insert your keys to get started.

== Screenshots ==

1. The Shiptimize settings page inside WooCommerce, showing your connected account credentials.
2. Multiple carriers offered side by side at checkout, so customers can pick the one that suits them.
3. Customers choose their preferred pickup point on an interactive map during checkout.

== Changelog ==

= 5.0.2 - 2026-12-04 =
* Confirmed compatibility with WordPress 7.2 and PHP 8.6.

= 5.0.1 - 2026-11-24 =
* Fix: on classic (non-Blocks) checkout, the pickup-location button showed for every shipping method on a carrier, not just the pickup-capable service level(s) — e.g. it appeared for "Home Delivery" as well as "Delivery to ParcelShop." The widget could only resolve pickup eligibility per carrier on classic checkout, not per method; it now reads the same per-method signal the checkout page already renders, same as it long has on Block checkout.

= 5.0.0 - 2026-11-12 =
* Major release: redesigned pickup map and updated checkout pickup selection handling.
* Improve pickup-location address lookup: try the full address, then the street without the house number, then postcode and city, stopping at the first usable result. Autocomplete behaviour is unchanged.
* Preserve separate street, house-number and extension fields when the address can be split confidently; leave ambiguous address formats intact.
* Dropped-pin searches use the dropped location; failed address lookups show an error instead of reusing checkout points.
* Harden API initialization, request URL handling, HTTPS defaults and webhook signature verification.

* Fix: a typed or checkout postcode that had no exact match in the map data could silently resolve to an unrelated place, or to the wrong wide area, instead of the shopper's actual location; both are now rejected so a coarser-but-correct result (or an honest "not found") is shown instead.
* Fix: picking a live address suggestion discarded its own street/house number and reverse-geocoded the coordinates instead, which could land on a less precise or different address than the one actually picked.
* Add distinct messages for "nothing searched yet," "no match found" and "approximate location," so the shopper is never left guessing or shown a city-centre default as if it were exact.
* Remove the pickup-map logging settings section from Settings — not offered as a merchant-facing option in this release.


= 3.0.21 - 2019-01-20 =

Enhancement - Allow users to choose not to display pickup options at checkout

Enhancement - If there is not Tekst in the error, then print the object to the message

= 3.0.22 - 2019-02-11 =

Enhancement - If shipping country is not set, get it from the billing address. Some shops ship only to one country and don't set this field.

= 3.0.23 - 2019-02-11 =

Enhancement - Be more verbose about shipping address errors, display the associated metadata in the error message

= 3.0.24 - 2019-02-12 =

Enhancement - If the don't include on checkout is enabled don't include the scripts in the website.

= 3.0.25 - 2019-02-14 =

Fix - scripts on admin not loading with checkout disabled

= 3.0.3 - 2019-04-18 =

Enhancement - It's now possible to request an account from the settings page

Tweak - Declare supported languages

= 3.0.5 - 2019-04-18 =

Tweak - If we can't get a list of products for an order then exclude the customs object from the shipment

Tweak - If a Client inserts a company name smaller than 2 chars ex: "-" , then we ignore it when sending the info to the API

= 3.0.6 - 2019-06-11 =

Enhancement - If weightbasedshipping is active declare a weightbased shipping method

Tweak - Changed the way we do translation so wordpress won't confuse our function with their translate function

= 3.0.7 - 2019-08-2 =

Fix - If there where global rules in wbs it would show one instance for each shiptimize method.

= 3.0.8 - 2019-09-5 =

Fix - When the state code was a single char, orders where not exported, we are now sending the state name instead.

= 3.0.9 - 2019-09-23 =

Fix - incorrect weight for orders with items with quantities larger than 1

= 3.0.10 - 2019-09-29 =

Enhancement - If the carrier has service levels (such as express and standard), then allow the seller user to assign a particular service level to each instance of the associated "Shipping Method"

= 3.0.11 - 2019-09-29 =

Enhancement - on upgrade request a new token, thus requesting the carriers associated with the contract and regenerating all shipping method classes to grant the service levels are present if available.

= 3.0.12 - 2019-09-29 =

Enhancement - Send list of items with the shipment for CN22 forms.

= 3.0.13 - 2019-10-01 =

Enhancement - send special chars html encoded to avoid charset conflicts

Enhancement - avoid conflicts with other plugins that print to fragments by pushing our filter down the line

= 3.0.14- 2019-10-10 =

Fix - Not all items in an order are products

= 3.0.15- 2019-10-10 =

Fix - For orders with many items, the customs description was not being sent.

Fix - Do not presume units of weight

= 3.0.15- 2019-10-10 =

Fix - On some systems woo does not return a list of items for an order. If we can't get it, then don't send Customs information and issue a warning.

= 3.0.17- 2019-10-24 =

Fix - replace all non latin1 character by their ascii equivalents

Fix - Trim emails before sending them to API

= 3.0.18 - 2019-10-24 =

Enhancement - Allow users in Brazil to configure CPF/CNPJ and neighborhood fields so we can send them to the API

= 3.0.19 - 2019-11-19 =

Enhancement - If the user did not configure the plugin correctly add a warning on export

= 3.0.20 - 2019-12-09 =

Fix - on latter versions of Woo clicking any button on checkout will submit the order form, we should prevent default on click on "choose pickup locations".

= 3.0.26 - 2020-03-31 =

Enhancement - Automatic export available

Enhancement - Support for Dokan plugin

= 3.0.27 - 2020-04-07 =

Enhancement - Clean invalid; <3 characters; companyNames

= 3.1.0 - 2020-04-27 =

Enhancement - Add options for servicelevel, cash service, send insured when possible.

Enhancement - Do not html encode anything in the ascii space

= 3.1.1 - 2020-04-29 =

fix - incorrect dutch translation in options page

= 3.1.2 - 2020-05-07 =

fix - If clients repeat the city name in the postal code, ignore it.

= 3.1.3 - 2020-06-19 =

fix - Change the way we detect if it's a dev machine.

= 3.1.4 - 2020-10-22 =

Enhancement - Compatibility with wcfm from WCLovers

Enhancement - Style changes to improve compatibility with custom themes

= 3.1.5 - 2020-10-23 =

fix - Change the way we detect the marketplace in the order

= 3.1.6 - 2020-10-23 =

fix - Use of deprecated function to split string

= 3.1.7 - 2020-10-23 =

Enhancement - Added 3 zones PT Continente, PT Ilhas and ES Canarias

= 3.1.8 - 2020-10-23 =

Fix - Conflict with WPML derived from the way we declare the route used to receive api updates

= 3.1.9 - 2020-10-23 =

Fix - Always check if the shiptimize routes are present with each request, add them if not

Enhancement - change the way we espace characters to trash anything not in our list of diacriticals that is larger than 2 bytes

= 3.1.10 - 2020-12-12 =

fix - language install fails when done via wp client command line

= 3.1.11 - 2020-12-21 =

Enhancement - WCFM Master account - only admin user can edit vendor connections, add link to export from order details , admin can submit form to request new vendor account , list all status as possible autoexport status , for master account skip the has account form and just connect the account

= 3.1.12 - 2020-12-23 =

Enhancement - resurrect basic integration with dokan

Enhancement - added saturday delivery to allowed options

Enhancement - tracking updates now are added to order notes so they can be picked up by other third party integrations like Channable

= 3.1.13 - 2020-12-23 =

Fix - make sure all includes are done with absolute paths, seems to be an issue with some shared hostings.

= 3.1.14 - 2021-01-20 =

Enhancement - Added compatibility with Wordpress network "Network Activate". Installs the plugins on all sites in the network.

= 3.1.15 - 2021-01-26 =

Enhancement - Changed Format by which we append the tracking id to the order notes to TRACKING<trackingid>

= 3.1.16 - 2021-02-12 =

Enhancement - Make declaring provinces for Portugal optional and available only for marketplace integrations

= 3.1.17 - 2021-02-21 =

fix - compatibility regions

enhancement - some pickup points now have a specific type and a different icon

= 3.1.18 - 2021-02-21 =

fix - compatibility with custom wp structures such as those used by bedrock

= 3.1.19 - 2021-02-21 =

fix - Deprecate customs description in favor of item list.

= 3.1.20 - 2021-04-01 =

enhancement - add dhl 2c options

= 3.1.21 - 2021-04-01 =

fix - conflict in declaring states for Portugal

= 3.1.22 - 2021-04-01 =

fix - dokan shiptimize settings not showing up for vendor

= 3.1.23 - 2021-05-04 =

enhancement - It's now possible to set the following options "delivery window", "fragile", "delivery attempts"

= 3.1.24 - 2021-05-13 =

enhancement - add necessary changes to pull shipping method list to be used in the rulebook

= 3.1.25 - 2021-06-13 =

enhancement - don't die when we can't write the shipping method class, just log the error.

= 3.1.26 - 2021-06-13 =

fix - Error when carrier name contains breaking characters in the filename

= 3.1.27 - 2021-07-14 =

enhancement - tested with wordpress 5.8

enhancement COD - if the payment method is COD, check if the assigned carrier supports COD, then add COD option with order value

= 3.1.28 - 2021-08-06 =

enhancement - make "activate pickup" option available in shipping methods

= 3.1.29 - 2021-08-23 =

enhancement - only send state to the API if we can get an iso code

= 3.1.30 - 2021-09-20 =

enhancement - Better error handling when there's an error in our API. Still display no point to the client, log the error to the console.

= 3.1.31 - 2021-09-27 =

enhancement - Add "return label" option when available for the carrier & client

= 3.1.32 - 2021-11-02 =

fix - issue with exported icons not showing

= 3.1.33 - 2021-11-10 =

fix - issue with custom themes that don't use checkboxes to display the selected shipping method

enhancement - add a loading stage to the pickup point retrieval

= 3.1.34 - 20212-02-09 =

enhancement - print label directly from the woocommerce, allow shop admins to choose a service point behaviour (optional, mandatory, not available)

= 3.1.35 - 20212-02-21 =

enhancement - Copy changes

= 3.1.36 - 20212-03-08 =

fix - If there is a trailing / in the homeurl, then remove it

= 3.1.37 - 20212-03-23 =

enhancement - obfuscate keys

= 3.1.38 - 20212-03-28 =

enhancement - If the translation does not exist in the current language serve the english translation

= 3.1.39 - 20212-03-28 =

enhancement - On some websites plugin_dir_url will return http when serving the website via https, always check if ssl and append the https there

enhancement - Also send the shipping method name so it can be used in the rulebook

= 3.1.40 - 20212-03-28 =

enhancement - don't declare a label with the hidden field to store the point id, as woo will still display it

= 3.1.41 - 20212-04-13 =

enhancement - allow users to declare Free shipping With one of our carriers

= 3.1.42 - 20212-04-20 =

enhancement - Option to hide other shipping methods when free shipping is available

= 3.1.43 - 20212-05-12 =

enhancement - Bulk label printing from woocommerce

fix - Also update the status to label printed when we receive a tracking id from the API

= 3.1.44 - 20212-05-12 =

enhancement - Receive updates using the WP API

= 3.1.45 - 20212-05-17 =

enhancement - Make receiving updates via the API default behaviour

= 3.1.47 - 20222-06-22 =

fix - openmap make sure we parse lat,lng coords as floats regardless of the format we receive them in.

enhancement - print the button before payment instead of after shipment because some themes will break with it

= 3.1.48 - 2022-07-16 =

fix - service level label not shown for weight based shipping

fix - if no option is selected don't send the option at all

= 3.1.49 - 2022-07-16 =

enhancement - Support for Sequential Order Numbers Pro

= 3.1.50 - 2022-08-19 =

enhancement - Store tracking id that comes with the label response, that way if the shop update from app fails because of a broken route, it's already there.

= 3.1.51 - 2022-08-19 =

enhancement - Always round weights down, some shops will define weights with decimals even in grams. The smaller unit of weight which the API accepts is grams.

= 3.1.52 - 2022-08-26 =

fix - Total weight did not account for quantity.

= 3.1.53 - 2022-09-07 =

fix - Item weight should be the weight of the item, not the total of the quantity indicated

= 3.1.55 - 2022-10-17 =

enhancement - If plugin Advanced Shipping is installed and active allow sellers to specify certain classes where our shipping methods will not display at checkout.

= 3.1.56 - 2022-10-18 =

fix - If hide shipping methods was enabled and only rates that can't display because of class constraints match, then no rates would not display.

= 3.1.57 - 2022-10-18 =

fix - When selecting the shipping method the value of shipping was not added to total.

= 3.1.58 - 2022-10-26 =

Enhancement - When hiding all shipping methods not free, make sure only activate feature if the at least one free shipping is not "local pickup".

= 3.1.59 - 2022-11-01 =

Fix - when sending item weight to the api, send the individual item weight not qty * item_weight

= 3.1.60 - 2022-11-01 =

Fix - Some shops seem to load shipping methods before the plugin is loaded, triggering an error in trying to use a method in the plugin. We've written a fallback

= 3.1.61 - 2022-11-01 =

Fix - compatibility with "advanced trable rates" restaured.

= 3.1.62 - 2022-11-16 =

Fix - Issue with re-exporting a shipment that was exported and then deleted in the app.

= 3.1.63 - 2022-11-16 =

Fix - Error with Weight Based Shipping methods

= 3.1.64 - 2022-12-07 =

Fix - Error when creating labels from websites that use custom order numbers

= 3.1.65 - 2023-01-12 =

Enhancement - By default, do not export orders that contain only virtual products, do not include virtual products when exporting.

= 3.1.66 - 2023-01-13 =

Enhancement - Do not export orders set to be picked up at the shop (Local Pickup)

= 3.1.67 - 2023-03-09 =

Enhancement - Allow users to map Flexible Checkout Fields to Address Fields. Mapped fields will be sent to the API when order is exported.

= 3.1.68 - 2023-04-20 =

BugFix - Issue in displaying the selected sub option of extra options in carrier settings.

Enhancement - Collect extra info such as packstation id

Enhancement - Warn that multiple orders in the same label pdf are only possible via the app.

= 3.1.69 - 2023-05-15 =

Enhancement - Enable multi order label print when allowed for client

= 3.1.70 - 2023-05-15 =

BugFix - Issue in exporting orders incorrectly assigning a point selection.

= 3.1.71 - 2023-06-23 =

BugFix - Collection option not recognized when exporting.

= 3.1.72 - 2023-09-27 =

BugFix - Check if plugins array key is set before using it

BugFix - Fix the call of is_virtual on empty product

BugFix - shippingMethods typo fix

= 3.1.73 - 2023-10-12 =

BugFix - Change getInstance method calling for carriers

= 3.1.74 - 2023-10-17 =

Enhancement - Language files update

= 3.1.75 - 2023-10-27 =

Enhancement - frontend recompile because of old functionality removal

= 3.1.76 - 2023-12-04 =

Enhancement - Check if HPOS is enabled in for actions and filters, use HPOS friendly actions if it’s enabled.

Enhancement - Remove any direct usage of the posts table and change it with the orders table

= 3.1.77 - 2023-12-04 =

Fix - Add forgotten HPOS compatability action

= 3.1.78 - 2023-12-07 =

fix - version update

= 3.1.80 - 2024-02-08 =

Enhancement - Upgrade the service point map functionality to have a search option, supports ability to scroll on the map and display the closest pickup points to the scrolled spot.

= 3.1.82 - 2024-02-29 =

fix - Close map on point selection

= 3.1.83 - 2024-04-03 =

fix - Frontend recompilation

fix - Version update

= 3.1.84 - 2024-21-03 =

fix - Map select box positioning update

= 3.1.85 - 2024-10-04 =

fix - Pickup point map showing up on non checkout pages

Enhancement - Label print functionality update to be part of /shipments request

fix - Added forgotten carrier pickup point pins

= 3.1.86 - 2024-18-04 =

Enhancement - Support both classic and block based checkout with the pickup point map

fix - Pickup point map refactor

= 3.1.88 - 2024-23-05 =

Enhancement - multi carrier block based checkout support

fix - Pickup point map css refactor

= 3.1.90 - 2024-08-08 =

Enhancement - Support both classic and block based checkout with the pickup point map

fix - Adding needed assets for the pickup point map

fix - Frontend recompilation and geolocation functionality change

fix - Pickup point map refactor

= 4.0.0 - 2025-10-03 =

Enhancement - block based checkout support and theme compatability with the pickup point map

Enhancement - security increase with nonce validation and user role checking

Enhancement - field sanitization and escaping

Enhancement - using of prepared statements in SQL queries for added security

Enhancement - Removal of unnecessary input fields in shipping method creation

fix - Removed unnecessary marker assets from the pickup point map

fix - Frontend recompilation and geolocation functionality change

fix - Added translations for all back end and front end plugin text

= 4.0.2 - 2025-29-05 =

= Technical Changes =

Fix - Update of correct Tracking URL added in order detail page Custom fields block after label create

Fix - Deletion of 'Label Printing Consent' blok in Plugin settings and default to Consent

Fix - Update language strings

Fix - Solution to prevent 'Not valid JSON error' and 'PHP Fatal error' for certain Woo versions

Enhancement- Upgrade visual components (button to select Pickup points & Checkout map)

Enhancement- Mobile friendly display of checkout map

Enhancement - Plugin mapping SKU to Article Number field

= 4.0.3 - 2025-24-06 =

= Technical Changes =

Fix - PHP compatibility warnings

Fix - Status updates correctly when orders are exported

Fix - Resolves PHP deprecation warnings related to strpos() usage in PHP 8.1+ environments.

Fix - Callback URL resets during pagination, preventing the print label action from being re-triggered.

Enhancement - Update database schema to include required labelurl column

Enhancement - Database upgrade function with proper error handling

Enhancement - Add explicit property declarations replacing deprecated dynamic properties

Enhancement - Improve JSON parsing with better error handling

Enhancement - SQL query security with prepared statements

= 4.0.4 - 2025-29-09 =

Fix - Free Shipping Default Pickup Behavior Bug

Fix - Pickup Session Clearing AJAX Error (400 Bad Request)

Fix - Restore the pickup-point button for mandatory flat-rate pickup.

Fix - Remove Service Level Option from Weight-Based Shipping

Fix - Pickup session now properly cleared when changing from pickup to non-pickup shipping methods

Enhancement - Add automatic Database Schema Update for Label URL Storage to prevent "No Labels to print" error

Enhancement - Add loader before map loads to Improve user experience

Enhancement - Make the mapfull responsive accross all devices

= 4.0.5 - 2025-11-21 =
Fix - Add compatibility function to make the map display with elementor checkout
Fix - Add event listeners that actively monitors and restores the pickup button dissapearing on shipping method change.
Fix - Added type validation using `is_object()` and `is_array()` to fix CarrierId Property Assignment Error

= 4.0.6 - 2025-12-09 =

Fix - Correct the Automatic Export status-saving logic to ensure automatic exports run as expected. 
Feature - Add support for importing HS Code and Country of Origin from WooCommerce custom product attributes when available.

= 4.0.7 - 2026-01-12 =
Fix - Resolved a fatal error when creating labels via Bulk Actions, ensuring bulk label generation works reliably without crashing.
Fix - Improved API authentication error handling to prevent generic “Invalid keys” messages and provide clearer, actionable feedback when connection or credential issues occur.

= 4.0.8 - 2026-02-11 =
Fix — Settings page crash preventing access to the plugin settings 

Fix — Added custom method to resolve error "Call to undefined method WC_Countries::get_country_alpha3()" that was preventing label printing and order export  

Enhancement — Added a "Reset Export Status" button in the order actions dropdown that lets merchants reset the status and re-export orders

= 4.0.9 - 2026-03-16 =

Fix - Carrier ID not being passed to the pickup widget before map open on classic checkout templates causing the PUDO map to fail

Fix - Map markers now display correctly with the right size and fallback image

Fix - Fatal error on checkout page now resolved

Fix - PostNL location crashing the page when clicked, now fixed

Fix - Checkout page no longer freezes after re-selecting a pickup point

Fix - Pickup button visibility detection across different checkout types including Classic

Fix - Deprecated get_meta() usage causing PHP fatal error on newer WooCommerce versions when visiting cart page

Fix - Label printing infinite spinner caused by large PDF payload being sent to the browser

= 4.1.0 - 2026-05-06 =

Fix - Resolved block and classic checkout incompatibility causing the pickup point to not display correctly on the order received page

Fix - Pickup point now correctly displayed inside the shipping address block on the order confirmation page

Fix - Mandatory pickup point is now properly enforced, orders cannot be completed without selecting a pickup location when required by the carrier

Fix - API error responses are now correctly captured and displayed, giving clearer feedback when an export fails

Fix - Resolved fatal error on WooCommerce 10.8.1 caused by unsupported method call on shipping rate object

Fix - Geocoding no longer crashes the map when the address lookup returns no results

Enhancement - Google Maps key is now fetched automatically from the API, no longer requires manual entry in plugin settings

Enhancement - Improved checkout performance and stability through internal code optimisation

= 4.1.1 - 2026-06-08 =
Fix: Pickup point button unresponsive in certain server environments due to a conflict between PHP-rendered markup and the JavaScript event handler

= 4.1.2 - 2026-07-01 =
Enhancement - Customer delivery address now shown as a pin on the pickup point map for easier navigation

Enhancement - Pickup point details now included in WooCommerce order confirmation emails

Enhancement - Map now validates address fields upfront and guides the customer before attempting to load pickup points

Enhancement - Mandatory pickup reminder now surfaces at the most relevant stage of checkout for a clearer user experience

Enhancement - Pickup point label in checkout now displays the full location details consistent with the map and list view

= 4.1.3 - 2026-09-28 =

Enhancement - Replaced runtime-generated carrier classes with class_alias()-based registration for more reliable upgrades and broader hosting compatibility.

Enhancement - Added HMAC v2 support for complete and consistent order status and tracking callbacks.

Enhancement - Improved activation and dependency handling across WordPress and WooCommerce environments.

Enhancement - Improved database operations, WooCommerce logging, and AJAX-loaded shipping settings.

Fix - Corrected settings-page controls, carrier option persistence, and callback field handling.

Fix - Corrected the external-service terms and privacy links.

= 4.1.4 - 2026-10-07 =

Fix - Corrected Print label request validation that could return an HTTP 403 error.

= 4.1.5 - 2026-10-08 =

Enhancement - Rebuilt the pickup-point map: improved search and a clearer list and map view.

Enhancement - Added an opt-in, anonymous usage log for the pickup map to help us improve it.

Fix - Mandatory pickup point selection is now enforced on the block checkout as well as the classic checkout.

Fix - Corrected the plugin version reported to the API.

Fix - Corrected a version-comparison bug that could skip upgrade routines between patch releases.

Fix - Hardened the pickup-location address lookup against oversized or malformed input.

Fix - Corrected shipping-method detection on sites that load both the block and classic checkout assets on the same page.
