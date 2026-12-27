/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 *
 * One Step Checkout, Hyvä view: an Alpine.js component over the base module's osc-core.js.
 *
 * Written for Hyvä's strict CSP (the Alpine CSP build): the component is registered with
 * Alpine.data(), and every Alpine attribute in the template names a property or a method of
 * this object, never an expression. Methods that depend on a loop item read it from `this`
 * (this.method, this.row, ...). No RequireJS, no Knockout, no Magento init attributes.
 *
 * The core keeps plain state; `version` is bumped on each change, and every getter reads it,
 * so Alpine re-evaluates whatever depends on the checkout.
 */
(function () {
    'use strict';

    var SECTIONS = ['contact', 'shipping', 'shipping-method', 'payment', 'review'];

    function component() {
        return {
            version: 0,
            checkout: null,
            synced: false,
            hadGlobal: false,
            openSection: null,
            memoised: null,

            init: function () {
                var self = this,
                    config = JSON.parse(this.$root.getAttribute('data-bf-osc-config')),
                    renderers = window.bluefairyOscPayments || {};

                this.checkout = window.BlueFairyOscCore.createCheckout(config, {
                    // Hyvä checks the form key on Magento's sign-in route; Hyvä's own helper reads or sets it.
                    formKey: function () {
                        return window.hyva && typeof window.hyva.getFormKey === 'function'
                            ? window.hyva.getFormKey()
                            : '';
                    }
                });
                // Stripe's Payment Element, unless an integration of the store's own handles that method.
                if (config.stripe && window.BlueFairyOscStripe && !renderers[config.stripe.code]) {
                    this.checkout.registerPaymentRenderer(
                        config.stripe.code,
                        window.BlueFairyOscStripe.createRenderer(config.stripe)
                    );
                }
                Object.keys(renderers).forEach(function (code) {
                    self.checkout.registerPaymentRenderer(code, renderers[code]);
                });
                this.checkout.subscribe(function () {
                    self.version += 1;
                    self.$nextTick(function () {
                        self.afterChange();
                    });
                });
                this.checkout.load();
            },

            /**
             * Run once the page shows the state. Alpine's x-show shows and hides an element on the next
             * frame, not with the state: before that, an element that has to appear cannot take the
             * keyboard, and one that has to go still can.
             */
            onceShown: function (callback) {
                this.$nextTick(function () {
                    window.requestAnimationFrame(callback);
                });
            },

            /** The core state, read through the version counter so Alpine tracks it. */
            state: function () {
                return this.version >= 0 ? this.checkout.state : null;
            },

            // ---- sections --------------------------------------------------------------------------
            sectionOpen: function (key) {
                var state = this.state();

                return !this.checkout.config.accordionMode || state.activeSection === key;
            },
            sectionShown: function (key) {
                return this.version >= 0 && this.checkout.sections().indexOf(key) !== -1;
            },
            get contactOpen() {
                return this.sectionOpen('contact');
            },
            get shippingOpen() {
                return this.sectionOpen('shipping');
            },
            get shippingMethodOpen() {
                return this.sectionOpen('shipping-method');
            },
            get paymentOpen() {
                return this.sectionOpen('payment');
            },
            get reviewOpen() {
                return this.sectionOpen('review');
            },
            get contactExpanded() {
                return String(this.contactOpen);
            },
            get shippingExpanded() {
                return String(this.shippingOpen);
            },
            get shippingMethodExpanded() {
                return String(this.shippingMethodOpen);
            },
            get paymentExpanded() {
                return String(this.paymentOpen);
            },
            get reviewExpanded() {
                return String(this.reviewOpen);
            },
            get shippingShown() {
                return this.sectionShown('shipping');
            },
            get shippingMethodShown() {
                return this.sectionShown('shipping-method');
            },

            toggleSection: function (event) {
                var key = event.currentTarget.getAttribute('data-osc-toggle');

                if (this.checkout.config.accordionMode && SECTIONS.indexOf(key) !== -1) {
                    this.checkout.setActiveSection(key);
                }
            },

            /** The Continue button at the end of an accordion section. */
            continueSection: function (event) {
                var self = this,
                    next = this.checkout.continueFrom(event.currentTarget.getAttribute('data-osc-continue'));

                this.onceShown(function () {
                    if (next) {
                        window.BlueFairyOscCore.focusSection(self.$root, next);
                    } else {
                        window.BlueFairyOscCore.showFirstError(self.$root, self.checkout.state);
                    }
                });
            },

            /** In the all-sections layout, remember the section the shopper is working in. */
            onFocusIn: function (event) {
                var section = event.target.closest('[data-osc-section]');

                if (section && !this.checkout.config.accordionMode && !this.checkout.state.loading) {
                    this.checkout.setActiveSection(section.getAttribute('data-osc-section'));
                }
            },

            // ---- page state ------------------------------------------------------------------------
            get loading() {
                return this.state().loading;
            },
            get rootClass() {
                return this.state().loading ? 'bf-osc--loading' : '';
            },
            get globalError() {
                return this.state().errors._global || '';
            },
            get hasGlobalError() {
                return !!this.state().errors._global;
            },
            /** The customer's session has ended: a sign-in link stands below the message. */
            get signedOut() {
                return this.version >= 0 && this.checkout.isSignedOut();
            },
            /** The cart could not be read: a button to load the page again stands below the message. */
            get reloadOffered() {
                return this.version >= 0 && this.checkout.offersReload();
            },
            reloadPage: function () {
                window.location.reload();
            },
            get placeDisabled() {
                return this.state().loading || this.state().placing || this.state().loadFailed;
            },
            get placing() {
                return this.state().placing;
            },
            get notPlacing() {
                return !this.state().placing;
            },

            // ---- address ---------------------------------------------------------------------------
            get addressBookRows() {
                return this.version >= 0 ? this.checkout.addressBookRows() : [];
            },
            get hasAddressBook() {
                return this.addressBookRows.length > 0;
            },
            get billingAddressBookRows() {
                return this.version >= 0 ? this.checkout.addressBookRows('billing') : [];
            },
            /** Only when nothing ships: the billing address is the one address then. */
            get hasBillingAddressBook() {
                return this.state().isVirtual && this.billingAddressBookRows.length > 0;
            },
            get billingSame() {
                return this.state().billingSame;
            },
            get billingSameShown() {
                return !this.state().isVirtual;
            },
            get billingFormShown() {
                return this.state().isVirtual || !this.state().billingSame;
            },
            // ---- account: a guest's email that has an account is offered a sign-in -------
            get accountShown() {
                return this.version >= 0 && !!this.state().account.exists;
            },
            get accountSigningIn() {
                return this.version >= 0 && !!this.state().account.signingIn;
            },
            checkAccount: function () {
                this.checkout.checkAccount();
            },
            signIn: function () {
                var root = this.$root;

                this.checkout.signIn().then(function (signedIn) {
                    var password = root.querySelector('[data-osc="account-password"]');

                    if (signedIn) {
                        // Magento has moved this cart into the customer's: show their checkout.
                        window.location.reload();
                    } else if (password) {
                        password.focus();
                    }
                });
            },
            get saveInAddressBook() {
                return this.state().saveInAddressBook;
            },
            // Offered for an address typed here; a saved one is in the book already.
            get saveAddressShown() {
                return !this.state().isVirtual && !this.state().shipping.customer_address_id;
            },

            // ---- shipping methods ------------------------------------------------------------------
            /**
             * Row lists keep their identity while their content is unchanged: a keystroke bumps the
             * version, and a new array each time would make Alpine redraw every row.
             */
            memo: function (name, build) {
                var rows = build(),
                    signature = JSON.stringify(rows);

                this.memoised = this.memoised || {};
                if (!this.memoised[name] || this.memoised[name].signature !== signature) {
                    this.memoised[name] = { signature: signature, rows: rows };
                }

                return this.memoised[name].rows;
            },
            get shippingRows() {
                return this.version >= 0 ? this.memo('shipping', this.checkout.shippingRows) : [];
            },
            get hasShippingRows() {
                return this.shippingRows.length > 0;
            },
            get noShippingRows() {
                return this.shippingRows.length === 0;
            },
            get shippingEmptyText() {
                return this.version >= 0 ? this.checkout.shippingNote() : '';
            },
            get shippingFailed() {
                return this.version >= 0 && this.checkout.shippingFailed();
            },
            retryShipping: function () {
                var self = this;

                this.checkout.retryShipping().then(function () {
                    self.onceShown(function () {
                        window.BlueFairyOscCore.focusShipping(self.$root);
                    });
                });
            },
            optionClass: function () {
                return this.row.selected ? 'bf-osc__option bf-osc__option--selected' : 'bf-osc__option';
            },

            // ---- payment methods -------------------------------------------------------------------
            get paymentRows() {
                return this.version >= 0 ? this.memo('payment', this.checkout.paymentRows) : [];
            },
            get noPaymentRows() {
                // Without the cart nothing is known about its payment methods.
                return !this.state().loading && !this.state().loadFailed && this.paymentRows.length === 0;
            },
            rowHasInfo: function () {
                return this.row.selected && !this.row.isPurchaseOrder && this.row.info !== '';
            },
            rowNeedsPoNumber: function () {
                return this.row.selected && this.row.isPurchaseOrder;
            },

            // ---- coupon, agreements, summary -------------------------------------------------------
            get couponCode() {
                return this.state().couponCode || '';
            },
            get hasCoupon() {
                return !!this.state().couponCode;
            },
            get noCoupon() {
                return !this.state().couponCode;
            },
            get agreements() {
                return this.state().agreements;
            },
            agreementIsManual: function () {
                return this.agreement.mode === 1;
            },
            agreementIsAutomatic: function () {
                return this.agreement.mode !== 1;
            },
            agreementContentRef: function () {
                return 'content:' + this.agreement.agreementId;
            },
            agreementLabelRef: function () {
                return 'label:' + this.agreement.agreementId;
            },
            agreementNoticeRef: function () {
                return 'label:' + this.agreement.agreementId + ':notice';
            },
            agreementErrorKey: function () {
                return 'agreement.' + this.agreement.agreementId;
            },
            agreementErrorId: function () {
                return 'bf-osc-agreement-' + this.agreement.agreementId + '-error';
            },
            /** That the payment method took the coupon away; '' when none did. */
            get couponNote() {
                return this.version >= 0 ? this.checkout.couponNote() : '';
            },
            get hasCouponNote() {
                return this.couponNote !== '';
            },
            get summaryItems() {
                return this.version >= 0 ? this.memo('items', this.checkout.summaryItems) : [];
            },
            get totalRows() {
                return this.version >= 0 ? this.memo('totals', this.checkout.totalRows) : [];
            },
            totalClass: function () {
                return this.total.grand ? 'bf-osc__grand' : '';
            },
            get orderTotal() {
                return this.version >= 0 ? this.checkout.orderTotal() : null;
            },
            get hasOrderTotal() {
                return !!this.orderTotal;
            },
            get orderTotalTitle() {
                return this.orderTotal ? this.orderTotal.title : '';
            },
            get orderTotalValue() {
                return this.orderTotal ? this.orderTotal.value : '';
            },
            /** A request that can change the totals is under way. */
            get totalsUpdating() {
                return this.state().busy > 0;
            },
            get totalsBusy() {
                return String(this.totalsUpdating);
            },

            // ---- input -----------------------------------------------------------------------------
            onInput: function (event) {
                var target = event.target,
                    kind = target.getAttribute('data-osc'),
                    form = target.closest('[data-osc-address]');

                if (form && target.hasAttribute('data-osc-input')) {
                    this.checkout.setAddressField(
                        form.getAttribute('data-osc-address'),
                        target.getAttribute('data-osc-input'),
                        target.value
                    );
                } else if (kind === 'email') {
                    this.checkout.setEmail(target.value);
                } else if (kind === 'account-password') {
                    this.checkout.setAccountPassword(target.value);
                } else if (kind === 'coupon-input') {
                    this.checkout.setCouponInput(target.value);
                } else if (kind === 'po-number') {
                    this.checkout.setPoNumber(target.value);
                } else if (target.hasAttribute('data-osc-gift')) {
                    this.checkout.setGiftMessageField(target.getAttribute('data-osc-gift'), target.value);
                }
            },

            onChange: function (event) {
                var target = event.target,
                    kind = target.getAttribute('data-osc');

                if (target.name === 'bf-osc-shipping-method') {
                    this.checkout.selectShippingMethod(target.value);
                } else if (target.name === 'bf-osc-payment-method') {
                    this.checkout.selectPaymentMethod(target.value);
                } else if (kind === 'billing-same') {
                    this.checkout.setBillingSame(target.checked);
                } else if (kind === 'newsletter') {
                    this.checkout.setNewsletter(target.checked);
                } else if (kind === 'save-address') {
                    this.checkout.setSaveInAddressBook(target.checked);
                } else if (kind === 'address-book') {
                    // The chosen address is in the state at once; the inputs are filled now and not
                    // again when the server answers, so nothing typed in the meantime is overwritten.
                    this.checkout.useCustomerAddress(target.value);
                    this.syncInputs('shipping');
                } else if (kind === 'billing-address-book') {
                    this.checkout.useCustomerAddress(target.value, 'billing');
                    this.syncInputs('billing');
                } else if (target.hasAttribute('data-osc-agreement')) {
                    this.checkout.setAgreement(target.getAttribute('data-osc-agreement'), target.checked);
                } else if (target.tagName === 'SELECT') {
                    this.onInput(event);
                }
            },

            applyCoupon: function () {
                var self = this;

                this.checkout.applyCoupon().then(function () {
                    var input = self.$root.querySelector('[data-osc="coupon-input"]');

                    if (input) {
                        // Empty once the code is applied; as typed when it was not.
                        input.value = self.checkout.state.couponInput;
                    }
                    self.onceShown(function () {
                        window.BlueFairyOscCore.focusCoupon(self.$root, self.checkout.state);
                    });
                });
            },

            removeCoupon: function () {
                var self = this;

                this.checkout.removeCoupon().then(function () {
                    self.onceShown(function () {
                        window.BlueFairyOscCore.focusCoupon(self.$root, self.checkout.state);
                    });
                });
            },

            placeOrder: function () {
                var self = this;

                this.checkout.placeOrder().then(function (placed) {
                    if (placed) {
                        self.leaveForSuccess();

                        return;
                    }
                    self.onceShown(function () {
                        window.BlueFairyOscCore.showFirstError(self.$root, self.checkout.state);
                    });
                });
            },

            /**
             * Go to the success page (or where the payment method sends the shopper). The cart kept
             * in the browser's private-content store is the one just ordered: drop it first, so the
             * next page's minicart asks the server instead of showing it.
             */
            leaveForSuccess: function () {
                try {
                    if (
                        window.hyva &&
                        typeof window.hyva.getBrowserStorage === 'function' &&
                        window.hyva.getBrowserStorage()
                    ) {
                        window.hyva.getBrowserStorage().removeItem('mage-cache-storage');
                    }
                } catch (e) {
                    // Nothing to drop is no reason to keep the shopper here.
                }
                window.location.assign(this.checkout.state.redirectUrl || this.checkout.config.successUrl);
            },

            // ---- the parts written to the DOM directly ---------------------------------------------
            // Field errors, input values and region options live in the server-rendered address forms
            // shared with the Luma view; they are addressed by data attribute, not by Alpine bindings.

            afterChange: function () {
                var self = this,
                    state = this.checkout.state,
                    global = this.$root.querySelector('[data-osc="global-error"]'),
                    active = document.activeElement;

                if (!state.loading) {
                    // The page arrives marked as loading; Alpine's class binding only adds to it.
                    this.$root.classList.remove('bf-osc--loading');
                }
                // Card fields live in hosts outside the redrawn list, so a redraw never wipes them.
                this.mountPaymentHosts();
                if (this.checkout.config.accordionMode) {
                    // A section that has just been opened is not on screen yet, and a card form is only
                    // made where it can be seen.
                    this.onceShown(function () {
                        self.mountPaymentHosts();
                    });
                }
                if (this.checkout.config.accordionMode && !state.loading && this.openSection !== state.activeSection) {
                    if (this.openSection) {
                        // On the frame the section is shown in, and asked for now: before what onceShown() puts there,
                        // so that a message to be shown has the last word.
                        window.requestAnimationFrame(function () {
                            window.BlueFairyOscCore.showSection(self.$root, state.activeSection);
                        });
                    }
                    this.openSection = state.activeSection;
                }
                // Take the keyboard to a new message only when it is not in use, as the Luma view does.
                if (
                    state.errors._global &&
                    !this.hadGlobal &&
                    global &&
                    (!active || active === document.body || active.getAttribute('data-osc') === 'place-order')
                ) {
                    this.onceShown(function () {
                        global.focus();
                    });
                }
                this.hadGlobal = !!state.errors._global;

                if (!state.loading && !this.synced) {
                    this.synced = true;
                    // Typed before Alpine started this component (a theme that starts Alpine late):
                    // keep it, or the copy below would wipe it.
                    this.checkout.keepTyped(window.BlueFairyOscCore.typedInputs(this.$root));
                    this.syncInputs('shipping');
                    this.syncInputs('billing');
                    this.setValue('[data-osc="email"]', state.email);
                }
                this.drawRegion('shipping');
                this.drawRegion('billing');
                this.syncChoices();
                this.syncPoNumber();
                this.drawAnnouncement();
                this.drawErrors();
                this.drawAccount();
                this.drawAgreementTexts();
                window.BlueFairyOscCore.markRequired(this.$root, this.checkout);
            },

            mountPaymentHosts: function () {
                this.checkout.mountPaymentHosts(this.$root.querySelector('[data-osc="payment-hosts"]'));
            },

            /**
             * Show the choices as the state has them. Alpine sets them when a row or a flag changes; a choice the
             * core did not take (an order is on its way) changes neither, and would stay as it was clicked.
             */
            syncChoices: function () {
                var root = this.$root,
                    state = this.checkout.state,
                    same = root.querySelector('[data-osc="billing-same"]');

                [
                    ['bf-osc-shipping-method', state.shippingMethod],
                    ['bf-osc-payment-method', state.paymentMethod]
                ].forEach(function (group) {
                    Array.prototype.forEach.call(
                        root.querySelectorAll('input[name="' + group[0] + '"]'),
                        function (radio) {
                            radio.checked = radio.value === group[1];
                        }
                    );
                });
                if (same) {
                    same.checked = state.billingSame;
                }
                [
                    ['address-book', state.shipping],
                    ['billing-address-book', state.billing]
                ].forEach(function (choice) {
                    var book = root.querySelector('[data-osc="' + choice[0] + '"]');

                    if (book) {
                        book.value = String(choice[1].customer_address_id || '');
                    }
                });
            },

            /**
             * The purchase order field exists only while that method is selected, so it is created
             * empty each time: give it back what the shopper typed, unless they are typing in it now.
             */
            syncPoNumber: function () {
                var input = this.$root.querySelector('[data-osc="po-number"]');

                if (input && document.activeElement !== input && input.value !== this.checkout.state.poNumber) {
                    input.value = this.checkout.state.poNumber;
                }
            },

            setValue: function (selector, value) {
                var node = this.$root.querySelector(selector);

                if (node) {
                    node.value = value || '';
                }
            },

            syncInputs: function (type) {
                var address = this.checkout.state[type],
                    form = this.$root.querySelector('[data-osc-address="' + type + '"]');

                if (!form) {
                    return;
                }
                Array.prototype.forEach.call(form.querySelectorAll('[data-osc-input]'), function (input) {
                    var field = input.getAttribute('data-osc-input');

                    if (field !== 'region_id') {
                        input.value = address[field] || '';
                    }
                });
                this.drawRegion(type);
            },

            drawRegion: function (type) {
                var address = this.checkout.state[type],
                    form = this.$root.querySelector('[data-osc-address="' + type + '"]'),
                    select = form && form.querySelector('[data-osc-input="region_id"]'),
                    input = form && form.querySelector('[data-osc-input="region"]'),
                    regions = this.checkout.regionsFor(address.country_id),
                    signature = address.country_id + ':' + regions.length,
                    self = this;

                if (!select || !input) {
                    return;
                }
                if (select.getAttribute('data-osc-drawn') !== signature) {
                    select.setAttribute('data-osc-drawn', signature);
                    while (select.firstChild) {
                        select.removeChild(select.firstChild);
                    }
                    [{ id: '', name: this.checkout.t('region.select') }].concat(regions).forEach(function (region) {
                        var option = document.createElement('option');

                        option.value = region.id;
                        option.textContent = region.name;
                        select.appendChild(option);
                    });
                    if (document.activeElement !== input) {
                        input.value = address.region || '';
                    }
                }
                select.hidden = regions.length === 0;
                input.hidden = regions.length > 0;
                if (document.activeElement !== select) {
                    select.value = address.region_id || '';
                }

                return self;
            },

            /** Written only when it changes: the same text written again is announced again. */
            drawAnnouncement: function () {
                var live = this.$root.querySelector('[data-osc="live"]'),
                    text = this.checkout.state.announcement;

                if (live && live.textContent !== text) {
                    live.textContent = text;
                }
            },

            drawErrors: function () {
                var errors = this.checkout.state.errors,
                    root = this.$root;

                function markInvalid(field, isInvalid) {
                    if (isInvalid) {
                        field.setAttribute('aria-invalid', 'true');
                    } else {
                        field.removeAttribute('aria-invalid');
                    }
                }

                Array.prototype.forEach.call(root.querySelectorAll('[data-osc-error]'), function (node) {
                    var message = errors[node.getAttribute('data-osc-error')] || '';

                    // Writing the same text again makes a screen reader announce the alert again.
                    if (node.textContent !== message) {
                        node.textContent = message;
                    }
                });
                [
                    ['[data-osc="email"]', 'email'],
                    ['[data-osc="po-number"]', 'poNumber'],
                    ['[data-osc="coupon-input"]', 'coupon']
                ].forEach(function (pair) {
                    var input = root.querySelector(pair[0]);

                    if (input) {
                        markInvalid(input, errors[pair[1]]);
                    }
                });
                Array.prototype.forEach.call(root.querySelectorAll('[data-osc-agreement]'), function (box) {
                    markInvalid(box, errors['agreement.' + box.getAttribute('data-osc-agreement')]);
                });
                Array.prototype.forEach.call(this.$root.querySelectorAll('[data-osc-address]'), function (form) {
                    var type = form.getAttribute('data-osc-address');

                    Array.prototype.forEach.call(form.querySelectorAll('[data-osc-input]'), function (input) {
                        var field = input.getAttribute('data-osc-input');

                        field = field === 'region_id' ? 'region' : field;
                        markInvalid(input, errors[type + '.' + field]);
                    });
                });
            },

            /** The sign-in offer's password and message, written directly as the Luma view does. */
            drawAccount: function () {
                var account = this.checkout.state.account,
                    password = this.$root.querySelector('[data-osc="account-password"]'),
                    error = this.$root.querySelector('[data-osc-error="account"]');

                if (password && password.value !== account.password && document.activeElement !== password) {
                    password.value = account.password;
                }
                if (password) {
                    if (account.error) {
                        password.setAttribute('aria-invalid', 'true');
                    } else {
                        password.removeAttribute('aria-invalid');
                    }
                }
                if (error && error.textContent !== account.error) {
                    error.textContent = account.error;
                }
            },

            /**
             * Terms and conditions. The server prepares both texts as HTML exactly as Magento's own
             * checkout does (the merchant's markup for an HTML agreement, escaped text otherwise); the
             * markup is set here from the data, once, and nothing else is written as markup.
             */
            drawAgreementTexts: function () {
                var agreements = this.checkout.state.agreements;

                Array.prototype.forEach.call(this.$root.querySelectorAll('[data-osc-agreement-html]'), function (node) {
                    var parts = node.getAttribute('data-osc-agreement-html').split(':'),
                        agreement = agreements.filter(function (candidate) {
                            return String(candidate.agreementId) === parts[1];
                        })[0];

                    if (!agreement || node.getAttribute('data-osc-drawn') === '1') {
                        return;
                    }
                    node.setAttribute('data-osc-drawn', '1');
                    node.innerHTML = parts[0] === 'content' ? agreement.content : agreement.checkboxText;
                });
            }
        };
    }

    document.addEventListener('alpine:init', function () {
        window.Alpine.data('bfOscCheckout', component);
    });
})();
