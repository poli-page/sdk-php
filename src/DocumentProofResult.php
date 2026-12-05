<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * What `$client->documents->proof($id)` returns: the proof of a document's
 * generation and the same object signed by Poli Page as a compact JWS
 * (ES256). Spec §7.7.
 *
 * The SDK does not verify the signature. To verify it offline, fetch
 * `GET /.well-known/jwks.json` and use a JOSE library.
 */
final readonly class DocumentProofResult
{
    public function __construct(
        public DocumentProof $proof,
        public string $jws,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by the Documents namespace.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $proof = $raw['proof'] ?? null;
        $jws = $raw['jws'] ?? null;

        if (!is_array($proof) || !is_string($jws)) {
            throw new PoliPageException(
                'Unexpected proof result wire shape: expected {proof: object, jws: string}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(proof: DocumentProof::fromWire($proof), jws: $jws);
    }
}
