<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\IdentityAuth;
use PoliPage\PoliPageException;

#[CoversClass(IdentityAuth::class)]
final class IdentityAuthTest extends TestCase
{
    public function testReadsEveryField(): void
    {
        $auth = IdentityAuth::fromWire(self::wire());

        self::assertSame('api-key', $auth->mode);
        self::assertSame('standard', $auth->keyType);
        self::assertSame('sandbox', $auth->environment);
        self::assertSame('developer', $auth->role);
        self::assertSame('2027-03-01T00:00:00.000Z', $auth->expiresAt);
        self::assertSame(['billing'], $auth->projects);
        self::assertNotNull($auth->serviceAccount);
        self::assertSame('sa_1', $auth->serviceAccount->id);
    }

    public function testEveryFieldButTheModeMayBeNull(): void
    {
        $auth = IdentityAuth::fromWire([
            'mode' => 'session', 'keyType' => null, 'environment' => null, 'role' => null,
            'expiresAt' => null, 'projects' => null, 'serviceAccount' => null,
        ]);

        self::assertSame('session', $auth->mode);
        self::assertNull($auth->keyType);
        self::assertNull($auth->environment);
        self::assertNull($auth->role);
        self::assertNull($auth->expiresAt);
        self::assertNull($auth->projects);
        self::assertNull($auth->serviceAccount);
    }

    public function testAnOpenSetValueIsReturnedAsTheApiSentIt(): void
    {
        $auth = IdentityAuth::fromWire([...self::wire(), 'role' => 'billing-admin']);

        self::assertSame('billing-admin', $auth->role);
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('wrongShapes')]
    public function testAWrongShapeIsAnInternalError(array $changes): void
    {
        try {
            IdentityAuth::fromWire([...self::wire(), ...$changes]);
            self::fail('expected INTERNAL_ERROR');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringStartsWith('Unexpected identity auth wire shape', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongShapes(): iterable
    {
        yield 'mode is an integer' => [['mode' => 1]];
        yield 'projects is an object' => [['projects' => ['a' => 'billing']]];
        yield 'projects holds an integer' => [['projects' => ['billing', 3]]];
        yield 'service account is a string' => [['serviceAccount' => 'sa_1']];
    }

    /**
     * @return array<string, mixed>
     */
    private static function wire(): array
    {
        return [
            'mode' => 'api-key',
            'keyType' => 'standard',
            'environment' => 'sandbox',
            'role' => 'developer',
            'expiresAt' => '2027-03-01T00:00:00.000Z',
            'projects' => ['billing'],
            'serviceAccount' => ['id' => 'sa_1', 'name' => 'Billing bot'],
        ];
    }
}
