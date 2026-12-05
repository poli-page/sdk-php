<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\DocumentProof;
use PoliPage\PoliPageException;

#[CoversClass(DocumentProof::class)]
final class DocumentProofTest extends TestCase
{
    public function testFromWireReadsEveryField(): void
    {
        $proof = DocumentProof::fromWire(self::wire());

        self::assertSame('https://api.poli.page', $proof->iss);
        self::assertSame(1_779_368_400, $proof->iat);
        self::assertSame('poli-page.document-proof', $proof->type);
        self::assertSame(1, $proof->version);
        self::assertSame('doc_abc', $proof->document->id);
        self::assertSame(str_repeat('a', 64), $proof->hashes->pdfSha256);
        self::assertSame('1.2.3', $proof->engineVersion);
    }

    public function testFromWireAcceptsANullEngineVersion(): void
    {
        self::assertNull(DocumentProof::fromWire(['engineVersion' => null] + self::wire())->engineVersion);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidWires(): iterable
    {
        foreach (['iss', 'iat', 'type', 'version', 'document', 'hashes'] as $field) {
            yield 'missing ' . $field => [array_diff_key(self::wire(), [$field => true])];
        }
        yield 'string iat' => [['iat' => '1779368400'] + self::wire()];
        yield 'non-string engineVersion' => [['engineVersion' => 1] + self::wire()];
        yield 'invalid nested document' => [['document' => ['id' => 'doc_abc']] + self::wire()];
    }

    /** @param array<string, mixed> $wire */
    #[DataProvider('invalidWires')]
    public function testFromWireRejectsAnUnexpectedShape(array $wire): void
    {
        try {
            DocumentProof::fromWire($wire);
            self::fail('expected a PoliPageException');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    /** @return array<string, mixed> */
    public static function wire(): array
    {
        return [
            'iss' => 'https://api.poli.page',
            'iat' => 1_779_368_400,
            'type' => 'poli-page.document-proof',
            'version' => 1,
            'document' => DocumentProofDocumentTest::wire(),
            'hashes' => ['pdfSha256' => str_repeat('a', 64), 'dataSha256' => null, 'bundleHash' => null],
            'engineVersion' => '1.2.3',
        ];
    }
}
