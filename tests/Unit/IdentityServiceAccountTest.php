<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\IdentityServiceAccount;
use PoliPage\PoliPageException;

#[CoversClass(IdentityServiceAccount::class)]
final class IdentityServiceAccountTest extends TestCase
{
    public function testReadsTheIdAndTheName(): void
    {
        $account = IdentityServiceAccount::fromWire(['id' => 'sa_1', 'name' => 'Billing bot']);

        self::assertSame('sa_1', $account->id);
        self::assertSame('Billing bot', $account->name);
    }

    public function testANullNameIsAnInternalError(): void
    {
        try {
            IdentityServiceAccount::fromWire(['id' => 'sa_1', 'name' => null]);
            self::fail('expected INTERNAL_ERROR');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringStartsWith('Unexpected identity service account wire shape', $e->getMessage());
        }
    }
}
