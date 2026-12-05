<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * The hashes a document proof records. Spec §7.7.
 *
 * `pdfSha256` is the SHA-256 of the PDF (64 lowercase hex characters).
 * `dataSha256` is the hash of the render's `data` in canonical form and
 * `bundleHash` the hash of the template bundle; each is `null` when it was
 * not recorded. The SDK validates none of them.
 */
final readonly class DocumentProofHashes
{
    public function __construct(
        public string $pdfSha256,
        public ?string $dataSha256,
        public ?string $bundleHash,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by {@see DocumentProof}.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $pdfSha256 = $raw['pdfSha256'] ?? null;
        $dataSha256 = $raw['dataSha256'] ?? null;
        $bundleHash = $raw['bundleHash'] ?? null;

        if (!is_string($pdfSha256)
            || ($dataSha256 !== null && !is_string($dataSha256))
            || ($bundleHash !== null && !is_string($bundleHash))
        ) {
            throw new PoliPageException(
                'Unexpected proof hashes wire shape: expected {pdfSha256: string, dataSha256: string|null, bundleHash: string|null}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(pdfSha256: $pdfSha256, dataSha256: $dataSha256, bundleHash: $bundleHash);
    }
}
