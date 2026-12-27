# One Step Checkout for Hyvä: acceptance walkthrough

The Hyvä view shares its markup hooks (`data-osc-*`) with the base module's Luma view, so the
walkthrough is the base package's Playwright suite, run against a Hyvä store view:

```bash
cd Test/Playwright   # in a checkout of the base repository: an installed package has no tests
OSC_THEME=hyva BASE_URL=https://hyva-store.example \
OSC_ADMIN_PATH=admin OSC_ADMIN_USER=... OSC_ADMIN_PASS=... \
OSC_MAGENTO_CLI='ssh host cd /var/www/magento && php bin/magento' \
    npx playwright test
```

Run it on a store view whose theme uses Hyvä's strict Content Security Policy (the Alpine CSP
build): that is the configuration this package is written for, and the one where a template
expression Alpine CSP cannot evaluate shows up as a dead control. The steps are all the L steps of the
base runbook (`Test/Playwright/uat-runbook.md` in the base package, which says what L29, L30, L33, L38 and L44 need); on
Hyvä they additionally prove:

| ID | Intention |
|---|---|
| H01 | The Hyvä checkout renders with no Content Security Policy violation and no console error from this package |
| H02 | Every control works under the Alpine CSP build: typing, radio choices, checkboxes, coupon, place order |

These steps depend on Alpine showing an element one frame after the state changes. Version 1.0.3 of this
package acted before that frame, or not at all:

| ID | What the shopper sees |
|---|---|
| L35a to L35d | Place Order with a choice missing: its message is on screen and the keyboard is in its section, in the accordion too |
| L36 | An order the store refuses: the reason is on screen and has the keyboard |
| L37a, L37b | After a coupon is applied the keyboard is on Remove, after it is removed on the coupon field |
| L37c | A shopper who has gone on to another field meanwhile stays there |
| L38, L29j | Accordion with one payment method that has a card form (L29j: Stripe): the form is there when Payment opens |

New in 1.0.5:

| ID | What the shopper sees |
|---|---|
| L41, L42 | The order total stands above Place Order and is marked while it is being updated; a screen reader hears each change once |
| L45a to L45d | Accordion: an arrow in each heading, and Continue takes the shopper and the keyboard to the next section or to what is missing |
| L52 | What is clicked while an order is on its way goes back to what is ordered: radio buttons, "same as shipping" and the address book |
| L56, L57, L58 | The way on beside a message: Sign in, Reload, Try again |
| L60, L61 | Place Order does not move while the total is updated; the open section's heading says that pressing it does nothing |
| L90, L91 | A signed-in customer whose cart has nothing to ship chooses a saved billing address |
| L92 to L95 | A star or "(optional)" on every label, changing with the country, also from right to left |
| L96 to L99 | Accordion: the heading of the section that opens is on screen |
| L100 to L105 | The total follows the payment method, and so does a coupon that is for one method |
