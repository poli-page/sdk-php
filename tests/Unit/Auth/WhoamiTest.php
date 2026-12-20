<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PoliPage\Auth;
use PoliPage\Exception\AuthenticationException;
use PoliPage\PoliPageException;
use PoliPage\Tests\Support\FakeTransport;

/**
 * Wiring of `auth->whoami()`; the wire parsing has its own tests
 * (IdentityTest, IdentityAuthTest, IdentityKeyTest, ...).
 */
#[CoversClass(Auth::class)]
final class WhoamiTest extends TestCase
{
    public function testGetsTheIdentityOfTheKeyAndParsesIt(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = [
            'auth' => ['mode' => 'api-key', 'keyType' => 'standard', 'environment' => 'sandbox'],
            'user' => null,
            'key' => null,
            'org' => ['id' => 'org_1', 'slug' => 'acme', 'name' => 'Acme', 'tier' => 'pro', 'lifecycleStatus' => 'active'],
        ];

        $identity = (new Auth($transport))->whoami();

        self::assertCount(1, $transport->getCalls);
        self::assertSame('/v1/me', $transport->getCalls[0]['path']);
        self::assertNull($transport->getCalls[0]['timeout']);
        self::assertSame([], $transport->postCalls);

        self::assertSame('api-key', $identity->auth->mode);
        self::assertSame('sandbox', $identity->auth->environment);
        self::assertNull($identity->key);
        self::assertNotNull($identity->org);
        self::assertSame('acme', $identity->org->slug);
    }

    public function testAWrongShapeIsAnInternalError(): void
    {
        $transport = new FakeTransport();
        $transport->getResponse = ['auth' => null, 'key' => null, 'org' => null];

        try {
            (new Auth($transport))->whoami();
            self::fail('expected INTERNAL_ERROR');
        } catch (PoliPageException $e) {
            self::assertSame(PoliPageException::INTERNAL_ERROR, $e->errorCode);
        }
    }

    public function testApiErrorsPropagate(): void
    {
        $transport = new FakeTransport();
        $transport->getException = new AuthenticationException('bad key', PoliPageException::INVALID_API_KEY, 401);

        $this->expectException(AuthenticationException::class);

        (new Auth($transport))->whoami();
    }
}
