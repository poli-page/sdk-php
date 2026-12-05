<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\IntegrityMatch;
use PoliPage\PoliPageException;

#[CoversClass(IntegrityMatch::class)]
final class IntegrityMatchTest extends TestCase
{
    public function testFromWireReadsEveryField(): void
    {
        $match = IntegrityMatch::fromWire(self::wire());

        self::assertSame('doc_abc', $match->documentId);
        self::assertSame('billing', $match->projectSlug);
        self::assertSame('invoice', $match->templateSlug);
        self::assertSame('sandbox', $match->environment);
        self::assertSame('2026-05-21T13:00:00Z', $match->createdAt);
        self::assertSame('active', $match->state);
    }

    public function testFromWireAcceptsNullSlugs(): void
    {
        $match = IntegrityMatch::fromWire(['projectSlug' => null, 'templateSlug' => null] + self::wire());

        self::assertNull($match->projectSlug);
        self::assertNull($match->templateSlug);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidWires(): iterable
    {
        foreach (['documentId', 'environment', 'createdAt', 'state'] as $field) {
            yield 'missing ' . $field => [array_diff_key(self::wire(), [$field => true])];
        }
        yield 'non-string projectSlug' => [['projectSlug' => 1] + self::wire()];
        yield 'non-string templateSlug' => [['templateSlug' => 1] + self::wire()];
    }

    /** @param array<string, mixed> $wire */
    #[DataProvider('invalidWires')]
    public function testFromWireRejectsAnUnexpectedShape(array $wire): void
    {
        try {
            IntegrityMatch::fromWire($wire);
            self::fail('expected a PoliPageException');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    /** @return array<string, mixed> */
    public static function wire(): array
    {
        return [
            'documentId' => 'doc_abc',
            'projectSlug' => 'billing',
            'templateSlug' => 'invoice',
            'environment' => 'sandbox',
            'createdAt' => '2026-05-21T13:00:00Z',
            'state' => 'active',
        ];
    }
}
