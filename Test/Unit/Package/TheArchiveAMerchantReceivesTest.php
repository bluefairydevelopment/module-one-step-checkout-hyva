<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\OneStepCheckoutHyva\Test\Unit\Package;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What a merchant receives is what `git archive` writes, so that is what is measured here. A rule in
 * .gitattributes that names a file which is not there is no error: it matches nothing and says nothing.
 * `git check-attr` does not answer the question either, because it does not see a rule for a folder.
 */
#[CoversNothing]
class TheArchiveAMerchantReceivesTest extends TestCase
{
    /** 15 files when this was written. Below this the archive is not the package. */
    private const MIN_FILES = 14;

    /** What no merchant should receive: pattern => what it is. */
    private const MUST_NOT_SHIP = [
        '#(^|/)Test/#' => 'the tests',
        '#(^|/)phpunit[^/]*\.xml#' => 'a test configuration',
        '#(^|/)\.phpunit\.#' => 'a test cache',
        '#(^|/)phpstan[^/]*\.neon#' => 'a static analysis configuration',
        '#(^|/)phpcs[^/]*\.xml#' => 'a coding standard configuration',
        '#(^|/)\.prettierrc#' => 'the formatter configuration',
        '#(^|/)\.git(attributes|ignore|hub|hooks)?(/|$)#' => 'something only the repository needs',
        '#^scripts/#' => 'the test of the release check',
        '#(^|/)(node_modules/|package(-lock)?\.json$)#' => 'JavaScript tooling',
        '#(^|/)docs/marketplace/#' => 'the artwork of the Marketplace listing',
        '#(^|/)MARKETING\.txt$#' => 'the text of the Marketplace listing',
        '#(^|/)REVIEWED\.md$#' => 'our record of who looked at the pictures',
    ];

    /** One file at least for each pattern above. */
    private const SPECIMENS = [
        'Test/Unit/Package/PackageTest.php',
        'phpunit.xml.dist',
        'phpunit.integration.xml',
        '.phpunit.result.cache',
        'phpstan.neon.dist',
        'phpcs.xml.dist',
        '.prettierrc',
        '.gitattributes',
        '.gitignore',
        '.github/workflows/ci.yml',
        '.githooks/pre-push',
        'scripts/tests/test-pre-push-verdict.sh',
        'package.json',
        'node_modules/a/index.js',
        'docs/marketplace/icon.svg',
        'docs/MARKETING.txt',
        'docs/images/REVIEWED.md',
    ];

    /** Files that would be missed first if a rule left out too much. */
    private const MUST_SHIP = [
        'registration.php',
        'composer.json',
        'LICENSE.txt',
        'README.md',
        'CHANGELOG.md',
        'etc/module.xml',
        'etc/frontend/events.xml',
        'i18n/en_US.csv',
        'Observer/AddHyvaCheckoutHandle.php',
        'view/frontend/templates/checkout/osc-root.phtml',
        'view/frontend/web/js/osc-alpine.js',
        'docs/images/checkout-hyva.png',
    ];

    /**
     * Run git in the package root and return what it prints. It throws when git fails: nothing is
     * absent from an archive that was not made.
     */
    private static function git(string $command): string
    {
        $pipes = [];
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: runs git to measure the package; no request input reaches the command
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
        if (!is_resource($process)) {
            throw new RuntimeException('could not run: ' . $command);
        }
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: see above
        $status = proc_close($process);
        if ($status !== 0) {
            throw new RuntimeException(sprintf('`%s` exited %d', $command, $status));
        }

        return $out;
    }

    /**
     * The files a merchant would receive from the working tree as it is now.
     *
     * `git stash create` writes a commit of the tracked files that no branch or stash points at, and
     * prints nothing when there is no change. The name and address are for a machine that has none.
     *
     * @return list<string>
     */
    private static function shippedFiles(): array
    {
        $identity = '-c user.name=gate -c user.email=gate@example.invalid';
        $snapshot = trim(self::git('git ' . $identity . ' stash create')) ?: 'HEAD';

        return array_values(array_filter(
            explode("\n", self::git('git archive --format=tar ' . $snapshot . ' | tar -tf -')),
            static fn (string $entry): bool => $entry !== '' && !str_ends_with($entry, '/')
        ));
    }

    /**
     * The files among these that must not ship, each with what it is.
     *
     * @param list<string> $files
     * @return array<string, string>
     */
    private static function refused(array $files): array
    {
        $refused = [];
        foreach ($files as $file) {
            foreach (self::MUST_NOT_SHIP as $pattern => $what) {
                if (preg_match($pattern, $file) === 1) {
                    $refused[$file] = $what;
                }
            }
        }

        return $refused;
    }

    public function testNothingOfOursReachesAMerchant(): void
    {
        $files = self::shippedFiles();

        self::assertGreaterThanOrEqual(self::MIN_FILES, count($files), 'the archive is not the package');
        self::assertSame([], self::refused($files), 'these need an export-ignore rule in .gitattributes');
    }

    public function testEverythingThePackageNeedsIsInTheArchive(): void
    {
        self::assertSame(
            [],
            array_values(array_diff(self::MUST_SHIP, self::shippedFiles())),
            'a rule in .gitattributes leaves out more than it should'
        );
    }

    /**
     * The control: every specimen is refused, every pattern refuses one, and what must ship is not.
     */
    public function testTheListRefusesASpecimenOfEachKind(): void
    {
        self::assertSame(self::SPECIMENS, array_keys(self::refused(self::SPECIMENS)));
        self::assertSame(
            [],
            array_diff(array_values(self::MUST_NOT_SHIP), self::refused(self::SPECIMENS)),
            'a pattern no specimen proves'
        );
        self::assertSame([], self::refused(self::MUST_SHIP));
    }
}
