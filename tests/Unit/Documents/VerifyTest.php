<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Documents;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\Documents;
use PoliPage\PoliPageException;
use PoliPage\Tests\Support\DocumentWire;
use PoliPage\Tests\Support\FakeTransport;

#[CoversClass(Documents::class)]
final class VerifyTest extends TestCase
{
    private const ABC_SHA256 = 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad';
    private const EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $path) {
            if (is_dir($path)) {
                rmdir($path);
            } elseif (file_exists($path) || is_link($path)) {
                unlink($path);
            }
        }
        $this->cleanup = [];
    }

    public function testVerifyPostsTheHashAndReturnsTheMatches(): void
    {
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => [
            DocumentWire::integrityMatch(),
            DocumentWire::integrityMatch([
                'documentId' => 'doc_old',
                'projectSlug' => null,
                'templateSlug' => null,
                'state' => 'deleted',
            ]),
        ]];
        $documents = new Documents($transport);

        $result = $documents->verify(self::ABC_SHA256);

        self::assertCount(1, $transport->postCalls);
        self::assertSame('/v1/integrity/verify', $transport->postCalls[0]['path']);
        self::assertSame(['sha256' => self::ABC_SHA256], $transport->postCalls[0]['body']);
        self::assertCount(2, $result->matches);
        $first = $result->matches[0];
        self::assertSame('doc_abc', $first->documentId);
        self::assertSame('billing', $first->projectSlug);
        self::assertSame('invoice', $first->templateSlug);
        self::assertSame('sandbox', $first->environment);
        self::assertSame('2026-05-21T12:00:00Z', $first->createdAt);
        self::assertSame('available', $first->state);
        self::assertNull($result->matches[1]->projectSlug);
        self::assertNull($result->matches[1]->templateSlug);
        self::assertSame('deleted', $result->matches[1]->state);
    }

    public function testNoMatchIsAnEmptyList(): void
    {
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        $result = (new Documents($transport))->verify(str_repeat('0', 64));

        self::assertSame([], $result->matches);
    }

    public function testAnUnknownStateAndFieldAreReadNotRejected(): void
    {
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => [DocumentWire::integrityMatch(['state' => 'sealed', 'extra' => 1])]];

        $result = (new Documents($transport))->verify(self::ABC_SHA256);

        self::assertSame('sealed', $result->matches[0]->state);
        self::assertSame(
            ['documentId', 'projectSlug', 'templateSlug', 'environment', 'createdAt', 'state'],
            array_keys(get_object_vars($result->matches[0])),
            'a field the SDK does not know is dropped',
        );
    }

    public function testAnUppercaseOrShortHashIsSentAsGiven(): void
    {
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];
        $documents = new Documents($transport);

        $documents->verify('ABC');
        $documents->verify(strtoupper(self::ABC_SHA256));

        self::assertSame('ABC', $transport->postCalls[0]['body']['sha256']);
        self::assertSame(strtoupper(self::ABC_SHA256), $transport->postCalls[1]['body']['sha256']);
    }

    public function testAWrongShapeIsAnInternalError(): void
    {
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => 'none'];

        try {
            (new Documents($transport))->verify(self::ABC_SHA256);
            self::fail('a non-list matches was accepted');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    public function testVerifyBytesSendsTheSha256OfTheBytes(): void
    {
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        (new Documents($transport))->verifyBytes('abc');

        self::assertSame(['sha256' => self::ABC_SHA256], $transport->postCalls[0]['body']);
    }

    public function testVerifyBytesOfZeroBytesSendsTheEmptyHash(): void
    {
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        (new Documents($transport))->verifyBytes('');

        self::assertSame(['sha256' => self::EMPTY_SHA256], $transport->postCalls[0]['body']);
    }

    public function testVerifyBytesHashesBinaryBytesExactly(): void
    {
        $bytes = "%PDF-1.7\n\x00\xff\xfe" . random_bytes(1024);
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        (new Documents($transport))->verifyBytes($bytes);

        self::assertSame(hash('sha256', $bytes), $transport->postCalls[0]['body']['sha256']);
    }

    public function testVerifyFileSendsTheSha256OfTheFileAndReturnsTheMatches(): void
    {
        $path = $this->tempFile('abc');
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => [DocumentWire::integrityMatch()]];

        $result = (new Documents($transport))->verifyFile($path);

        self::assertCount(1, $transport->postCalls);
        self::assertSame('/v1/integrity/verify', $transport->postCalls[0]['path']);
        self::assertSame(['sha256' => self::ABC_SHA256], $transport->postCalls[0]['body']);
        self::assertSame('doc_abc', $result->matches[0]->documentId);
    }

    public function testVerifyFileHashesAFileLargerThanOneChunk(): void
    {
        $bytes = random_bytes(300_001);
        $path = $this->tempFile($bytes);
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        (new Documents($transport))->verifyFile($path);

        self::assertSame(hash('sha256', $bytes), $transport->postCalls[0]['body']['sha256']);
    }

    public function testVerifyFileOfAnEmptyFileSendsTheEmptyHash(): void
    {
        $path = $this->tempFile('');
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        (new Documents($transport))->verifyFile($path);

        self::assertSame(self::EMPTY_SHA256, $transport->postCalls[0]['body']['sha256']);
    }

    public function testVerifyFileFollowsASymbolicLinkToARegularFile(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('symbolic links need privileges on Windows');
        }
        $target = $this->tempFile('abc');
        $link = $target . '.link';
        symlink($target, $link);
        $this->cleanup[] = $link;
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        (new Documents($transport))->verifyFile($link);

        self::assertSame(self::ABC_SHA256, $transport->postCalls[0]['body']['sha256']);
    }

    public function testVerifyFileOfAMissingPathIsAnIoErrorAndSendsNoRequest(): void
    {
        $path = sys_get_temp_dir() . '/poli-page-missing-' . bin2hex(random_bytes(8));
        $transport = new FakeTransport();

        $error = $this->failure(static fn () => (new Documents($transport))->verifyFile($path));

        self::assertSame(PoliPageException::IO_ERROR, $error->errorCode);
        self::assertStringStartsWith('Failed to read file: ' . $path . ': ', $error->getMessage());
        if (DIRECTORY_SEPARATOR === '/') {
            // The system's own reason: its text differs on Windows.
            self::assertStringContainsString('No such file or directory', $error->getMessage());
        }
        self::assertNull($error->status);
        self::assertNotNull($error->getPrevious());
        self::assertFalse($error->isRetryable());
        self::assertSame([], $transport->postCalls);
    }

    public function testVerifyFileOfADirectoryIsAnIoErrorAndSendsNoRequest(): void
    {
        $path = sys_get_temp_dir() . '/poli-page-dir-' . bin2hex(random_bytes(8));
        mkdir($path);
        $this->cleanup[] = $path;
        $transport = new FakeTransport();

        $error = $this->failure(static fn () => (new Documents($transport))->verifyFile($path));

        self::assertSame(PoliPageException::IO_ERROR, $error->errorCode);
        self::assertSame('Failed to read file: ' . $path . ': not a regular file', $error->getMessage());
        self::assertNull($error->status);
        self::assertNotNull($error->getPrevious());
        self::assertFalse($error->isRetryable());
        self::assertSame([], $transport->postCalls);
    }

    public function testVerifyFileOfAnUnreadableFileIsAnIoErrorAndSendsNoRequest(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
            self::markTestSkipped('file permissions are not enforced here (Windows or root)');
        }
        $path = $this->tempFile('abc');
        chmod($path, 0o000);
        $transport = new FakeTransport();

        $error = $this->failure(static fn () => (new Documents($transport))->verifyFile($path));

        self::assertSame(PoliPageException::IO_ERROR, $error->errorCode);
        self::assertStringStartsWith('Failed to read file: ' . $path . ': ', $error->getMessage());
        self::assertStringContainsString('Permission denied', $error->getMessage());
        self::assertSame([], $transport->postCalls);
    }

    public function testVerifyFileOfAFifoIsRefusedAtOnceNeverOpened(): void
    {
        $fifo = $this->fifo();

        $this->assertRefusedWithoutWaiting($fifo, $fifo);
    }

    public function testVerifyFileOfAStreamWrapperPathOverAFifoIsRefusedAtOnce(): void
    {
        $fifo = $this->fifo();

        // stat() fails on a wrapper without url_stat: the path must never be opened.
        $this->assertRefusedWithoutWaiting('compress.zlib://' . $fifo, $fifo);
    }

    public function testVerifyFileOfAUrlIsRefusedWithoutAnyRequest(): void
    {
        $transport = new FakeTransport();

        foreach (['https://127.0.0.1:9/x.pdf', 'http://127.0.0.1:9/x.pdf', 'php://stdin', 'data://text/plain,abc'] as $path) {
            $error = $this->failure(static fn () => (new Documents($transport))->verifyFile($path));

            self::assertSame(PoliPageException::IO_ERROR, $error->errorCode);
            self::assertSame('Failed to read file: ' . $path . ': not a regular file', $error->getMessage());
            self::assertNull($error->status);
            self::assertFalse($error->isRetryable());
        }
        self::assertSame([], $transport->postCalls);
    }

    public function testVerifyFileAcceptsAFileUrlOfARegularFile(): void
    {
        $path = $this->tempFile('abc');
        $transport = new FakeTransport();
        $transport->postResponse = ['matches' => []];

        (new Documents($transport))->verifyFile('file://' . $path);

        self::assertSame(self::ABC_SHA256, $transport->postCalls[0]['body']['sha256']);
    }

    private function fifo(): string
    {
        if (DIRECTORY_SEPARATOR === '\\' || !function_exists('posix_mkfifo')) {
            self::markTestSkipped('no FIFOs here (Windows or no posix extension)');
        }
        $path = sys_get_temp_dir() . '/poli-page-fifo-' . bin2hex(random_bytes(8));
        self::assertTrue(posix_mkfifo($path, 0o600));
        $this->cleanup[] = $path;

        return $path;
    }

    /**
     * Runs `verifyFile($path)` in a separate process, so that a read that
     * waits for a writer fails the test after 5 seconds instead of blocking
     * the whole suite; expects `io_error` `not a regular file` and no request.
     */
    private function assertRefusedWithoutWaiting(string $path, string $fifo): void
    {
        $code = sprintf(
            'require %s; $t = new PoliPage\Tests\Support\FakeTransport();'
            . ' try { (new PoliPage\Documents($t))->verifyFile(%s); echo json_encode(["error" => null]); }'
            . ' catch (PoliPage\PoliPageException $e) {'
            . ' echo json_encode(["error" => $e->errorCode, "message" => $e->getMessage(), "posts" => count($t->postCalls)]); }',
            var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true),
            var_export($path, true),
        );
        // Notices go to stderr, so that stdout carries only the JSON result.
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $stdout = self::pipe($pipes, 1);
        $stderr = self::pipe($pipes, 2);
        stream_set_blocking($stdout, false);
        $output = '';
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $output .= (string) stream_get_contents($stdout);
            if (!proc_get_status($process)['running']) {
                $output .= (string) stream_get_contents($stdout);
                break;
            }
            usleep(20_000);
        }
        $hung = proc_get_status($process)['running'];
        if ($hung) {
            // Release the reader blocked in open(), then stop it.
            $writer = fopen($fifo, 'w');
            if ($writer !== false) {
                fclose($writer);
            }
            proc_terminate($process, 9);
        }
        fclose($stdout);
        fclose($stderr);
        proc_close($process);

        self::assertFalse($hung, 'verifyFile opened the path and waited for a writer');
        self::assertSame(
            ['error' => 'io_error', 'message' => 'Failed to read file: ' . $path . ': not a regular file', 'posts' => 0],
            json_decode($output, true),
        );
    }

    /**
     * Pipe `$index` of a `proc_open()`. `$pipes` is `mixed` on purpose: the
     * oldest PHPStan the CI runs types it as `mixed`, the newest as an array.
     *
     * @return resource
     */
    private static function pipe(mixed $pipes, int $index)
    {
        $pipe = is_array($pipes) ? ($pipes[$index] ?? null) : null;
        if (!is_resource($pipe)) {
            self::fail('the child PHP process has no pipe ' . $index);
        }

        return $pipe;
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'poli-page-verify-');
        self::assertIsString($path);
        file_put_contents($path, $contents);
        $this->cleanup[] = $path;

        return $path;
    }

    private function failure(\Closure $call): PoliPageException
    {
        try {
            $call();
        } catch (PoliPageException $e) {
            return $e;
        }
        self::fail('Expected an io_error');
    }
}
