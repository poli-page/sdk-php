<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Tests\Support\TemporaryDirectory;

/**
 * Every file of `examples/` runs, in its own PHP process
 * (tests/Support/run-doc-example.php), against the answers of contract cases
 * ({@see MockServer}). The pages of the documentation show these files.
 */
#[CoversNothing]
final class ExamplesRunTest extends TestCase
{
    private const EXAMPLES = __DIR__ . '/../../examples';

    /** The presigned download: the second answer of a case that renders a PDF. */
    private const DOWNLOAD = 'download';

    private const ID = '7c2e9a41-5b3d-4f8e-a1c6-2d9b0e4f7a53';

    private const RENDER = 'render.pdf.ok';

    private const DOCUMENT = 'render.document.ok';

    private const NOT_FOUND = 'error.render.document.404.template-not-found';

    private const HOOKED = ['retry.after.zero', 'error.render.document.401.invalid-api-key'];

    private string $cwd = '';

    /**
     * One row per file and path through it. `cases` name the contract cases
     * whose answers the mock gives, in order, one request each.
     *
     * @return iterable<string, array{string, array{
     *     cases?: list<string>, renders?: int, argument?: string,
     *     stdout?: list<string>, stderr?: list<string>, files?: list<string>, fails?: bool
     * }}>
     */
    public static function examples(): iterable
    {
        yield 'quick start' => ['docs/quick-start.php', ['cases' => [self::RENDER]]];
        yield 'quick start, saved' => ['docs/quick-start-save.php', ['cases' => [self::RENDER], 'files' => ['welcome.pdf']]];
        yield 'quick start to a file' => ['docs/quick-start-to-file.php', ['cases' => [self::RENDER], 'files' => ['welcome.pdf']]];
        yield 'render->pdf' => ['render-pdf.php', ['cases' => [self::RENDER], 'files' => ['invoice.pdf']]];
        yield 'render->pdfStream' => ['render-pdf-stream.php', ['cases' => ['render.pdf-stream.ok'], 'files' => ['invoice.pdf']]];
        yield 'renderToFile' => ['render-to-file.php', [
            'cases' => [self::RENDER], 'files' => ['invoices/INV-001.pdf'], 'stdout' => ['wrote ./invoices/INV-001.pdf'],
        ]];
        yield 'renderToFile fragment' => ['docs/output-to-file.php', ['cases' => [self::RENDER], 'files' => ['out.pdf']]];
        yield 'render->document' => ['render-document.php', [
            'cases' => [self::DOCUMENT, self::DOWNLOAD], 'files' => ['invoice.pdf'], 'stdout' => ['stored: ' . self::ID],
        ]];
        yield 'document lifetime' => ['docs/document-lifetime.php', ['cases' => [self::DOCUMENT, self::DOWNLOAD], 'files' => ['out.pdf']]];
        yield 'render options' => ['docs/render-options.php', ['cases' => [self::RENDER]]];
        yield 'render->preview' => ['render-preview.php', [
            'cases' => ['render.preview.ok'], 'files' => ['invoice.html'], 'stdout' => ['pages: 2'],
        ]];

        yield 'documents->get' => ['documents-get.php', [
            'cases' => ['documents.get.ok'], 'argument' => self::ID, 'stdout' => ['documentId: ' . self::ID],
        ]];
        yield 'documents->preview' => ['documents-preview.php', [
            'cases' => ['documents.preview.ok'], 'argument' => self::ID, 'files' => ['preview.html'],
        ]];
        yield 'documents->thumbnails' => ['documents-thumbnails.php', [
            'cases' => ['documents.thumbnails.ok'], 'argument' => self::ID, 'files' => ['thumb-01.png'],
        ]];
        yield 'documents->proof' => ['documents-proof.php', [
            'cases' => ['documents.proof.ok'], 'argument' => self::ID, 'stdout' => ['jws: eyJ'],
        ]];
        yield 'documents->verify' => ['documents-verify.php', [
            'cases' => ['documents.verify.ok'], 'argument' => 'invoice.pdf', 'stdout' => [self::ID . ' (invoice'],
        ]];
        // A file that cannot be read stops the script before any request.
        yield 'documents->verify, no such file' => ['documents-verify.php', [
            'argument' => 'missing.pdf', 'stderr' => ['cannot read missing.pdf'], 'fails' => true,
        ]];
        yield 'documents->verifyBytes, no such file' => ['documents-verify-bytes.php', [
            'argument' => 'missing.pdf', 'stderr' => ['cannot read missing.pdf'], 'fails' => true,
        ]];
        yield 'documents->verifyBytes' => ['documents-verify-bytes.php', [
            'cases' => ['documents.verify.ok'], 'argument' => 'invoice.pdf', 'stdout' => ['document(s) have this PDF'],
        ]];
        yield 'documents->verifyFile' => ['documents-verify-file.php', [
            'cases' => ['documents.verify.ok'], 'argument' => 'invoice.pdf', 'stdout' => ['document(s) have this PDF'],
        ]];
        yield 'documents->delete' => ['documents-delete.php', [
            'cases' => ['documents.delete.ok'], 'argument' => self::ID, 'stdout' => ['deleted ' . self::ID],
        ]];
        yield 'stored documents' => ['docs/stored-documents.php', [
            'cases' => [self::DOCUMENT, 'documents.get.ok', self::DOWNLOAD, 'documents.thumbnails.ok', 'documents.delete.ok'],
            'stdout' => ['update INV-001: ' . self::ID],
        ]];
        yield 'document integrity' => ['docs/document-integrity.php', [
            'cases' => ['documents.proof.ok', 'documents.verify.ok'], 'stdout' => [self::ID . ' available'],
        ]];
        yield 'auth->whoami' => ['auth-whoami.php', ['cases' => ['auth.whoami.ok'], 'stdout' => ['organization: Acme (acme)']]];
        yield 'demo' => ['demo.php', [
            'cases' => [
                self::RENDER, 'render.pdf-stream.ok', 'render.pdf-stream.ok', self::DOCUMENT, 'documents.get.ok',
                'documents.thumbnails.ok', 'documents.preview.ok', 'documents.delete.ok',
                'error.render.document.404.template-not-found',
            ],
            'stdout' => ['TEMPLATE_NOT_FOUND', 'All steps completed.'],
            'files' => ['render.pdf', 'stream.pdf', 'file.pdf'],
        ]];

        yield 'install' => ['docs/install.php', ['cases' => [self::DOCUMENT], 'renders' => 1]];

        yield 'per-call timeout' => ['docs/timeout.php', ['cases' => [self::RENDER]]];
        yield 'Guzzle timeouts' => ['docs/guzzle-timeouts.php', ['cases' => [self::DOCUMENT], 'renders' => 1]];
        yield 'cancellation' => ['docs/cancellation.php', ['cases' => [self::RENDER]]];

        yield 'exception: success' => ['docs/exception.php', ['cases' => [self::RENDER]]];
        yield 'exception: rethrown' => ['docs/exception.php', [
            'cases' => [self::NOT_FOUND], 'stderr' => ['TEMPLATE_NOT_FOUND req_'], 'fails' => true,
        ]];
        yield 'rate limit: success' => ['docs/rate-limit.php', ['cases' => [self::RENDER]]];
        // The RateLimitException branch sleeps 30 s: only the other one runs here.
        yield 'rate limit: other error' => ['docs/rate-limit.php', ['cases' => [self::NOT_FOUND], 'fails' => true]];

        yield 'observability: retry' => ['docs/observability.php', [
            'cases' => ['retry.after.zero', self::DOWNLOAD], 'stderr' => ['retry #2 in'],
        ]];
        yield 'observability: terminal error' => ['docs/observability.php', [
            'cases' => ['error.render.document.401.invalid-api-key'], 'stderr' => ['✗ INVALID_API_KEY'], 'fails' => true,
        ]];

        yield 'no retries' => ['docs/no-retries.php', ['cases' => [self::DOCUMENT], 'renders' => 1]];
        yield 'idempotency key' => ['docs/idempotency-key.php', ['cases' => [self::RENDER]]];
        yield 'retries' => ['docs/retries.php', ['cases' => ['retry.after.zero', self::DOWNLOAD]]];

        yield 'client' => ['docs/client.php', [
            'cases' => [self::DOCUMENT], 'renders' => 1, 'stdout' => ['rendered: ' . self::ID],
        ]];
        yield 'custom base URL' => ['docs/custom-base-url.php', []];
        yield 'base URL from the environment' => ['docs/authentication.php', [
            'cases' => [self::DOCUMENT], 'renders' => 1, 'stdout' => ['rendered: ' . self::ID],
        ]];
        // Its `baseUrl` is written out: constructed only, so nothing leaves the machine.
        yield 'client options' => ['docs/client-options.php', []];
        yield 'explicit wiring' => ['docs/explicit-wiring.php', [
            'cases' => [self::DOCUMENT], 'renders' => 1, 'stdout' => ['rendered: ' . self::ID],
        ]];
        // Its own mock answers: the request never reaches this one.
        yield 'mock client' => ['docs/mock-client.php', ['stdout' => ['doc_123: 1 page']]];
        yield 'PSR-18 client' => ['docs/psr-18.php', ['cases' => [self::RENDER]]];

        yield 'configuration hooks' => ['docs/configuration.php', [
            'cases' => self::HOOKED, 'renders' => 2, 'stderr' => ['retry #2 in 0ms', 'terminal: INVALID_API_KEY'],
        ]];
        yield 'logger' => ['docs/logger.php', [
            'cases' => self::HOOKED, 'renders' => 2, 'stderr' => ['polipage.WARNING', 'polipage.ERROR'],
        ]];
        yield 'hooks' => ['docs/hooks.php', [
            'cases' => self::HOOKED, 'renders' => 2,
            'stdout' => ['warning: retry 2 after 0ms: PUBLISH_IN_PROGRESS', 'captured: INVALID_API_KEY'],
        ]];

        yield 'error handling: success' => ['docs/error-handling.php', ['cases' => [self::RENDER]]];
        yield 'error handling: 401' => ['docs/error-handling.php', [
            'cases' => ['error.render.document.401.invalid-api-key'], 'stdout' => ['return: refreshCredentials'],
        ]];
        yield 'error handling: 429' => ['docs/error-handling.php', [
            'cases' => ['retry.quota.not-retried'], 'stdout' => ['return: queueForLater'],
        ]];
        yield 'error handling: 400' => ['docs/error-handling.php', [
            'cases' => ['error.render.document.400.validation-error'], 'stderr' => ['bad input: VALIDATION_ERROR'],
        ]];
        yield 'error handling: network' => ['docs/error-handling.php', [
            'cases' => ['network.drop'], 'stderr' => ['network / timeout: Network request failed'],
        ]];
        yield 'error handling: other' => ['docs/error-handling.php', [
            'cases' => [self::NOT_FOUND],
            'stderr' => ['poli error: TEMPLATE_NOT_FOUND status=404'], 'fails' => true,
        ]];
        yield 'error predicates' => ['docs/error-predicates.php', []];
        yield 'error codes: success' => ['docs/error-codes.php', ['cases' => [self::DOCUMENT]]];
        yield 'error codes: payment grace' => ['docs/error-codes.php', [
            'cases' => ['error.render.document.403.organization-payment-grace'],
            'stdout' => ['return: showBanner: Subscription has unpaid invoices.'],
        ]];
        yield 'error codes: cancelled' => ['docs/error-codes.php', [
            'cases' => ['error.render.document.403.organization-cancelled'],
            'stdout' => ['return: showBanner: Subscription cancelled'],
        ]];
        yield 'error codes: not found' => ['docs/error-codes.php', [
            'cases' => ['error.documents.get.404.document-not-found'], 'stdout' => ['return: show404'],
        ]];
        yield 'error codes: gone' => ['docs/error-codes.php', [
            'cases' => ['error.documents.get.410.document-gone'], 'stdout' => ['return: show410'],
        ]];
        yield 'error codes: other' => ['docs/error-codes.php', [
            'cases' => [self::NOT_FOUND], 'stderr' => ['TEMPLATE_NOT_FOUND'], 'fails' => true,
        ]];
    }

    protected function setUp(): void
    {
        $this->cwd = TemporaryDirectory::create('poli-example-');
        file_put_contents($this->cwd . '/invoice.pdf', 'placeholder');
    }

    protected function tearDown(): void
    {
        TemporaryDirectory::remove($this->cwd);
    }

    /**
     * @param array{
     *     cases?: list<string>, renders?: int, argument?: string,
     *     stdout?: list<string>, stderr?: list<string>, files?: list<string>, fails?: bool
     * } $expected
     */
    #[DataProvider('examples')]
    public function testExampleRunsAgainstTheMock(string $file, array $expected): void
    {
        $responses = $this->responses($expected['cases'] ?? []);
        $mock = new MockServer($responses);

        $command = [
            PHP_BINARY, __DIR__ . '/../Support/run-doc-example.php', self::EXAMPLES . '/' . $file,
            (string) ($expected['renders'] ?? 0),
        ];
        if (isset($expected['argument'])) {
            $command[] = $expected['argument'];
        }
        $process = proc_open(
            $command,
            [1 => ['file', $this->cwd . '/stdout', 'w'], 2 => ['file', $this->cwd . '/stderr', 'w']],
            $pipes,
            $this->cwd,
            [
                ...getenv(),
                'POLI_PAGE_API_KEY' => 'pp_sandbox_' . str_repeat('0', 32),
                'POLI_PAGE_BASE_URL' => $mock->origin,
                'NO_COLOR' => '1',
                // The demo writes beside itself unless told otherwise.
                'POLI_PAGE_OUTPUT_DIR' => $this->cwd,
            ],
        );
        self::assertIsResource($process);
        $status = proc_close($process);
        $recorded = $mock->stop();

        $stdout = (string) file_get_contents($this->cwd . '/stdout');
        $stderr = (string) file_get_contents($this->cwd . '/stderr');
        $output = "stdout:\n{$stdout}\nstderr:\n{$stderr}";

        self::assertSame($expected['fails'] ?? false, $status !== 0, "exit status {$status}\n{$output}");
        self::assertSame([], $recorded['problems'], $output);
        self::assertCount(count($responses), $recorded['requests'], $output);
        foreach ($expected['stdout'] ?? [] as $text) {
            self::assertStringContainsString($text, $stdout, $output);
        }
        foreach ($expected['stderr'] ?? [] as $text) {
            self::assertStringContainsString($text, $stderr, $output);
        }
        foreach ($expected['files'] ?? [] as $written) {
            self::assertFileExists($this->cwd . '/' . $written);
            self::assertNotSame('placeholder', file_get_contents($this->cwd . '/' . $written), $written . ' was not written');
        }
    }

    public function testEveryExampleFileHasARow(): void
    {
        $files = [];
        foreach (['', 'docs/'] as $folder) {
            $paths = glob(self::EXAMPLES . '/' . $folder . '*.php');
            self::assertIsArray($paths);
            foreach ($paths as $path) {
                $files[] = $folder . basename($path);
            }
        }
        // Functions the demo loads, not a script of its own.
        $files = array_diff($files, ['_shared.php']);
        $run = array_column(iterator_to_array(self::examples(), false), 0);

        self::assertSame([], array_values(array_diff($files, $run)), 'examples that no row runs');
    }

    /**
     * @param list<string> $cases
     *
     * @return list<mixed>
     */
    private function responses(array $cases): array
    {
        $path = getenv('POLI_CONTRACT');
        if (!is_string($path) || $path === '') {
            self::fail('POLI_CONTRACT is not set: see ContractTest');
        }
        $contract = ContractFile::load($path);

        $responses = [];
        foreach ($cases as $id) {
            $responses = [
                ...$responses,
                ...($id === self::DOWNLOAD
                    ? array_slice($contract->sdkCase(self::RENDER)->responses(), 1)
                    : $contract->sdkCase($id)->responses()),
            ];
        }

        return $responses;
    }
}
