<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\OneStepCheckoutHyva\Test\Unit\Package;

use Composer\Semver\Semver;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * composer.json admits the Magento releases and PHP versions this package is tested on, and the README
 * names the same ones. Widening either needs a run on the new version first.
 *
 * Read with Composer's own parser, so a constraint means here what it means to `composer require`.
 *
 * The runs that measured this version are listed on the Jira ticket M2MAP-1185, with the release gate's record.
 */
#[CoversNothing]
class TheManifestAdmitsOnlyTheMeasuredReleasesTest extends TestCase
{
    /** Magento release => its magento/framework version. */
    private const MAGENTO = ['2.4.8-p5' => '103.0.8-p5', '2.4.9' => '103.0.9'];

    private const NOT_MAGENTO = [
        '2.4.6' => '103.0.6',
        '2.4.7-p5' => '103.0.7-p5',
        'the next patch release, not yet out' => '103.0.10',
        'a later minor version' => '103.1.0',
        'a later major version' => '104.0.0',
    ];

    /** PHP line, as the README names it => versions of it. */
    private const PHP = ['8.3' => ['8.3.0', '8.3.35'], '8.4' => ['8.4.0', '8.4.26'], '8.5' => ['8.5.0', '8.5.13']];

    private const NOT_PHP = ['8.2.29', '8.6.0', '9.0.0'];

    private static function constraint(string $package): string
    {
        $manifest = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertIsString($manifest['require'][$package] ?? null, 'composer.json does not require ' . $package);

        return $manifest['require'][$package];
    }

    /**
     * Those of the versions that a constraint admits.
     *
     * @param array<int|string, string> $versions
     * @param string $constraint
     * @return list<string>
     */
    private static function admitted(array $versions, string $constraint): array
    {
        return array_values(array_filter(
            $versions,
            static fn (string $version): bool => Semver::satisfies($version, $constraint)
        ));
    }

    public function testMagentoIsTheMeasuredReleasesAndNoOther(): void
    {
        $constraint = self::constraint('magento/framework');

        self::assertSame(array_values(self::MAGENTO), self::admitted(self::MAGENTO, $constraint), 'refuses a measured release');
        self::assertSame([], self::admitted(self::NOT_MAGENTO, $constraint), 'admits a release nobody ran this on');
    }

    public function testPhpIsTheMeasuredLinesAndNoOther(): void
    {
        $constraint = self::constraint('php');
        $measured = array_merge(...array_values(self::PHP));

        self::assertSame($measured, self::admitted($measured, $constraint), 'refuses a measured PHP');
        self::assertSame([], self::admitted(self::NOT_PHP, $constraint), 'admits a PHP nobody ran this on');
    }

    public function testTheReadmeNamesTheSameReleases(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 3) . '/README.md');

        self::assertMatchesRegularExpression('/^\| Magento \| .*\b2\.4\.8 and 2\.4\.9 \|$/m', $readme);
        self::assertStringContainsString('| PHP | ' . implode(', ', array_keys(self::PHP)) . ' |', $readme);
    }
}
