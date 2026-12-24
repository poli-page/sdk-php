<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Tests\Support\TemporaryDirectory;

/**
 * The reference pages `scripts/extract-api/extract.php` generates take their
 * methods, params and error codes from the pinned contract, and the contract
 * repository's `check-consumer.py docs` passes on the repository. Needs
 * Python 3.9+ and the network.
 */
#[CoversNothing]
final class DocsCoverageTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const REFERENCE = self::ROOT . '/docs/src/content/docs/reference';

    /** Codes of the render routes the API cannot answer to this SDK: see the extractor. */
    private const NEVER_ANSWERED = ['MISSING_DATA', 'MISSING_TEMPLATE_SLUG', 'ENVIRONMENT_MISMATCH'];

    private const RENDER_PARAMS = [
        '$input->project', '$input->template', '$input->data', '$input->format', '$input->orientation',
        '$input->locale', '$input->metadata', '$input->idempotencyKey', '$input->timeout',
    ];

    /** The params a call may leave out, by the SDK's signatures. */
    private const OPTIONAL = [
        '$input->format', '$input->orientation', '$input->locale', '$input->metadata',
        '$input->idempotencyKey', '$input->timeout', '$options',
    ];

    /** Codes the SDK raises itself on any call. */
    private const ANY_CALL = ['invalid_options', 'network_error', 'timeout'];

    /** @var array{int, string, string}|null the extractor's exit status, stdout and stderr */
    private static ?array $extracted = null;

    /**
     * One row per method page: the contract route it calls, the codes the SDK
     * raises itself, the names of its params table, and the contract codes of
     * the route it cannot get.
     *
     * @return iterable<string, array{string, string, list<string>, list<string>, 4?: list<string>}>
     */
    public static function methodPages(): iterable
    {
        $json = [...self::ANY_CALL, 'invalid_response'];
        $pdf = [...$json, 'DOWNLOAD_FAILED'];
        $render = 'POST /v1/render';
        $verify = 'POST /v1/integrity/verify';
        $never = self::NEVER_ANSWERED;

        yield 'render->pdf' => ['render-pdf', $render, $pdf, self::RENDER_PARAMS, $never];
        yield 'render->pdfStream' => ['render-pdf-stream', $render, $pdf, self::RENDER_PARAMS, $never];
        yield 'render->document' => ['render-document', $render, $json, self::RENDER_PARAMS, $never];
        yield 'render->preview' => ['render-preview', 'POST /v1/preview', self::ANY_CALL, self::RENDER_PARAMS, $never];
        yield 'renderToFile' => [
            'render-to-file', $render, [...$pdf, 'io_error'], ['$client', '$input', '$path'], $never,
        ];
        yield 'documents->get' => ['documents-get', 'GET /v1/documents/:id', $json, ['$id']];
        yield 'documents->preview' => ['documents-preview', 'GET /v1/documents/:id/preview', self::ANY_CALL, ['$id']];
        yield 'documents->proof' => ['documents-proof', 'GET /v1/documents/:id/proof', $json, ['$id']];
        yield 'documents->thumbnails' => [
            'documents-thumbnails', 'POST /v1/documents/:id/thumbnails', $json, ['$id', '$options'],
        ];
        yield 'documents->delete' => ['documents-delete', 'DELETE /v1/documents/:id', self::ANY_CALL, ['$id']];
        yield 'documents->verify' => ['documents-verify', $verify, $json, ['$sha256']];
        // The two helpers hash the PDF themselves: the hash they send is never malformed.
        yield 'documents->verifyBytes' => [
            'documents-verify-bytes', $verify, $json, ['$bytes'], ['VALIDATION_ERROR'],
        ];
        yield 'documents->verifyFile' => [
            'documents-verify-file', $verify, [...$json, 'io_error'], ['$path'], ['VALIDATION_ERROR'],
        ];
        yield 'auth->whoami' => ['auth-whoami', 'GET /v1/me', $json, []];
    }

    /**
     * @param list<string> $sdkCodes
     * @param list<string> $params
     * @param list<string> $unreachable
     */
    #[DataProvider('methodPages')]
    public function testMethodPageMatchesTheContract(
        string $slug,
        string $route,
        array $sdkCodes,
        array $params,
        array $unreachable = [],
    ): void {
        $page = self::page('methods/' . $slug . '.mdx');

        $rows = self::table($page, 'ParamsTable params');
        self::assertSame($params, array_column($rows, 'name'), 'params');
        self::assertSame(
            array_values(array_diff($params, self::OPTIONAL)),
            array_keys(array_column($rows, 'required', 'name'), true, true),
            'required params',
        );
        // The component prints a description as plain text, not as Markdown.
        self::assertStringNotContainsString('`', implode(' ', array_filter(array_column($rows, 'description'), is_string(...))));
        self::assertStringNotContainsString('(no description)', $page);

        $routeCodes = [];
        foreach (self::contract('errors') as $error) {
            self::assertIsArray($error);
            ['method' => $method, 'route' => $path, 'code' => $code] = $error;
            self::assertIsString($method);
            self::assertIsString($path);
            self::assertIsString($code);
            if (in_array($method . ' ' . $path, [$route, '* *'], true)) {
                $routeCodes[] = $code;
            }
        }
        self::assertNotSame([], $routeCodes, $route);
        self::assertEqualsCanonicalizing(
            array_values(array_unique([...array_diff($routeCodes, $unreachable), ...$sdkCodes])),
            array_column(self::table($page, 'ErrorTable errors'), 'code'),
            'error codes',
        );
    }

    /** What the SDK's own code decides does not move with a repin of the contract. */
    public function testRenderPagesFollowTheSdkWhenTheContractSaysLess(): void
    {
        $contract = json_decode(self::read(ContractRepository::contractPath()), false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $contract);
        $contract->errors = array_values(array_filter(
            (array) $contract->errors,
            static fn (mixed $error): bool => $error instanceof \stdClass
                && $error->code !== 'PROJECT_REQUIRED_FOR_DOCUMENT',
        ));
        $text = json_encode($contract, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        self::assertStringContainsString('"required": true', $text);

        try {
            [$status, , $errors] = self::extractText(str_replace('"required": true', '"required": false', $text));
            self::assertSame(0, $status, $errors);

            foreach (['render-pdf', 'render-pdf-stream', 'render-document', 'render-preview', 'render-to-file'] as $slug) {
                $page = self::read(self::REFERENCE . '/methods/' . $slug . '.mdx');
                self::assertContains(
                    'PROJECT_REQUIRED_FOR_DOCUMENT',
                    array_column(self::table($page, 'ErrorTable errors'), 'code'),
                    $slug,
                );
            }
            $rows = self::table(self::read(self::REFERENCE . '/methods/render-pdf.mdx'), 'ParamsTable params');
            self::assertTrue(array_column($rows, 'required', 'name')['$input->project'] ?? null);
        } finally {
            // The pages on disk are this contract's: the next test builds them again.
            self::$extracted = null;
        }
    }

    public function testThereIsOnePagePerMethod(): void
    {
        $methods = array_filter(
            [...array_column(self::contract('sdkMethods'), 'method'), ...self::contract('localHelpers')],
            is_string(...),
        );
        $slugs = array_map(
            static fn (string $method): string => strtolower(
                (string) preg_replace(['/(?<=[a-z0-9])(?=[A-Z])/', '/\./'], '-', $method),
            ),
            $methods,
        );
        $slugs[] = 'render-to-file';

        self::page('client.mdx');
        $files = glob(self::REFERENCE . '/methods/*.mdx');
        self::assertIsArray($files);
        $pages = array_map(static fn (string $path): string => basename($path, '.mdx'), $files);
        self::assertEqualsCanonicalizing($slugs, $pages);
        self::assertEqualsCanonicalizing($slugs, array_column(iterator_to_array(self::methodPages(), false), 0));

        preg_match_all('#\]\(\.\./methods/([\w-]+)/\)#', self::page('client.mdx'), $links);
        self::assertNotSame([], $links[1], 'the client page links to no method page');
        self::assertSame([], array_values(array_diff($links[1], $slugs)), 'broken links of the client page');
    }

    public function testErrorsPageListsTheCodesOfTheContract(): void
    {
        $sdk = array_diff(array_keys(self::contract('policy', 'sdkErrors')), ['aborted']);
        $codes = array_unique([
            ...$sdk,
            ...array_keys(self::contract('policy', 'apiCodes')),
            ...array_keys(self::contract('reservedCodes')),
        ]);

        preg_match_all('/<ErrorTable errors=\{(\[.*\])\} \/>/', self::page('errors.mdx'), $tables);
        $listed = [];
        foreach ($tables[1] as $table) {
            array_push($listed, ...array_column((array) json_decode($table, true, 512, JSON_THROW_ON_ERROR), 'code'));
        }

        self::assertEqualsCanonicalizing(array_values($codes), $listed);
    }

    /**
     * @return iterable<string, array{string, string, string}> a text of `contract.json`,
     *         its replacement and what the extractor then reports
     */
    public static function contractChanges(): iterable
    {
        yield 'a new code' => [
            '"apiCodes": {', '"apiCodes": {"BRAND_NEW": 400,', 'no description of BRAND_NEW',
        ];
        yield 'a code gone' => [
            '"DOCUMENT_GONE": 410', '"DOCUMENT_LEFT": 410', 'DOCUMENT_GONE is described but not in the contract',
        ];
        yield 'a new method' => [
            '"sdkMethods": [',
            '"sdkMethods": [{"method": "documents.archive", "route": "POST /v1/render", "params": []},',
            'documents.archive',
        ];
        yield 'a new param' => [
            '"name": "sha256"', '"name": "sha512"', 'documents.verify',
        ];
    }

    #[DataProvider('contractChanges')]
    public function testExtractorFailsWhenTheSdkAndTheContractDiffer(
        string $search,
        string $replacement,
        string $report,
    ): void {
        $text = self::read(ContractRepository::contractPath());
        // The published file may be indented or compact: match either.
        $text = json_encode(
            json_decode($text, false, 512, JSON_THROW_ON_ERROR),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
        self::assertStringContainsString($search, $text);
        [$status, , $errors] = self::extractText(str_replace($search, $replacement, $text));

        self::assertSame(1, $status, $errors);
        self::assertStringContainsString($report, $errors);
    }

    public function testDocsCoveragePasses(): void
    {
        self::page('errors.mdx');
        // The check takes the last release from the `vX.Y.Z` tags merged into
        // HEAD. CI checks out a single commit, without history or tags.
        if (getenv('CI') !== false && trim(self::git('rev-parse', '--is-shallow-repository')) === 'true') {
            self::git('fetch', '-q', '--unshallow', '--tags', 'origin', trim(self::git('rev-parse', 'HEAD')));
        }

        $directory = TemporaryDirectory::create('poli-page-docs-');
        try {
            file_put_contents($directory . '/check-consumer.py', ContractRepository::download('check-consumer.py'));
            [$status, $output, $errors] = ContractRepository::execute(
                [ContractRepository::python(), $directory . '/check-consumer.py', 'docs'],
                self::ROOT,
                ['POLI_CONTRACT' => ContractRepository::contractPath()],
            );
        } finally {
            TemporaryDirectory::remove($directory);
        }

        self::assertSame([0, ''], [$status, $output], $errors);
    }

    /** A generated page of the reference; the extractor runs once. */
    private static function page(string $path): string
    {
        self::$extracted ??= self::extract(ContractRepository::contractPath());
        [$status, $output, $errors] = self::$extracted;
        self::assertSame(0, $status, $output . $errors);

        return self::read(self::REFERENCE . '/' . $path);
    }

    /**
     * @return array{int, string, string}
     */
    private static function extract(string $contractPath): array
    {
        return ContractRepository::execute(
            [PHP_BINARY, self::ROOT . '/scripts/extract-api/extract.php'],
            self::ROOT,
            ['POLI_CONTRACT' => $contractPath],
        );
    }

    /**
     * The extractor run on this text as `contract.json`.
     *
     * @return array{int, string, string}
     */
    private static function extractText(string $contract): array
    {
        $directory = TemporaryDirectory::create('poli-page-docs-');
        try {
            file_put_contents($directory . '/contract.json', $contract);

            return self::extract($directory . '/contract.json');
        } finally {
            TemporaryDirectory::remove($directory);
        }
    }

    /**
     * The rows of a table component of a method page; none when it has no table.
     *
     * @return array<array-key, mixed>
     */
    private static function table(string $page, string $component): array
    {
        if (preg_match('/<' . $component . '=\{(\[.*\])\} \/>/', $page, $table) !== 1) {
            return [];
        }

        $rows = json_decode($table[1], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);

        return $rows;
    }

    /**
     * The list or object of `contract.json` under these keys, read without the
     * helpers the extractor uses.
     *
     * @return array<array-key, mixed>
     */
    private static function contract(string ...$keys): array
    {
        $value = json_decode(self::read(ContractRepository::contractPath()), true, 512, JSON_THROW_ON_ERROR);
        foreach ($keys as $key) {
            self::assertIsArray($value);
            $value = $value[$key] ?? null;
        }
        self::assertIsArray($value, implode('.', $keys));

        return $value;
    }

    private static function git(string ...$arguments): string
    {
        [$status, $output, $errors] = ContractRepository::execute(['git', ...array_values($arguments)], self::ROOT);
        self::assertSame(0, $status, $errors);

        return $output;
    }

    private static function read(string $path): string
    {
        $text = file_get_contents($path);
        self::assertIsString($text, $path);

        // A Windows checkout may hold CRLF.
        return str_replace("\r\n", "\n", $text);
    }
}
