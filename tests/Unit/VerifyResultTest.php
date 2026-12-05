<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\PoliPageException;
use PoliPage\VerifyResult;

#[CoversClass(VerifyResult::class)]
final class VerifyResultTest extends TestCase
{
    public function testFromWireReadsEveryMatchInOrder(): void
    {
        $second = ['documentId' => 'doc_def'] + IntegrityMatchTest::wire();
        $result = VerifyResult::fromWire(['matches' => [IntegrityMatchTest::wire(), $second]]);

        self::assertCount(2, $result->matches);
        self::assertSame('doc_abc', $result->matches[0]->documentId);
        self::assertSame('doc_def', $result->matches[1]->documentId);
    }

    public function testFromWireAcceptsNoMatch(): void
    {
        self::assertSame([], VerifyResult::fromWire(['matches' => []])->matches);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidWires(): iterable
    {
        yield 'missing matches' => [[]];
        yield 'non-array matches' => [['matches' => 'none']];
        yield 'non-object match' => [['matches' => ['doc_abc']]];
        yield 'invalid match' => [['matches' => [['documentId' => 1]]]];
    }

    /** @param array<string, mixed> $wire */
    #[DataProvider('invalidWires')]
    public function testFromWireRejectsAnUnexpectedShape(array $wire): void
    {
        try {
            VerifyResult::fromWire($wire);
            self::fail('expected a PoliPageException');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }
}
