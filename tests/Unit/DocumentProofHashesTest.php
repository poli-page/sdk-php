<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\DocumentProofHashes;
use PoliPage\PoliPageException;

#[CoversClass(DocumentProofHashes::class)]
final class DocumentProofHashesTest extends TestCase
{
    public function testFromWireReadsEveryHash(): void
    {
        $hashes = DocumentProofHashes::fromWire(self::wire());

        self::assertSame(str_repeat('a', 64), $hashes->pdfSha256);
        self::assertSame(str_repeat('b', 64), $hashes->dataSha256);
        self::assertSame('bundle-1', $hashes->bundleHash);
    }

    public function testFromWireAcceptsNullOptionalHashes(): void
    {
        $hashes = DocumentProofHashes::fromWire(['pdfSha256' => str_repeat('a', 64), 'dataSha256' => null]);

        self::assertNull($hashes->dataSha256);
        self::assertNull($hashes->bundleHash);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidWires(): iterable
    {
        yield 'missing pdfSha256' => [array_diff_key(self::wire(), ['pdfSha256' => true])];
        yield 'non-string dataSha256' => [['dataSha256' => 1] + self::wire()];
        yield 'non-string bundleHash' => [['bundleHash' => false] + self::wire()];
    }

    /** @param array<string, mixed> $wire */
    #[DataProvider('invalidWires')]
    public function testFromWireRejectsAnUnexpectedShape(array $wire): void
    {
        try {
            DocumentProofHashes::fromWire($wire);
            self::fail('expected a PoliPageException');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    /** @return array<string, mixed> */
    private static function wire(): array
    {
        return ['pdfSha256' => str_repeat('a', 64), 'dataSha256' => str_repeat('b', 64), 'bundleHash' => 'bundle-1'];
    }
}
