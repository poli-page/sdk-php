<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Render;

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\Internal\Constants;
use PoliPage\Internal\Http\TextResponse;
use PoliPage\PoliPage;
use PoliPage\PoliPageException;
use PoliPage\Render;
use PoliPage\RenderInput;
use PoliPage\Tests\Support\FakeTransport;

#[CoversClass(Render::class)]
final class PreviewTest extends TestCase
{
    public function testPostsTheRenderInputToThePreviewEndpointAndReadsHtmlAndPageCount(): void
    {
        $transport = new FakeTransport();
        $transport->postTextResponse = new TextResponse(
            body: '<html><body>page 1</body></html>',
            headers: ['X-Document-Page-Count' => ['2']],
        );
        $render = new Render($transport);

        $result = $render->preview(new RenderInput(
            project: 'billing',
            template: 'invoice',
            data: ['n' => 1],
            idempotencyKey: 'idem-1',
            timeout: 5.0,
        ));

        self::assertSame('<html><body>page 1</body></html>', $result->html);
        self::assertSame(2, $result->pageCount);

        self::assertCount(1, $transport->postTextCalls);
        $call = $transport->postTextCalls[0];
        self::assertSame(Constants::PATH_RENDER_PREVIEW, $call['path']);
        self::assertSame('/v1/preview', $call['path']);
        self::assertSame('idem-1', $call['idempotencyKey']);
        self::assertSame(5.0, $call['timeout']);
        self::assertSame(
            '{"project":"billing","template":"invoice","data":{"n":1}}',
            json_encode($call['body'], flags: JSON_THROW_ON_ERROR),
        );
        self::assertSame([], $transport->postCalls, 'preview is not a render: no stored document');
    }

    public function testAnEmptyProjectFailsBeforeAnyRequest(): void
    {
        $transport = new FakeTransport();
        $render = new Render($transport);

        try {
            $render->preview(new RenderInput(project: '', template: 't', data: []));
            self::fail('Expected PoliPageException to be thrown');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::PROJECT_REQUIRED_FOR_DOCUMENT, $e->errorCode);
        }

        self::assertSame([], $transport->postTextCalls);
    }

    public function testTheClientSendsAnAuthenticatedPostWithAnIdempotencyKeyAndRetriesLikeRender(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        $mock->addResponse($factory->createResponse(503)->withBody($factory->createStream('{"error":"INTERNAL_ERROR"}')));
        $mock->addResponse(
            $factory->createResponse(200)
                ->withHeader('content-type', 'text/html; charset=utf-8')
                ->withHeader('x-document-page-count', '3')
                ->withBody($factory->createStream('<p>x</p>')),
        );
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            maxRetries: 2,
            retryDelay: 0.0,
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        $result = $client->render->preview(new RenderInput(project: 'billing', template: 'invoice', data: []));

        self::assertSame('<p>x</p>', $result->html);
        self::assertSame(3, $result->pageCount);
        $requests = $mock->getRequests();
        self::assertCount(2, $requests);
        self::assertSame('POST', $requests[0]->getMethod());
        self::assertSame('/v1/preview', $requests[0]->getUri()->getPath());
        self::assertSame('Bearer pp_sandbox_x', $requests[0]->getHeaderLine('authorization'));
        self::assertNotSame('', $requests[0]->getHeaderLine('idempotency-key'));
        self::assertSame(
            $requests[0]->getHeaderLine('idempotency-key'),
            $requests[1]->getHeaderLine('idempotency-key'),
            'a retry reuses the key',
        );
    }
}
