<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\DocumentProofDocument;
use PoliPage\PoliPageException;

#[CoversClass(DocumentProofDocument::class)]
final class DocumentProofDocumentTest extends TestCase
{
    public function testFromWireReadsEveryField(): void
    {
        $document = DocumentProofDocument::fromWire(self::wire());

        self::assertSame('doc_abc', $document->id);
        self::assertSame('org_xyz', $document->organizationId);
        self::assertSame('proj_1', $document->projectId);
        self::assertSame('billing', $document->projectSlug);
        self::assertSame('invoice', $document->templateSlug);
        self::assertSame('sandbox', $document->environment);
        self::assertSame('2026-05-21T13:00:00Z', $document->createdAt);
        self::assertSame(3, $document->pageCount);
        self::assertSame(123_456, $document->sizeBytes);
        self::assertSame('A4', $document->format);
        self::assertSame('active', $document->state);
    }

    public function testFromWireAcceptsNullableFieldsAsNull(): void
    {
        $document = DocumentProofDocument::fromWire(
            ['projectId' => null, 'projectSlug' => null, 'templateSlug' => null] + self::wire(),
        );

        self::assertNull($document->projectId);
        self::assertNull($document->projectSlug);
        self::assertNull($document->templateSlug);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidWires(): iterable
    {
        foreach (['id', 'organizationId', 'environment', 'createdAt', 'pageCount', 'sizeBytes', 'format', 'state'] as $field) {
            yield 'missing ' . $field => [array_diff_key(self::wire(), [$field => true])];
        }
        yield 'non-string projectId' => [['projectId' => 1] + self::wire()];
        yield 'non-string projectSlug' => [['projectSlug' => 1] + self::wire()];
        yield 'non-string templateSlug' => [['templateSlug' => 1] + self::wire()];
        yield 'string pageCount' => [['pageCount' => '3'] + self::wire()];
    }

    /** @param array<string, mixed> $wire */
    #[DataProvider('invalidWires')]
    public function testFromWireRejectsAnUnexpectedShape(array $wire): void
    {
        try {
            DocumentProofDocument::fromWire($wire);
            self::fail('expected a PoliPageException');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    /** @return array<string, mixed> */
    public static function wire(): array
    {
        return [
            'id' => 'doc_abc',
            'organizationId' => 'org_xyz',
            'projectId' => 'proj_1',
            'projectSlug' => 'billing',
            'templateSlug' => 'invoice',
            'environment' => 'sandbox',
            'createdAt' => '2026-05-21T13:00:00Z',
            'pageCount' => 3,
            'sizeBytes' => 123_456,
            'format' => 'A4',
            'state' => 'active',
        ];
    }
}
