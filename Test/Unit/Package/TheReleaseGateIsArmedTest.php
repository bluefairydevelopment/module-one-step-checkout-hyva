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
 * A tag of this package is a release, and .githooks/pre-push refuses one that no recorded verdict
 * vouches for. These are the facts that decide whether that check exists at all: the hook is tracked
 * and executable, it runs nothing heavy here, this clone is wired to it, and it refuses when it is run.
 */
#[CoversNothing]
class TheReleaseGateIsArmedTest extends TestCase
{
    private const HOOK = '.githooks/pre-push';

    /** Cases in scripts/tests/test-pre-push-verdict.sh. A case that is lost must be noticed. */
    private const CASES = 52;

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Run a command in the package root.
     *
     * @param string $command
     * @return array{int, string} exit status, everything it printed
     */
    private static function shell(string $command): array
    {
        $pipes = [];
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: runs git and the hook's own test; no request input reaches the command
        $process = proc_open($command . ' 2>&1', [1 => ['pipe', 'w']], $pipes, self::root());
        if (!is_resource($process)) {
            throw new RuntimeException('could not run: ' . $command);
        }
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: see above
        return [proc_close($process), $out];
    }

    /** Shell source without its comment lines. */
    private static function executableLines(string $shell): string
    {
        return (string) preg_replace('/^\s*#.*$/m', '', $shell);
    }

    /**
     * What in a hook's source runs a gate on this machine, or reads a local Magento to do it.
     *
     * @param string $shell
     * @return list<string>
     */
    private static function localGates(string $shell): array
    {
        preg_match_all(
            '#vendor/bin/\w+|\bphp(?:unit|cs|stan)\b|\bcomposer\s+\w+|MAGENTO_ROOT|GATE_LOCAL#',
            self::executableLines($shell),
            $found
        );

        return $found[0];
    }

    /** What is wrong with a clone's wiring, or null when nothing is. */
    private static function wiringProblem(string $hooksPath, bool $hookIsTracked): ?string
    {
        if (!$hookIsTracked) {
            return 'there is no tracked ' . self::HOOK . ', so every push goes out unchecked and nothing says so';
        }
        if ($hooksPath !== '.githooks') {
            return "this clone's core.hooksPath is '" . $hooksPath . "', so the release check does not run here. "
                . "Fix, once:\n\n    git config core.hooksPath .githooks\n";
        }

        return null;
    }

    public function testTheHookIsTrackedAsAnExecutableFile(): void
    {
        [$status, $out] = self::shell('git ls-files -s -- ' . self::HOOK);

        self::assertSame(0, $status, $out);
        self::assertMatchesRegularExpression(
            '/^100755 [0-9a-f]+ 0\t' . preg_quote(self::HOOK, '/') . '$/',
            trim($out),
            'the hook is not tracked as an executable file, so git does not run it in a fresh clone'
        );
    }

    public function testNothingHeavyRunsOnTheMachineThatPushes(): void
    {
        self::assertSame([], self::localGates((string) file_get_contents(self::root() . '/' . self::HOOK)));

        // Control: a comment does not count, and each kind of local gate is found.
        self::assertSame([], self::localGates("# vendor/bin/phpunit with MAGENTO_ROOT\nexit 0\n"));
        self::assertSame(
            ['MAGENTO_ROOT', 'vendor/bin/phpunit', 'phpstan', 'composer validate', 'GATE_LOCAL'],
            self::localGates("\$MAGENTO_ROOT/vendor/bin/phpunit\nphpstan analyse\ncomposer validate\n[ \$GATE_LOCAL ]\n")
        );
    }

    public function testThisCloneIsWiredToTheHook(): void
    {
        [, $hooksPath] = self::shell('git config core.hooksPath');
        [, $tracked] = self::shell('git ls-files -- ' . self::HOOK);
        self::assertNull(self::wiringProblem(trim($hooksPath), trim($tracked) === self::HOOK));

        // Control: the rule refuses an unwired clone, and one wired to a hook that is not there.
        self::assertStringContainsString('git config core.hooksPath .githooks', (string) self::wiringProblem('', true));
        self::assertStringContainsString('no tracked', (string) self::wiringProblem('.githooks', false));
    }

    /**
     * Reading the hook cannot show that it refuses; only running it can.
     */
    public function testTheHookRefusesEverythingButAGoodVerdictWhenItRuns(): void
    {
        [$status, $out] = self::shell('bash scripts/tests/test-pre-push-verdict.sh');

        self::assertSame(0, $status, $out);
        self::assertStringContainsString(sprintf('%1$d passed, 0 failed, %1$d cases', self::CASES), $out);
    }
}
