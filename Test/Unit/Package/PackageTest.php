<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\OneStepCheckoutHyva\Test\Unit\Package;

use PHPUnit\Framework\TestCase;

/**
 * Package-level facts a merchant and the release depend on.
 *
 * @coversNothing
 */
class PackageTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** The base module, checked out beside this one (locally) or installed beside it (vendor/bluefairy). */
    private const BASE = __DIR__ . '/../../../../module-one-step-checkout';

    private function template(): string
    {
        return (string) file_get_contents(self::ROOT . '/view/frontend/templates/checkout/osc-root.phtml');
    }

    private function script(): string
    {
        return (string) file_get_contents(self::ROOT . '/view/frontend/web/js/osc-alpine.js');
    }

    public function testManifestAndRegistrationAgree(): void
    {
        $composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('bluefairy/module-one-step-checkout-hyva', $composer['name']);
        self::assertSame(['MIT'], $composer['license']);
        // The first version whose core has showFirstError() and focusCoupon().
        self::assertSame('^1.0.5', $composer['require']['bluefairy/module-one-step-checkout']);
        self::assertStringStartsWith('MIT License', (string) file_get_contents(self::ROOT . '/LICENSE.txt'));
        self::assertSame('', $composer['autoload']['psr-4']['BlueFairy\\OneStepCheckoutHyva\\']);
        self::assertArrayHasKey('bluefairy/module-one-step-checkout', $composer['require']);
        // Hyvä theme-module 1.3.x is fatal on Magento 2.4.9, so the package must not allow it.
        self::assertSame('^1.5', $composer['require']['hyva-themes/magento2-theme-module']);
        self::assertStringContainsString("'BlueFairy_OneStepCheckoutHyva'", (string) file_get_contents(self::ROOT . '/registration.php'));
        $module = (string) file_get_contents(self::ROOT . '/etc/module.xml');
        self::assertStringContainsString('<module name="BlueFairy_OneStepCheckout"/>', $module);
        self::assertStringContainsString('<module name="Hyva_Theme"/>', $module);
    }

    public function testTheArchiveLeavesOutDevelopmentTooling(): void
    {
        $attributes = (string) file_get_contents(self::ROOT . '/.gitattributes');
        $left = ['Test/', 'phpunit.xml.dist', 'phpcs.xml.dist', 'phpstan.neon.dist', '.gitattributes', '.prettierrc'];
        foreach ($left as $path) {
            self::assertMatchesRegularExpression('#^' . preg_quote($path, '#') . '\s+export-ignore#m', $attributes, $path);
        }
    }

    public function testTheLayoutSwapsTheBaseModulesRootTemplateOnHyvaThemes(): void
    {
        $layout = (string) file_get_contents(self::ROOT . '/view/frontend/layout/' . \BlueFairy\OneStepCheckoutHyva\Observer\AddHyvaCheckoutHandle::HANDLE . '.xml');
        self::assertStringContainsString(
            '<referenceBlock name="bluefairy.osc.root" template="BlueFairy_OneStepCheckoutHyva::checkout/osc-root.phtml"/>',
            $layout
        );
        self::assertSame(2, substr_count($layout, '<referenceBlock'), 'the layout does nothing else on the checkout page but remove the theme placeholder');
    }

    public function testTheLayoutRemovesTheThemesNoCheckoutPlaceholder(): void
    {
        $layout = simplexml_load_file(self::ROOT . '/view/frontend/layout/bluefairy_osc_checkout_hyva.xml');
        $removed = $layout->xpath('//referenceBlock[@name="fallback.module.missing"][@remove="true"]');

        self::assertCount(1, $removed, 'the Hyva theme shows "No Checkout module installed" above the checkout otherwise');
    }

    public function testThereIsNoRequireJsKnockoutOrMageInit(): void
    {
        foreach ([$this->template(), $this->script()] as $source) {
            foreach (['data-mage-init', 'x-magento-init', 'require(', 'define(', 'data-bind', 'ko.'] as $forbidden) {
                self::assertStringNotContainsString($forbidden, $source, $forbidden);
            }
        }
    }

    /**
     * Hyvä's strict CSP uses the Alpine CSP build, which evaluates a bare property or method name and
     * nothing else: no calls with arguments, no operators, no object literals, no x-model, no x-html.
     */
    public function testEveryAlpineAttributeIsABareNameTheComponentDefines(): void
    {
        $template = $this->template();
        $script = $this->script();
        preg_match_all('/\s(x-[a-z:.-]+|:[a-z-]+|@[a-z.-]+)="([^"]*)"/', $template, $matches, PREG_SET_ORDER);
        self::assertGreaterThan(60, count($matches), 'the scan found the Alpine attributes');

        $loopVariables = [];
        foreach ($matches as [, $attribute, $value]) {
            if ($attribute === 'x-for') {
                self::assertMatchesRegularExpression('/^([a-z]+) in ([A-Za-z]+)$/', $value);
                [$variable, , $list] = explode(' ', $value);
                $loopVariables[$variable] = true;
                self::assertMatchesRegularExpression('/\bget ' . $list . '\(\)/', $script, $list);
                continue;
            }
            if ($attribute === 'x-data') {
                self::assertSame('bfOscCheckout', $value);
                continue;
            }
            self::assertNotContains($attribute, ['x-model', 'x-html', 'x-init', 'x-effect'], $attribute . ' is not available or not allowed here');
            self::assertMatchesRegularExpression('/^[A-Za-z]+(\.[A-Za-z_]+)?$/', $value, $attribute . '="' . $value . '" must be a bare name');
            if (str_contains($value, '.')) {
                self::assertArrayHasKey(explode('.', $value)[0], $loopVariables, $value . ' reads a loop item');
                continue;
            }
            self::assertMatchesRegularExpression(
                '/\b(get ' . $value . '\(\)|' . $value . ': function \()/',
                $script,
                $attribute . '="' . $value . '" names nothing the component defines'
            );
        }
        self::assertSame(['agreement' => true, 'item' => true, 'row' => true, 'total' => true], (function (array $v) {
            ksort($v);

            return $v;
        })($loopVariables));
        self::assertStringContainsString("window.Alpine.data('bfOscCheckout', component)", $script);
    }

    public function testThereIsNoInlineScriptAndEveryScriptIsLoadedFromItsModule(): void
    {
        $template = $this->template();
        // PHP output tags are part of the script tag's attributes: take them out before looking for
        // where the tag ends, or the "->" inside one is read as its end.
        $rendered = (string) preg_replace('/<\?=.*?\?>/s', 'PHP', $template);
        preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $rendered, $scripts);
        self::assertCount(3, $scripts[0]);
        self::assertSame(['', '', ''], $scripts[1], 'no inline script: strict CSP would block it');
        self::assertStringContainsString("getViewFileUrl('BlueFairy_OneStepCheckout::js/osc-stripe.js')", $template);
        self::assertLessThan(
            strpos($template, "getViewFileUrl('BlueFairy_OneStepCheckoutHyva::js/osc-alpine.js')"),
            strpos($template, "getViewFileUrl('BlueFairy_OneStepCheckout::js/osc-stripe.js')"),
            'Stripe loads before the component'
        );
        self::assertStringContainsString("getViewFileUrl('BlueFairy_OneStepCheckout::js/osc-core.js')", $template);
        self::assertStringContainsString("getViewFileUrl('BlueFairy_OneStepCheckoutHyva::js/osc-alpine.js')", $template);
        self::assertLessThan(strpos($template, 'osc-alpine.js'), strpos($template, 'osc-core.js'), 'the core loads first');
    }

    public function testEveryOutputIsEscaped(): void
    {
        preg_match_all('/<\?=(.*?)\?>/s', $this->template(), $echoes);
        self::assertGreaterThan(30, count($echoes[1]));
        foreach ($echoes[1] as $echo) {
            $echo = trim($echo);
            self::assertMatchesRegularExpression(
                '/^(\$escaper->escape(Html|HtmlAttr|Url)\(|\$block->getChildHtml\(\'address\.(shipping|billing)\'\)|\$viewModel->isAccordionMode\(\) \? \' bf-osc--accordion\' : \'\')/',
                $echo,
                'unescaped output: ' . $echo
            );
        }
    }

    public function testTheOnlyMarkupWrittenFromDataIsTheMerchantsAgreementText(): void
    {
        $script = $this->script();
        self::assertSame(1, preg_match_all('/\binnerHTML\b/', $script), 'one markup write: the server-prepared terms and conditions');
        self::assertSame(0, preg_match_all('/\b(outerHTML|insertAdjacentHTML|document\.write|eval\()/', $script));
    }

    public function testEveryStringTheTemplateShowsIsInTheDictionary(): void
    {
        $dictionary = [];
        $handle = fopen(self::ROOT . '/i18n/en_US.csv', 'r');
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $dictionary[$row[0]] = true;
        }
        fclose($handle);
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $this->template(), $m);
        $strings = array_fill_keys($m[1], true);
        self::assertGreaterThan(20, count($strings));
        self::assertSame([], array_keys(array_diff_key($strings, $dictionary)), 'missing from i18n/en_US.csv');
        self::assertSame([], array_keys(array_diff_key($dictionary, $strings)), 'dictionary entries nothing uses');
    }

    public function testNoTicketKeysInShippedCode(): void
    {
        $count = 0;
        $hits = [];
        $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator((string) realpath(self::ROOT), \FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            $path = $file->getPathname();
            if (str_contains($path, '/.git/') || str_contains($path, '/Test/') || str_contains($path, '/node_modules/')
                || !preg_match('/\.(php|phtml|xml|js|json|csv)$/', $path)) {
                continue;
            }
            $count++;
            if (preg_match('/\b[A-Z][A-Z0-9]*[A-Z][A-Z0-9]*-\d+\b/', (string) file_get_contents($path), $m)
                && !preg_match('/^(UTF|ISO|SHA|HMAC|PO)-/', $m[0])) {
                $hits[] = $path . ': ' . $m[0];
            }
        }
        self::assertGreaterThan(6, $count, 'the scan must have examined the shipped files');
        self::assertSame([], $hits);
    }

    public function testEveryCoreFunctionTheComponentCallsExistsInTheBaseModule(): void
    {
        // A rename in the base module's core would otherwise break this view without a sound.
        $core = (string) file_get_contents(self::BASE . '/view/frontend/web/js/osc-core.js');
        preg_match_all('/this\.checkout\.([A-Za-z]+)\b/', $this->script(), $calls);
        $called = array_values(array_diff(array_unique($calls[1]), ['state', 'config']));
        self::assertGreaterThan(15, count($called), 'the scan must have found the calls');
        foreach ($called as $name) {
            self::assertMatchesRegularExpression('/^\s+' . $name . ':/m', $core, 'osc-core.js offers ' . $name);
        }
        // What the view calls on the core itself must be in what the core exports.
        preg_match_all('/\bBlueFairyOscCore\.([A-Za-z]+)\b/', $this->script(), $calls);
        $called = array_values(array_unique($calls[1]));
        sort($called);
        self::assertSame(['createCheckout', 'focusCoupon', 'focusSection', 'focusShipping', 'markRequired', 'showFirstError', 'showSection', 'typedInputs'], $called);
        $exports = substr($core, (int) strrpos($core, "\n    return {"));
        foreach ($called as $name) {
            $line = '/^\s+' . $name . ': ' . $name . '\b/m';
            self::assertMatchesRegularExpression($line, $exports, 'osc-core.js exports ' . $name);
        }
    }

    public function testTheAccordionHasAnArrowInEveryHeadingAndContinueInEverySectionButTheLast(): void
    {
        $template = $this->template();
        preg_match_all('/data-osc-toggle="([a-z-]+)".*?<\/button>/s', $template, $headings);
        self::assertSame(['contact', 'shipping', 'shipping-method', 'payment', 'review'], $headings[1]);
        foreach ($headings[0] as $heading) {
            self::assertStringContainsString('<span class="bf-osc__arrow" aria-hidden="true"></span></button>', $heading);
            // One section is always open: pressing the open one's heading does nothing, and it says so.
            self::assertSame(1, preg_match('/:aria-expanded="([A-Za-z]+)" :aria-disabled="\\1"/', $heading), $heading);
        }
        preg_match_all(
            '/<\?php if \(\$accordion\): \?>\s*<button type="button"[^>]*data-osc-continue="([a-z-]+)" @click="continueSection">/',
            $template,
            $buttons
        );
        self::assertSame(['contact', 'shipping', 'shipping-method', 'payment'], $buttons[1], 'in the accordion only');
        self::assertSame(4, substr_count($template, 'data-osc-continue='), 'and nowhere without it');
    }

    public function testTheOrderTotalStandsAboveTheButtonOutsideTheOptionalSummary(): void
    {
        $template = $this->template();
        $total = (int) strpos($template, 'data-osc="order-total"');
        self::assertGreaterThan(0, $total);
        self::assertLessThan(strpos($template, 'data-osc="place-order"'), $total);
        self::assertLessThan(strpos($template, '$viewModel->showOrderSummary()'), $total);
        // Alpine would write the live text again on every keystroke, and a screen reader would say it again.
        self::assertStringContainsString('data-osc="live" role="status" aria-live="polite"></div>', $template);
    }

    public function testEveryFieldThatCanBeRefusedPointsAtItsMessage(): void
    {
        $template = $this->template();
        self::assertStringContainsString('aria-describedby="bf-osc-po-number-error"', $template);
        self::assertStringContainsString('id="bf-osc-po-number-error" data-osc-error="poNumber"', $template);
        self::assertStringContainsString(':aria-describedby="agreementErrorId"', $template);
        self::assertStringContainsString(':id="agreementErrorId" :data-osc-error="agreementErrorKey"', $template);
    }

    public function testTheCouponFieldIsTiedToTheNoteAboutALostCoupon(): void
    {
        $template = $this->template();
        self::assertStringContainsString('aria-describedby="bf-osc-coupon-error bf-osc-coupon-note"', $template);
        self::assertStringContainsString(
            'id="bf-osc-coupon-note" data-osc="coupon-note" x-show="hasCouponNote" x-text="couponNote" x-cloak>',
            $template
        );
    }

    public function testAnOpenedSectionIsBroughtOnScreenBeforeAMessageIs(): void
    {
        // Asked for on the next frame itself: through onceShown() it would come after showFirstError() and move the
        // page away from the message.
        self::assertMatchesRegularExpression(
            '/window\.requestAnimationFrame\(function \(\) \{\s+window\.BlueFairyOscCore\.showSection\(self\.\$root, state\.activeSection\);/',
            $this->script()
        );
    }

    public function testEveryLabelledFieldThatCanBeRefusedHasAPlaceForItsMark(): void
    {
        $template = $this->template();
        foreach (['email', 'account', 'poNumber'] as $key) {
            self::assertStringContainsString('<span class="bf-osc__mark" data-osc-mark="' . $key . '"></span></label>', $template);
        }
        self::assertStringContainsString('<span class="bf-osc__mark" :data-osc-mark="agreementErrorKey"></span>', $template);
        self::assertStringContainsString('data-osc="account-password" aria-required="true"', $template);
        $note = (int) strpos($template, 'data-osc="required-note"');
        self::assertGreaterThan(0, $note);
        self::assertLessThan(strpos($template, 'data-osc-section="contact"'), $note, 'said above the first form');
    }

    public function testTheBillingFormHasAChooserOfSavedAddressesForSignedInCustomers(): void
    {
        $template = $this->template();
        $chooser = (int) strpos($template, 'data-osc="billing-address-book-field" x-show="hasBillingAddressBook"');
        self::assertGreaterThan(0, $chooser);
        self::assertLessThan(strpos($template, "getChildHtml('address.billing')"), $chooser, 'above the fields it fills');
        self::assertStringContainsString("useCustomerAddress(target.value, 'billing')", $this->script());
        self::assertStringContainsString("['billing-address-book', state.billing]", $this->script());
    }

    public function testAnAutomaticAgreementShowsItsNoticeAndAManualOneItsCheckbox(): void
    {
        $template = $this->template();
        self::assertStringContainsString('x-show="agreementIsManual"', $template);
        self::assertStringContainsString('x-show="agreementIsAutomatic" :data-osc-agreement-html="agreementNoticeRef"', $template);
    }
}
