<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\ErrorCode;
use PoliPage\PoliPageException;

/**
 * How the codes of `src/ErrorCode.php` are declared. Which codes it holds is
 * the census's check, in {@see \PoliPage\Tests\Contract\ContractTest}.
 */
#[CoversNothing]
final class ErrorCodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function constants(): iterable
    {
        foreach ((new \ReflectionClass(ErrorCode::class))->getConstants() as $name => $value) {
            yield $name => [$name, $value];
        }
    }

    #[DataProvider('constants')]
    public function testAConstantIsNamedByItsCodeAndReadableOnTheException(string $name, mixed $value): void
    {
        self::assertIsString($value);
        // An SDK code is lowercase on the wire; API_INTERNAL_ERROR is the
        // name the API's INTERNAL_ERROR has had beside the SDK's own.
        self::assertSame($name === 'API_INTERNAL_ERROR' ? 'INTERNAL_ERROR' : $name, strtoupper($value));
        self::assertSame($value, \constant(PoliPageException::class . '::' . $name));
    }
}
