<?php

declare(strict_types=1);

namespace PoliPage;

use PoliPage\Exception\ApiStatusException;
use PoliPage\Internal\Constants;

/**
 * Base exception type for every error raised by the Poli Page SDK.
 *
 * `$errorCode` is a string carrying either an SDK code or an API code passed
 * through verbatim from the wire. The known ones are the constants of
 * {@see ErrorCode}. The set is open: the API may return a code missing there,
 * and `$errorCode` carries it unchanged.
 * `$status` is the HTTP status when the error originated from an HTTP
 * answer (a non-2xx, a failed download, or a 2xx whose body is not JSON);
 * it is `null` for SDK-internal failures and transport-level errors.
 *
 * The class is concrete so the SDK can throw it directly for
 * `INVALID_OPTIONS`, `DOWNLOAD_FAILED`, `IO_ERROR`, and any other case that
 * does not fit one of the specialised subclasses under
 * {@see \PoliPage\Exception}. Idiomatic PHP usage favours `instanceof`
 * checks against the hierarchy over predicate calls.
 */
class PoliPageException extends \RuntimeException implements ErrorCode
{
    private const NEVER_RETRYABLE_SDK_CODES = [
        self::DOWNLOAD_FAILED,
        self::INVALID_RESPONSE,
        self::IO_ERROR,
    ];

    public readonly string $errorCode;
    public readonly ?int $status;
    public readonly ?string $requestId;

    public function __construct(
        string $message,
        string $errorCode,
        ?int $status = null,
        ?string $requestId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->status = $status;
        $this->requestId = $requestId;
    }

    // Predicate helpers, the same in every Poli Page SDK. They
    // read `status` and `code`, so they also hold for an error that is not one
    // of the status subclasses: a DOWNLOAD_FAILED with the storage's 403 is an
    // auth error. Idiomatic PHP can catch the subclasses instead.

    /**
     * `status` is 401 or 403.
     */
    public function isAuthError(): bool
    {
        return $this->status === 401 || $this->status === 403;
    }

    /**
     * `status` is 429.
     */
    public function isRateLimitError(): bool
    {
        return $this->status === 429;
    }

    /**
     * `status` is 400.
     */
    public function isValidationError(): bool
    {
        return $this->status === 400;
    }

    /**
     * `code` is `network_error` or `timeout`.
     */
    public function isNetworkError(): bool
    {
        return $this->errorCode === self::NETWORK_ERROR || $this->errorCode === self::TIMEOUT;
    }

    /**
     * A network error, a timeout, a 5xx or a 429 the SDK retries. Never
     * `QUOTA_EXCEEDED`, `OVERAGE_CAP_EXCEEDED` or `STORAGE_ACCESS_DENIED`:
     * waiting cannot fix them. Never `invalid_response` (whatever sits between the SDK and the API answers
     * the same way again) or `io_error` (the file stays unwritable). A
     * `DOWNLOAD_FAILED` is never retryable either, whatever the storage
     * status: fetch the document again for a fresh URL instead.
     */
    public function isRetryable(): bool
    {
        if (in_array($this->errorCode, self::NEVER_RETRYABLE_SDK_CODES, true)
            || in_array($this->errorCode, Constants::NON_RETRYABLE_CODES, true)
        ) {
            return false;
        }
        if ($this->isNetworkError()) {
            return true;
        }
        if ($this->status !== null && $this->status >= 500) {
            return true;
        }

        return $this->status === 429;
    }

    /**
     * Returns true when the receiver is an HTTP status–carrying API error,
     * i.e. when {@see $status} is guaranteed non-null. Useful as a narrowing
     * helper alongside the hierarchy-based catch blocks.
     */
    public function isApiStatusError(): bool
    {
        return $this instanceof ApiStatusException;
    }

    /**
     * Canonical wire payload for framework integrations: exactly the keys
     * `code`, `message`, `status` and `requestId`, the HTTP body an
     * integration answers with. `status` surfaces 503 for
     * `ConnectionException`, 504 for `TimeoutException`, 502 for
     * `InvalidResponseException` (`invalid_response`), and the API status
     * otherwise. The {@see $status} property itself is unchanged: `null` for
     * transport errors, the real 2xx for `invalid_response`. `status` and
     * `requestId` are `null` when unknown.
     *
     * @return array{code: string, message: string, status: ?int, requestId: ?string}
     */
    public function toPayload(): array
    {
        return [
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'status' => $this->payloadStatus(),
            'requestId' => $this->requestId,
        ];
    }

    /**
     * Hook overridden by ConnectionException → 503, TimeoutException → 504
     * and InvalidResponseException → 502.
     */
    protected function payloadStatus(): ?int
    {
        return $this->status;
    }
}
