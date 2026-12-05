<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * The proof of a document's generation. Spec §7.7.
 *
 * `type` (`poli-page.document-proof` today) and `version` (`1` today) are
 * returned as the API sent them: an SDK does not reject a value it does not
 * know. A field this class does not list is dropped; the `jws` of the
 * {@see DocumentProofResult} still holds it.
 */
final readonly class DocumentProof
{
    public function __construct(
        public string $iss,
        public int $iat,
        public string $type,
        public int $version,
        public DocumentProofDocument $document,
        public DocumentProofHashes $hashes,
        public ?string $engineVersion,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by {@see DocumentProofResult}.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $iss = $raw['iss'] ?? null;
        $iat = $raw['iat'] ?? null;
        $type = $raw['type'] ?? null;
        $version = $raw['version'] ?? null;
        $document = $raw['document'] ?? null;
        $hashes = $raw['hashes'] ?? null;
        $engineVersion = $raw['engineVersion'] ?? null;

        if (!is_string($iss) || !is_int($iat) || !is_string($type) || !is_int($version)
            || !is_array($document) || !is_array($hashes)
            || ($engineVersion !== null && !is_string($engineVersion))
        ) {
            throw new PoliPageException(
                'Unexpected proof wire shape: expected {iss: string, iat: int, type: string, version: int, document: object, hashes: object, engineVersion: string|null}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(
            iss: $iss,
            iat: $iat,
            type: $type,
            version: $version,
            document: DocumentProofDocument::fromWire($document),
            hashes: DocumentProofHashes::fromWire($hashes),
            engineVersion: $engineVersion,
        );
    }
}
