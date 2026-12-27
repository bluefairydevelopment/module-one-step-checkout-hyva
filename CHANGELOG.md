# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.5 — 2026-12-27

### Added

- The order total above **Place Order**, "Updating..." while a change is on its way, with its screen reader message, and in Accordion Mode the arrows and **Continue** buttons, as in the base package 1.0.5.
- A star on every field that must be filled in, and "(optional)" on the others.
- Saved addresses to choose from for a cart with nothing to ship, and a note when a coupon does not apply to the payment method chosen.
- **Try again** when the shipping methods could not be loaded, **Reload** when the checkout could not be loaded, and a **Sign in** link when the customer has been signed out.

### Fixed

- Accordion Mode: the heading of a section that opens stays on screen.
- A shipping or payment method clicked while the order was being placed looked selected although it was not in the order. The page now shows the one that is.
- Links in the notes of the checkout look like links.
- While shipping methods for a complete address were being fetched, the page still said "Enter your address to see shipping methods." It now says that it is getting them.

### Changed

- Requires `bluefairy/module-one-step-checkout` ^1.0.5. Update both packages together.
- PHP 8.3, 8.4 and 8.5 are the versions Composer accepts, the same as Magento 2.4.8 and 2.4.9.
- Magento 2.4.8 and 2.4.9 are the versions Composer accepts. A later Magento release is added once it has been tested.
- The package no longer contains an internal record about its pictures.
- The screenshots show this version.
- Tested in a browser on Magento 2.4.8 and 2.4.9.

## 1.0.4 — 2026-12-24

### Fixed

- Place Order with no shipping method or payment method chosen, or the terms not accepted, showed its message beside the missing choice, which on a phone can be far above the button: nothing seemed to happen. The page now moves to the first message and puts the keyboard there, and in accordion mode opens its section first.
- When the store refused an order (a payment method no longer offered, a product out of stock), the reason appeared at the top of the page, out of sight, and the keyboard was lost. The page now moves to the reason and puts the keyboard there.
- In accordion mode, with Stripe as the only payment method, the Payment section opened without the card form. The form is now there when the section opens.
- After a coupon was applied or removed, the keyboard was lost. It is now on **Remove**, or back in the coupon field, unless the shopper has moved on to another field meanwhile. A screen reader reads the coupon's code with **Remove**.

### Changed

- Requires `bluefairy/module-one-step-checkout` ^1.0.4. Update both packages together.

## 1.0.3 — 2026-11-14

### Fixed

- A guest who types an email that already has an account is offered a sign-in on the page (password, **Sign In**, **Forgot Your Password?**), following Magento's **Enable Guest Checkout Login** setting; guest checkout stays open (base 1.0.3). Works under Hyvä's strict Content Security Policy.

- Stripe: card entry is always on screen for a shopper whom Stripe Link already knows; Link is offered only when the base module's new **Offer Stripe Link in the Card Form** is Yes (base 1.0.3).

- The email is looked up when the browser fills it in (change), as well as when the shopper leaves the field.
- The checkout page carries the states and provinces of the store's default country only; another country's list is fetched when the shopper chooses it, and the Hyvä view draws it when it arrives (base 1.0.3).
- Which address fields ask for new shipping rates follows the base module's new **Shipping Rates > Ask for New Rates When These Change** (base 1.0.3).

### Changed

- Requires `bluefairy/module-one-step-checkout` ^1.0.3.

## 1.0.2 — 2026-11-13

### Fixed

- What a shopper types before Alpine starts the checkout is no longer wiped when the cart first loads, seen on a Hyvä CSP child theme whose Alpine starts seconds after the page shows. A field emptied before then stays empty. A signed-in customer's saved address is kept as it is, rather than merged into a new one (base 1.0.2).

### Changed

- Requires `bluefairy/module-one-step-checkout` ^1.0.2.

## 1.0.1 — 2026-11-13

### Added

- Stripe's Payment Element in the Hyvä checkout, from `bluefairy/module-one-step-checkout` 1.0.1: the card form sits in its own element that Alpine never redraws, so the card typed stays put. Works under Hyvä's strict Content Security Policy.

### Changed

- Requires `bluefairy/module-one-step-checkout` ^1.0.1.

## 1.0.0 — 2026-11-10

### Added

- One Step Checkout for Hyvä themes as an Alpine.js component: the same single page, validation, coupon, payment methods and order summary as the Luma checkout, without RequireJS or Knockout.
- Works under Hyvä's strict Content Security Policy: no inline script, and every Alpine attribute names a property or a method.
