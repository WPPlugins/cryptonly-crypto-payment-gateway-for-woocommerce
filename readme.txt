=== Cryptonly - Crypto Payment Gateway for WooCommerce ===
Contributors: cryptonly
Tags: woocommerce, usdt, crypto payments, payment gateway, bitcoin
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
WC requires at least: 7.1
WC tested up to: 11.3
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept Bitcoin, Ethereum, USDT, and other cryptocurrencies in your WooCommerce store via the Cryptonly hosted checkout. No chargebacks, 0.5% fee.

== Description ==

[Website](https://cryptonly.net) | [Live Demo](https://woocommerce-demo.cryptonly.net/) | [Documentation](https://docs.cryptonly.net/integration/plugins/woocommerce/)

Let your customers pay with Bitcoin, Ethereum, USDT, and other cryptocurrencies — no crypto experience needed on your side.

You keep pricing products in your usual currency. At checkout, the customer picks a coin, sees exactly how much to send, and pays on a secure Cryptonly page. Once the payment is confirmed, the order in WooCommerce is marked as paid — no manual checking, no matching transactions by hand.

= Why choose Cryptonly =

* **No chargebacks.** Crypto payments are final — payment disputes and chargeback fraud disappear.
* **Simple pricing.** 0.5% per transaction. No setup fee, no monthly fee, no hidden costs.
* **Keep your prices in fiat.** The crypto amount is calculated live at checkout — you always receive the full order value.
* **Sell worldwide.** Anyone with a crypto wallet can pay you, from any country.
* **Your money, your wallet.** Payments go straight to your Cryptonly merchant wallet. Withdraw anytime — you pay only the blockchain network fee.

Setup takes minutes: install the plugin, paste your Cryptonly keys, done.

= Works with your store =

* Classic checkout and the new block-based Cart/Checkout
* Orders update automatically and securely — no manual status changes
* If a customer leaves before paying, they get a link to finish payment later
* Sandbox mode: test the whole flow safely before accepting real money
* HPOS (custom order tables) compatible
* Available in English, Spanish, German, and Russian

Cryptonly payment processing is subject to the [Cryptonly Terms of Service](https://cryptonly.net/terms/) and [Privacy Policy](https://cryptonly.net/privacy/).

== Installation ==

1. Upload the `cryptonly-crypto-payment-gateway-for-woocommerce` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **WooCommerce → Settings → Payments → Cryptonly**.
4. Enter your Cryptonly credentials and save.

= Where to find your credentials =

In your Cryptonly merchant dashboard:

1. **API Key** — Accounts → select the account → Security → API keys. The key selects the account.
2. **Webhook Signing Key** — the same account’s Security settings.

The API key needs `invoices.create`, `invoices.list`, `invoices.cancel`, and `currencies.list`.

Enable **Sandbox Mode** to test with testnets before going live.

For the full settings reference, go-live checklist, and troubleshooting, see the [Documentation](https://docs.cryptonly.net/integration/plugins/woocommerce/).

== Screenshots ==

1. Accept Bitcoin, Ethereum, USDT, and BNB in your store
2. Why sell with Cryptonly — no chargebacks, global payments, no monthly fees
3. Hosted checkout payment flow on mobile — currency and network selection, payment, and confirmation
4. Cryptonly payment method in the WooCommerce block checkout
5. Cryptonly merchant dashboard with volume analytics, asset balances, and transaction history

== Frequently Asked Questions ==

= Which cryptocurrencies can my customers pay with? =

Bitcoin, Ethereum, USDT, USDC, BNB, TRX, SOL, and other assets enabled in your Cryptonly merchant account. Customers choose the currency and network on the hosted checkout page.

= What are the fees? =

0.5% per transaction. No setup, monthly, or hidden fees. Withdrawals from your merchant wallet incur only the blockchain network fee.

= Do my customers need a Cryptonly account? =

No. Customers simply pay from any wallet or exchange — no registration required.

= Are chargebacks possible? =

No. Crypto payments are final once confirmed on the blockchain, which eliminates chargeback fraud.

= Does the plugin work with WooCommerce Blocks checkout? =

Yes. Cryptonly appears as a payment method in the Cart and Checkout blocks when the gateway is enabled. Classic shortcode checkout is also supported.

= Can I test the complete payment flow before going live? =

Yes. Enable **Sandbox Mode** and place a test order. You can pay on the test checkout (testnets only) or click **Simulate payment** in the [sandbox merchant dashboard](https://sandbox-merchant.cryptonly.net) to mark the order as paid without sending real funds. See [Sandbox environment](https://docs.cryptonly.net/guides/sandbox-environment/) and [Testing your integration](https://docs.cryptonly.net/guides/testing-your-integration/).

= What happens if a customer abandons checkout? =

Nothing is lost. The order stays pending, and the customer can finish paying later — a **Complete payment** button appears on the thank-you page, in order emails, and under **My Account → Orders**.

= Can I customize customer-facing text? =

Yes. In **WooCommerce → Settings → Payments → Cryptonly**, set **Title** for the checkout payment method label and **Resume payment button** for the continue-payment link on order pages and emails. Leave a field empty to use the plugin default (translatable via standard WordPress translation tools).

= What languages is the plugin available in? =

English, Spanish (es_ES), German (de_DE), and Russian (ru_RU). The plugin follows your site language (**Settings → General → Site Language**) and is fully translatable (text domain `cryptonly-crypto-payment-gateway-for-woocommerce`).

== Changelog ==

= 1.2.2 =
* Tested with WordPress 7.2 and WooCommerce 11.3.

= 1.2.1 =
* Documentation links point to docs.cryptonly.net.

= 1.2.0 =
* The API key selects the merchant account. Account ID is no longer a setting and is no longer sent on invoice requests.

= 1.1.1 =
* Tested with WordPress 7.1.

= 1.1.0 =
* Send successUrl and failedUrl on invoice create (thank-you / order-pay CTAs).
* returnUrl remains for cancelled / expired return links.

= 1.0.0 =
* Initial release: hosted checkout, webhooks, and sandbox mode.
* Classic and block-based WooCommerce checkout support.
* HPOS (custom order tables) compatible.
* Resume payment links for pending crypto orders.
* Cryptonly is automatically hidden at checkout when the store currency is unsupported.
* Spanish, German, and Russian translations included.

== Upgrade Notice ==

= 1.2.0 =
Account ID is no longer required. Use an API key created on the account, plus that account’s webhook signing key.

= 1.1.0 =
Adds success and failed merchant return URLs on Cryptonly invoice create.

= 1.0.0 =
Initial release.