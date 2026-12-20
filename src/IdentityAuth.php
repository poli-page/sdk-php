<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * How the request was authenticated. Each of `mode` (`api-key` or `session`),
 * `keyType` (`standard` or `service`) and `role` (`owner`, `admin` or
 * `developer`) is an open set, returned as the API sent it.
 *
 * `environment`, `keyType`, `role` and `expiresAt` are `null` when they do not
 * apply; `projects` is `null` when the key is not limited to some projects.
 */
final readonly class IdentityAuth
{
    /**
     * @param list<string>|null $projects
     */
    public function __construct(
        public string $mode,
        public ?string $keyType,
        public ?string $environment,
        public ?string $role,
        public ?string $expiresAt,
        public ?array $projects,
        public ?IdentityServiceAccount $serviceAccount,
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
        $mode = $raw['mode'] ?? null;
        $keyType = $raw['keyType'] ?? null;
        $environment = $raw['environment'] ?? null;
        $role = $raw['role'] ?? null;
        $expiresAt = $raw['expiresAt'] ?? null;
        $projects = $raw['projects'] ?? null;
        $serviceAccount = $raw['serviceAccount'] ?? null;

        if (!is_string($mode)
            || ($keyType !== null && !is_string($keyType))
            || ($environment !== null && !is_string($environment))
            || ($role !== null && !is_string($role))
            || ($expiresAt !== null && !is_string($expiresAt))
            || ($projects !== null && (!is_array($projects) || !array_is_list($projects) || array_filter($projects, 'is_string') !== $projects))
            || ($serviceAccount !== null && !is_array($serviceAccount))
        ) {
            throw new PoliPageException(
                'Unexpected identity auth wire shape: expected {mode: string, keyType, environment, role, expiresAt: string|null, projects: string[]|null, serviceAccount: object|null}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(
            mode: $mode,
            keyType: $keyType,
            environment: $environment,
            role: $role,
            expiresAt: $expiresAt,
            projects: $projects,
            serviceAccount: $serviceAccount === null ? null : IdentityServiceAccount::fromWire($serviceAccount),
        );
    }
}
