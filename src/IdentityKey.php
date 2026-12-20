<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * The API key of the client. `preview` is the key with its middle masked,
 * safe to show; the SDK never sees the secret again.
 */
final readonly class IdentityKey
{
    public function __construct(
        public string $id,
        public string $name,
        public string $prefix,
        public string $preview,
        public string $createdAt,
        public ?string $lastUsedAt,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by {@see Identity}.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $id = $raw['id'] ?? null;
        $name = $raw['name'] ?? null;
        $prefix = $raw['prefix'] ?? null;
        $preview = $raw['preview'] ?? null;
        $createdAt = $raw['createdAt'] ?? null;
        $lastUsedAt = $raw['lastUsedAt'] ?? null;

        if (!is_string($id) || !is_string($name) || !is_string($prefix) || !is_string($preview)
            || !is_string($createdAt) || ($lastUsedAt !== null && !is_string($lastUsedAt))
        ) {
            throw new PoliPageException(
                'Unexpected identity key wire shape: expected {id, name, prefix, preview, createdAt: string, lastUsedAt: string|null}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(
            id: $id,
            name: $name,
            prefix: $prefix,
            preview: $preview,
            createdAt: $createdAt,
            lastUsedAt: $lastUsedAt,
        );
    }
}
