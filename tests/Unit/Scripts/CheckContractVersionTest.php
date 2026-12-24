<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Scripts;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Tests\Support\Command;
use PoliPage\Tests\Support\GitRepository;
use PoliPage\Tests\Support\TemporaryDirectory;

/**
 * The public symbols half of `scripts/check-contract-version.sh`, run on a copy
 * of the script in a small SDK of its own, which is its own `origin`.
 */
#[CoversNothing]
final class CheckContractVersionTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** The source every earlier release of the small SDK has. */
    private const RELEASED = [
        'Client.php' => <<<'PHP'
            <?php
            namespace PoliPage;
            final class Client implements Internal\Wire
            {
                public const LIMIT = 1;
                public const CODE = 'code';
                public string $name = '';
                public function render(): void {}
                public function close(): void {}
                public function send(): void {}
                /** @internal */
                public function wire(): void {}
                private function retry(): void {}
            }
            PHP,
        'Gone.php' => "<?php\nnamespace PoliPage;\nfinal class Gone {}\n",
        'helpers.php' => "<?php\nnamespace PoliPage;\nfunction renderToFile(): void {}\n",
        'Internal/Helper.php' => "<?php\nnamespace PoliPage\\Internal;\nfinal class Helper {}\n",
        // Public on the class that implements it, and no more public for that.
        'Internal/Wire.php' => "<?php\nnamespace PoliPage\\Internal;\ninterface Wire\n{\n    public function send(): void;\n}\n",
        'Internal/Version.php' => "<?php\nnamespace PoliPage\\Internal;\n"
            . "final class Version\n{\n    public const VERSION = '0.2.1';\n}\n",
    ];

    /** `close()`, `$name`, `LIMIT`, `Gone` and the function are gone. */
    private const REMOVING = [
        'Client.php' => <<<'PHP'
            <?php
            namespace PoliPage;
            final class Client
            {
                public const CODE = 'code';
                public function render(): void {}
            }
            PHP,
        'Gone.php' => null,
        'helpers.php' => null,
    ];

    private const REMOVED = [
        'PoliPage\Client::$name',
        'PoliPage\Client::LIMIT',
        'PoliPage\Client::close()',
        'PoliPage\Gone',
        'PoliPage\renderToFile()',
    ];

    private string $temporary;

    private GitRepository $sdk;

    private string $contract;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The release scripts are bash, run on Linux and macOS');
        }
        $this->temporary = TemporaryDirectory::create('poli-page-release-');
        $this->contract = $this->temporary . '/contract';
        mkdir($this->contract);
        $contract = new GitRepository($this->contract);
        $sha = $contract->commit('the contract');
        foreach (['v0.2.0', 'v0.3.0', 'v1.6.0', 'v2.0.0'] as $tag) {
            $contract->git('tag', $tag);
        }

        $sdk = $this->temporary . '/sdk';
        mkdir($sdk . '/scripts', recursive: true);
        mkdir($sdk . '/src/Internal', recursive: true);
        foreach (['check-contract-version.sh', 'public-symbols.php'] as $script) {
            copy(self::ROOT . '/scripts/' . $script, $sdk . '/scripts/' . $script);
        }
        file_put_contents($sdk . '/api-contract.pin', $sha . " v0.2.0\n");
        $this->sdk = new GitRepository($sdk);
        $this->write(self::RELEASED);
        $this->sdk->commit('the released SDK');
        $this->sdk->git('remote', 'add', 'origin', $sdk);
    }

    protected function tearDown(): void
    {
        if (isset($this->temporary)) {
            TemporaryDirectory::remove($this->temporary);
        }
    }

    /**
     * @return iterable<string, array{list<string>, string, bool}> tags, release, whether it is refused
     */
    public static function releases(): iterable
    {
        yield 'a patch before 1.0' => [['v0.2.0'], '0.2.1', true];
        yield 'a prerelease of a patch' => [['v0.2.0'], '0.2.1-rc1', true];
        yield 'a minor before 1.0' => [['v0.2.0'], '0.3.0', false];
        yield 'a minor after 1.0' => [['v1.5.0'], '1.6.0', true];
        yield 'a major' => [['v1.5.0'], '2.0.0', false];
        // The Release workflow runs on the pushed tag: compare with the one before.
        yield 'a release whose tag is pushed' => [['v0.2.0', 'v0.2.1'], '0.2.1', true];
        yield 'no earlier release' => [[], '0.2.1', false];
    }

    /**
     * @param list<string> $tags on the released source
     */
    #[DataProvider('releases')]
    public function testARemovedPublicSymbolNeedsAMajorBump(array $tags, string $release, bool $refused): void
    {
        foreach ($tags as $tag) {
            $this->sdk->git('tag', '--annotate', '--message', $tag, $tag);
        }
        $this->write(self::REMOVING);

        [$status, $output, $errors] = $this->check($this->sdk->directory, $release);

        if ($refused) {
            self::assertSame(1, $status, $output . $errors);
            self::assertStringContainsString('removes public symbols of ' . $tags[0], $errors);
            self::assertStringEndsWith("\n" . implode("\n", self::REMOVED) . "\n", $errors);
        } else {
            self::assertSame(0, $status, $errors);
            self::assertStringContainsString('matches release v' . $release, $output);
        }
    }

    /** A member moved to a parent, and what was never public, are not removals. */
    public function testWhatStaysReachableOrWasNeverPublicPasses(): void
    {
        $this->sdk->git('tag', 'v0.2.0');
        $this->write([
            'Codes.php' => "<?php\nnamespace PoliPage;\ninterface Codes\n{\n    public const CODE = 'code';\n}\n",
            'Client.php' => <<<'PHP'
                <?php
                namespace PoliPage;
                final class Client implements Codes
                {
                    public const LIMIT = 1;
                    public string $name = '';
                    public function render(): void {}
                    public function close(): void {}
                }
                PHP,
            'Internal/Helper.php' => null,
        ]);

        [$status, , $errors] = $this->check($this->sdk->directory, '0.2.1');

        self::assertSame(0, $status, $errors);
    }

    /** The Release workflow's checkout: one commit, no tags. */
    public function testAShallowCheckoutFetchesTheLastRelease(): void
    {
        $this->sdk->git('tag', 'v0.2.0');
        $this->write(self::REMOVING);
        $this->sdk->commit('removes symbols');
        // Fetched as the workflow's checkout does it. PHPStan 2.0.0 cannot analyse
        // a file that passes git's subcommand for a copy as a string: PHP 8.5 has
        // a function of that name, whose stub it cannot parse.
        mkdir($this->temporary . '/checkout');
        $checkout = new GitRepository($this->temporary . '/checkout');
        $checkout->git('remote', 'add', 'origin', 'file://' . $this->sdk->directory);
        $checkout->git('fetch', '--quiet', '--depth', '1', '--no-tags', 'origin', 'main');
        $checkout->git('checkout', '--quiet', 'FETCH_HEAD');

        [$status, , $errors] = $this->check($checkout->directory, '0.2.1');

        self::assertSame(1, $status, $errors);
        self::assertStringContainsString('removes public symbols of v0.2.0', $errors);
    }

    public function testWithoutAnArgumentItChecksTheVersionTheSourceCarries(): void
    {
        $this->sdk->git('tag', 'v0.2.0');
        $this->write(self::REMOVING);

        [$status, , $errors] = $this->check($this->sdk->directory);

        self::assertSame(1, $status, $errors);
        self::assertStringContainsString('release v0.2.1 removes public symbols of v0.2.0', $errors);
    }

    /**
     * @param array<string, string|null> $files under `src/`; null deletes
     */
    private function write(array $files): void
    {
        foreach ($files as $file => $code) {
            $path = $this->sdk->directory . '/src/' . $file;
            $code === null ? unlink($path) : file_put_contents($path, $code);
        }
    }

    /**
     * @return array{int, string, string}
     */
    private function check(string $sdk, string ...$release): array
    {
        return Command::run(
            ['bash', 'scripts/check-contract-version.sh', ...array_values($release)],
            $sdk,
            ['API_CONTRACT_REMOTE' => $this->contract] + GitRepository::ENV,
        );
    }
}
