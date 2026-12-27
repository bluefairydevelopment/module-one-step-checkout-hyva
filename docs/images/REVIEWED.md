# Reviewed images

Every image in this directory was opened at full size and read before it was
pinned here, the screenshots last on 2026-12-27 for 1.0.5. Captured on a disposable test store with synthetic data only
(`capture-OneStepCheckout-images.js`). Replace an image and its row must change with it:
`Test/Unit/Package/ShippedImagesAreReviewedTest.php` fails otherwise.

| image | bytes | sha256 | what is in it |
| :--- | ---: | :--- | :--- |
| `checkout-hyva.png` | 114580 | `224901afa76f6854d560a630e467c847b115ac81c8d141a60e1e2d2047b269b5` | Hyva (default-csp) guest checkout fully filled with the same synthetic Ada Lovelace data; a star on every required field; no theme placeholder above it; grand total $15.00 above **Place Order** and in the summary beside the form. |
| `summary-coupon-hyva.png` | 22341 | `54f1ac5da6713327c1fed02b4f9ac8b0188f94d99841b57f805fd6fb5f21c5b1` | Hyva order summary with coupon OSC10 applied: Discount -$1.00, grand total $14.00. No personal data. |
