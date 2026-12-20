<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\IdentityOrganization;
use PoliPage\PoliPageException;

#[CoversClass(IdentityOrganization::class)]
final class IdentityOrganizationTest extends TestCase
{
    public function testReadsEveryField(): void
    {
        $org = IdentityOrganization::fromWire([
            'id' => 'org_1', 'slug' => 'acme', 'name' => 'Acme', 'tier' => 'pro', 'lifecycleStatus' => 'active',
        ]);

        self::assertSame('org_1', $org->id);
        self::assertSame('acme', $org->slug);
        self::assertSame('Acme', $org->name);
        self::assertSame('pro', $org->tier);
        self::assertSame('active', $org->lifecycleStatus);
    }

    public function testANullTierIsAnInternalError(): void
    {
        try {
            IdentityOrganization::fromWire([
                'id' => 'org_1', 'slug' => 'acme', 'name' => 'Acme', 'tier' => null, 'lifecycleStatus' => 'active',
            ]);
            self::fail('expected INTERNAL_ERROR');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringStartsWith('Unexpected identity organization wire shape', $e->getMessage());
        }
    }
}
