<?php

if ($e->isAuthError())       { /* status 401 or 403 */ }
if ($e->isRateLimitError())  { /* status 429 */ }
if ($e->isValidationError()) { /* status 400 */ }
if ($e->isNetworkError())    { /* errorCode network_error or timeout */ }
if ($e->isRetryable())       { /* 5xx, 429, network, timeout — SDK already retried;
                                  never QUOTA_EXCEEDED, OVERAGE_CAP_EXCEEDED, STORAGE_ACCESS_DENIED,
                                  DOWNLOAD_FAILED, invalid_response, io_error */ }
