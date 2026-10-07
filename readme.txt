=== Marx IPG Payment Gateway for WooCommerce ===
Contributors: Mcs Web Design
Tags: woocommerce, payment gateway, marx, ipg, credit card, payment
Requires at least: 5.0
Tested up to: 6.2
Requires PHP: 7.2
Stable tag: 5.1.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Integrates Marx Internet Payment Gateway (IPG) with WooCommerce, allowing you to accept credit and debit card payments.

== Description ==

The Marx IPG Payment Gateway for WooCommerce plugin allows you to accept credit and debit card payments directly on your WooCommerce store through the Marx Internet Payment Gateway (IPG).

= Features =
* Accept VISA, MasterCard, UnionPay, AMEX, Discover, and Diners Club credit/debit cards
* Secure 3D Secure (3DS) authentication
* Sandbox mode for testing
* Detailed transaction information
* Configurable payment settings

= Requirements =
* WordPress 5.0 or higher
* WooCommerce 4.0 or higher
* PHP 7.2 or higher
* A Marx IPG merchant account

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/marx-ipg-woocommerce` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to WooCommerce > Settings > Payments and click on "Marx IPG" to configure the payment gateway.
4. Enter your Marx IPG Merchant API Key and configure other settings as needed.

== Frequently Asked Questions ==

= Do I need a Marx IPG merchant account to use this plugin? =

Yes, you need to have a merchant account with Marx to use this payment gateway. Visit [marx.lk](https://marx.lk) to register for an account.

= Is this payment gateway secure? =

Yes, the Marx IPG uses 3D Secure (3DS) authentication to verify card payments, providing an additional layer of security for transactions.

= Can I test the payment gateway before going live? =

Yes, the plugin includes a sandbox mode that allows you to test the payment process using test credentials provided by Marx.

= What payment methods are supported? =

The gateway supports VISA, MasterCard, UnionPay, AMEX, Discover, and Diners Club credit and debit cards.

== Screenshots ==

1. Payment gateway settings
2. Checkout page with Marx IPG payment option
3. Payment confirmation page

== Changelog ==

= 5.1.0 =
* Corrected the Marx logo asset reference and checkout presentation for classic and Blocks checkout.
* Removed the unsupported refund capability declaration.
* Limited Marx gateway diagnostics and callback logging to the enabled Debug Log setting.
* Added compatibility declaration for WooCommerce High-Performance Order Storage (HPOS).

= 5.0.0 =
* Added WooCommerce Checkout Blocks support while preserving the classic checkout integration.
* Added card, AMEX, and Pay by Bank options to the Checkout Blocks payment component.
* Normalized supported Sri Lankan mobile formats before sending valid customer phone values to Marx IPG.

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.0.0 =
Initial release of the Marx IPG Payment Gateway for WooCommerce plugin.

== Support ==

For any assistance regarding your merchant account, visit [marx.lk](https://marx.lk) or contact support at support@marx.lk.
