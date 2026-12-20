<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Identity;
use PoliPage\PoliPageException;

#[CoversClass(Identity::class)]
final class IdentityTest extends TestCase
{
    public function testReadsTheAuthTheKeyAndTheOrganization(): void
    {
        $identity = Identity::fromWire(self::wire());

        self::assertSame('api-key', $identity->auth->mode);
        self::assertNotNull($identity->key);
        self::assertSame('key_1', $identity->key->id);
        self::assertNotNull($identity->org);
        self::assertSame('org_1', $identity->org->id);
    }

    public function testKeyAndOrgMayBeNullAndTheUserIsLeftOut(): void
    {
        $identity = Identity::fromWire([
            ...self::wire(),
            'user' => ['id' => 'u', 'email' => 'a@b.c', 'name' => 'A', 'username' => null],
            'key' => null,
            'org' => null,
        ]);

        self::assertNull($identity->key);
        self::assertNull($identity->org);
        self::assertObjectNotHasProperty('user', $identity);
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('wrongShapes')]
    public function testAWrongShapeIsAnInternalError(array $changes): void
    {
        try {
            Identity::fromWire([...self::wire(), ...$changes]);
            self::fail('expected INTERNAL_ERROR');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringStartsWith('Unexpected identity wire shape', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongShapes(): iterable
    {
        yield 'auth is null' => [['auth' => null]];
        yield 'key is a string' => [['key' => 'k']];
        yield 'org is a string' => [['org' => 'o']];
    }

    /**
     * @return array<string, mixed>
     */
    private static function wire(): array
    {
        return [
            'auth' => ['mode' => 'api-key'],
            'key' => [
                'id' => 'key_1', 'name' => 'Billing service', 'prefix' => 'pp_sandbox_',
                'preview' => 'pp_sandbox_3f9a...d7e8', 'createdAt' => '2026-09-29T10:00:00.000Z', 'lastUsedAt' => null,
            ],
            'org' => ['id' => 'org_1', 'slug' => 'acme', 'name' => 'Acme', 'tier' => 'pro', 'lifecycleStatus' => 'active'],
        ];
    }
}
