<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pages whose PHP snippets are files under `examples/`, which
 * {@see \PoliPage\Tests\Contract\ExamplesRunTest} runs. A concept page embeds
 * its file at build time; GitHub cannot embed one, so a README fence repeats
 * the file named by the comment above it.
 */
#[CoversNothing]
final class PagesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const CONCEPTS = 'docs/src/content/docs/concepts/';

    private const MDX_PAGES = [
        'authentication.mdx',
        'configuration.mdx',
        'output-handling.mdx',
        'psr-18.mdx',
        'render-modes.mdx',
    ];

    /** Every line a fence of these languages may hold, comments and blank lines aside. */
    private const ALLOWED_LINES = [
        'bash' => [
            'composer require poli-page/sdk guzzlehttp/guzzle',
            'composer require poli-page/sdk symfony/http-client nyholm/psr7',
            'composer require poli-page/sdk php-http/curl-client nyholm/psr7',
            'composer require guzzlehttp/guzzle',
            'composer require symfony/http-client nyholm/psr7',
            'composer install',
            'php examples/demo.php',
        ],
        'json' => [],
        'yaml' => [],
    ];

    /** Fences that are not code: a regex, a class tree. */
    private const PROSE_LANGUAGES = ['', 'text'];

    private const MARKER = '/^<!-- example: (examples\/[\w\/-]+\.php) -->$/';

    private const IMPORT = '/^import (\w+) from \'@examples\/([\w\/-]+\.php)\?raw\';$/m';

    /**
     * @return iterable<string, array{string}>
     */
    public static function mdxPages(): iterable
    {
        foreach (self::MDX_PAGES as $page) {
            yield $page => [self::CONCEPTS . $page];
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
    public function testConceptPageEmbedsExistingFiles(string $page): void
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
        preg_match_all('/^<!-- example: examples\/(docs\/[\w-]+\.php) -->$/m', self::read('README.md'), $markers);
        $used = $markers[1];
        foreach (self::MDX_PAGES as $page) {
            preg_match_all(self::IMPORT, self::read(self::CONCEPTS . $page), $imports);
            $used = [...$used, ...$imports[2]];
        }

        $paths = glob(self::ROOT . '/examples/docs/*.php');
        self::assertIsArray($paths);
        $files = array_map(static fn (string $path): string => 'docs/' . basename($path), $paths);

        self::assertNotSame([], $files);
        self::assertSame([], array_values(array_diff($files, $used)), 'files of examples/docs/ that no page shows');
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
