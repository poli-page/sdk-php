<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Documents;

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\DocumentProofResult;
use PoliPage\Documents;
use PoliPage\Exception\InvalidResponseException;
use PoliPage\Exception\NotFoundException;
use PoliPage\PoliPage;
use PoliPage\PoliPageException;
use PoliPage\Tests\Support\DocumentWire;
use PoliPage\Tests\Support\FakeTransport;

#[CoversClass(Documents::class)]
#[CoversClass(DocumentProofResult::class)]
final class ProofTest extends TestCase
{
    public function testGetsTheProofByIdAndReturnsEveryField(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = DocumentWire::proofResult();
        $documents = new Documents($transport);

        $result = $documents->proof('doc_abc');

        self::assertCount(1, $transport->getCalls);
        self::assertSame('/v1/documents/doc_abc/proof', $transport->getCalls[0]['path']);
        self::assertNull($transport->getCalls[0]['timeout']);
        self::assertSame([], $transport->postCalls);

        self::assertSame('eyJhbGciOiJFUzI1NiJ9.e30.c2ln', $result->jws);
        $proof = $result->proof;
        self::assertSame('https://api.poli.page', $proof->iss);
        self::assertSame(1796380000, $proof->iat);
        self::assertSame('poli-page.document-proof', $proof->type);
        self::assertSame(1, $proof->version);
        self::assertSame('0.18.0', $proof->engineVersion);

        $document = $proof->document;
        self::assertSame('doc_abc', $document->id);
        self::assertSame('org_xyz', $document->organizationId);
        self::assertSame('proj_1', $document->projectId);
        self::assertSame('billing', $document->projectSlug);
        self::assertSame('invoice', $document->templateSlug);
        self::assertSame('sandbox', $document->environment);
        self::assertSame('2026-05-21T12:00:00Z', $document->createdAt);
        self::assertSame(2, $document->pageCount);
        self::assertSame(38421, $document->sizeBytes);
        self::assertSame('A4', $document->format);
        self::assertSame('available', $document->state);

        self::assertSame(str_repeat('a', 64), $proof->hashes->pdfSha256);
        self::assertSame(str_repeat('b', 64), $proof->hashes->dataSha256);
        self::assertNull($proof->hashes->bundleHash);
    }

    public function testIdIsRawurlencodedInOnePathSegment(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = DocumentWire::proofResult();
        $documents = new Documents($transport);

        $documents->proof('doc a/b');

        self::assertSame('/v1/documents/doc%20a%2Fb/proof', $transport->getCalls[0]['path']);
    }

    public function testNullableFieldsMayBeNull(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = DocumentWire::proofResultWith(['proof' => [
            'engineVersion' => null,
            'document' => ['projectId' => null, 'projectSlug' => null, 'templateSlug' => null],
            'hashes' => ['dataSha256' => null],
        ]]);

        $proof = (new Documents($transport))->proof('doc_abc')->proof;

        self::assertNull($proof->engineVersion);
        self::assertNull($proof->document->projectId);
        self::assertNull($proof->document->projectSlug);
        self::assertNull($proof->document->templateSlug);
        self::assertNull($proof->hashes->dataSha256);
    }

    public function testAnUnknownVersionStateAndFieldAreReadNotRejected(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = DocumentWire::proofResultWith(['proof' => [
            'version' => 2,
            'seal' => ['day' => '2026-12-04'],
            'document' => ['state' => 'sealed'],
        ]]);

        $proof = (new Documents($transport))->proof('doc_abc')->proof;

        self::assertSame(2, $proof->version);
        self::assertSame('sealed', $proof->document->state);
        self::assertSame(
            ['iss', 'iat', 'type', 'version', 'document', 'hashes', 'engineVersion'],
            array_keys(get_object_vars($proof)),
            'a field the SDK does not know is dropped',
        );
    }

    public function testAWrongShapeIsAnInternalError(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = DocumentWire::proofResultWith(['proof' => ['iat' => '1796380000']]);

        try {
            (new Documents($transport))->proof('doc_abc');
            self::fail('a string iat was accepted');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    public function testAMissingJwsIsAnInternalError(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = ['proof' => DocumentWire::proofResult()['proof']];

        try {
            (new Documents($transport))->proof('doc_abc');
            self::fail('a missing jws was accepted');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    public function testApiErrorsPropagate(): void
    {
        $transport = new FakeTransport();
        $transport->getException = new NotFoundException('no proof', PoliPageException::PROOF_NOT_AVAILABLE, 404);

        try {
            (new Documents($transport))->proof('doc_abc');
            self::fail('expected PROOF_NOT_AVAILABLE');
        } catch (NotFoundException $e) {
            self::assertSame('PROOF_NOT_AVAILABLE', $e->errorCode);
            self::assertFalse($e->isRetryable());
        }
    }

    public function testA200WithANonJsonBodyIsInvalidResponse(): void
    {
        $factory = new Psr17Factory();
        $mock = new MockClient();
        $mock->addResponse($factory->createResponse(200)->withBody($factory->createStream('not json')));
        $client = new PoliPage(
            apiKey: 'pp_sandbox_x',
            maxRetries: 2,
            retryDelay: 0.0,
            httpClient: $mock,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        try {
            $client->documents->proof('doc_abc');
            self::fail('expected invalid_response');
        } catch (InvalidResponseException $e) {
            self::assertSame(PoliPageException::INVALID_RESPONSE, $e->errorCode);
            self::assertSame(200, $e->status);
            self::assertFalse($e->isRetryable());
        }
        self::assertCount(1, $mock->getRequests(), 'not retried');
    }

    public function testTheProofErrorCodesAreKnownConstants(): void
    {
        self::assertSame('PROOF_NOT_AVAILABLE', PoliPageException::PROOF_NOT_AVAILABLE);
        self::assertSame('PROOF_SIGNING_UNAVAILABLE', PoliPageException::PROOF_SIGNING_UNAVAILABLE);
    }
}
