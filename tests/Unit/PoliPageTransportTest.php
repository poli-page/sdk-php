<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\Events\RetryEvent;
use PoliPage\Exception\InternalServerException;
use PoliPage\Exception\InvalidResponseException;
use PoliPage\PoliPage;
use PoliPage\PoliPageException;
use PoliPage\RenderInput;
use PoliPage\Tests\Support\DocumentWire;
use Psr\Http\Message\RequestInterface;

/**
 * Behavioural coverage for the bits of PoliPage's HTTP path the original
 * PoliPageTest didn't exercise: the unauthenticated presigned-URL GET
 * (DOWNLOAD_FAILED path, empty-body INTERNAL_ERROR), Retry-After
 * propagation into the backoff, and non-array JSON responses.
 */
#[CoversClass(PoliPage::class)]
final class PoliPageTransportTest extends TestCase
{
    public function testFetchBytesThrowsDownloadFailedOnNon2xxResponse(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        $mock->addResponse($factory->createResponse(403)->withBody($factory->createStream('Forbidden')));
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        try {
            $client->fetchBytes('https://s3.example.com/expired.pdf?sig=stale', null);
            self::fail('Expected PoliPageException(DOWNLOAD_FAILED)');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::DOWNLOAD_FAILED, $e->errorCode);
            self::assertSame(403, $e->status);
        }
    }

    public function testFetchBytesThrowsInternalErrorOnEmptyBody(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        $mock->addResponse($factory->createResponse(200)); // empty body
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        try {
            $client->fetchBytes('https://s3.example.com/empty.pdf?sig=x', null);
            self::fail('Expected PoliPageException(INTERNAL_ERROR)');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    public function testRetryAfterHeaderControlsBackoffOn429(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        // First response: 429 with Retry-After: 0 (no actual sleep budget needed).
        // Second response: success.
        $mock->addResponse(
            $factory->createResponse(429)
                ->withHeader('Retry-After', '0')
                ->withBody($factory->createStream(json_encode([
                    'code' => 'RATE_LIMIT_EXCEEDED',
                    'message' => 'slow down',
                ], flags: JSON_THROW_ON_ERROR))),
        );
        $mock->addResponse(
            $factory->createResponse(200)->withBody($factory->createStream(DocumentWire::descriptorJson())),
        );

        $events = [];
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            maxRetries: 2,
            retryDelay: 99.0, // would normally cause a long sleep — Retry-After: 0 overrides it
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
            onRetry: static function (RetryEvent $e) use (&$events): void {
                $events[] = $e;
            },
            jitterSource: static fn (): float => 0.5, // would yield jitterFactor=1.0
        );

        $client->render->document(new RenderInput(project: 'p', template: 't', data: []));

        self::assertCount(1, $events, 'one retry should have fired between the two responses');
        // Retry-After: 0 should win over the otherwise-99s exponential backoff,
        // so the recorded delay sits well under what retryDelay would produce.
        self::assertLessThan(100.0, $events[0]->delayMs, 'Retry-After=0 must override the configured retryDelay');
    }

    public function testPostTextReturnsTheHtmlBodyAndTheHeaders(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        $mock->addResponse(
            $factory->createResponse(200)
                ->withHeader('Content-Type', 'text/html')
                ->withHeader('X-Document-Page-Count', '2')
                ->withBody($factory->createStream('<p>x</p>')),
        );
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        $response = $client->postText('/v1/preview', ['project' => 'p'], 'idem-1', null);

        self::assertSame('<p>x</p>', $response->body);
        self::assertSame('2', $response->header('X-Document-Page-Count'));
        $request = $mock->getLastRequest();
        self::assertInstanceOf(RequestInterface::class, $request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('idem-1', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame('{"project":"p"}', (string) $request->getBody());
    }

    public function testNonArrayJsonResponseRaisesInternalError(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        // Wire shape violation: response body is a JSON scalar instead of an object.
        $mock->addResponse(
            $factory->createResponse(200)->withBody($factory->createStream('42')),
        );
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        try {
            $client->render->document(new RenderInput(project: 'p', template: 't', data: []));
            self::fail('Expected PoliPageException(INTERNAL_ERROR)');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringContainsString('non-object JSON', $e->getMessage());
        }
    }

    public function testMalformedJsonResponseRaisesInvalidResponse(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        $mock->addResponse(
            $factory->createResponse(200)->withBody($factory->createStream('not json at all')),
        );
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        try {
            $client->render->document(new RenderInput(project: 'p', template: 't', data: []));
            self::fail('Expected invalid_response');
        } catch (InvalidResponseException $e) {
            self::assertSame(PoliPageException::INVALID_RESPONSE, $e->errorCode);
            self::assertSame('Invalid response: HTTP 200 body is not JSON', $e->getMessage());
            self::assertSame(200, $e->status, 'status from the wire response should propagate');
        }
    }

    public function testServer5xxAfterMaxRetriesSurfacesInternalServerException(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        for ($i = 0; $i < 3; ++$i) {
            $mock->addResponse(
                $factory->createResponse(503)->withBody($factory->createStream(json_encode([
                    'code' => 'INTERNAL_ERROR',
                    'message' => 'engine cold',
                ], flags: JSON_THROW_ON_ERROR))),
            );
        }
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            maxRetries: 2,
            retryDelay: 0.0,
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
            jitterSource: static fn (): float => 0.0,
        );

        try {
            $client->render->document(new RenderInput(project: 'p', template: 't', data: []));
            self::fail('Expected InternalServerException after retries exhausted');
        } catch (InternalServerException $e) {
            self::assertSame(503, $e->status);
            self::assertCount(3, $mock->getRequests());
        }
    }

    /**
     * `pdfStream()` with Guzzle: an answer that took the whole `timeout`
     * before its headers is a timeout, the first byte having no time left.
     */
    public function testPdfStreamAnswerThatTookTheWholeTimeoutIsATimeout(): void
    {
        $client = self::guzzleClient(static function (): GuzzleResponse {
            usleep(300_000);

            return new GuzzleResponse(200, ['content-length' => '8'], '%PDF-1.7');
        });

        try {
            $client->render->pdfStream(new RenderInput(project: 'billing', template: 'invoice', data: []));
            self::fail('Expected DOWNLOAD_FAILED');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::DOWNLOAD_FAILED, $e->errorCode);
            self::assertSame('Failed to download PDF: timeout', $e->getMessage());
            self::assertNull($e->status);
        }
    }

    public function testPdfStreamAnswerWithinTheTimeoutIsRead(): void
    {
        $client = self::guzzleClient(static fn (): GuzzleResponse => new GuzzleResponse(200, ['content-length' => '8'], '%PDF-1.7'));

        $stream = $client->render->pdfStream(new RenderInput(project: 'billing', template: 'invoice', data: []));

        self::assertSame('%PDF-1.7', $stream->getContents());
    }

    /**
     * A Guzzle client (one the SDK applies its timeout to) whose first answer
     * is the render descriptor, the second `$download`.
     *
     * @param \Closure(): GuzzleResponse $download
     */
    private static function guzzleClient(\Closure $download): PoliPage
    {
        $handler = new MockHandler([
            new GuzzleResponse(200, ['content-type' => 'application/json'], DocumentWire::descriptorJson()),
            $download,
        ]);

        return new PoliPage(
            apiKey: 'pp_sandbox_x',
            maxRetries: 0,
            timeout: 0.2,
            httpClient: new GuzzleClient(['handler' => HandlerStack::create($handler)]),
        );
    }
}
