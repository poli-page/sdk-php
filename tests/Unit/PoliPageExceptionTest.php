<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Exception\ApiStatusException;
use PoliPage\Exception\AuthenticationException;
use PoliPage\Exception\BadRequestException;
use PoliPage\Exception\ConnectionException;
use PoliPage\Exception\GoneException;
use PoliPage\Exception\InternalServerException;
use PoliPage\Exception\InvalidResponseException;
use PoliPage\Exception\NotFoundException;
use PoliPage\Exception\PermissionDeniedException;
use PoliPage\Exception\RateLimitException;
use PoliPage\Exception\TimeoutException;
use PoliPage\PoliPageException;

#[CoversClass(PoliPageException::class)]
final class PoliPageExceptionTest extends TestCase
{
    public function testBaseExtendsRuntimeException(): void
    {
        $exception = new PoliPageException('msg', PoliPageException::INVALID_OPTIONS);
        self::assertInstanceOf(\RuntimeException::class, $exception);
    }

    public function testStoresMessageErrorCodeStatusRequestId(): void
    {
        $exception = new PoliPageException('msg', 'VALIDATION_ERROR', 400, 'req_123');
        self::assertSame('msg', $exception->getMessage());
        self::assertSame('VALIDATION_ERROR', $exception->errorCode);
        self::assertSame(400, $exception->status);
        self::assertSame('req_123', $exception->requestId);
    }

    public function testStatusAndRequestIdDefaultToNull(): void
    {
        $exception = new PoliPageException('msg', PoliPageException::NETWORK_ERROR);
        self::assertNull($exception->status);
        self::assertNull($exception->requestId);
    }

    public function testParentCodeIsZero(): void
    {
        // PHP's \Exception::$code is reserved for ints; we keep it at 0 and expose errorCode separately.
        $exception = new PoliPageException('msg', 'VALIDATION_ERROR');
        self::assertSame(0, $exception->getCode());
    }

    public function testIsAuthErrorTrueFor401(): void
    {
        $exception = new AuthenticationException('msg', 'INVALID_API_KEY', 401);
        self::assertTrue($exception->isAuthError());
    }

    public function testIsAuthErrorTrueFor403(): void
    {
        $exception = new PermissionDeniedException('msg', 'FORBIDDEN', 403);
        self::assertTrue($exception->isAuthError());
    }

    public function testIsAuthErrorFalseFor400And429(): void
    {
        self::assertFalse((new BadRequestException('msg', 'VALIDATION_ERROR', 400))->isAuthError());
        self::assertFalse((new RateLimitException('msg', 'QUOTA_EXCEEDED', 429))->isAuthError());
    }

    public function testIsRateLimitErrorTrueOnlyForRateLimitException(): void
    {
        self::assertTrue((new RateLimitException('msg', 'QUOTA_EXCEEDED', 429))->isRateLimitError());
        self::assertFalse((new BadRequestException('msg', 'VALIDATION_ERROR', 400))->isRateLimitError());
    }

    public function testIsValidationErrorTrueOnlyForBadRequestException(): void
    {
        self::assertTrue((new BadRequestException('msg', 'VALIDATION_ERROR', 400))->isValidationError());
        self::assertFalse((new AuthenticationException('msg', 'INVALID_API_KEY', 401))->isValidationError());
    }

    public function testIsNetworkErrorTrueForConnectionException(): void
    {
        $exception = new ConnectionException('boom', PoliPageException::NETWORK_ERROR);
        self::assertTrue($exception->isNetworkError());
    }

    public function testIsNetworkErrorTrueForTimeoutException(): void
    {
        $exception = new TimeoutException('boom', PoliPageException::TIMEOUT);
        self::assertTrue($exception->isNetworkError());
    }

    public function testIsNetworkErrorFalseForApiStatusException(): void
    {
        $exception = new BadRequestException('msg', 'VALIDATION_ERROR', 400);
        self::assertFalse($exception->isNetworkError());
    }

    public function testIsRetryableNetworkErrors(): void
    {
        self::assertTrue((new ConnectionException('msg', PoliPageException::NETWORK_ERROR))->isRetryable());
        self::assertTrue((new TimeoutException('msg', PoliPageException::TIMEOUT))->isRetryable());
    }

    public function testIsRetryableTrueFor5xxAnd429(): void
    {
        self::assertTrue((new InternalServerException('msg', 'INTERNAL_ERROR', 500))->isRetryable());
        self::assertTrue((new InternalServerException('msg', 'INTERNAL_ERROR', 503))->isRetryable());
        self::assertTrue((new RateLimitException('msg', 'RATE_LIMIT_EXCEEDED', 429))->isRetryable());
    }

    /**
     * @return iterable<string, array{class-string<PoliPageException>, string, int}>
     */
    public static function neverRetriedCodes(): iterable
    {
        yield 'QUOTA_EXCEEDED' => [RateLimitException::class, 'QUOTA_EXCEEDED', 429];
        yield 'OVERAGE_CAP_EXCEEDED' => [RateLimitException::class, 'OVERAGE_CAP_EXCEEDED', 429];
        yield 'STORAGE_ACCESS_DENIED' => [InternalServerException::class, 'STORAGE_ACCESS_DENIED', 502];
    }

    /**
     * @param class-string<PoliPageException> $class
     */
    #[DataProvider('neverRetriedCodes')]
    public function testIsRetryableFalseForTheNeverRetriedCodes(string $class, string $code, int $status): void
    {
        // SDK spec §9.1: waiting cannot fix them.
        $exception = new $class('msg', $code, $status);
        self::assertFalse($exception->isRetryable());
    }

    public function testPredicatesReadTheStatusWhateverTheClass(): void
    {
        // SDK spec §8.1: a DOWNLOAD_FAILED carries the storage status.
        $forbidden = new PoliPageException('Failed to download PDF: HTTP 403', PoliPageException::DOWNLOAD_FAILED, 403);
        self::assertTrue($forbidden->isAuthError());
        self::assertFalse($forbidden->isRetryable());
        self::assertTrue((new PoliPageException('m', PoliPageException::DOWNLOAD_FAILED, 401))->isAuthError());
        self::assertTrue((new PoliPageException('m', PoliPageException::DOWNLOAD_FAILED, 429))->isRateLimitError());
        self::assertTrue((new PoliPageException('m', PoliPageException::DOWNLOAD_FAILED, 400))->isValidationError());
        self::assertFalse((new PoliPageException('m', PoliPageException::DOWNLOAD_FAILED, 503))->isRetryable());
        self::assertFalse((new PoliPageException('m', PoliPageException::DOWNLOAD_FAILED, 429))->isRetryable());
        // An API 503 still is retryable.
        self::assertTrue((new InternalServerException('m', 'INTERNAL_ERROR', 503))->isRetryable());
    }

    public function testDownloadFailedWithoutStatusIsNeitherNetworkNorRetryable(): void
    {
        $exception = new PoliPageException('Failed to download PDF: network error', PoliPageException::DOWNLOAD_FAILED);
        self::assertFalse($exception->isNetworkError());
        self::assertFalse($exception->isRetryable());
    }

    public function testNetworkErrorReadsTheCode(): void
    {
        self::assertTrue((new PoliPageException('m', PoliPageException::NETWORK_ERROR))->isNetworkError());
        self::assertTrue((new PoliPageException('m', PoliPageException::TIMEOUT))->isRetryable());
    }

    public function testIsRetryableFalseFor4xxOtherThan429(): void
    {
        self::assertFalse((new BadRequestException('msg', 'VALIDATION_ERROR', 400))->isRetryable());
        self::assertFalse((new AuthenticationException('msg', 'INVALID_API_KEY', 401))->isRetryable());
        self::assertFalse((new PermissionDeniedException('msg', 'FORBIDDEN', 403))->isRetryable());
        self::assertFalse((new NotFoundException('msg', 'NOT_FOUND', 404))->isRetryable());
        self::assertFalse((new GoneException('msg', 'DOCUMENT_GONE', 410))->isRetryable());
    }

    public function testIsRetryableFalseForAborted(): void
    {
        $exception = new PoliPageException('aborted', PoliPageException::ABORTED);
        self::assertFalse($exception->isRetryable());
    }

    public function testTimeoutExtendsConnectionException(): void
    {
        $exception = new TimeoutException('boom', PoliPageException::TIMEOUT);
        self::assertInstanceOf(ConnectionException::class, $exception);
        self::assertInstanceOf(PoliPageException::class, $exception);
    }

    public function testApiStatusSubclassesExtendApiStatus(): void
    {
        foreach (
            [
                new BadRequestException('msg', 'VALIDATION_ERROR', 400),
                new AuthenticationException('msg', 'INVALID_API_KEY', 401),
                new PermissionDeniedException('msg', 'FORBIDDEN', 403),
                new NotFoundException('msg', 'NOT_FOUND', 404),
                new GoneException('msg', 'DOCUMENT_GONE', 410),
                new RateLimitException('msg', 'QUOTA_EXCEEDED', 429),
                new InternalServerException('msg', 'INTERNAL_ERROR', 500),
            ] as $exception
        ) {
            self::assertInstanceOf(ApiStatusException::class, $exception);
            self::assertInstanceOf(PoliPageException::class, $exception);
        }
    }

    public function testToPayloadUsesApiStatusForStatusBearingExceptions(): void
    {
        $err = new AuthenticationException('Forbidden', 'authentication_failed', 401, 'req_abc');
        self::assertSame(
            ['code' => 'authentication_failed', 'message' => 'Forbidden', 'status' => 401, 'requestId' => 'req_abc'],
            $err->toPayload(),
        );
    }

    public function testToPayloadUses503ForConnectionException(): void
    {
        $err = new ConnectionException('dns failure', PoliPageException::NETWORK_ERROR);
        self::assertSame(503, $err->toPayload()['status']);
        self::assertNull($err->status, 'status attribute stays null for transport errors');
    }

    public function testToPayloadUses504ForTimeoutException(): void
    {
        $err = new TimeoutException('slow', PoliPageException::TIMEOUT);
        self::assertSame(504, $err->toPayload()['status']);
        self::assertNull($err->status);
    }

    public function testToPayloadUses502ForInvalidResponseAndKeepsTheReal2xx(): void
    {
        $err = new InvalidResponseException(
            'Invalid response: HTTP 200 body is not JSON',
            PoliPageException::INVALID_RESPONSE,
            200,
            'req_invalid',
        );
        self::assertSame(
            [
                'code' => 'invalid_response',
                'message' => 'Invalid response: HTTP 200 body is not JSON',
                'status' => 502,
                'requestId' => 'req_invalid',
            ],
            $err->toPayload(),
        );
        self::assertSame(200, $err->status, 'the error keeps the real 2xx; only the payload says 502');
    }

    /**
     * @return iterable<string, array{PoliPageException}>
     */
    public static function oneErrorOfEachKind(): iterable
    {
        yield 'api' => [new NotFoundException('Template not found', 'TEMPLATE_NOT_FOUND', 404, 'req_1')];
        yield 'network_error' => [new ConnectionException('Network request failed', PoliPageException::NETWORK_ERROR)];
        yield 'timeout' => [new TimeoutException('Request timed out after 1000ms', PoliPageException::TIMEOUT)];
        yield 'invalid_response' => [new InvalidResponseException('m', PoliPageException::INVALID_RESPONSE, 200)];
        yield 'io_error' => [new PoliPageException('Failed to write PDF: x', PoliPageException::IO_ERROR)];
        yield 'DOWNLOAD_FAILED' => [new PoliPageException('Failed to download PDF: timeout', PoliPageException::DOWNLOAD_FAILED)];
    }

    #[DataProvider('oneErrorOfEachKind')]
    public function testToPayloadHasExactlyTheFourKeysInOrder(PoliPageException $err): void
    {
        self::assertSame(['code', 'message', 'status', 'requestId'], array_keys($err->toPayload()));
    }

    public function testInvalidResponseIsNeverRetryableNorANetworkError(): void
    {
        $err = new InvalidResponseException('m', PoliPageException::INVALID_RESPONSE, 200);
        self::assertFalse($err->isRetryable());
        self::assertFalse($err->isNetworkError());
        self::assertFalse($err->isApiStatusError(), 'a 2xx is not an API status error');
    }

    public function testIoErrorHasNoStatusAndIsNeverRetryable(): void
    {
        $err = new PoliPageException('Failed to write PDF: disk full', PoliPageException::IO_ERROR);
        self::assertNull($err->status);
        self::assertNull($err->toPayload()['status']);
        self::assertFalse($err->isRetryable());
        self::assertFalse($err->isNetworkError());
    }

    public function testNeverRetryableSdkCodesStayNonRetryableWhateverTheStatus(): void
    {
        foreach ([PoliPageException::INVALID_RESPONSE, PoliPageException::IO_ERROR, PoliPageException::DOWNLOAD_FAILED] as $code) {
            self::assertFalse((new PoliPageException('m', $code, 503))->isRetryable(), $code);
            self::assertFalse((new PoliPageException('m', $code, 429))->isRetryable(), $code);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function knownApiCodes(): iterable
    {
        $codes = [
            // kept
            'MISSING_API_KEY', 'INVALID_API_KEY', 'ORGANIZATION_CANCELLED', 'ORGANIZATION_PURGED',
            'FORBIDDEN', 'VALIDATION_ERROR', 'MISSING_DATA', 'MISSING_TEMPLATE_SLUG',
            'PROJECT_REQUIRED_FOR_DOCUMENT', 'NOT_FOUND', 'DOCUMENT_NOT_FOUND', 'QUOTA_EXCEEDED',
            'OVERAGE_CAP_EXCEEDED', 'INTERNAL_ERROR',
            // added with environments
            'PUBLISH_IN_PROGRESS', 'ENVIRONMENT_MISMATCH', 'PROJECT_NOT_IN_ENVIRONMENT',
            'TEMPLATE_NOT_FOUND', 'DOCUMENT_GONE', 'ENVIRONMENT_PROTECTED',
            'ORGANIZATION_PAYMENT_GRACE', 'EMPTY_DOCUMENT', 'STORAGE_ACCESS_DENIED',
            'ORGANIZATION_MIGRATING', 'PROJECT_NOT_FOUND', 'TEMPLATE_ERROR',
            'THUMBNAILS_NOT_AVAILABLE', 'RATE_LIMIT_EXCEEDED', 'RENDER_BODY_TOO_LARGE',
            'DOCUMENT_TOO_LARGE', 'RENDER_TIMEOUT',
            // added with the API contract
            'TEMPLATE_UNSAFE',
            // added with the API keys redesign (contract v0.17.0)
            'API_KEY_EXPIRED', 'PROJECT_OUT_OF_SCOPE',
            // added with project-level access (contract v0.18.0)
            'PROJECT_ROLE_REQUIRED', 'PROJECT_ACCESS_REQUIRES_PRO',
            // added with the document integrity proof (contract v0.19.0)
            'PROOF_NOT_AVAILABLE', 'PROOF_SIGNING_UNAVAILABLE',
            // added with auth->whoami() (contract v0.25.0)
            'SESSION_EXPIRED', 'ACCOUNT_DELETION_SCHEDULED', 'NOT_A_MEMBER', 'MFA_ENROLMENT_REQUIRED',
            'CLIENT_VERSION_UNSUPPORTED', 'MISSING_ORG_CONTEXT',
        ];
        foreach ($codes as $code) {
            yield $code => [$code];
        }
    }

    #[DataProvider('knownApiCodes')]
    public function testKnownApiCodeIsAConstantCarryingItsWireValue(string $code): void
    {
        $constant = PoliPageException::class . '::' . $code;

        self::assertTrue(\defined($constant), "missing known code {$code}");
        self::assertSame($code, \constant($constant));
    }

    public function testKnownApiCodesAreExactlyTheFortyFourOfTheContract(): void
    {
        $sdkCodes = [
            'invalid_options', 'network_error', 'timeout', 'aborted', 'unknown_error', 'DOWNLOAD_FAILED',
            'invalid_response', 'io_error',
        ];
        $apiCodes = [];
        foreach ((new \ReflectionClass(PoliPageException::class))->getConstants() as $value) {
            if (\is_string($value) && !\in_array($value, $sdkCodes, true)) {
                $apiCodes[$value] = $value;
            }
        }
        $apiCodes = array_values($apiCodes);
        sort($apiCodes);

        $expected = array_keys(iterator_to_array(self::knownApiCodes()));
        sort($expected);

        self::assertCount(44, $expected);
        self::assertSame($expected, $apiCodes);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function removedApiCodes(): iterable
    {
        foreach ([
            'VERSION_NOT_FOUND', 'INVALID_VERSION_FORMAT', 'VERSION_REQUIRED',
            'INVALID_VERSION_FOR_KEY_ENV', 'MISSING_PROJECT_OR_TEMPLATE', 'GONE', 'PAYMENT_REQUIRED',
        ] as $code) {
            yield $code => [$code];
        }
    }

    #[DataProvider('removedApiCodes')]
    public function testRemovedApiCodeIsNoLongerAConstant(string $code): void
    {
        self::assertFalse(\defined(PoliPageException::class . '::' . $code));
    }
}
