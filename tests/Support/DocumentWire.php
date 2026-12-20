<?php

declare(strict_types=1);

namespace PoliPage\Tests\Support;

/**
 * The `POST /v1/render` / `GET /v1/documents/:id` response body, shared by
 * every test that needs a document descriptor on the wire.
 */
final class DocumentWire
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public static function descriptor(array $overrides = []): array
    {
        return array_replace([
            'documentId' => 'doc_abc',
            'organizationId' => 'org_xyz',
            'projectId' => null,
            'projectSlug' => 'p',
            'templateId' => null,
            'templateSlug' => 't',
            'environment' => 'sandbox',
            'apiKeyId' => null,
            'format' => 'A4',
            'orientation' => null,
            'locale' => null,
            'pageCount' => 1,
            'sizeBytes' => 256,
            'sha256' => str_repeat('a', 64),
            'createdAt' => '2026-05-21T12:00:00Z',
            'metadata' => [],
            'presignedPdfUrl' => 'https://s3.example.com/doc.pdf?sig=abc',
            'expiresAt' => '2026-05-21T12:15:00Z',
            'deleteAfter' => null,
            'storage' => 'permanent',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function descriptorJson(array $overrides = []): string
    {
        return json_encode(self::descriptor($overrides), flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The `GET /v1/documents/:id/proof` response body.
     *
     * @param array<string, mixed> $overrides top-level keys of the answer
     *
     * @return array<string, mixed>
     */
    public static function proofResult(array $overrides = []): array
    {
        return array_replace([
            'proof' => [
                'iss' => 'https://api.poli.page',
                'iat' => 1796380000,
                'type' => 'poli-page.document-proof',
                'version' => 1,
                'document' => [
                    'id' => 'doc_abc',
                    'organizationId' => 'org_xyz',
                    'projectId' => 'proj_1',
                    'projectSlug' => 'billing',
                    'templateSlug' => 'invoice',
                    'environment' => 'sandbox',
                    'createdAt' => '2026-05-21T12:00:00Z',
                    'pageCount' => 2,
                    'sizeBytes' => 38421,
                    'format' => 'A4',
                    'state' => 'available',
                ],
                'hashes' => [
                    'pdfSha256' => str_repeat('a', 64),
                    'dataSha256' => str_repeat('b', 64),
                    'bundleHash' => null,
                ],
                'engineVersion' => '0.18.0',
            ],
            'jws' => 'eyJhbGciOiJFUzI1NiJ9.e30.c2ln',
        ], $overrides);
    }

    /**
     * The proof answer with `$changes` merged recursively into it.
     *
     * @param array<string, mixed> $changes e.g. `['proof' => ['hashes' => ['dataSha256' => null]]]`
     *
     * @return array<string, mixed>
     */
    public static function proofResultWith(array $changes): array
    {
        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive(self::proofResult(), $changes);

        return $merged;
    }

    /**
     * One element of the `matches` list of `POST /v1/integrity/verify`.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public static function integrityMatch(array $overrides = []): array
    {
        return array_replace([
            'documentId' => 'doc_abc',
            'projectSlug' => 'billing',
            'templateSlug' => 'invoice',
            'environment' => 'sandbox',
            'createdAt' => '2026-05-21T12:00:00Z',
            'state' => 'available',
        ], $overrides);
    }
}
