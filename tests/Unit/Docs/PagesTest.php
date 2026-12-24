<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Internal\Version;

/**
 * The pages whose PHP snippets are files under `examples/`, which
 * {@see \PoliPage\Tests\Contract\ExamplesRunTest} runs. A page embeds its file
 * at build time; GitHub cannot embed one, so a README fence repeats the file
 * named by the comment above it.
 */
#[CoversNothing]
final class PagesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const DOCS = 'docs/src/content/docs/';

    private const MDX_PAGES = [
        'concepts/authentication.mdx',
        'concepts/configuration.mdx',
        'concepts/output-handling.mdx',
        'concepts/psr-18.mdx',
        'concepts/render-modes.mdx',
        'getting-started/install.mdx',
        'getting-started/quick-start.mdx',
        'production/cancellation.mdx',
        'production/errors.mdx',
        'production/observability.mdx',
        'production/retries-and-idempotency.mdx',
    ];

    /** Every line a fence of these languages may hold, comments and blank lines aside. */
    private const ALLOWED_LINES = [
        'bash' => [
            'composer require poli-page/sdk',
            'composer require poli-page/sdk guzzlehttp/guzzle',
            'composer require poli-page/sdk symfony/http-client nyholm/psr7',
            'composer require poli-page/sdk php-http/curl-client nyholm/psr7',
            'composer require guzzlehttp/guzzle',
            'composer config repositories.poli-page vcs https://github.com/poli-page/sdk-php',
            'composer require "poli-page/sdk:dev-main#<sha> as ' . Version::VERSION . '"',
            'composer require symfony/http-client nyholm/psr7',
            'composer install',
            'export POLI_PAGE_API_KEY=pp_sandbox_x',
            'php examples/demo.php',
        ],
        'json' => [],
        'yaml' => [],
    ];

    /** Fences that are not code: a regex, a class tree. */
    private const PROSE_LANGUAGES = ['', 'text'];

    private const MARKER = '/^<!-- example: (examples\/[\w\/-]+\.php) -->$/';

    private const IMPORT = '/^import (\w+) from \'@examples\/([\w\/-]+\.php)\?raw\';$/m';

    /** The files a reader runs as they are: each loads the autoloader itself. */
    private const FULL_SCRIPTS = [
        'cancellation',
        'install',
        'observability',
        'quick-start',
        'quick-start-save',
        'rate-limit',
        'retries',
    ];

    /**
     * @return iterable<string, array{string}>
     */
    public static function mdxPages(): iterable
    {
        foreach (self::MDX_PAGES as $page) {
            yield $page => [self::DOCS . $page];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function allPages(): iterable
    {
        yield 'README.md' => ['README.md'];
        yield from self::mdxPages();
    }

    #[DataProvider('allPages')]
    public function testFencesAreLintedOrEmbedded(string $page): void
    {
        foreach (self::fences($page) as $fence) {
            $at = sprintf('%s:%d', $page, $fence['line']);
            if ($fence['language'] === 'php') {
                self::assertSame('README.md', $page, $at . ': embed a file of examples/ instead of an inline php fence');
                continue;
            }
            if (in_array($fence['language'], self::PROSE_LANGUAGES, true)) {
                continue;
            }
            self::assertArrayHasKey($fence['language'], self::ALLOWED_LINES, $at . ': unexpected fence language');
            foreach ($fence['body'] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '//')) {
                    continue;
                }
                self::assertContains($line, self::ALLOWED_LINES[$fence['language']], $at . ': line not on the allow-list');
            }
        }
    }

    public function testReadmeFencesRepeatTheirExampleFile(): void
    {
        $checked = 0;
        foreach (self::fences('README.md') as $fence) {
            if ($fence['language'] !== 'php') {
                continue;
            }
            $at = 'README.md:' . $fence['line'];
            if (preg_match(self::MARKER, $fence['before'], $marker) !== 1) {
                self::fail($at . ': no "<!-- example: … -->" above the fence');
            }
            // The file loads the autoloader of this repository, the reader's script their own.
            $shown = str_replace(['/../../vendor/', '/../vendor/'], '/vendor/', self::read($marker[1]));
            self::assertSame($shown, implode("\n", $fence['body']) . "\n", $at . ': differs from ' . $marker[1]);
            $checked++;
        }
        self::assertGreaterThan(0, $checked);
    }

    #[DataProvider('mdxPages')]
    public function testPageEmbedsExistingFiles(string $page): void
    {
        $text = self::read($page);
        preg_match_all(self::IMPORT, $text, $imports, PREG_SET_ORDER);
        preg_match_all('/<Code code=\{(\w+)\} lang="php" \/>/', $text, $embeds);

        self::assertNotSame([], $imports, $page . ' embeds no example');
        self::assertStringContainsString("import { Code } from '@astrojs/starlight/components';", $text);
        foreach ($imports as [, , $file]) {
            self::assertFileExists(self::ROOT . '/examples/' . $file);
        }
        self::assertEqualsCanonicalizing(
            array_column($imports, 1),
            array_values(array_unique($embeds[1])),
            $page . ': every imported example is embedded, and every embed is imported',
        );
    }

    /** The files load this repository's autoloader: the site rewrites that line as it embeds them. */
    public function testSiteShowsTheReadersAutoloaderPath(): void
    {
        $config = self::read('docs/astro.config.mjs');
        self::assertStringContainsString('plugins: [readersAutoload]', $config);
        if (preg_match('#code\.replace\((/.+/)g, \'([^\']+)\'\)#', $config, $rewrite) !== 1) {
            self::fail('docs/astro.config.mjs: no autoloader rewrite found');
        }

        $checked = 0;
        foreach (self::MDX_PAGES as $page) {
            preg_match_all(self::IMPORT, self::read(self::DOCS . $page), $imports);
            foreach ($imports[2] as $file) {
                $code = self::read('examples/' . $file);
                if (!str_contains($code, 'vendor/autoload.php')) {
                    continue;
                }
                self::assertStringContainsString(
                    "require __DIR__ . '/vendor/autoload.php';",
                    (string) preg_replace($rewrite[1], $rewrite[2], $code),
                    $page . ': ' . $file,
                );
                $checked++;
            }
        }
        self::assertGreaterThan(0, $checked);
    }

    public function testFullScriptsLoadTheAutoloader(): void
    {
        foreach (self::FULL_SCRIPTS as $script) {
            self::assertStringContainsString(
                "require __DIR__ . '/../../vendor/autoload.php';",
                self::read('examples/docs/' . $script . '.php'),
                $script . '.php',
            );
        }
    }

    public function testEveryDocsExampleIsOnAPage(): void
    {
        preg_match_all('/^<!-- example: examples\/(docs\/[\w-]+\.php) -->$/m', self::read('README.md'), $markers);
        $used = $markers[1];
        foreach (self::MDX_PAGES as $page) {
            preg_match_all(self::IMPORT, self::read(self::DOCS . $page), $imports);
            $used = [...$used, ...$imports[2]];
        }

        $files = array_map(static fn (string $path): string => 'docs/' . basename($path), self::docsExamples());

        self::assertSame([], array_values(array_diff($files, $used)), 'files of examples/docs/ that no page shows');
    }

    /** A `catch` branch no test reaches still has to name a class of the SDK. */
    public function testDocsExamplesImportNamesTheSdkHas(): void
    {
        $checked = 0;
        foreach (self::docsExamples() as $path) {
            $code = self::read('examples/docs/' . basename($path));
            preg_match_all('/^use (function )?(PoliPage\\\\[\w\\\\]+);$/m', $code, $uses, PREG_SET_ORDER);
            // A fragment may import nothing, but no `use` of the SDK may escape the pattern.
            self::assertCount((int) preg_match_all('/^use .*PoliPage/m', $code), $uses, basename($path));
            foreach ($uses as [, $function, $name]) {
                self::assertTrue(
                    $function === '' ? class_exists($name) : function_exists($name),
                    basename($path) . ': the SDK has no ' . $name,
                );
                $checked++;
            }
        }
        self::assertGreaterThan(0, $checked);
    }

    /**
     * @return list<string>
     */
    private static function docsExamples(): array
    {
        $paths = glob(self::ROOT . '/examples/docs/*.php');
        self::assertIsArray($paths);
        self::assertNotSame([], $paths);

        return $paths;
    }

    private static function read(string $path): string
    {
        $text = file_get_contents(self::ROOT . '/' . $path);
        self::assertIsString($text, $path);

        // A Windows checkout may hold CRLF.
        return str_replace("\r\n", "\n", $text);
    }

    /**
     * @return list<array{language: string, line: int, before: string, body: list<string>}>
     */
    private static function fences(string $page): array
    {
        $lines = explode("\n", self::read($page));
        $fences = [];
        for ($i = 0; $i < count($lines); $i++) {
            if (preg_match('/^\s*(`{3,}|~{3,})\s*([\w+-]*)/', $lines[$i], $open) !== 1) {
                continue;
            }
            $fence = ['language' => strtolower($open[2]), 'line' => $i + 1, 'before' => $lines[$i - 1] ?? '', 'body' => []];
            for ($i++; $i < count($lines) && !str_starts_with(ltrim($lines[$i]), $open[1]); $i++) {
                $fence['body'][] = $lines[$i];
            }
            $fences[] = $fence;
        }

        return $fences;
    }
}
