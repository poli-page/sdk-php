<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * Every code `$errorCode` can carry that this SDK knows. The lowercase codes
 * and `DOWNLOAD_FAILED` are the SDK's own; the other uppercase ones are the
 * API's, and the SDK also raises `INTERNAL_ERROR` and
 * `PROJECT_REQUIRED_FOR_DOCUMENT` itself. `PoliPageException` implements
 * this interface, so `PoliPageException::NETWORK_ERROR` reads the same
 * constant.
 */
interface ErrorCode
{
    // SDK codes. $status is null unless an HTTP answer caused the error, as it
    // can for DOWNLOAD_FAILED, INTERNAL_ERROR and INVALID_RESPONSE.
    public const INVALID_OPTIONS = 'invalid_options';
    public const NETWORK_ERROR = 'network_error';
    public const TIMEOUT = 'timeout';
    public const DOWNLOAD_FAILED = 'DOWNLOAD_FAILED';
    public const INTERNAL_ERROR = 'INTERNAL_ERROR';
    /** A 2xx answer whose body is not JSON, from a method that expects JSON. `$status` is that 2xx. Not retried. */
    public const INVALID_RESPONSE = 'invalid_response';
    /**
     * `renderToFile()` could not write the file, or `documents->verifyFile()` could not
     * read it. No `$status`; the PHP error is `getPrevious()`. Not retried.
     */
    public const IO_ERROR = 'io_error';

    // Known API codes — passed through verbatim. The set is open: the API may
    // return a code missing here, and `$errorCode` carries it unchanged.
    public const MISSING_API_KEY = 'MISSING_API_KEY';
    public const INVALID_API_KEY = 'INVALID_API_KEY';
    /** 401. The key's expiry has passed. Not retried. */
    public const API_KEY_EXPIRED = 'API_KEY_EXPIRED';
    /** 401 or 403. The account is scheduled for deletion. Not retried. */
    public const ACCOUNT_DELETION_SCHEDULED = 'ACCOUNT_DELETION_SCHEDULED';
    /** 401. The organization is scheduled for deletion. Not retried. */
    public const ORGANIZATION_DELETION_SCHEDULED = 'ORGANIZATION_DELETION_SCHEDULED';
    public const FORBIDDEN = 'FORBIDDEN';
    /** 403. The key is restricted to other projects than the one rendered. Not retried. */
    public const PROJECT_OUT_OF_SCOPE = 'PROJECT_OUT_OF_SCOPE';
    /** 403. The principal's role on this restricted project is too low (the body names `requiredRole`). Not retried. */
    public const PROJECT_ROLE_REQUIRED = 'PROJECT_ROLE_REQUIRED';
    /** 403. Project-level access needs the Pro plan or above. Not retried. */
    public const PROJECT_ACCESS_REQUIRES_PRO = 'PROJECT_ACCESS_REQUIRES_PRO';
    public const ORGANIZATION_CANCELLED = 'ORGANIZATION_CANCELLED';
    public const ORGANIZATION_PURGED = 'ORGANIZATION_PURGED';
    public const ORGANIZATION_PAYMENT_GRACE = 'ORGANIZATION_PAYMENT_GRACE';
    public const ENVIRONMENT_PROTECTED = 'ENVIRONMENT_PROTECTED';
    public const THUMBNAILS_NOT_AVAILABLE = 'THUMBNAILS_NOT_AVAILABLE';
    /** 404. The document has no recorded hash, so there is no proof to give. Not retried. */
    public const PROOF_NOT_AVAILABLE = 'PROOF_NOT_AVAILABLE';
    /** 503. The proof could not be signed right now. Retried like any 5xx. */
    public const PROOF_SIGNING_UNAVAILABLE = 'PROOF_SIGNING_UNAVAILABLE';
    public const NOT_FOUND = 'NOT_FOUND';
    public const PROJECT_NOT_FOUND = 'PROJECT_NOT_FOUND';
    public const PROJECT_NOT_IN_ENVIRONMENT = 'PROJECT_NOT_IN_ENVIRONMENT';
    /** 404. The environment to render in was not found. Not retried. */
    public const ENVIRONMENT_NOT_FOUND = 'ENVIRONMENT_NOT_FOUND';
    public const TEMPLATE_NOT_FOUND = 'TEMPLATE_NOT_FOUND';
    public const DOCUMENT_NOT_FOUND = 'DOCUMENT_NOT_FOUND';
    public const DOCUMENT_GONE = 'DOCUMENT_GONE';
    public const VALIDATION_ERROR = 'VALIDATION_ERROR';
    public const MISSING_DATA = 'MISSING_DATA';
    public const MISSING_TEMPLATE_SLUG = 'MISSING_TEMPLATE_SLUG';
    public const PROJECT_REQUIRED_FOR_DOCUMENT = 'PROJECT_REQUIRED_FOR_DOCUMENT';
    public const ENVIRONMENT_MISMATCH = 'ENVIRONMENT_MISMATCH';
    public const EMPTY_DOCUMENT = 'EMPTY_DOCUMENT';
    public const TEMPLATE_ERROR = 'TEMPLATE_ERROR';
    /** The template, a partial or an SVG asset holds an injection attempt; `detail` names it. Not retried. */
    public const TEMPLATE_UNSAFE = 'TEMPLATE_UNSAFE';
    /** 500. The template has no HTML to render. Retried like any 5xx. */
    public const TEMPLATE_HTML_MISSING = 'TEMPLATE_HTML_MISSING';
    /** 422. The document uses something the renderer does not support; the message (`detail`) names it. Not retried. */
    public const UNSUPPORTED_FEATURE = 'UNSUPPORTED_FEATURE';
    public const RENDER_BODY_TOO_LARGE = 'RENDER_BODY_TOO_LARGE';
    public const DOCUMENT_TOO_LARGE = 'DOCUMENT_TOO_LARGE';
    public const QUOTA_EXCEEDED = 'QUOTA_EXCEEDED';
    public const OVERAGE_CAP_EXCEEDED = 'OVERAGE_CAP_EXCEEDED';
    public const RATE_LIMIT_EXCEEDED = 'RATE_LIMIT_EXCEEDED';
    public const STORAGE_ACCESS_DENIED = 'STORAGE_ACCESS_DENIED';
    /** 500. The API's storage failed. Retried like any 5xx. */
    public const STORAGE_ERROR = 'STORAGE_ERROR';
    public const PUBLISH_IN_PROGRESS = 'PUBLISH_IN_PROGRESS';
    public const ORGANIZATION_MIGRATING = 'ORGANIZATION_MIGRATING';
    public const RENDER_TIMEOUT = 'RENDER_TIMEOUT';

    /** Same wire value as INTERNAL_ERROR; distinct constant name disambiguates at call sites. */
    public const API_INTERNAL_ERROR = 'INTERNAL_ERROR';
}
