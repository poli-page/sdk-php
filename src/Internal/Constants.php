<?php

declare(strict_types=1);

namespace PoliPage\Internal;

/**
 * Constants shared across the transport core and the public client.
 *
 * @internal Not part of the public API. Test files may reference these to keep
 *           wire-format expectations in one place.
 */
final class Constants
{
    public const DEFAULT_BASE_URL = 'https://api.poli.page';

    public const DEFAULT_MAX_RETRIES = 2;

    /** Default retry delay in **seconds** (Node ships 500 ms; PHP convention is seconds). */
    public const DEFAULT_RETRY_DELAY_SECONDS = 0.5;

    /** Default per-attempt request deadline in **seconds**. */
    public const DEFAULT_TIMEOUT_SECONDS = 60.0;

    /** Upper bound applied to any Retry-After response header value (SDK spec §9.2). */
    public const RETRY_AFTER_CAP_SECONDS = 30.0;

    /**
     * Never retried, even on a 429 / 5xx with `Retry-After` (SDK spec §9.1):
     * they last until the monthly reset or until the bucket access is
     * restored, so waiting cannot help.
     */
    public const NON_RETRYABLE_CODES = ['QUOTA_EXCEEDED', 'OVERAGE_CAP_EXCEEDED', 'STORAGE_ACCESS_DENIED'];

    // SDK-side error messages: exact texts, the same in every Poli Page SDK
    // and checked by the API contract. `{timeoutMs}` is the attempt's timeout
    // in milliseconds, `{status}` the storage status of a failed download or
    // the API status of a non-JSON 2xx, `{reason}` the OS or runtime error's
    // own text.
    public const MESSAGE_INVALID_OPTIONS = 'apiKey is required';
    public const MESSAGE_NETWORK_ERROR = 'Network request failed';
    public const MESSAGE_TIMEOUT = 'Request timed out after {timeoutMs}ms';
    public const MESSAGE_DOWNLOAD_FAILED = 'Failed to download PDF: HTTP {status}';
    public const MESSAGE_DOWNLOAD_FAILED_NETWORK = 'Failed to download PDF: network error';
    public const MESSAGE_DOWNLOAD_FAILED_TIMEOUT = 'Failed to download PDF: timeout';
    public const MESSAGE_INVALID_RESPONSE = 'Invalid response: HTTP {status} body is not JSON';
    public const MESSAGE_IO_ERROR = 'Failed to write PDF: {reason}';
    public const MESSAGE_IO_READ_ERROR = 'Failed to read file: {reason}';
    public const MESSAGE_PROJECT_REQUIRED = 'project is required';

    public const USER_AGENT_PREFIX = 'poli-page-sdk-php/';

    public const PATH_RENDER = '/v1/render';
    public const PATH_RENDER_PREVIEW = '/v1/preview';
    public const PATH_ME = '/v1/me';

    /** sprintf template — caller passes the rawurlencode'd document id. */
    public const PATH_DOCUMENT = '/v1/documents/%s';
    public const PATH_DOCUMENT_PREVIEW = '/v1/documents/%s/preview';
    public const PATH_DOCUMENT_THUMBNAILS = '/v1/documents/%s/thumbnails';
    public const PATH_DOCUMENT_PROOF = '/v1/documents/%s/proof';
    public const PATH_INTEGRITY_VERIFY = '/v1/integrity/verify';

    /** Bytes read per step when `verifyFile()` hashes a file. */
    public const VERIFY_FILE_CHUNK_BYTES = 65536;

    public const HEADER_REQUEST_ID = 'x-request-id';
    public const HEADER_RETRY_AFTER = 'retry-after';
    public const HEADER_DOCUMENT_PAGE_COUNT = 'x-document-page-count';
}
