<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Auth;
use PoliPage\Exception\AuthenticationException;
use PoliPage\Identity;
use PoliPage\IdentityAuth;
use PoliPage\IdentityKey;
use PoliPage\IdentityOrganization;
use PoliPage\IdentityServiceAccount;
use PoliPage\PoliPageException;
use PoliPage\Tests\Support\FakeTransport;

#[CoversClass(Auth::class)]
#[CoversClass(Identity::class)]
#[CoversClass(IdentityAuth::class)]
#[CoversClass(IdentityKey::class)]
#[CoversClass(IdentityOrganization::class)]
#[CoversClass(IdentityServiceAccount::class)]
final class WhoamiTest extends TestCase
{
    public function testGetsTheIdentityOfTheKeyAndReturnsEveryField(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = self::wire();

        $identity = (new Auth($transport))->whoami();

        self::assertCount(1, $transport->getCalls);
        self::assertSame('/v1/me', $transport->getCalls[0]['path']);
        self::assertNull($transport->getCalls[0]['timeout']);
        self::assertSame([], $transport->postCalls);

        self::assertSame('api-key', $identity->auth->mode);
        self::assertSame('standard', $identity->auth->keyType);
        self::assertSame('sandbox', $identity->auth->environment);
        self::assertSame('developer', $identity->auth->role);
        self::assertSame('2027-03-01T00:00:00.000Z', $identity->auth->expiresAt);
        self::assertSame(['billing'], $identity->auth->projects);
        self::assertNotNull($identity->auth->serviceAccount);
        self::assertSame('sa_1', $identity->auth->serviceAccount->id);
        self::assertSame('Billing bot', $identity->auth->serviceAccount->name);

        self::assertNotNull($identity->key);
        self::assertSame('key_1', $identity->key->id);
        self::assertSame('Billing service', $identity->key->name);
        self::assertSame('pp_sandbox_', $identity->key->prefix);
        self::assertSame('pp_sandbox_3f9a...d7e8', $identity->key->preview);
        self::assertSame('2026-09-29T10:00:00.000Z', $identity->key->createdAt);
        self::assertSame('2026-12-18T09:00:00.000Z', $identity->key->lastUsedAt);

        self::assertNotNull($identity->org);
        self::assertSame('org_1', $identity->org->id);
        self::assertSame('acme', $identity->org->slug);
        self::assertSame('Acme', $identity->org->name);
        self::assertSame('pro', $identity->org->tier);
        self::assertSame('active', $identity->org->lifecycleStatus);
    }

    public function testNullableFieldsMayBeNullAndTheUserIsLeftOut(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = [
            'auth' => [
                'mode' => 'api-key', 'keyType' => null, 'environment' => null, 'role' => null,
                'expiresAt' => null, 'projects' => null, 'serviceAccount' => null,
            ],
            'user' => ['id' => 'u', 'email' => 'a@b.c', 'name' => 'A', 'username' => null],
            'key' => null,
            'org' => null,
        ];

        $identity = (new Auth($transport))->whoami();

        self::assertNull($identity->auth->keyType);
        self::assertNull($identity->auth->environment);
        self::assertNull($identity->auth->role);
        self::assertNull($identity->auth->expiresAt);
        self::assertNull($identity->auth->projects);
        self::assertNull($identity->auth->serviceAccount);
        self::assertNull($identity->key);
        self::assertNull($identity->org);
        self::assertObjectNotHasProperty('user', $identity);
    }

    public function testAnOpenSetValueIsReturnedAsTheApiSentIt(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = self::wireWith(['auth' => ['mode' => 'session', 'role' => 'billing-admin']]);

        $identity = (new Auth($transport))->whoami();

        self::assertSame('session', $identity->auth->mode);
        self::assertSame('billing-admin', $identity->auth->role);
    }

    /**
     * @param array<array-key, mixed> $wire
     * @param non-empty-string        $messageStart
     */
    #[DataProvider('wrongShapes')]
    public function testAWrongShapeIsAnInternalError(array $wire, string $messageStart): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = $wire;

        try {
            (new Auth($transport))->whoami();
            self::fail('expected INTERNAL_ERROR');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
            self::assertStringStartsWith($messageStart, $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, non-empty-string}>
     */
    public static function wrongShapes(): iterable
    {
        $identity = 'Unexpected identity wire shape';
        $auth = 'Unexpected identity auth wire shape';

        yield 'auth is null' => [self::wireWith(['auth' => null]), $identity];
        yield 'key is a string' => [self::wireWith(['key' => 'k']), $identity];
        yield 'org is a string' => [self::wireWith(['org' => 'o']), $identity];
        yield 'auth mode is an integer' => [self::wireWith(['auth' => ['mode' => 1]]), $auth];
        yield 'auth projects is an object' => [self::wireWith(['auth' => ['projects' => ['a' => 'billing']]]), $auth];
        yield 'auth projects holds an integer' => [self::wireWith(['auth' => ['projects' => ['billing', 3]]]), $auth];
        yield 'service account name is null' => [
            self::wireWith(['auth' => ['serviceAccount' => ['name' => null]]]),
            'Unexpected identity service account wire shape',
        ];
        yield 'key id is null' => [self::wireWith(['key' => ['id' => null]]), 'Unexpected identity key wire shape'];
        yield 'org tier is null' => [self::wireWith(['org' => ['tier' => null]]), 'Unexpected identity organization wire shape'];
    }

    public function testApiErrorsPropagate(): void
    {
        $transport = new FakeTransport();
        $transport->getException = new AuthenticationException('bad key', PoliPageException::INVALID_API_KEY, 401);

        $this->expectException(AuthenticationException::class);

        (new Auth($transport))->whoami();
    }

    /**
     * @param array<array-key, mixed> $changes
     *
     * @return array<array-key, mixed>
     */
    private static function wireWith(array $changes): array
    {
        return array_replace_recursive(self::wire(), $changes);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function wire(): array
    {
        return [
            'auth' => [
                'mode' => 'api-key',
                'keyType' => 'standard',
                'environment' => 'sandbox',
                'role' => 'developer',
                'expiresAt' => '2027-03-01T00:00:00.000Z',
                'projects' => ['billing'],
                'serviceAccount' => ['id' => 'sa_1', 'name' => 'Billing bot'],
            ],
            'user' => null,
            'key' => [
                'id' => 'key_1',
                'name' => 'Billing service',
                'prefix' => 'pp_sandbox_',
                'preview' => 'pp_sandbox_3f9a...d7e8',
                'createdAt' => '2026-09-29T10:00:00.000Z',
                'lastUsedAt' => '2026-12-18T09:00:00.000Z',
            ],
            'org' => [
                'id' => 'org_1',
                'slug' => 'acme',
                'name' => 'Acme',
                'tier' => 'pro',
                'lifecycleStatus' => 'active',
            ],
        ];
    }
}
