<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\IdentityKey;
use PoliPage\PoliPageException;

#[CoversClass(IdentityKey::class)]
final class IdentityKeyTest extends TestCase
{
    public function testReadsEveryField(): void
    {
        $key = IdentityKey::fromWire(self::wire());

        self::assertSame('key_1', $key->id);
        self::assertSame('Billing service', $key->name);
        self::assertSame('pp_sandbox_', $key->prefix);
        self::assertSame('pp_sandbox_3f9a...d7e8', $key->preview);
        self::assertSame('2026-09-29T10:00:00.000Z', $key->createdAt);
        self::assertSame('2026-12-18T09:00:00.000Z', $key->lastUsedAt);
    }

    public function testAKeyNeverUsedHasNoLastUsedAt(): void
    {
        self::assertNull(IdentityKey::fromWire([...self::wire(), 'lastUsedAt' => null])->lastUsedAt);
    }

    public function testANullIdIsAnInternalError(): void
    {
        try {
            IdentityKey::fromWire([...self::wire(), 'id' => null]);
            self::fail('expected INTERNAL_ERROR');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringStartsWith('Unexpected identity key wire shape', $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function wire(): array
    {
        return [
            'id' => 'key_1',
            'name' => 'Billing service',
            'prefix' => 'pp_sandbox_',
            'preview' => 'pp_sandbox_3f9a...d7e8',
            'createdAt' => '2026-09-29T10:00:00.000Z',
            'lastUsedAt' => '2026-12-18T09:00:00.000Z',
        ];
    }
}
