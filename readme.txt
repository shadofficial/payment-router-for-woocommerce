=== Payment Router for WooCommerce ===
Contributors: iamdev
Donate link: https://buymeacoffee.com/subscribeme
Tags: stripe, payment gateway, multi currency, multiple stripe accounts, payment routing
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Route WooCommerce orders to multiple Stripe accounts based on currency, country, order total, or product category. Includes a routing simulator.

== Description ==

WooCommerce stores typically send card payments to one payment account. But
what happens when your business operates across multiple countries,
currencies, brands, or legal entities?

You might need European payments to reach your European business, US payments
to reach your US entity, and orders for a particular product category to reach
a separate business account. Managing all of that through one payment account
makes reconciliation and day-to-day operations unnecessarily complicated.

**Payment Router for WooCommerce lets you connect multiple independent Stripe
accounts and automatically route each order to the right one using rules you
configure.**

Keep one WooCommerce store and one familiar checkout while managing payments
across multiple Stripe accounts.

= Key features =

* **Multiple Stripe accounts:** connect as many independent Stripe accounts as
  your business needs.
* **Currency-based routing:** send orders in different currencies to their
  designated accounts.
* **Country-based routing:** route on billing country, shipping country, or
  either.
* **Order total rules:** choose an account by order amount — above, below, or
  between two amounts.
* **Product category routing:** send orders containing selected categories to
  a specific business account.
* **Routing simulator:** test routing decisions with sample carts before
  accepting real payments.
* **Account verification:** see which Stripe account each set of keys belongs
  to, with a warning when test and live keys do not match.
* **Automatic refund routing:** full and partial refunds go through the
  account that took the original payment.
* **Per-order payment information:** the account and rule used, card brand and
  last four digits, fee, net amount, and a link to the transaction in Stripe.
* **Independent test and live modes:** separate test and live keys for each
  account.
* **Wallets and local payment methods:** Apple Pay, Google Pay, Link and other
  methods you enable in Stripe appear at checkout automatically.
* **Checkout compatibility:** supports WooCommerce classic checkout and
  checkout blocks.
* **HPOS compatibility:** declares compatibility with WooCommerce
  High-Performance Order Storage.
* **Developer API:** add payment providers and routing conditions through
  documented interfaces.

= Who is this plugin for? =

* **International WooCommerce stores:** accept orders in multiple currencies
  and route them to the right Stripe accounts.
* **Multi-brand businesses:** run several brands from one store while keeping
  each brand's payments in its own account.
* **Businesses with multiple legal entities:** keep each company's payments
  separate from the start, instead of sorting them out after checkout.
* **High-volume merchants:** organise payment processing across multiple
  independent accounts with configurable rules.
* **WooCommerce agencies and developers:** build payment routing for clients
  without maintaining a custom payment integration for every project.

= How payment routing works =

Rules are checked from top to bottom, and **the first matching rule wins**.
You can build conditions on currency, billing country, shipping country, order
total, and product category.

For example:

* Currency is EUR → European account
* Currency is USD → US account
* Product category is Furniture → Furniture business account
* Order total is above your threshold → Main account
* No other rule matches → Default account

Each order goes to exactly one Stripe account for its full amount. The plugin
never splits an order across accounts.

If no account can process a cart, the Payment Router payment method is hidden
at checkout rather than failing after the customer has entered their card.

= Test routing before going live =

Payment routing decides where your business receives its money, so it is worth
verifying before customers pay.

The built-in simulator lets you describe a sample cart — currency, country,
order total, and product categories — and shows:

* which Stripe account would receive the payment,
* which rule matched,
* and why the other rules were not selected.

It runs the same decision code as checkout, so what it shows is what will
happen.

= Payment management =

* Refunds are routed through the original payment account automatically,
  including partial refunds.
* Each order records the account and the rule that handled it.
* Card brand, last four digits, fee and net amount are shown on the order.
* A link on each order opens the transaction in Stripe.
* Test and live keys are configured independently, and each order records
  which mode it was paid in.
* Webhooks keep WooCommerce order status in step with Stripe.

= Privacy and credential security =

Stripe API keys are encrypted before they are stored in your WordPress
database. Secret keys are write-only: once saved, no admin screen and no REST
endpoint returns them.

This plugin sends no customer personal data beyond what the payment provider
needs to take the payment. See External services below for exactly what
leaves your server.

= Compatibility =

* WooCommerce classic checkout and checkout blocks
* High-Performance Order Storage (HPOS)
* WooCommerce 9.0 or newer
* WordPress 6.4 or newer
* PHP 8.1 or newer

= Developer extensibility =

Developers can add payment providers and custom routing conditions through a
documented, versioned public API — for example, routing on customer tier,
supplier, delivery method, or your own business rules.

A working reference add-on and the developer contracts are in the public
source repository: https://github.com/shadofficial/payment-router-for-woocommerce

= Free plugin and future extensions =

All multi-account routing described above is included in this free plugin.
There are no limits on the number of accounts, rules, or orders.

A separate paid add-on is planned for advanced payment orchestration,
including percentage-based distribution across accounts, monthly account
limits with overflow, and automatic failover.

= Get started =

Install Payment Router for WooCommerce, connect your Stripe accounts,
configure your routing rules, and test them in the built-in simulator.

= Support and source code =

* Support forum: https://wordpress.org/support/plugin/payment-router-for-woocommerce/
* Source code: https://github.com/shadofficial/payment-router-for-woocommerce

== External services ==

This plugin connects to Stripe to take payments. It does so only after you
have added a Stripe account in the plugin's settings, and only for orders your
rules route to that account.

**Stripe API (api.stripe.com)**

Used on your server to create a payment, read a payment's status, and issue
refunds. For each payment the following is sent: the order total, the
currency, the WooCommerce order ID, an internal reference for the account
used, and an internal hash of the cart the payment was quoted from. Your
Stripe secret key authenticates the request. No customer name, address or
email is sent by this plugin.

When you save or refresh an account's keys, the plugin also asks Stripe which
account the keys belong to. Only your secret key is sent. The account id,
business name, country and default currency that come back are stored in your
database; no email or owner details are kept.

**Stripe.js (js.stripe.com)**

Loaded in the customer's browser on the checkout page to render the card form.
This is required by Stripe, and card details are collected by Stripe directly —
they never reach your server or this plugin.

**Stripe Dashboard (dashboard.stripe.com)**

Used only as a link destination from the WooCommerce order screen, so you can
open a transaction in Stripe. No data is sent to it by this plugin.

Stripe terms of service: https://stripe.com/legal/ssa
Stripe privacy policy: https://stripe.com/privacy

== Installation ==

1. Install and activate WooCommerce 9.0 or newer.
2. Install and activate Payment Router for WooCommerce.
3. Go to **WooCommerce → Payment Router**.
4. Add a payment account and paste in your Stripe keys. Start in test mode.
5. Add your routing rules, and mark one account as the default.
6. Open the simulator and try a few carts you recognise, to confirm each one
   lands where you expect.
7. Enable the payment method under **WooCommerce → Settings → Payments**.
8. Place a test order, check the order screen shows the account you expected,
   then switch the account to live keys.

== Development and source code ==

The full source is public at https://github.com/shadofficial/payment-router-for-woocommerce

The JavaScript in `assets/admin/build` and `assets/checkout/build` is built from
`assets/admin/src` and `assets/checkout/src`, which ship with the plugin.
To rebuild them with Node.js 20 or newer: `npm install`, then `npm run build`.

= Credits =

The credentials icon is from coolicons by Kryston Schwarze, used under the
MIT licence: https://github.com/krystonschwarze/coolicons/blob/main/LICENSE.
Copyright (c) 2026 Kryston Schwarze.

== Frequently Asked Questions ==

= Do I need more than one payment account for this to be useful? =

Yes. This plugin decides *between* accounts, so with a single account there is
nothing for it to decide. It becomes useful the moment you add a second.

= Does it replace my existing payment gateway? =

No. It adds its own card payment method, which routes to whichever of your
connected accounts the rules select. Your other gateways keep working and keep
appearing at checkout alongside it.

= Is one order ever split between two accounts? =

No. Each order goes to exactly one account, for its full amount. Customers see
a single, ordinary payment.

= What happens if no rule matches an order? =

It goes to the account you marked as the default. If no default is set, or the
default cannot handle that particular cart, the payment method is hidden at
checkout instead of failing partway through.

= Does the customer notice anything? =

No. They see a standard card form. Which account receives the money is decided
on your server.

= Are my API keys safe? =

Secret keys are encrypted before being stored, and they are write-only — after
you save them, no admin screen and no REST endpoint in this plugin will return
them. They are decrypted only at the moment a payment is sent.

= Do refunds go back to the right account? =

Yes, automatically. A refund issued from the WooCommerce order screen is sent
through the account that took the original payment, including partial refunds.
You do not have to remember which account that was — the order records it.

= Will this work with my theme and my checkout? =

Yes. Both the block checkout and the classic shortcode checkout are supported,
and the plugin declares full compatibility with High Performance Order Storage.

= Can I route on something that is not in the list? =

Yes, with a small add-on. Routing conditions are a documented, versioned
interface, and a complete working example is kept in the project's source
repository (https://github.com/shadofficial/payment-router-for-woocommerce). You can add a
condition for customer tier, supplier, delivery method or anything else your
business routes on.

= Does it support WooCommerce Subscriptions? =

Not in this release. Renewal payments are not routed.

= Which payment providers are supported? =

Stripe, with as many separate Stripe accounts as you need. Other providers can
be added by add-on plugins built against the plugin's public API.

== Screenshots ==

1. Routing rules, read top to bottom, with the first match winning and a default account for everything else.
2. Connected payment accounts, each with its own status, credentials and limits.
3. Test and live keys for one account, kept apart, with step-by-step setup.
4. The orders list, showing which account each order was routed to.

== Changelog ==

= 0.3.0 =
* Each Stripe account now shows which Stripe account its keys belong to: the business name, account id, country and currency, read straight from Stripe when the keys are saved. The secret key never leaves your server, and no email or owner details are stored.
* A warning now appears when an account's test and live keys belong to different Stripe accounts, or when two accounts are connected to the same Stripe account.
* Fixed: the Payment Router settings in WooCommerce → Payments (Enable/Disable, Title, Description) were not being saved.
* Payment Router now has its own icon and a clearer description in the WooCommerce → Payments list.
* Developers: new `IdentifiesAccounts` interface and `AccountIdentity` value, so other payment providers can show their account details too.

= 0.2.0 =
* Security: a verified webhook can now only act on orders belonging to the account whose signing secret signed it. Previously the order was matched on the payment reference alone, so a party holding one account's webhook secret could have acted on another account's order.
* The account screen now says when payment credentials are encrypted with a key derived from the site's WordPress salts, and warns that rotating those salts would make the stored credentials unreadable.
* Add-ons can now add their own sections to the Payment Router screen, as tabs alongside Home, Rules, Accounts and Simulator, instead of needing a separate admin page.
* New `prwc_admin_assets` action, passing the admin bundle's script handle, for add-ons to enqueue against.
* New `prwc_payment_completed` action, fired when a routed order is paid, passing the order and the account that took the payment. Add-ons enforcing a ceiling on an account, or reporting on one, previously had no way to tell a payment from a decision.
* A failing add-on section no longer takes the screen down with it.

= 0.1.0 =
* Initial release.
* Rule-based routing on currency, country, order total and product category.
* Stripe support with multiple accounts and independent test and live modes.
* Routing simulator that runs the real decision code.
* Refunds routed back through the account that took the payment.
* Webhook handling, and per-order reporting of account, rule, fee and net.
* Public, versioned API for add-on providers and routing conditions.

== Upgrade Notice ==

= 0.3.0 =
Fixes Payment Router settings not saving in WooCommerce → Payments, and shows which Stripe account each set of keys belongs to.

= 0.2.0 =
Contains a security fix to webhook handling on stores with more than one payment account. Add-ons can now appear as sections on the Payment Router screen; update any Payment Router add-on alongside this release.

= 0.1.0 =
First release.
