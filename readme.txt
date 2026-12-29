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

Send orders to different Stripe accounts based on currency, country, order value or product — one store, several merchant accounts, no code.

== Description ==

WooCommerce lets you take card payments into exactly one account. For most
stores that is fine. For yours, it might be the thing you have been working
around for a year.

If you sell in several currencies, trade through more than one legal entity,
or keep separate books for separate brands, that single account turns into
converted currency you did not want converted, a year-end reconciliation that
takes days, and one Stripe account carrying every rupee, euro and dollar your
business makes.

**Payment Router for WooCommerce lets you connect as many payment accounts as
you need and decide, per order, which one takes the money.**

You write the rules in plain terms — *orders in EUR go to the European
account*, *orders over 50,000 go to the main account*, *furniture goes to the
furniture company* — and every checkout follows them. Customers see a normal
card form and never know anything happened.

= Who this is for =

* **Multi-currency sellers** who want EUR settling into a European account and
  USD into a US one, instead of paying to convert everything into a single
  currency
* **Businesses running more than one legal entity or brand** from one
  WooCommerce store, who need each one's revenue in its own account from the
  start rather than untangled afterwards
* **Higher-volume merchants** who would rather not have every order in their
  business flowing through one payment account
* **Agencies and developers** building any of the above for a client, who want
  the routing to be configuration a client can read, not code only you
  understand

If you have one payment account and no plans for a second, you do not need
this plugin yet. It is built for the moment one account stops being enough.

= How routing works =

Rules run top to bottom, and the first one that matches wins — the same way
you would read them aloud. Anything that matches no rule goes to the account
you mark as the default.

You can route on:

* **Currency** — what the cart is priced in
* **Country** — billing, shipping, or either
* **Order total** — above, below, or between two amounts
* **Product category** — whether the cart contains particular categories

Each order goes to **one** account, for its full amount. Nothing is ever split
or divided, and nothing changes for the customer.

If no account can handle a cart, the payment method is quietly hidden at
checkout rather than failing after the customer has typed their card number.

= Check it before you trust it with real money =

Routing rules are the kind of thing you want to be certain about, because the
cost of getting them wrong is money in the wrong company's account.

So the plugin includes a **simulator**. Describe a cart — currency, country,
total, categories — and it shows you which account would take the payment,
which rule decided it, and why every other rule was passed over. It runs the
same code the checkout runs, so what it shows you is what will happen.

Change a rule, run it again, and see the difference before a single customer
is affected.

= What else it handles =

* **Refunds** go back through the account that took the original payment,
  automatically, from the normal WooCommerce refund screen — including partial
  refunds
* **Every order shows its own history**: which account and which rule handled
  it, the card brand and last four digits, the fee, the net amount, and a link
  straight to the transaction in Stripe
* **Test and live keys per account**, switched independently, with the mode
  recorded on each order — so a past order never misreports how it was paid
* **Wallets and local payment methods** you have enabled in Stripe, such as
  Apple Pay, Google Pay and Link, appear at checkout automatically
* **Webhooks** keep order status in step with the provider
* **Block checkout and classic checkout** are both supported, and High
  Performance Order Storage is fully supported and declared

= Built to be extended =

Additional payment providers and additional routing conditions can be added by
other plugins, through a documented and versioned API. The interfaces, and
the rules governing what may change in them, are documented in the plugin's
`src/Contracts` directory, and a complete working reference add-on is kept in
the project's source repository: https://github.com/shadofficial/payment-router-for-woocommerce

If you need to route on something specific to your business — customer tier,
supplier, delivery method — it can be added as a condition without forking
anything.

= What is planned =

Everything described above is in this free plugin and will stay in it.

A paid add-on is planned for routing decisions that go beyond picking one
account: distributing order volume across several accounts by percentage,
monthly limits per account with overflow to another, and automatic failover
when an account is unavailable. The free plugin is not limited in order
volume, account count or rule count to make room for it.

= Privacy =

Your payment provider API keys are encrypted before they are stored in your
own database. Secret keys are write-only: once saved, no screen and no REST
endpoint in this plugin will give them back.

This plugin sends no customer personal data anywhere beyond what the payment
provider needs to take the payment. See the next section for exactly what
leaves your server.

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

The complete, unminified source of this plugin is public:

https://github.com/shadofficial/payment-router-for-woocommerce

Nothing in this plugin is obfuscated. The two JavaScript bundles it ships,
`assets/admin/build/index.js` and `assets/checkout/build/index.js`, are
minified webpack output. Their source is included in the plugin itself, under
`assets/admin/src` and `assets/checkout/src`, together with the configuration
that builds them (`package.json`, `webpack.config.js`, `tsconfig.json` and
`postcss.config.js`).

To rebuild them from the files in this plugin, with Node.js 20 or newer:

`npm install`
`npm run build`

That regenerates both `build` directories from the matching `src` directories.
`npm run build:admin` and `npm run build:checkout` build one at a time.

The build uses only published, open-source tooling:

* @wordpress/scripts (webpack, Babel, TypeScript) — https://www.npmjs.com/package/@wordpress/scripts
* Tailwind CSS, via PostCSS — https://tailwindcss.com/
* React and the @wordpress/* packages, which WordPress provides at runtime and
  which are therefore external to the bundles rather than compiled into them.

No third-party JavaScript library is bundled beyond what the tooling above
emits. The PHP in `vendor/` is Composer's autoloader; this plugin has no
runtime PHP dependencies.

= Credits =

The credentials icon is from coolicons by Kryston Schwarze, used under the
MIT licence: https://github.com/krystonschwarze/coolicons/blob/main/LICENSE.
Copyright (c) 2026 Kryston Schwarze.

Development tooling that does not ship in the plugin — the test suite, static
analysis configuration and CI workflows — is in the repository above.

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
