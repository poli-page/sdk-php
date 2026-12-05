<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * A stored document whose PDF has the hash given to
 * `$client->documents->verify(...)`. Spec §7.8.
 *
 * `state` is `available`, `deleted` or `expired` today; it is an open set,
 * returned as the API sent it. `projectSlug` and `templateSlug` are `null`
 * once unknown.
 */
final readonly class IntegrityMatch
{
    public function __construct(
        public string $documentId,
        public ?string $projectSlug,
        public ?string $templateSlug,
        public string $environment,
        public string $createdAt,
        public string $state,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by {@see VerifyResult}.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $documentId = $raw['documentId'] ?? null;
        $projectSlug = $raw['projectSlug'] ?? null;
        $templateSlug = $raw['templateSlug'] ?? null;
        $environment = $raw['environment'] ?? null;
        $createdAt = $raw['createdAt'] ?? null;
        $state = $raw['state'] ?? null;

        if (!is_string($documentId)
            || ($projectSlug !== null && !is_string($projectSlug))
            || ($templateSlug !== null && !is_string($templateSlug))
            || !is_string($environment) || !is_string($createdAt) || !is_string($state)
        ) {
            throw new PoliPageException(
                'Unexpected integrity match wire shape: expected {documentId, projectSlug: string|null, templateSlug: string|null, environment, createdAt, state}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(
            documentId: $documentId,
            projectSlug: $projectSlug,
            templateSlug: $templateSlug,
            environment: $environment,
            createdAt: $createdAt,
            state: $state,
        );
    }
}
