<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\DocumentProofResult;
use PoliPage\PoliPageException;

#[CoversClass(DocumentProofResult::class)]
final class DocumentProofResultTest extends TestCase
{
    public function testFromWireReadsTheProofAndTheJws(): void
    {
        $result = DocumentProofResult::fromWire(['proof' => DocumentProofTest::wire(), 'jws' => 'a.b.c']);

        self::assertSame('doc_abc', $result->proof->document->id);
        self::assertSame('a.b.c', $result->jws);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidWires(): iterable
    {
        yield 'missing proof' => [['jws' => 'a.b.c']];
        yield 'missing jws' => [['proof' => DocumentProofTest::wire()]];
        yield 'non-string jws' => [['proof' => DocumentProofTest::wire(), 'jws' => 1]];
    }

    /** @param array<string, mixed> $wire */
    #[DataProvider('invalidWires')]
    public function testFromWireRejectsAnUnexpectedShape(array $wire): void
    {
        try {
            DocumentProofResult::fromWire($wire);
            self::fail('expected a PoliPageException');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }
}
