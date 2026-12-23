<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pages whose PHP snippets are files under `examples/`, which
 * {@see \PoliPage\Tests\Contract\ExamplesRunTest} runs. A page embeds its
 * file at build time.
 */
#[CoversNothing]
final class PagesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const DOCS = 'docs/src/content/docs/';

    private const MDX_PAGES = [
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
            'composer require guzzlehttp/guzzle',
            'composer require symfony/http-client nyholm/psr7',
            'export POLI_PAGE_API_KEY=pp_sandbox_x',
        ],
        'json' => [],
        'yaml' => [],
    ];

    private const IMPORT = '/^import (\w+) from \'@examples\/([\w\/-]+\.php)\?raw\';$/m';

    /**
     * @return iterable<string, array{string}>
     */
    public static function mdxPages(): iterable
    {
        foreach (self::MDX_PAGES as $page) {
            yield $page => [self::DOCS . $page];
        }
    }

    #[DataProvider('mdxPages')]
    public function testFencesAreLintedOrEmbedded(string $page): void
    {
        foreach (self::fences($page) as $fence) {
            $at = sprintf('%s:%d', $page, $fence['line']);
            self::assertNotSame('php', $fence['language'], $at . ': embed a file of examples/ instead of an inline php fence');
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

    public function testEveryDocsExampleIsOnAPage(): void
    {
        $used = [];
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
        foreach (self::docsExamples() as $path) {
            $code = self::read('examples/docs/' . basename($path));
            preg_match_all('/^use (function )?(PoliPage\\[\w\\]+);$/m', $code, $uses, PREG_SET_ORDER);
            foreach ($uses as [, $function, $name]) {
                self::assertTrue(
                    $function === '' ? class_exists($name) : function_exists($name),
                    basename($path) . ': the SDK has no ' . $name,
                );
            }
        }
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
     * @return list<array{language: string, line: int, body: list<string>}>
     */
    private static function fences(string $page): array
    {
        $lines = explode("\n", self::read($page));
        $fences = [];
        for ($i = 0; $i < count($lines); $i++) {
            if (preg_match('/^\s*(`{3,}|~{3,})\s*([\w+-]*)/', $lines[$i], $open) !== 1) {
                continue;
            }
            $fence = ['language' => strtolower($open[2]), 'line' => $i + 1, 'body' => []];
            for ($i++; $i < count($lines) && !str_starts_with(ltrim($lines[$i]), $open[1]); $i++) {
                $fence['body'][] = $lines[$i];
            }
            $fences[] = $fence;
        }

        return $fences;
    }
}
