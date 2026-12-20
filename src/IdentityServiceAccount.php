<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * The service account a service key belongs to.
 */
final readonly class IdentityServiceAccount
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by {@see IdentityAuth}.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $id = $raw['id'] ?? null;
        $name = $raw['name'] ?? null;

        if (!is_string($id) || !is_string($name)) {
            throw new PoliPageException(
                'Unexpected identity service account wire shape: expected {id: string, name: string}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(id: $id, name: $name);
    }
}
