<?php

declare(strict_types=1);

/**
 * scripts/extract-api/extract.php
 *
 * Walks the SDK's public surface via PHP reflection and emits MDX into
 * docs/src/content/docs/reference/, matching the shape defined in the
 * shared SDK docs convention (spec §4b).
 *
 * Outputs (overwriting any previous run):
 *   reference/client.mdx
 *   reference/methods/<slug>.mdx     (one per public method)
 *   reference/types.mdx
 *   reference/errors.mdx
 *   reference/runtime-support.mdx
 *   reference/_meta.json
 *
 * The methods, their params and their error codes are the pinned contract's
 * (`sdkMethods`, `localHelpers`, `errors`), plus `renderToFile`; signatures,
 * types and descriptions are read from the source by reflection. Each method
 * ships examples/<slug>.php. The build fails when the SDK and the contract
 * differ, or a code of the contract has no description here.
 *
 * The contract is `POLI_CONTRACT`, or a download of the commit
 * `api-contract.pin` names.
 *
 * No third-party dependencies. Uses the SDK's own Composer autoloader (dev
 * included: the contract reader is in tests/) to load classes.
 */

use PoliPage\Tests\Contract\ContractFile;
use PoliPage\Tests\Contract\ContractRepository;

require __DIR__ . '/../../vendor/autoload.php';

/** Codes the render routes declare that the API cannot answer to this SDK: `RenderInput` always sends `data`, a string `template` and no `environment`. */
const NEVER_ANSWERED = ['MISSING_DATA', 'MISSING_TEMPLATE_SLUG', 'ENVIRONMENT_MISMATCH'];

/** Codes the SDK raises itself on any call. */
const ANY_CALL = ['invalid_options', 'network_error', 'timeout'];

/** What a method raises itself beyond ANY_CALL and `invalid_response`. */
const OWN_CODES = [
    // `Render` refuses an empty project before any request.
    'render.pdf' => ['PROJECT_REQUIRED_FOR_DOCUMENT', 'DOWNLOAD_FAILED'],
    'render.pdfStream' => ['PROJECT_REQUIRED_FOR_DOCUMENT', 'DOWNLOAD_FAILED'],
    'render.document' => ['PROJECT_REQUIRED_FOR_DOCUMENT'],
    'render.preview' => ['PROJECT_REQUIRED_FOR_DOCUMENT'],
    'documents.verifyFile' => ['io_error'],
    'renderToFile' => ['PROJECT_REQUIRED_FOR_DOCUMENT', 'DOWNLOAD_FAILED', 'io_error'],
];

/**
 * The contract method each local helper calls, and `renderToFile`. A helper
 * sends a hash it computed, so it cannot get `VALIDATION_ERROR`.
 */
const BUILT_ON = [
    'documents.verifyBytes' => ['documents.verify', ['VALIDATION_ERROR']],
    'documents.verifyFile' => ['documents.verify', ['VALIDATION_ERROR']],
    'renderToFile' => ['render.pdf', []],
];

$repoRoot = realpath(__DIR__ . '/../..');
if ($repoRoot === false) {
    fwrite(STDERR, "extractor: repo root not found\n");
    exit(1);
}

$referenceOut = $repoRoot . '/docs/src/content/docs/reference';
$examplesDir = $repoRoot . '/examples';

$composer = json_decode(
    (string) file_get_contents($repoRoot . '/composer.json'),
    associative: true,
    flags: JSON_THROW_ON_ERROR,
);
if (!is_array($composer) || !isset($composer['name'])) {
    fwrite(STDERR, "extractor: composer.json missing name\n");
    exit(1);
}
$packageName = (string) $composer['name'];
$packageVersion = packageVersionFromConst();

$contract = ContractFile::load(ContractRepository::contractPath());
$surface = json_decode(
    (string) file_get_contents($repoRoot . '/surface.map'),
    associative: true,
    flags: JSON_THROW_ON_ERROR,
);
assertErrorsPageMatchesContract($contract);
$targets = methodTargets($contract, $surface);

// Every page is built before the old tree goes: a failed build leaves it.
$pages = [
    'client.mdx' => buildClientPage($targets),
    'types.mdx' => buildTypesPage(),
    'errors.mdx' => buildErrorsPage(),
    'runtime-support.mdx' => buildRuntimeSupportPage($packageVersion),
    '_meta.json' => json_encode(
        buildMetaSidecar($packageName, $packageVersion, $targets),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
    ) . "\n",
];
foreach ($targets as $target) {
    $pages['methods/' . $target['slug'] . '.mdx'] = buildMethodPage($target, $examplesDir);
}

// 1. Reset the reference output tree.
rrmdir($referenceOut);
mkdir($referenceOut . '/methods', 0o755, recursive: true);

// 2. Emit pages.
foreach ($pages as $path => $content) {
    file_put_contents($referenceOut . '/' . $path, $content);
}

fwrite(STDOUT, "extractor: wrote {$referenceOut}\n");

// ---------------------------------------------------------------------------
// Method targets — the contract's methods and local helpers, then renderToFile.
// ---------------------------------------------------------------------------

function fail(string $message): never
{
    fwrite(STDERR, "extractor: {$message}\n");
    exit(1);
}

/**
 * @param array{types: array<string, list<string>>, params: array<string, string>, localParams: list<string>} $surface
 *
 * @return list<array{
 *     slug: string,
 *     displayName: string,
 *     reflection: ReflectionFunctionAbstract,
 *     params: list<array{name: string, type: string, required: bool, description: string}>,
 *     errorCodes: list<string>,
 * }>
 */
function methodTargets(ContractFile $contract, array $surface): array
{
    $methods = [];
    foreach ($contract->sdkMethods() as $row) {
        $methods[$row['method']] = $row;
    }

    $targets = [];
    foreach ([...array_keys($methods), ...$contract->localHelpers(), 'renderToFile'] as $method) {
        [$base, $unreachable] = BUILT_ON[$method] ?? [$method, []];
        $row = $methods[$base] ?? fail("{$method}: the contract has no method {$base}");

        if ($method === 'renderToFile') {
            $reflection = new ReflectionFunction('PoliPage\\renderToFile');
            $displayName = 'PoliPage\\renderToFile';
        } else {
            [$namespace, $name] = explode('.', $method, 2) + [1 => ''];
            $class = 'PoliPage\\' . ($surface['types'][$namespace][0] ?? '');
            if (!method_exists($class, $name)) {
                fail("{$method}: the SDK has no such method");
            }
            $reflection = new ReflectionMethod($class, $name);
            $displayName = $namespace . '->' . $name;
        }

        $errorCodes = array_values(array_unique([
            ...array_diff($contract->routeCodes($row['route']), NEVER_ANSWERED, $unreachable),
            ...ANY_CALL,
            ...($contract->answersJson($row['route']) ? ['invalid_response'] : []),
            ...(OWN_CODES[$method] ?? []),
        ]));

        $targets[] = [
            'slug' => strtolower((string) preg_replace(['/(?<=[a-z0-9])(?=[A-Z])/', '/\./'], '-', $method)),
            'displayName' => $displayName,
            'reflection' => $reflection,
            // A helper's params are its own; the others are the contract's.
            'params' => isset(BUILT_ON[$method])
                ? collectParams($reflection)
                : contractParams($method, $reflection, $row['params'], $surface),
            'errorCodes' => $errorCodes,
        ];
    }

    return $targets;
}

/**
 * The params table of a contract method: a row per contract param, under the
 * name the SDK takes it by, and the SDK's local params. `required` is the PHP
 * signature's, not the contract's.
 *
 * @param array<string, bool>                                                  $params  contract param to required
 * @param array{params: array<string, string>, localParams: list<string>} $surface
 *
 * @return list<array{name: string, type: string, required: bool, description: string}>
 */
function contractParams(string $method, ReflectionFunctionAbstract $refl, array $params, array $surface): array
{
    $rows = [];
    $taken = [];
    foreach (collectParams($refl) as $index => $row) {
        $type = $refl->getParameters()[$index]->getType();
        $class = $type instanceof ReflectionNamedType ? $type->getName() : '';

        if ($class === \PoliPage\RenderInput::class) {
            foreach (collectParams(new ReflectionMethod($class, '__construct')) as $field) {
                $name = substr($field['name'], 1);
                if (!isset($params[$name]) && !in_array($name, $surface['localParams'], true)) {
                    fail("{$method}: RenderInput::\${$name} is not a param of the contract");
                }
                $taken[] = $name;
                $rows[] = [...$field, 'name' => '$input->' . $name];
            }
            continue;
        }

        // An options object goes by the contract param surface.map gives it.
        $name = $surface['params'][substr((string) strrchr('\\' . $class, '\\'), 1)] ?? substr($row['name'], 1);
        if (!isset($params[$name])) {
            fail("{$method}: {$row['name']} is not a param of the contract");
        }
        $taken[] = $name;
        $rows[] = $row;
    }

    $missing = array_diff(array_keys($params), $taken);
    if ($missing !== []) {
        fail("{$method}: the SDK does not take " . implode(', ', $missing) . ' of the contract');
    }

    return $rows;
}

// ---------------------------------------------------------------------------
// Page builders
// ---------------------------------------------------------------------------

/**
 * @param list<array{slug: string, displayName: string}> $targets
 */
function buildClientPage(array $targets): string
{
    $refl = new ReflectionClass(\PoliPage\PoliPage::class);
    $lede = firstParagraph(extractSummary($refl->getDocComment() ?: ''))
        ?: 'The Poli Page client — the single entry point to the PHP SDK.';

    $about = [
        'render' => 'render PDFs (in memory, streaming, or as a stored document), or preview a template as HTML',
        'documents' => 'fetch, preview, thumbnail, verify, or delete stored documents',
        'auth' => 'who the client\'s API key is',
    ];
    $methods = [];
    foreach ($targets as $target) {
        if (str_contains($target['displayName'], '->')) {
            [$namespace, $name] = explode('->', $target['displayName']);
            $methods[$namespace][] = "[`{$name}`](../methods/{$target['slug']}/)";
        }
    }
    $namespaces = '';
    foreach ($methods as $namespace => $links) {
        $namespaces .= "- `{$namespace}`: " . ($about[$namespace] ?? fail("client page: describe {$namespace}"))
            . '. ' . implode(', ', $links) . ".\n";
    }

    return <<<MDX
---
title: Client
description: The PoliPage class — the entry point to the PHP SDK.
---

import MethodSignature from '@preset/components/MethodSignature.astro';

<MethodSignature lang="php" code={`new PoliPage\\PoliPage(apiKey: string, ...)`} />

{$lede}

## Constructor

Use the static factory for the default configuration:

```php
\$client = PoliPage\\PoliPage::client(\$_ENV['POLI_PAGE_API_KEY']);
```

Or call the full constructor to override `baseUrl`, `timeout`, `maxRetries`, inject a PSR-18 client, etc. See [`PoliPage`](../types/) for every parameter.

## Namespaces

The client exposes three namespace properties:

{$namespaces}
The standalone helper [`renderToFile`](../methods/render-to-file/) is a free function in the `PoliPage\\` namespace, autoloaded via Composer.

## See also
- [Types](../types/)
- [Errors](../errors/)
- [Runtime support](../runtime-support/)

MDX;
}

/**
 * @param array{
 *     slug: string,
 *     displayName: string,
 *     reflection: ReflectionFunctionAbstract,
 *     params: list<array{name: string, type: string, required: bool, description: string}>,
 *     errorCodes: list<string>,
 * } $target
 */
function buildMethodPage(array $target, string $examplesDir): string
{
    $refl = $target['reflection'];
    $docComment = $refl->getDocComment() ?: '';
    $summary = extractSummary($docComment);
    $lede = firstParagraph($summary) ?: ($target['displayName'] . ' method.');
    $description = firstSentence($summary) ?: ($target['displayName'] . ' method.');

    $signature = renderSignature($target['displayName'], $refl);
    $params = $target['params'];

    $parametersBlock = $params === []
        ? ''
        : "\n## Parameters\n\n<ParamsTable params={" . json_encode($params, JSON_UNESCAPED_SLASHES) . "} />\n";

    $returnType = renderReturnType($refl);
    $returnsBlock = $returnType === ''
        ? ''
        : "\n## Returns\n\n`{$returnType}`\n";

    $rows = array_map(
        static fn (string $code): array => [
            'code' => $code,
            'when' => 'See [errors](../../../production/errors/) for the full description.',
        ],
        $target['errorCodes'],
    );
    $errorsBlock = "\n## Errors\n\n<ErrorTable errors={" . json_encode($rows, JSON_UNESCAPED_SLASHES) . "} />\n";

    $examplePath = $examplesDir . '/' . $target['slug'] . '.php';
    if (!is_file($examplePath)) {
        fail("missing example {$examplePath}");
    }
    $example = rtrim((string) file_get_contents($examplePath));

    $descLine = frontmatterString($description);

    return <<<MDX
---
title: {$target['displayName']}
description: {$descLine}
sidebar:
  label: {$target['displayName']}
---

import MethodSignature from '@preset/components/MethodSignature.astro';
import ParamsTable from '@preset/components/ParamsTable.astro';
import ErrorTable from '@preset/components/ErrorTable.astro';

<MethodSignature lang="php" code={`{$signature}`} />

{$lede}
{$parametersBlock}{$returnsBlock}{$errorsBlock}
## Example

```php
{$example}
```

## See also
- [Errors](../../../production/errors/)
- [Configuration](../../../concepts/configuration/)

MDX;
}

function buildTypesPage(): string
{
    $publicTypes = [
        \PoliPage\PoliPage::class,
        \PoliPage\Render::class,
        \PoliPage\Documents::class,
        \PoliPage\Auth::class,
        \PoliPage\RenderInput::class,
        \PoliPage\DocumentDescriptor::class,
        \PoliPage\DocumentPreviewResult::class,
        \PoliPage\Thumbnail::class,
        \PoliPage\ThumbnailOptions::class,
        \PoliPage\DocumentProofResult::class,
        \PoliPage\DocumentProof::class,
        \PoliPage\DocumentProofDocument::class,
        \PoliPage\DocumentProofHashes::class,
        \PoliPage\VerifyResult::class,
        \PoliPage\IntegrityMatch::class,
        \PoliPage\RenderMetadata::class,
        \PoliPage\Identity::class,
        \PoliPage\IdentityAuth::class,
        \PoliPage\IdentityKey::class,
        \PoliPage\IdentityOrganization::class,
        \PoliPage\IdentityServiceAccount::class,
        \PoliPage\Events\RetryEvent::class,
        \PoliPage\ErrorCode::class,
    ];

    $blocks = [];
    foreach ($publicTypes as $fqcn) {
        $refl = new ReflectionClass($fqcn);
        $short = $refl->getShortName();
        $lede = firstParagraph(extractSummary($refl->getDocComment() ?: ''))
            ?: '_(See the source for the full definition.)_';
        $blocks[] = "### `{$short}`\n\n{$lede}\n";
    }

    $body = implode("\n", $blocks);

    return <<<MDX
---
title: Types
description: Public classes and interfaces exported from poli-page/sdk.
---

The PHP SDK exposes the types below. Import any of them with `use`:

```php
use PoliPage\\PoliPage;
use PoliPage\\RenderInput;
use PoliPage\\DocumentDescriptor;
```

{$body}

For the full set of fields on each class and the `PoliPage\\Exception\\*` hierarchy, see [the source on GitHub](https://github.com/poli-page/sdk-php/tree/main/src).

MDX;
}

/**
 * SDK-internal codes: raised before any HTTP call, on a transport failure,
 * or on an unexpected response shape.
 *
 * @return list<array{code: string, when: string}>
 */
function sdkInternalErrors(): array
{
    return [
        ['code' => 'invalid_options', 'when' => 'Constructor or method arguments are missing or malformed (`apiKey is required`).'],
        ['code' => 'network_error',   'when' => 'TCP/TLS-level failure reaching the API, or a connection dropped while the answer is read (`Network request failed`; the HTTP library\'s exception is `getPrevious()`). Retryable.'],
        ['code' => 'timeout',         'when' => 'The request did not complete within `timeout` (`Request timed out after <ms>ms`). Retryable.'],
        ['code' => 'DOWNLOAD_FAILED', 'when' => 'The presigned PDF download failed: `Failed to download PDF: HTTP <status>` with the storage `status`; `Failed to download PDF: timeout` without one when it outlasted `timeout` (the whole download, or for `render->pdfStream()` the wait for the first byte or a gap between two chunks); `Failed to download PDF: network error` without one otherwise (no answer, or a connection dropped mid-body). Never retryable, whatever the storage status.'],
        ['code' => 'invalid_response', 'when' => 'A 2xx answer whose body is not JSON, from a method that expects JSON (`Invalid response: HTTP <status> body is not JSON`, the real 2xx as `status`). Raised as `InvalidResponseException`; `toPayload()` answers 502 for it. Not retryable.'],
        ['code' => 'io_error',        'when' => '`renderToFile()` could not write the file (`Failed to write PDF: <path>: <reason>`, no status, PHP\'s error as `getPrevious()`), or the target is not a regular file or not writable (refused before any API call); the target file is left untouched. Or `documents->verifyFile()` could not read its input (`Failed to read file: <path>: <reason>`, `not a regular file` for a directory, FIFO, socket or device; no request is sent). Not retryable.'],
        ['code' => 'INTERNAL_ERROR',  'when' => 'The API answered 500 or another 5xx, its error body was not JSON or could not be read (`HTTP <status>`, real status kept), or its response had an unexpected shape. Retryable on 5xx and 429.'],
    ];
}

/**
 * Known API codes, grouped as on the errors page. Together with
 * sdkInternalErrors() they describe every code of the contract;
 * assertErrorsPageMatchesContract() fails the build when they drift.
 *
 * @return array<string, list<array{code: string, when: string}>>
 */
function apiErrorGroups(): array
{
    return [
        'Authentication' => [
            ['code' => 'MISSING_API_KEY', 'when' => 'No API key in the request.'],
            ['code' => 'INVALID_API_KEY', 'when' => 'The API key is unknown, malformed or revoked, its environment is deleted, or its service account is disabled or deleted.'],
            ['code' => 'API_KEY_EXPIRED', 'when' => 'The key\'s expiry has passed.'],
            ['code' => 'ACCOUNT_DELETION_SCHEDULED', 'when' => 'The account is scheduled for deletion (401 or 403). Not retryable.'],
            ['code' => 'ORGANIZATION_DELETION_SCHEDULED', 'when' => 'The organization is scheduled for deletion (401). Not retryable.'],
        ],
        'Organization state and permissions' => [
            ['code' => 'ORGANIZATION_PAYMENT_GRACE', 'when' => 'The organization is in payment grace: read-only, writes are refused.'],
            ['code' => 'ORGANIZATION_CANCELLED',     'when' => 'The organization has been cancelled: read-only until purge.'],
            ['code' => 'ORGANIZATION_PURGED',        'when' => 'The organization has been purged.'],
            ['code' => 'ORGANIZATION_MIGRATING',     'when' => 'The organization\'s storage is being migrated. Retryable.'],
            ['code' => 'FORBIDDEN',                  'when' => 'A document of another organization, or of another environment than the key\'s.'],
            ['code' => 'PROJECT_OUT_OF_SCOPE',       'when' => 'The key is restricted to other projects than the one rendered.'],
            ['code' => 'PROJECT_ROLE_REQUIRED',      'when' => 'The principal\'s role on a restricted project is too low (the body names `requiredRole`).'],
            ['code' => 'PROJECT_ACCESS_REQUIRES_PRO', 'when' => 'Project-level access needs the Pro plan or above.'],
            ['code' => 'ENVIRONMENT_PROTECTED',      'when' => '`documents->delete` in a protected environment without the owner or admin role.'],
            ['code' => 'THUMBNAILS_NOT_AVAILABLE',   'when' => '`documents->thumbnails` on a tier without thumbnails.'],
            ['code' => 'PROOF_NOT_AVAILABLE',        'when' => '`documents->proof` on a document with no recorded hash (404). Not retryable.'],
        ],
        'Not found' => [
            ['code' => 'NOT_FOUND',                  'when' => 'Generic not found, e.g. an unknown route.'],
            ['code' => 'PROJECT_NOT_FOUND',          'when' => 'No project with this slug in the organization.'],
            ['code' => 'PROJECT_NOT_IN_ENVIRONMENT', 'when' => 'The project is not published in the key\'s environment, or was removed from it.'],
            ['code' => 'ENVIRONMENT_NOT_FOUND',      'when' => 'The environment to render in was not found (404). Not retryable.'],
            ['code' => 'TEMPLATE_NOT_FOUND',         'when' => 'The template is absent from the project\'s copy in the key\'s environment.'],
            ['code' => 'DOCUMENT_NOT_FOUND',         'when' => 'No stored document matches the supplied id.'],
            ['code' => 'DOCUMENT_GONE',              'when' => 'The document was deleted, or is a `sandbox` document that has expired.'],
        ],
        'Validation' => [
            ['code' => 'VALIDATION_ERROR',              'when' => 'The request body failed validation, e.g. an unknown field or an out-of-range option.'],
            ['code' => 'MISSING_DATA',                  'when' => 'The request body lacks the required `data` field.'],
            ['code' => 'MISSING_TEMPLATE_SLUG',         'when' => 'The template slug is missing.'],
            ['code' => 'PROJECT_REQUIRED_FOR_DOCUMENT', 'when' => 'A render was called with an empty `project`.'],
            ['code' => 'TEMPLATE_ERROR',                'when' => 'The engine rejected the template or its data.'],
            ['code' => 'TEMPLATE_UNSAFE',               'when' => 'The template, a partial or an SVG asset holds an injection attempt; the message (`detail`) names it. Not retryable.'],
            ['code' => 'UNSUPPORTED_FEATURE',           'when' => 'The document uses something the renderer does not support (422); the message (`detail`) names it. Not retryable.'],
            ['code' => 'EMPTY_DOCUMENT',                'when' => 'The render produced zero pages.'],
            ['code' => 'ENVIRONMENT_MISMATCH',          'when' => 'The request named another environment than the key\'s. The SDK never sends one.'],
            ['code' => 'RENDER_BODY_TOO_LARGE',         'when' => 'The request body is over the API\'s size limit.'],
            ['code' => 'DOCUMENT_TOO_LARGE',            'when' => 'The document exceeds an engine limit.'],
        ],
        'Rate and quota' => [
            ['code' => 'RATE_LIMIT_EXCEEDED',  'when' => 'Too many requests for this key. Retryable.'],
            ['code' => 'QUOTA_EXCEEDED',       'when' => 'The organization\'s monthly quota is reached. Not retryable: it lasts until the monthly reset.'],
            ['code' => 'OVERAGE_CAP_EXCEEDED', 'when' => 'The overage cap is reached (paid tiers). Not retryable: it lasts until the monthly reset.'],
        ],
        'Server' => [
            ['code' => 'STORAGE_ACCESS_DENIED', 'when' => 'The organization\'s own storage bucket refuses access (502). Not retryable: restore the bucket role, then call again.'],
            ['code' => 'STORAGE_ERROR',         'when' => 'The API\'s storage failed (500). Retryable.'],
            ['code' => 'TEMPLATE_HTML_MISSING', 'when' => 'The template has no HTML to render (500). Retryable.'],
            ['code' => 'PUBLISH_IN_PROGRESS',   'when' => 'The project is being published into this environment; honours `Retry-After`. Retryable.'],
            ['code' => 'RENDER_TIMEOUT',        'when' => 'The engine\'s time budget expired. Retryable.'],
            ['code' => 'PROOF_SIGNING_UNAVAILABLE', 'when' => '`documents->proof` could not sign the proof right now (503). Retryable.'],
        ],
    ];
}

/**
 * @return list<string>
 */
function documentedErrorCodes(): array
{
    $codes = array_column(sdkInternalErrors(), 'code');
    foreach (apiErrorGroups() as $rows) {
        array_push($codes, ...array_column($rows, 'code'));
    }

    return $codes;
}

function assertErrorsPageMatchesContract(ContractFile $contract): void
{
    $documented = documentedErrorCodes();
    $codes = $contract->codes();
    $problems = [];
    foreach (array_diff($codes, $documented) as $code) {
        $problems[] = "the errors page has no description of {$code}";
    }
    foreach (array_diff($documented, $codes) as $code) {
        $problems[] = "{$code} is described but not in the contract";
    }
    foreach (array_diff_assoc($documented, array_unique($documented)) as $code) {
        $problems[] = "{$code} is described twice";
    }
    if ($problems !== []) {
        fail(implode("\nextractor: ", $problems));
    }
}

function buildErrorsPage(): string
{
    $exceptionMap = [
        ['class' => 'PoliPage\\PoliPageException',                 'extends' => 'RuntimeException',     'when' => 'Base type for every SDK failure.'],
        ['class' => 'PoliPage\\Exception\\ApiStatusException',     'extends' => 'PoliPageException',    'when' => 'Any non-2xx HTTP response. `$status` is non-null.'],
        ['class' => 'PoliPage\\Exception\\BadRequestException',    'extends' => 'ApiStatusException',   'when' => 'HTTP 400.'],
        ['class' => 'PoliPage\\Exception\\AuthenticationException','extends' => 'ApiStatusException',   'when' => 'HTTP 401.'],
        ['class' => 'PoliPage\\Exception\\PermissionDeniedException', 'extends' => 'ApiStatusException', 'when' => 'HTTP 403.'],
        ['class' => 'PoliPage\\Exception\\NotFoundException',      'extends' => 'ApiStatusException',   'when' => 'HTTP 404.'],
        ['class' => 'PoliPage\\Exception\\GoneException',          'extends' => 'ApiStatusException',   'when' => 'HTTP 410.'],
        ['class' => 'PoliPage\\Exception\\RateLimitException',     'extends' => 'ApiStatusException',   'when' => 'HTTP 429.'],
        ['class' => 'PoliPage\\Exception\\InternalServerException','extends' => 'ApiStatusException',   'when' => 'HTTP 5xx.'],
        ['class' => 'PoliPage\\Exception\\ConnectionException',    'extends' => 'PoliPageException',    'when' => 'Transport-layer failure (no HTTP response).'],
        ['class' => 'PoliPage\\Exception\\TimeoutException',       'extends' => 'ConnectionException',  'when' => 'Per-request deadline exceeded.'],
        ['class' => 'PoliPage\\Exception\\InvalidResponseException', 'extends' => 'PoliPageException', 'when' => 'A 2xx answer whose body is not JSON. `$status` is that 2xx.'],
    ];

    $j = static fn (array $rows): string => json_encode($rows, JSON_UNESCAPED_SLASHES);
    $apiSections = '';
    foreach (apiErrorGroups() as $heading => $rows) {
        $apiSections .= "## {$heading}\n\n<ErrorTable errors={{$j($rows)}} />\n\n";
    }

    return <<<MDX
---
title: Errors
description: All error codes raised by PoliPageException, plus the exception hierarchy under PoliPage\\Exception.
---

import ErrorTable from '@preset/components/ErrorTable.astro';

Every failure thrown by the SDK is an instance of `PoliPage\\PoliPageException` with an `errorCode`. SDK-internal codes are lowercase; codes from the API are uppercase. Specialized subclasses under `PoliPage\\Exception\\*` narrow by HTTP status. An error body that names no code has `errorCode` `unknown_error`.

## SDK-internal

<ErrorTable errors={{$j(sdkInternalErrors())}} />

{$apiSections}
## Exception classes

| Class | Extends | When |
|---|---|---|
MDX
. "\n" . implode("\n", array_map(
    static fn (array $row): string => "| `{$row['class']}` | `{$row['extends']}` | {$row['when']} |",
    $exceptionMap,
)) . "\n";
}

function buildRuntimeSupportPage(string $packageVersion): string
{
    return <<<MDX
---
title: Runtime support
description: Supported PHP versions and operating systems for poli-page/sdk v{$packageVersion}.
---

import RuntimeMatrix from '@preset/components/RuntimeMatrix.astro';

The PHP SDK is built and tested against the matrix below.

<RuntimeMatrix matrix={{
  runtimes: ['8.3', '8.4'],
  os: ['linux', 'macos', 'windows'],
  cells: {
    '8.3': { linux: 'tested', macos: 'tested', windows: 'supported' },
    '8.4': { linux: 'tested', macos: 'tested', windows: 'supported' },
  },
}} />

The minimum supported PHP version is **8.3.0**. Earlier versions lack the readonly classes, asymmetric visibility, and typed-property defaults the SDK relies on.

## PSR contracts

- **PSR-18** (`psr/http-client`) for the HTTP client. Bring your own (Guzzle, Symfony HTTP Client, or a mock).
- **PSR-17** (`psr/http-factory`) for request/stream factories.
- **PSR-7** (`psr/http-message`) for requests, responses, and streams.
- **PSR-3** (`psr/log`) for the optional logger.

See [PSR-18 setup](../../concepts/psr-18/) for how the SDK auto-discovers these.

MDX;
}

/**
 * @param list<array{slug: string, displayName: string}> $targets
 *
 * @return array{
 *     language: string,
 *     package: array{kind: string, name: string, version: string},
 *     extractedAt: string,
 *     extractorVersion: string,
 *     client: array{name: string, kind: string},
 *     methods: list<array{slug: string, name: string}>,
 *     errors: list<array{code: string}>,
 * }
 */
function buildMetaSidecar(string $packageName, string $packageVersion, array $targets): array
{
    $methods = [];
    foreach ($targets as $t) {
        $methods[] = ['slug' => $t['slug'], 'name' => $t['displayName']];
    }

    return [
        'language' => 'php',
        'package' => ['kind' => 'composer', 'name' => $packageName, 'version' => $packageVersion],
        'extractedAt' => gmdate('Y-m-d\\TH:i:s\\Z'),
        'extractorVersion' => '0.1.0',
        'client' => ['name' => 'PoliPage', 'kind' => 'class'],
        'methods' => $methods,
        'errors' => array_map(
            static fn (string $code): array => ['code' => $code],
            documentedErrorCodes(),
        ),
    ];
}

// ---------------------------------------------------------------------------
// Reflection helpers
// ---------------------------------------------------------------------------

/**
 * @return list<array{name: string, type: string, required: bool, description: string}>
 */
function collectParams(ReflectionFunctionAbstract $refl): array
{
    $paramDocs = parseParamDocs($refl->getDocComment() ?: '');
    $out = [];
    foreach ($refl->getParameters() as $param) {
        $out[] = [
            'name' => '$' . $param->getName(),
            'type' => renderType($param->getType()),
            'required' => !$param->isOptional() && !$param->allowsNull(),
            // `ParamsTable` prints plain text: Markdown's backticks would show.
            'description' => str_replace('`', '', $paramDocs[$param->getName()] ?? '(no description)'),
        ];
    }

    return $out;
}

/**
 * @return array<string, string>
 */
function parseParamDocs(string $docComment): array
{
    $out = [];
    if ($docComment === '') {
        return $out;
    }
    foreach (preg_split('/\R/', $docComment) ?: [] as $line) {
        if (preg_match('/^\s*\*\s*@param\s+(?:[^$]*\s)?\$([A-Za-z_][A-Za-z0-9_]*)\s*(.*)$/', $line, $m) === 1) {
            $out[$m[1]] = trim($m[2]);
        }
    }

    return $out;
}

function renderSignature(string $displayName, ReflectionFunctionAbstract $refl): string
{
    $params = [];
    foreach ($refl->getParameters() as $param) {
        $type = renderType($param->getType());
        $default = '';
        if ($param->isDefaultValueAvailable()) {
            try {
                $defaultValue = $param->getDefaultValue();
                $default = ' = ' . exportDefault($defaultValue);
            } catch (ReflectionException) {
                $default = '';
            }
        }
        $params[] = $type . ' $' . $param->getName() . $default;
    }
    $returnType = renderReturnType($refl);
    $returnSegment = $returnType !== '' ? ': ' . $returnType : '';

    return $displayName . '(' . implode(', ', $params) . ')' . $returnSegment;
}

function renderReturnType(ReflectionFunctionAbstract $refl): string
{
    $type = $refl->getReturnType();
    if ($type === null) {
        return '';
    }

    return renderType($type);
}

function renderType(?ReflectionType $type): string
{
    if ($type === null) {
        return 'mixed';
    }
    if ($type instanceof ReflectionUnionType) {
        return implode('|', array_map(renderType(...), $type->getTypes()));
    }
    if ($type instanceof ReflectionIntersectionType) {
        return implode('&', array_map(renderType(...), $type->getTypes()));
    }
    if ($type instanceof ReflectionNamedType) {
        $name = $type->getName();
        $rendered = match ($name) {
            'self', 'static' => $name,
            default => str_starts_with($name, '\\') ? $name : '\\' . $name,
        };
        // Simplify: drop the leading backslash on built-in scalar types for
        // readability — keeps the rendered signature close to source style.
        $rendered = preg_replace('/^\\\\(int|string|float|bool|array|void|mixed|null|object|callable|iterable|never|self|static)$/', '$1', $rendered) ?? $rendered;
        if ($type->allowsNull() && $rendered !== 'mixed' && $rendered !== 'null') {
            $rendered = '?' . $rendered;
        }

        return $rendered;
    }

    return 'mixed';
}

function exportDefault(mixed $value): string
{
    if ($value === null) {
        return 'null';
    }
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    if (is_string($value)) {
        return "'" . addslashes($value) . "'";
    }
    if (is_array($value) && $value === []) {
        return '[]';
    }

    return var_export($value, return: true);
}

function extractSummary(string $docComment): string
{
    if ($docComment === '') {
        return '';
    }
    $lines = preg_split('/\R/', $docComment) ?: [];
    $out = [];
    foreach ($lines as $line) {
        $stripped = trim($line);
        if (in_array($stripped, ['/**', '*/'], true)) {
            continue;
        }
        $stripped = preg_replace('/^\*\s?/', '', $stripped) ?? $stripped;
        if (str_starts_with($stripped, '@')) {
            break;
        }
        $out[] = $stripped;
    }

    $text = trim(implode("\n", $out));

    // `{@see Foo}` becomes its name; other inline phpDoc tags ({@inheritDoc},
    // etc.) go — MDX would otherwise parse `{` as the start of a JSX expression.
    $text = preg_replace('/\{@see\s+([^}]+)\}/', '`$1`', $text) ?? $text;
    $text = preg_replace('/\{@\w+[^}]*\}/', '', $text) ?? $text;

    // Escape any remaining stray `{`/`}` so MDX doesn't try to parse them
    // as JSX expressions inside the lede text.
    return str_replace(['{', '}'], ['&#123;', '&#125;'], $text);
}

function firstParagraph(string $summary): string
{
    if ($summary === '') {
        return '';
    }
    $parts = preg_split('/\n\s*\n/', $summary, 2) ?: [];

    return trim(str_replace("\n", ' ', $parts[0] ?? ''));
}

function firstSentence(string $summary): string
{
    $para = firstParagraph($summary);
    if ($para === '') {
        return '';
    }
    $pos = strpos($para, '. ');
    if ($pos === false) {
        return $para;
    }

    return substr($para, 0, $pos + 1);
}

/** A docblock sentence as a YAML double-quoted scalar: a `: ` or a quote in it stays text. */
function frontmatterString(string $s): string
{
    // The cut counts bytes, so it can split a character: IGNORE drops the broken end.
    return json_encode(
        substr(str_replace("\n", ' ', $s), 0, 150),
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE,
    );
}

function packageVersionFromConst(): string
{
    if (defined('PoliPage\\Internal\\Version::VERSION')) {
        /** @phpstan-ignore-next-line  runtime constant access */
        return (string) \PoliPage\Internal\Version::VERSION;
    }

    return '0.0.0';
}

function rrmdir(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    /** @var array<int, string> $entries */
    $entries = scandir($path) ?: [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $path . '/' . $entry;
        if (is_dir($full)) {
            rrmdir($full);
        } else {
            unlink($full);
        }
    }
    rmdir($path);
}
