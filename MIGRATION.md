# Migration Guide

This file documents breaking changes between versions of `poli-page/sdk`.
The package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html):
before 1.0.0 a breaking change ships in a minor bump (0.9.x → 0.10.0), from
1.0.0 on only in a major bump, and it always comes with an entry here.

## From 0.19.0 to 0.29.0

### `ABORTED` and `UNKNOWN_ERROR` are gone

`PoliPageException::ABORTED` and `PoliPageException::UNKNOWN_ERROR` are not
codes of the API contract, and reading them is now a PHP `Error`. The SDK never
raised `aborted`: delete that branch. An error body that names no code still has
`errorCode` `unknown_error`: compare with the string.

```php
// 0.19.0
if ($e->errorCode === PoliPageException::UNKNOWN_ERROR) {

// 0.29.0
if ($e->errorCode === 'unknown_error') {
```

## From 0.13.0 to 0.13.1

A patch: `renderToFile()` now follows the target rules of the other Poli
Page SDKs. Two of them refuse targets 0.13.0 accepted, before any API call,
with `io_error`:

- an existing target that is not a regular file (a directory, a FIFO, a
  socket, a device such as `/dev/stdout` when stdout is a pipe or a
  terminal):
  `Failed to write PDF: <path>: not a regular file`. To write the PDF to a
  pipe or to stdout, copy `$client->render->pdfStream($input)` into it;
- an existing target that is not writable (a read-only file), which 0.13.0
  replaced. Make it writable first, or write elsewhere.

The `io_error` message now names the path you passed:
`Failed to write PDF: <path>: <reason>`. Code that parsed the old
`Failed to write PDF: <PHP warning>` text should read `getPrevious()`, which
still holds PHP's error.

## From 0.11.0 to 0.13.0

The SDK now shares its major.minor with the Poli Page API, so there is no
0.12. This release follows the API contract v0.13.0.

### A 2xx whose body is not JSON is `invalid_response`

It was `INTERNAL_ERROR` (`API returned malformed JSON: …`). It is now a
`PoliPage\Exception\InvalidResponseException`, code `invalid_response`,
message `Invalid response: HTTP <status> body is not JSON`, with the real
2xx as `status` and the request id. It is not retried. In an integration,
`toPayload()` answers 502 for it.

```php
// 0.11.0
} catch (PoliPageException $e) {
    if ($e->errorCode === PoliPageException::INTERNAL_ERROR && $e->status === 200) {
        // a proxy answered instead of the API
    }
}

// 0.13.0
} catch (InvalidResponseException $e) {
    // a proxy answered instead of the API; $e->status is its 2xx
}
```

### `renderToFile()` raises `io_error`

A file that cannot be written was `invalid_options`; it is now `io_error`,
with the message `Failed to write PDF: <reason>` and PHP's error as
`getPrevious()`. The target is left untouched on any failure.

```php
// 0.13.0
} catch (PoliPageException $e) {
    if ($e->errorCode === PoliPageException::IO_ERROR) {
        // disk full, permissions, a missing mount...
    }
}
```

### The PDF download is bounded by `timeout`

The presigned-URL download now uses the client's `timeout` (60 s by
default) when the call sets none; it had no bound before. `render->pdf()`
and `downloadPdf()` bound the whole download, so raise `timeout` if your
PDFs take longer than that to download. `render->pdfStream()` uses it as an
idle timeout, the wait for the first byte and each gap between two chunks,
and is never cut off for its total length. Past the timeout the error is
`DOWNLOAD_FAILED` with the message `Failed to download PDF: timeout` (was
`Failed to download PDF: network error`).

### With Guzzle, `pdfStream()` and `renderToFile()` download through Guzzle's stream handler

To stream the PDF and apply the idle timeout, the SDK asks Guzzle to stream
that download, which Guzzle's default handler stack serves with its stream
handler (PHP's HTTP stream wrapper) instead of cURL. cURL options set on your
Guzzle client (a CA bundle, `CURLOPT_RESOLVE`, a client certificate) do not
apply to it, and it needs PHP's `allow_url_fopen`. If you pin the storage
host or authenticate to it through cURL options, use `render->pdf()` or
`downloadPdf()`, which still go through cURL, or set the matching options
in your environment (PHP's `openssl.cafile`, for one).

## From 0.10.0 to 0.11.0

The SDK now follows the retry policy and the error messages of the Poli
Page API contract.

### Three codes are no longer retried

`QUOTA_EXCEEDED` and `OVERAGE_CAP_EXCEEDED` (429) and
`STORAGE_ACCESS_DENIED` (502) are thrown at once, and `isRetryable()`
returns `false` for them. A queue that requeues on `isRetryable()` now
drops these errors: handle them by code instead, for example hold quota
errors until the monthly reset and alert on `STORAGE_ACCESS_DENIED` until
the bucket role is restored. `isRateLimitError()` is still `true` for the
two 429s, and `catch (RateLimitException $e)` still catches them.

```php
// 0.10.0
} catch (PoliPageException $e) {
    if ($e->isRetryable()) { // was true for QUOTA_EXCEEDED
        $queue->requeue($job);
    }
}

// 0.11.0
} catch (PoliPageException $e) {
    if (in_array($e->errorCode, [PoliPageException::QUOTA_EXCEEDED, PoliPageException::OVERAGE_CAP_EXCEEDED], true)) {
        $queue->holdUntilMonthlyReset($job);
    } elseif ($e->isRetryable()) {
        $queue->requeue($job);
    }
}
```

### Predicates read `status` and `errorCode`

`isAuthError()`, `isRateLimitError()` and `isValidationError()` read the
`status` (401/403, 429, 400) and `isNetworkError()` the `errorCode`
(`network_error`, `timeout`), instead of the exception class. API errors
behave as before, apart from the three codes above. A `DOWNLOAD_FAILED`
now carries the storage's verdict: `isAuthError()` is `true` for a storage
401 or 403 (an expired presigned URL), `isRateLimitError()` for a 429 and
`isValidationError()` for a 400. To keep treating every download failure
the same way, test the code first:

```php
} catch (PoliPageException $e) {
    if ($e->errorCode === PoliPageException::DOWNLOAD_FAILED) {
        $fresh = $client->documents->get($documentId); // a fresh presigned URL
    } elseif ($e->isAuthError()) {
        // check the API key
    }
}
```

### `DOWNLOAD_FAILED` is never retryable

`isRetryable()` is `false` for every `DOWNLOAD_FAILED`, whatever the storage
status; it was `true` for a storage 5xx or 429. A queue that requeues on
`isRetryable()` now drops it at once: call `documents->get($id)` for a fresh
presigned URL and download again.

### A download timeout is `DOWNLOAD_FAILED`

A timeout of the presigned-URL download (`downloadPdf()`, the second hop of
`render->pdf()` / `render->pdfStream()`) raises `DOWNLOAD_FAILED` with
`Failed to download PDF: network error`, no status and `isRetryable()`
`false`, instead of a `TimeoutException`. A `catch (TimeoutException $e)`
around `render->pdf()` no longer sees it: catch `PoliPageException` and
test `errorCode`.

### symfony/http-client 6.2 or later

The package now conflicts with symfony/http-client older than 6.2: the SDK
applies its `timeout` and its fresh-connection option per request through
`Psr18Client::withOptions()`, added in 6.2. On 5.4 to 6.1, upgrade:

```bash
composer require symfony/http-client:^6.4
```

or inject Guzzle as the PSR-18 client. With Symfony, the SDK's `timeout` now
bounds each attempt (it had no effect before), so drop any timeout you set
on the Symfony client only to stand in for it.

### Messages

If you match error messages, match `errorCode` instead: the SDK-side
messages are now the specification's exact texts (`Network request
failed`, `Request timed out after <ms>ms`, `Failed to download PDF: HTTP
<status>`, `Failed to download PDF: network error`, `HTTP <status>` for an
error body that is not JSON, `project is required`). The HTTP library's
exception behind a network, timeout or download failure is
`getPrevious()`.

### `Retry-After`

Only `Retry-After` in integer seconds or as an HTTP-date sets the delay
before a retry (clamped to 30 s). A value such as `1.5` or `tomorrow`
falls back to the exponential backoff. `Retry-After-Ms` is ignored.

## From 0.9.x to 0.10.0

An API key now belongs to one environment of your organization
(`pp_sandbox_…`, `pp_live_…`, `pp_staging_…`; standard and service keys
share this one format), and every render uses the project's copy
published in that environment. There is no version to pick, no API key
renders the draft, and the API no longer previews templates or renders
inline HTML. Every removal ships at once, with no deprecation window.

### Keys

Create a key per environment in the dashboard. The `pp_test_` and
`pp_sa_` prefixes are gone: use a `pp_sandbox_` key where you used a
`pp_test_` one. The SDK does not check the key client-side.

### `ProjectModeInput` → `RenderInput`, without `version`

```php
// 0.9.x
use PoliPage\ProjectModeInput;

$pdf = $client->render->pdf(new ProjectModeInput(
    project: 'billing',
    template: 'invoice',
    version: '1.0.0',
    data: ['invoiceNumber' => 'INV-001'],
));

// 0.10.0
use PoliPage\RenderInput;

$pdf = $client->render->pdf(new RenderInput(
    project: 'billing',
    template: 'invoice',
    data: ['invoiceNumber' => 'INV-001'],
));
```

To change what a key renders, publish the project to that key's
environment. Passing `version:` is now an unknown named argument (PHP
`Error`, PHPStan `argument.unknown`).

### `render->preview()` and `InlineModeInput` are removed

Preview templates and try inline HTML in the playground at
[play.poli.page](https://play.poli.page). `PreviewResult` is removed too.
`$client->documents->preview($id)`, the stored HTML of a document you
already rendered, stays.

### `DocumentDescriptor`

`$version` is removed. `$environment` is any environment name, returned
verbatim (`sandbox`, `live`, `staging`, …).

### Error codes

| 0.9.x constant | 0.10.0 |
| -------------- | ------ |
| `VERSION_NOT_FOUND`, `INVALID_VERSION_FORMAT`, `VERSION_REQUIRED`, `INVALID_VERSION_FOR_KEY_ENV` | removed: there is no version |
| `MISSING_PROJECT_OR_TEMPLATE` | removed |
| `GONE` | `DOCUMENT_GONE` (410: deleted, or a `sandbox` document older than 30 days) |
| `PAYMENT_REQUIRED` | `ORGANIZATION_PAYMENT_GRACE` (403) |
| `NOT_FOUND` on a render | `PROJECT_NOT_FOUND`, `PROJECT_NOT_IN_ENVIRONMENT` or `TEMPLATE_NOT_FOUND` |

See the [CHANGELOG](CHANGELOG.md) for every added code. Error codes stay
an open set: compare `$e->errorCode` against the constants you handle and
let the others through.

### Thumbnails

Every `ThumbnailOptions` argument is optional, `format` accepts `webp`,
and `documents->thumbnails($id)` works without options.

## 0.9.0 — first public release

The section below describes the 0.9.x surface, for reference.

### Surface (0.9.x)

```php
use PoliPage\PoliPage;
use PoliPage\ProjectModeInput;
use PoliPage\InlineModeInput;
use PoliPage\ThumbnailOptions;

use function PoliPage\renderToFile;

$client = PoliPage::client($apiKey);
// or new PoliPage(apiKey: $apiKey, baseUrl: ..., maxRetries: ..., logger: ...)

// Render namespace
// render->pdf, render->pdfStream, render->document → project mode only (project + template + version)
// render->preview → accepts both project mode and inline HTML
$client->render->pdf($projectInput);          // → string                    (two HTTP calls internally)
$client->render->pdfStream($projectInput);    // → Psr\Http\Message\StreamInterface (two HTTP calls)
$client->render->preview($input);             // → PreviewResult{html, totalPages, environment}
$client->render->document($projectInput);     // → DocumentDescriptor        (skip auto-download)

// Documents namespace
$client->documents->get($id);                 // → DocumentDescriptor
$client->documents->preview($id);             // → DocumentPreviewResult{html, pageCount}
$client->documents->thumbnails($id, $opts);   // → list<Thumbnail>
$client->documents->delete($id);              // → void

// Free function (autoloaded via composer.json "files")
renderToFile($client, $projectInput, $path);  // → void
```

### Auto-provisioned `getting-started/welcome` template (0.9.x)

Every Poli Page org is created with a `getting-started/welcome/1.0.0` template
already in place. You can call
`$client->render->pdf(new ProjectModeInput(project: 'getting-started', template: 'welcome', version: '1.0.0', data: [...]))`
the moment your API key is active — no `poli init` / `poli push` required. The
SDK Quick Start example, the demo, and the integration tests in this repo all
default to this template so they run for any new user.

### Render is always a stored document

Every `render->*` (except `render->preview`) produces a stored document
server-side. `render->pdf` and `render->pdfStream` are SDK conveniences
that chain a presigned-URL fetch internally to return PDF bytes.
`render->document` returns just the descriptor — use it when you'd rather
hold the `documentId` and fetch bytes later.

This means `render->pdf` makes two HTTP calls (`POST /v1/render` +
`GET presignedPdfUrl`). Same throughput characteristics; only network-log
visibility differs.

`render->preview` is the exception — it doesn't store and returns
paginated HTML directly. It's also the only render method that accepts
inline-mode HTML.

### Storage workflow

`render->document` is a render that **stores** the result server-side and
returns a descriptor instead of bytes. Persist `documentId` in your
database; fetch bytes on demand via `$client->documents->get($id)->downloadPdf()`.
The presigned URL is short-lived (15 min) — refresh via `documents->get`
when needed.

See [CHANGELOG.md](https://github.com/poli-page/sdk-php/blob/main/CHANGELOG.md) for the full per-feature list.
