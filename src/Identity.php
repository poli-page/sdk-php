<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * What `$client->auth->whoami()` returns: the authentication of the client's
 * API key, the key and its organization. `key` and `org` are `null` when the
 * API names none.
 */
final readonly class Identity
{
    public function __construct(
        public IdentityAuth $auth,
        public ?IdentityKey $key,
        public ?IdentityOrganization $org,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by the Auth namespace.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $auth = $raw['auth'] ?? null;
        $key = $raw['key'] ?? null;
        $org = $raw['org'] ?? null;

        if (!is_array($auth) || ($key !== null && !is_array($key)) || ($org !== null && !is_array($org))) {
            throw new PoliPageException(
                'Unexpected identity wire shape: expected {auth: object, key: object|null, org: object|null}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(
            auth: IdentityAuth::fromWire($auth),
            key: $key === null ? null : IdentityKey::fromWire($key),
            org: $org === null ? null : IdentityOrganization::fromWire($org),
        );
    }
}
