<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * The organization of the client's API key. `tier` and `lifecycleStatus` are
 * open sets, returned as the API sent them.
 */
final readonly class IdentityOrganization
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public string $tier,
        public string $lifecycleStatus,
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
        $slug = $raw['slug'] ?? null;
        $name = $raw['name'] ?? null;
        $tier = $raw['tier'] ?? null;
        $lifecycleStatus = $raw['lifecycleStatus'] ?? null;

        if (!is_string($id) || !is_string($slug) || !is_string($name) || !is_string($tier) || !is_string($lifecycleStatus)) {
            throw new PoliPageException(
                'Unexpected identity organization wire shape: expected {id, slug, name, tier, lifecycleStatus: string}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(id: $id, slug: $slug, name: $name, tier: $tier, lifecycleStatus: $lifecycleStatus);
    }
}
