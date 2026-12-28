# FalconMedia Agentic Checkout MultiSafepay

MultiSafepay add-on for `falconmedia/magento2-agentic-checkout`. It registers a pay URL provider for the MultiSafepay
payment methods, so the ACP `complete` call places the order with a MultiSafepay method and returns the hosted
MultiSafepay payment page as the order permalink. No card data passes through the store or the agent.

## Requirements

- `falconmedia/magento2-agentic-checkout` ^0.2 || ^0.3
- `multisafepay/magento2-core` ^3.21 (part of `multisafepay/magento2`), configured with a working API key

## Installation

```
composer require falconmedia/magento2-agentic-checkout-multisafepay
bin/magento setup:upgrade
bin/magento setup:di:compile
```

## Configuration

1. Configure MultiSafepay as usual (API key, enable the method you want) and use test mode until the flow is verified.
2. Set the hosted payment method of the agentic checkout to a MultiSafepay method code, for example
   `multisafepay` (the MultiSafepay payment page with every method of the account) or `multisafepay_ideal`
   (path `falconmedia_agentic_checkout/payment/method_code`).
3. Enable the checkout completion in the agentic checkout configuration.

Registered codes: `multisafepay`, the redirect methods (iDEAL, cards, wallets, bank redirects, PayPal, Klarna) and
the gift cards. Not registered: recurring and vault methods, bank transfer (no payment page), direct debit and the
pay-later methods that need extra buyer data at checkout (Riverty/Afterpay, in3, Billink, E-Invoicing, Santander,
Zinia, BNPL), and the generic gateway.

## Flow

1. `complete` places the order with the MultiSafepay method. MultiSafepay creates the transaction on order placement
   and stores the payment link on the order payment (`payment_link`).
2. The provider returns that link as `order.permalink_url`. When the transaction could not be created at placement,
   the provider creates it once and stores the link, so later calls reuse it.
3. Payment status returns through the MultiSafepay notification URL. Once the order is paid, canceled or invoiced,
   the provider returns the store home page instead of the payment link.

## Tests

```
MAGENTO_VENDOR_AUTOLOAD=/path/to/shop/vendor/autoload.php vendor/bin/phpunit -c phpunit.xml
```
