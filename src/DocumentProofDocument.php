<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * The document a proof is about. Spec §7.7.
 *
 * `state` is `available`, `deleted` or `expired` today; it is an open set,
 * returned as the API sent it. `projectId`, `projectSlug` and `templateSlug`
 * are `null` once the project or the template is unknown.
 */
final readonly class DocumentProofDocument
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public ?string $projectId,
        public ?string $projectSlug,
        public ?string $templateSlug,
        public string $environment,
        public string $createdAt,
        public int $pageCount,
        public int $sizeBytes,
        public string $format,
        public string $state,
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
        $id = $raw['id'] ?? null;
        $organizationId = $raw['organizationId'] ?? null;
        $projectId = $raw['projectId'] ?? null;
        $projectSlug = $raw['projectSlug'] ?? null;
        $templateSlug = $raw['templateSlug'] ?? null;
        $environment = $raw['environment'] ?? null;
        $createdAt = $raw['createdAt'] ?? null;
        $pageCount = $raw['pageCount'] ?? null;
        $sizeBytes = $raw['sizeBytes'] ?? null;
        $format = $raw['format'] ?? null;
        $state = $raw['state'] ?? null;

        if (!is_string($id) || !is_string($organizationId)
            || ($projectId !== null && !is_string($projectId))
            || ($projectSlug !== null && !is_string($projectSlug))
            || ($templateSlug !== null && !is_string($templateSlug))
            || !is_string($environment) || !is_string($createdAt)
            || !is_int($pageCount) || !is_int($sizeBytes)
            || !is_string($format) || !is_string($state)
        ) {
            throw new PoliPageException(
                'Unexpected proof document wire shape: expected {id, organizationId, projectId: string|null, projectSlug: string|null, templateSlug: string|null, environment, createdAt, pageCount: int, sizeBytes: int, format, state}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(
            id: $id,
            organizationId: $organizationId,
            projectId: $projectId,
            projectSlug: $projectSlug,
            templateSlug: $templateSlug,
            environment: $environment,
            createdAt: $createdAt,
            pageCount: $pageCount,
            sizeBytes: $sizeBytes,
            format: $format,
            state: $state,
        );
    }
}
