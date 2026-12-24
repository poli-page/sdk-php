<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use PoliPage\Internal\Version;
use PoliPage\Tests\Support\Command;
use PoliPage\Tests\Support\GitRepository;
use PoliPage\Tests\Support\TemporaryDirectory;

/**
 * An integration installs the SDK from a commit of `main` with the two commands
 * of the README, and gets the version `main` carries.
 */
#[CoversNothing]
final class CommitInstallTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const URL = 'https://github.com/poli-page/sdk-php';

    private ?string $temporary = null;

    protected function tearDown(): void
    {
        if ($this->temporary !== null) {
            TemporaryDirectory::remove($this->temporary);
        }
    }

    public function testMainCarriesTheMinorOfThePinnedContract(): void
    {
        $pin = (string) file_get_contents(self::ROOT . '/api-contract.pin');
        if (preg_match('/^[0-9a-f]{40} v(\d+\.\d+)\./', $pin, $contract) !== 1) {
            self::fail('api-contract.pin: no contract version');
        }

        self::assertStringStartsWith($contract[1] . '.', Version::VERSION);
    }

    public function testACommitInstallsWithTheVersionMainCarries(): void
    {
        $this->temporary = str_replace('\\', '/', TemporaryDirectory::create('poli-page-install-'));
        $sdk = $this->temporary . '/sdk';
        $app = $this->temporary . '/app';
        $home = $this->temporary . '/composer';
        mkdir($sdk);
        mkdir($app);
        mkdir($home);

        copy(self::ROOT . '/composer.json', $sdk . '/composer.json');
        TemporaryDirectory::copy(self::ROOT . '/src', $sdk . '/src');
        $sha = (new GitRepository($sdk))->commit('the SDK');

        // No network: Packagist is off, the app replaces what the SDK requires,
        // and a package of its own requires the SDK the way an integration does.
        self::writeJson($home . '/config.json', ['repositories' => ['packagist.org' => false]]);
        $manifest = json_decode((string) file_get_contents($sdk . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['require']);
        self::writeJson($app . '/composer.json', [
            'require' => ['acme/integration' => '1.0.0'],
            'replace' => array_fill_keys(array_keys(array_diff_key($manifest['require'], ['php' => true])), '*'),
            'repositories' => ['acme' => ['type' => 'package', 'package' => [
                'name' => 'acme/integration',
                'version' => '1.0.0',
                'type' => 'metapackage',
                'require' => ['poli-page/sdk' => '^' . Version::VERSION],
            ]]],
        ]);

        $env = GitRepository::ENV + [
            'COMPOSER' => null,
            'COMPOSER_HOME' => $home,
            'COMPOSER_CACHE_DIR' => $home . '/cache',
            'COMPOSER_VENDOR_DIR' => null,
            'COMPOSER_NO_INTERACTION' => '1',
            'COMPOSER_NO_AUDIT' => '1',
        ];
        foreach (self::readmeCommands() as $command) {
            Command::succeed(str_replace([self::URL, '<sha>'], ['"' . $sdk . '"', $sha], $command), $app, $env);
        }

        file_put_contents($app . '/installed.php', <<<'PHP'
            <?php
            require __DIR__ . '/vendor/autoload.php';
            echo PoliPage\Internal\Version::VERSION;
            PHP);
        self::assertSame(Version::VERSION, Command::succeed([PHP_BINARY, 'installed.php'], $app));

        $lock = json_decode((string) file_get_contents($app . '/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($lock);
        self::assertIsArray($lock['packages']);
        $installed = array_column($lock['packages'], null, 'name')['poli-page/sdk'];
        self::assertIsArray($installed);
        self::assertIsArray($installed['source']);
        self::assertSame($sha, $installed['source']['reference']);
    }

    /**
     * The commands of the README's "Install from a commit" section.
     *
     * @return list<string>
     */
    private static function readmeCommands(): array
    {
        $readme = str_replace("\r\n", "\n", (string) file_get_contents(self::ROOT . '/README.md'));
        if (preg_match('/^### Install from a commit$.*?^```bash$\n(.*?)^```$/ms', $readme, $section) !== 1) {
            self::fail('README.md: no bash block under "Install from a commit"');
        }
        $commands = array_values(array_filter(
            explode("\n", $section[1]),
            static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#'),
        ));
        self::assertCount(2, $commands);

        return $commands;
    }

    /**
     * @param array<string, mixed> $value
     */
    private static function writeJson(string $path, array $value): void
    {
        file_put_contents($path, json_encode($value, JSON_THROW_ON_ERROR));
    }
}
