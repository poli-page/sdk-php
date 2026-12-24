<?php

declare(strict_types=1);

namespace PoliPage;

use PoliPage\Internal\Transport;

/**
 * Stored document returned by `$client->render->document(...)`. Mirrors the
 * deployed API's wire shape one-to-one. Nullable wire fields (project ids,
 * template ids, etc.) map to `?string`; metadata is always non-null (the
 * server echoes `{}` when the caller omits it).
 *
 * `sha256` is the SHA-256 of the PDF (64 lowercase hex characters), or
 * `null` when the API did not send one (an API older than 0.19, or a
 * document with no recorded hash).
 *
 * `environment` is the name of the environment the rendering key belongs
 * to (`sandbox`, `live`, or any environment the organization created, such
 * as `staging`), returned verbatim.
 *
 * `downloadPdf()` fetches the PDF bytes from `presignedPdfUrl` on demand
 * using the SDK's PSR-18 client (so injected TLS / proxy / mock layers
 * apply), but the request is **unauthenticated** and **not subject to the
 * SDK's retry policy** — the URL is already signed and the storage
 * endpoint does not honour either.
 *
 * `deleteAfter` is the ISO 8601 instant the document is deleted from, or
 * `null` when it is kept until deleted (or the API did not send the field).
 * `storage` is the document's storage class (`ephemeral` or `permanent`),
 * an open set returned verbatim, or `''` when the API did not send it.
 * The SDK never compares `deleteAfter` with its own clock: a document past
 * it is the API's `410 DOCUMENT_GONE`.
 *
 * `diagnostics` lists what the render did silently (a clipped element, a
 * missing asset, a dropped font). It is empty when the render reported
 * nothing, and `null` when the answer has no such field
 * (`$client->documents->get(...)`, or an older API).
 *
 * The presigned URL has a 15-minute TTL; on `DOWNLOAD_FAILED`, call
 * `$client->documents->get($documentId)` to obtain a fresh URL (Phase 4).
 */
final readonly class DocumentDescriptor
{
    /**
     * @param list<Diagnostic>|null $diagnostics
     */
    public function __construct(
        public string $documentId,
        public string $organizationId,
        public ?string $projectId,
        public ?string $projectSlug,
        public ?string $templateId,
        public ?string $templateSlug,
        public string $environment,
        public ?string $apiKeyId,
        public string $format,
        public ?string $orientation,
        public ?string $locale,
        public int $pageCount,
        public int $sizeBytes,
        public ?string $sha256,
        public string $createdAt,
        public RenderMetadata $metadata,
        public string $presignedPdfUrl,
        public string $expiresAt,
        public ?string $deleteAfter,
        public string $storage,
        public ?array $diagnostics,
        /** @internal Transport back-reference; not exposed via getters. */
        private Transport $transport,
    ) {
    }

    /**
     * Download the PDF bytes referenced by `$presignedPdfUrl`. Re-issues
     * a fresh fetch every time; the URL has a 15-minute TTL — call
     * `$client->documents->get($this->documentId)->downloadPdf()` to refresh.
     *
     * @param float|null $timeout bound on the whole download in seconds, applied with Guzzle and
     *                           Symfony HttpClient. `null` uses the client's `timeout` option.
     *                           With another PSR-18 client, configure the timeout on the client
     *
     * @throws PoliPageException with code DOWNLOAD_FAILED on a non-2xx answer (with the storage
     *                           status) or when no complete answer came (without one), with the
     *                           message `Failed to download PDF: timeout` when the timeout
     *                           elapsed. The download is never retried, and `isRetryable()` is
     *                           false: call `documents->get()` for a fresh URL instead.
     */
    public function downloadPdf(?float $timeout = null): string
    {
        return $this->transport->fetchBytes($this->presignedPdfUrl, $timeout);
    }

    /**
     * Construct a descriptor from the deployed API's JSON wire shape. The
     * caller (Render) passes the same Transport it owns, so subsequent
     * `downloadPdf()` calls flow through the user-injected PSR-18 client.
     *
     * @internal Wire-parsing entry point; not part of the public API.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR when the response shape is unexpected
     */
    public static function fromWire(array $raw, Transport $transport): self
    {
        return new self(
            documentId: self::stringField($raw, 'documentId'),
            organizationId: self::stringField($raw, 'organizationId'),
            projectId: self::nullableStringField($raw, 'projectId'),
            projectSlug: self::nullableStringField($raw, 'projectSlug'),
            templateId: self::nullableStringField($raw, 'templateId'),
            templateSlug: self::nullableStringField($raw, 'templateSlug'),
            environment: self::stringField($raw, 'environment'),
            apiKeyId: self::nullableStringField($raw, 'apiKeyId'),
            format: self::stringField($raw, 'format'),
            orientation: self::nullableStringField($raw, 'orientation'),
            locale: self::nullableStringField($raw, 'locale'),
            pageCount: self::intField($raw, 'pageCount'),
            sizeBytes: self::intField($raw, 'sizeBytes'),
            sha256: self::nullableStringField($raw, 'sha256'),
            createdAt: self::stringField($raw, 'createdAt'),
            metadata: new RenderMetadata(self::metadataField($raw)),
            presignedPdfUrl: self::stringField($raw, 'presignedPdfUrl'),
            expiresAt: self::stringField($raw, 'expiresAt'),
            deleteAfter: self::nullableStringField($raw, 'deleteAfter'),
            storage: self::nullableStringField($raw, 'storage') ?? '',
            diagnostics: self::diagnosticsField($raw),
            transport: $transport,
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private static function stringField(array $raw, string $name): string
    {
        $value = $raw[$name] ?? null;
        if (!is_string($value)) {
            throw self::shapeError($name, 'string', $value);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private static function nullableStringField(array $raw, string $name): ?string
    {
        $value = $raw[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw self::shapeError($name, 'string|null', $value);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private static function intField(array $raw, string $name): int
    {
        $value = $raw[$name] ?? null;
        if (!is_int($value)) {
            throw self::shapeError($name, 'int', $value);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $raw
     *
     * @return array<string, mixed>
     */
    private static function metadataField(array $raw): array
    {
        $value = $raw['metadata'] ?? [];
        if (!is_array($value)) {
            throw self::shapeError('metadata', 'object', $value);
        }
        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param array<array-key, mixed> $raw
     *
     * @return list<Diagnostic>|null
     */
    private static function diagnosticsField(array $raw): ?array
    {
        $value = $raw['diagnostics'] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw self::shapeError('diagnostics', 'list|null', $value);
        }

        $diagnostics = [];
        foreach ($value as $index => $entry) {
            if (!is_array($entry)) {
                throw self::shapeError("diagnostics[{$index}]", 'object', $entry);
            }
            $diagnostics[] = Diagnostic::fromWire($entry);
        }

        return $diagnostics;
    }

    private static function shapeError(string $field, string $expected, mixed $actual): PoliPageException
    {
        return new PoliPageException(
            sprintf(
                'Unexpected wire response: field "%s" must be %s, got %s',
                $field,
                $expected,
                get_debug_type($actual),
            ),
            PoliPageException::INTERNAL_ERROR,
        );
    }
}
