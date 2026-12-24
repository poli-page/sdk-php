<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Diagnostic;
use PoliPage\PoliPageException;

#[CoversClass(Diagnostic::class)]
final class DiagnosticTest extends TestCase
{
    public function testReadsEveryField(): void
    {
        $diagnostic = Diagnostic::fromWire([
            'kind' => 'clipped',
            'message' => 'Element is clipped',
            'elementId' => 'total',
            'path' => 'img/logo.png',
        ]);

        self::assertSame('clipped', $diagnostic->kind);
        self::assertSame('Element is clipped', $diagnostic->message);
        self::assertSame('total', $diagnostic->elementId);
        self::assertSame('img/logo.png', $diagnostic->path);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function malformedCases(): iterable
    {
        yield 'without a kind' => [['message' => 'm']];
        yield 'without a message' => [['kind' => 'clipped']];
        yield 'a non-string elementId' => [['kind' => 'clipped', 'message' => 'm', 'elementId' => 1]];
        yield 'a non-string path' => [['kind' => 'missing-asset', 'message' => 'm', 'path' => 1]];
    }

    /**
     * @param array<string, mixed> $wire
     */
    #[DataProvider('malformedCases')]
    public function testThrowsOnAMalformedEntry(array $wire): void
    {
        try {
            Diagnostic::fromWire($wire);
            self::fail('Expected a PoliPageException');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringStartsWith('Unexpected diagnostic wire shape', $e->getMessage());
        }
    }
}
